<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class CustomerInvoiceExportTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        Invoice::query()->create([
            'user_id' => $this->client->id, 'type' => Invoice::TYPE_ORDER,
            'status' => Invoice::STATUS_PAID, 'number' => 'INV-2026-9001',
            'subtotal' => 42.50, 'total' => 42.50, 'currency' => 'USD',
        ]);

        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $other->assignRole('client');

        Invoice::query()->create([
            'user_id' => $other->id, 'type' => Invoice::TYPE_ORDER,
            'status' => Invoice::STATUS_PAID, 'number' => 'INV-2026-9002',
            'subtotal' => 99, 'total' => 99, 'currency' => 'USD',
        ]);
    }

    public function test_customer_exports_only_own_invoices_as_csv(): void
    {
        $response = $this->actingAs($this->client)->get(route('invoices.export'));

        $response->assertOk();
        $this->assertStringContainsString('text/csv', (string) $response->headers->get('Content-Type'));

        $csv = $response->streamedContent();
        $this->assertStringContainsString('number', $csv);
        $this->assertStringContainsString('INV-2026-9001', $csv);
        $this->assertStringNotContainsString('INV-2026-9002', $csv);
    }

    public function test_guests_cannot_export_invoices(): void
    {
        $this->get(route('invoices.export'))
            ->assertRedirect(route('login'));
    }
}
