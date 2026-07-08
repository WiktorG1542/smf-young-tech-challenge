<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReceiptTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdf_and_png_uploads_are_accepted(): void
    {
        Storage::fake('receipts');
        $user = User::factory()->create();

        $pdf = UploadedFile::fake()->createWithContent('receipt.pdf', $this->makePdf(['TOTAL 12.50']));
        $this->actingAs($user)->postJson('/api/receipts', ['file' => $pdf])
            ->assertCreated()
            ->assertJson(['original_filename' => 'receipt.pdf', 'status' => 'uploaded']);

        $png = UploadedFile::fake()->createWithContent('photo.png', $this->tinyPng());
        $this->actingAs($user)->postJson('/api/receipts', ['file' => $png])
            ->assertCreated();

        $this->assertCount(2, Storage::disk('receipts')->allFiles());
        $this->assertDatabaseCount('receipts', 2);
    }

    public function test_disallowed_file_types_are_rejected(): void
    {
        Storage::fake('receipts');
        $user = User::factory()->create();

        $txt = UploadedFile::fake()->createWithContent('notes.txt', 'plain text');
        $this->actingAs($user)->postJson('/api/receipts', ['file' => $txt])
            ->assertUnprocessable();

        $tmp = tempnam(sys_get_temp_dir(), 'upload');
        file_put_contents($tmp, '<?php echo "boo";');
        $fakePng = new UploadedFile($tmp, 'fake.png', 'image/png', null, true);
        $this->actingAs($user)->postJson('/api/receipts', ['file' => $fakePng])
            ->assertUnprocessable();

        $this->assertCount(0, Storage::disk('receipts')->allFiles());
    }

    public function test_receipts_can_be_listed_and_retrieved(): void
    {
        Storage::fake('receipts');
        $user = User::factory()->create();

        $pdf = UploadedFile::fake()->createWithContent('groceries.pdf', $this->makePdf(['TOTAL 5.00']));
        $id = $this->actingAs($user)->postJson('/api/receipts', ['file' => $pdf])->json('id');

        $this->actingAs($user)->getJson('/api/receipts')
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['original_filename' => 'groceries.pdf']);

        $this->actingAs($user)->getJson("/api/receipts/$id")
            ->assertOk()
            ->assertJson(['id' => $id, 'status' => 'uploaded', 'extracted' => null]);
    }

    public function test_deleting_a_receipt_removes_the_stored_file(): void
    {
        Storage::fake('receipts');
        $user = User::factory()->create();

        $pdf = UploadedFile::fake()->createWithContent('r.pdf', $this->makePdf(['x']));
        $id = $this->actingAs($user)->postJson('/api/receipts', ['file' => $pdf])->json('id');
        $this->assertCount(1, Storage::disk('receipts')->allFiles());

        $this->actingAs($user)->deleteJson("/api/receipts/$id")->assertOk();

        $this->assertCount(0, Storage::disk('receipts')->allFiles());
        $this->assertDatabaseCount('receipts', 0);
    }

    public function test_users_cannot_access_each_others_receipts(): void
    {
        Storage::fake('receipts');
        $owner = User::factory()->create();
        $intruder = User::factory()->create();

        $pdf = UploadedFile::fake()->createWithContent('private.pdf', $this->makePdf(['PRIVATE']));
        $id = $this->actingAs($owner)->postJson('/api/receipts', ['file' => $pdf])->json('id');

        $this->actingAs($intruder)->getJson('/api/receipts')->assertOk()->assertJsonCount(0);
        $this->actingAs($intruder)->getJson("/api/receipts/$id")->assertNotFound();
        $this->actingAs($intruder)->getJson("/api/receipts/$id/status")->assertNotFound();
        $this->actingAs($intruder)->postJson("/api/receipts/$id/process")->assertNotFound();
        $this->actingAs($intruder)->deleteJson("/api/receipts/$id")->assertNotFound();

        $this->actingAs($owner)->getJson("/api/receipts/$id")->assertOk();
    }
}
