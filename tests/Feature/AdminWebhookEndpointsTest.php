<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AdminWebhookEndpointsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected User $owner;

    protected WebhookEndpoint $endpoint;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('support');
        Role::findOrCreate('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        $this->owner = User::query()->create([
            'name' => 'Owner', 'email' => 'owner@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->owner->assignRole('client');

        $this->endpoint = $this->owner->webhookEndpoints()->create([
            'name' => 'Probe hook',
            'url' => 'https://hooks.example.com/x',
            'secret' => 'wh_testsecret',
            'events' => ['invoice.paid'],
            'active' => true,
        ]);
    }

    public function test_admin_lists_all_endpoints_with_owners(): void
    {
        WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $this->endpoint->id, 'event' => 'invoice.paid',
            'status_code' => 200, 'success' => true,
        ]);

        $this->actingAs($this->admin)
            ->get(route('admin.webhooks.index'))
            ->assertOk()
            ->assertSee('Probe hook')
            ->assertSee('hooks.example.com/x')
            ->assertSee('owner@test.com');
    }

    public function test_admin_can_pause_and_resume_endpoint(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.webhooks.toggle', $this->endpoint))
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertFalse($this->endpoint->fresh()->active);

        $this->actingAs($this->admin)
            ->post(route('admin.webhooks.toggle', $this->endpoint))
            ->assertRedirect();

        $this->assertTrue($this->endpoint->fresh()->active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'webhook_endpoint.toggled']);
    }

    public function test_admin_can_delete_endpoint_with_its_deliveries(): void
    {
        WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $this->endpoint->id, 'event' => 'invoice.paid',
            'status_code' => 200, 'success' => true,
        ]);

        $this->actingAs($this->admin)
            ->delete(route('admin.webhooks.destroy', $this->endpoint))
            ->assertRedirect();

        $this->assertDatabaseMissing('webhook_endpoints', ['id' => $this->endpoint->id]);
        $this->assertDatabaseMissing('webhook_deliveries', ['webhook_endpoint_id' => $this->endpoint->id]);
    }

    public function test_support_cannot_manage_endpoints(): void
    {
        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->get(route('admin.webhooks.index'))
            ->assertForbidden();

        $this->actingAs($support)
            ->post(route('admin.webhooks.toggle', $this->endpoint))
            ->assertForbidden();

        $this->assertTrue($this->endpoint->fresh()->active);
    }
}
