<?php

namespace Tests\Feature;

use App\Jobs\ProcessReceipt;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ProcessingTest extends TestCase
{
    use RefreshDatabase;

    private function uploadPdf(User $user, array $lines = ['TOTAL 12.18']): int
    {
        $pdf = UploadedFile::fake()->createWithContent('receipt.pdf', $this->makePdf($lines));

        return $this->actingAs($user)->postJson('/api/receipts', ['file' => $pdf])->json('id');
    }

    public function test_process_endpoint_queues_the_receipt(): void
    {
        Queue::fake();
        Storage::fake('receipts');
        $user = User::factory()->create();
        $id = $this->uploadPdf($user);

        $this->actingAs($user)->postJson("/api/receipts/$id/process")
            ->assertAccepted()
            ->assertJson(['status' => 'queued']);

        Queue::assertPushed(ProcessReceipt::class, 1);
        $this->actingAs($user)->getJson("/api/receipts/$id/status")
            ->assertJson(['status' => 'queued']);
    }

    public function test_queuing_twice_does_not_dispatch_twice(): void
    {
        Queue::fake();
        Storage::fake('receipts');
        $user = User::factory()->create();
        $id = $this->uploadPdf($user);

        $this->actingAs($user)->postJson("/api/receipts/$id/process")->assertAccepted();
        $this->actingAs($user)->postJson("/api/receipts/$id/process")
            ->assertOk()
            ->assertJson(['status' => 'queued']);

        Queue::assertPushed(ProcessReceipt::class, 1);
    }

    public function test_full_pipeline_extracts_data_and_creates_an_invoice(): void
    {
        Storage::fake('receipts');
        Http::fake(['*/api/generate' => Http::response($this->ollamaPayload($this->sampleExtraction()))]);

        $user = User::factory()->create();
        $id = $this->uploadPdf($user, ['BIEDRONKA 123', 'NIP 5262831503', 'SUMA PLN 12.18']);

        $this->actingAs($user)->postJson("/api/receipts/$id/process")->assertAccepted();

        $this->actingAs($user)->getJson("/api/receipts/$id/status")
            ->assertJson(['status' => 'done', 'error_message' => null]);

        $json = $this->actingAs($user)->getJson("/api/receipts/$id/json")->assertOk()->json();
        $this->assertSame('Biedronka 123', $json['contractor']['name']);
        $this->assertSame('5262831503', $json['contractor']['nip']);
        $this->assertSame(12.18, $json['payment']['amount']);
        $this->assertCount(2, $json['items']);

        $this->assertDatabaseHas('contractors', ['nip' => '5262831503']);
        $this->assertDatabaseHas('invoices', ['user_id' => $user->id, 'total_amount' => 12.18, 'currency' => 'PLN']);
        $this->assertDatabaseCount('invoice_items', 2);
        $this->assertDatabaseHas('payments', ['method' => 'card']);

        Http::assertSent(fn ($request) => str_contains($request['prompt'], 'BIEDRONKA 123'));
    }

    public function test_extraction_falls_back_to_nulls_when_ollama_is_unreachable(): void
    {
        Storage::fake('receipts');
        Http::fake(fn () => throw new ConnectionException('Connection refused'));

        $user = User::factory()->create();
        $id = $this->uploadPdf($user);

        $this->actingAs($user)->postJson("/api/receipts/$id/process")->assertAccepted();

        $status = $this->actingAs($user)->getJson("/api/receipts/$id/status")->json();
        $this->assertSame('done', $status['status']);
        $this->assertStringContainsString('Ollama request failed', $status['error_message']);

        $json = $this->actingAs($user)->getJson("/api/receipts/$id/json")->json();
        $this->assertNull($json['contractor']['name']);
        $this->assertNull($json['items']);
        $this->assertNull($json['payment']['amount']);

        $this->assertDatabaseCount('invoices', 0);
    }

    public function test_garbage_model_output_is_normalized_to_nulls(): void
    {
        Storage::fake('receipts');
        Http::fake(['*/api/generate' => Http::response($this->ollamaPayload([
            'contractor' => 'not-an-object',
            'items' => 'nope',
            'payment' => ['amount' => 'not-a-number'],
            'unexpected' => true,
        ]))]);

        $user = User::factory()->create();
        $id = $this->uploadPdf($user);

        $this->actingAs($user)->postJson("/api/receipts/$id/process")->assertAccepted();

        $json = $this->actingAs($user)->getJson("/api/receipts/$id/json")->json();
        $this->assertSame(['contractor', 'items', 'payment'], array_keys($json));
        $this->assertNull($json['contractor']['name']);
        $this->assertNull($json['items']);
        $this->assertNull($json['payment']['amount']);
    }

    public function test_missing_file_marks_the_receipt_as_error(): void
    {
        Storage::fake('receipts');
        $user = User::factory()->create();

        $receipt = $user->receipts()->create([
            'original_filename' => 'ghost.pdf',
            'stored_path' => 'does-not-exist.pdf',
            'mime_type' => 'application/pdf',
        ]);

        $this->actingAs($user)->postJson("/api/receipts/{$receipt->id}/process")->assertAccepted();

        $this->actingAs($user)->getJson("/api/receipts/{$receipt->id}/status")
            ->assertJson(['status' => 'error']);
    }

    public function test_reprocessing_replaces_the_previous_invoice(): void
    {
        Storage::fake('receipts');
        Http::fake(['*/api/generate' => Http::response($this->ollamaPayload($this->sampleExtraction()))]);

        $user = User::factory()->create();
        $id = $this->uploadPdf($user);

        $this->actingAs($user)->postJson("/api/receipts/$id/process")->assertAccepted();
        $this->actingAs($user)->postJson("/api/receipts/$id/process")->assertAccepted();

        $this->assertDatabaseCount('invoices', 1);
        $this->assertDatabaseCount('invoice_items', 2);
    }
}
