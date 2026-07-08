<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvoiceCrudTest extends TestCase
{
    use RefreshDatabase;

    private function payload(): array
    {
        return [
            'invoice_date' => '2026-07-01',
            'total_amount' => 100.50,
            'currency' => 'PLN',
            'contractor' => ['name' => 'ACME Sp. z o.o.', 'address' => 'Warszawa', 'nip' => '1234567890'],
            'items' => [
                ['name' => 'Usluga A', 'quantity' => 2, 'unit_price' => 25.25, 'value' => 50.50],
                ['name' => 'Usluga B', 'quantity' => 1, 'unit_price' => 50.00, 'value' => 50.00],
            ],
            'payments' => [
                ['amount' => 100.50, 'currency' => 'PLN', 'method' => 'transfer', 'date' => '2026-07-01'],
            ],
        ];
    }

    public function test_invoice_can_be_created(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson('/api/invoices', $this->payload());

        $response->assertCreated()
            ->assertJsonPath('contractor.name', 'ACME Sp. z o.o.')
            ->assertJsonPath('currency', 'PLN')
            ->assertJsonCount(2, 'items')
            ->assertJsonCount(1, 'payments');

        $this->assertDatabaseHas('invoices', ['user_id' => $user->id, 'total_amount' => 100.50]);
    }

    public function test_invoices_can_be_listed_and_retrieved(): void
    {
        $user = User::factory()->create();
        $id = $this->actingAs($user)->postJson('/api/invoices', $this->payload())->json('id');

        $this->actingAs($user)->getJson('/api/invoices')
            ->assertOk()
            ->assertJsonCount(1);

        $this->actingAs($user)->getJson("/api/invoices/$id")
            ->assertOk()
            ->assertJsonPath('id', $id)
            ->assertJsonPath('contractor.nip', '1234567890');
    }

    public function test_invoice_can_be_updated(): void
    {
        $user = User::factory()->create();
        $id = $this->actingAs($user)->postJson('/api/invoices', $this->payload())->json('id');

        $this->actingAs($user)->putJson("/api/invoices/$id", [
            'total_amount' => 999.99,
            'currency' => 'EUR',
            'items' => [
                ['name' => 'Replacement', 'quantity' => 1, 'unit_price' => 999.99, 'value' => 999.99],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('total_amount', 999.99)
            ->assertJsonPath('currency', 'EUR')
            ->assertJsonCount(1, 'items');

        $this->assertDatabaseHas('invoices', ['id' => $id, 'currency' => 'EUR']);
        $this->assertDatabaseCount('invoice_items', 1);
    }

    public function test_invoice_can_be_deleted(): void
    {
        $user = User::factory()->create();
        $id = $this->actingAs($user)->postJson('/api/invoices', $this->payload())->json('id');

        $this->actingAs($user)->deleteJson("/api/invoices/$id")->assertOk();

        $this->assertDatabaseCount('invoices', 0);
        $this->assertDatabaseCount('invoice_items', 0);
        $this->assertDatabaseCount('payments', 0);
    }

    public function test_users_cannot_access_each_others_invoices(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        $id = $this->actingAs($owner)->postJson('/api/invoices', $this->payload())->json('id');

        $this->actingAs($intruder)->getJson('/api/invoices')->assertOk()->assertJsonCount(0);
        $this->actingAs($intruder)->getJson("/api/invoices/$id")->assertNotFound();
        $this->actingAs($intruder)->putJson("/api/invoices/$id", ['currency' => 'USD'])->assertNotFound();
        $this->actingAs($intruder)->deleteJson("/api/invoices/$id")->assertNotFound();
    }
}
