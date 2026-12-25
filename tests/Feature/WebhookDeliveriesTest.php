<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\OutgoingWebhookService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class WebhookDeliveriesTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');
        Role::findOrCreate('support');
        Role::findOrCreate('client');

        $this->owner = User::query()->create([
            'name' => 'Owner', 'email' => 'owner@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->owner->assignRole('client');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');
    }

    protected function makeEndpoint(array $overrides = []): WebhookEndpoint
    {
        return $this->owner->webhookEndpoints()->create(array_merge([
            'name' => 'Probe hook',
            'url' => 'https://hooks.example.com/x',
            'secret' => 'wh_testsecret',
            'events' => ['invoice.paid'],
            'active' => true,
        ], $overrides));
    }

    protected function deliver(WebhookEndpoint $endpoint): bool
    {
        return app(OutgoingWebhookService::class)->deliverTo($endpoint, 'invoice.paid', ['invoice_id' => 1]);
    }

    public function test_successful_delivery_is_recorded(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true], 200)]);
        $endpoint = $this->makeEndpoint();

        $this->assertTrue($this->deliver($endpoint));

        $this->assertDatabaseHas('webhook_deliveries', [
            'webhook_endpoint_id' => $endpoint->id,
            'event' => 'invoice.paid',
            'status_code' => 200,
            'success' => 1,
        ]);
        $this->assertEquals('ok', $endpoint->fresh()->last_status);
    }

    public function test_failed_http_response_is_recorded(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response('nope', 503)]);
        $endpoint = $this->makeEndpoint();

        $this->assertFalse($this->deliver($endpoint));

        $row = WebhookDelivery::query()->firstOrFail();
        $this->assertEquals(0, (int) $row->success);
        $this->assertEquals(503, $row->status_code);
        $this->assertStringContainsString('503', (string) $row->error);
    }

    public function test_connection_exception_is_recorded(): void
    {
        Http::fake(function () {
            throw new ConnectionException('connection refused');
        });
        $endpoint = $this->makeEndpoint();

        $this->assertFalse($this->deliver($endpoint));

        $row = WebhookDelivery::query()->firstOrFail();
        $this->assertEquals(0, (int) $row->success);
        $this->assertStringContainsString('connection refused', (string) $row->error);
    }

    public function test_blocked_unsafe_url_is_recorded(): void
    {
        $endpoint = $this->makeEndpoint(['url' => 'http://127.0.0.1/hook']);

        $this->assertTrue($this->deliver($endpoint));

        $row = WebhookDelivery::query()->firstOrFail();
        $this->assertEquals(0, (int) $row->success);
        $this->assertStringContainsString('Blocked', (string) $row->error);
        $this->assertEquals('blocked', $endpoint->fresh()->last_status);
    }

    public function test_developers_page_shows_recent_deliveries(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true], 200)]);
        $this->deliver($this->makeEndpoint());

        $this->actingAs($this->owner)
            ->get('/developers')
            ->assertOk()
            ->assertSee('Recent deliveries')
            ->assertSee('invoice.paid');
    }

    public function test_admin_deliveries_page_is_admin_only(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true], 200)]);
        $this->deliver($this->makeEndpoint());

        $this->actingAs($this->admin)
            ->get(route('admin.webhook-deliveries.index'))
            ->assertOk()
            ->assertSee('invoice.paid')
            ->assertSee('hooks.example.com');

        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->get(route('admin.webhook-deliveries.index'))
            ->assertForbidden();
    }

    public function test_prune_logs_removes_old_deliveries(): void
    {
        $endpoint = $this->makeEndpoint();

        $old = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $endpoint->id, 'event' => 'invoice.paid',
            'status_code' => 200, 'success' => true,
        ]);
        $old->forceFill(['created_at' => now()->subDays(100)])->save();

        $recent = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $endpoint->id, 'event' => 'invoice.paid',
            'status_code' => 200, 'success' => true,
        ]);

        $this->artisan('billing:prune-logs')->assertExitCode(0);

        $this->assertDatabaseMissing('webhook_deliveries', ['id' => $old->id]);
        $this->assertDatabaseHas('webhook_deliveries', ['id' => $recent->id]);
    }

    public function test_recorded_payload_is_stored_on_delivery(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true], 200)]);
        $endpoint = $this->makeEndpoint();

        $this->assertTrue($this->deliver($endpoint));

        $row = WebhookDelivery::query()->firstOrFail();
        $this->assertEquals(1, $row->payload['invoice_id'] ?? null);
    }

    public function test_admin_redelivers_failed_delivery(): void
    {
        $endpoint = $this->makeEndpoint();
        $failed = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $endpoint->id,
            'event' => 'invoice.paid',
            'payload' => ['invoice_id' => 9],
            'status_code' => 503,
            'success' => false,
            'error' => 'HTTP 503',
        ]);

        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true], 200)]);

        $this->actingAs($this->admin)
            ->post(route('admin.webhook-deliveries.redeliver', $failed))
            ->assertRedirect()
            ->assertSessionHas('status', 'Delivery succeeded.');

        $this->assertEquals(2, WebhookDelivery::query()->where('webhook_endpoint_id', $endpoint->id)->count());
        $this->assertTrue(WebhookDelivery::query()->latest('id')->firstOrFail()->success);

        Http::assertSent(fn ($r) => str_contains($r->url(), 'hooks.example.com')
            && ($r->data()['invoice_id'] ?? null) === 9);
    }

    public function test_redeliver_guards_success_paused_and_support(): void
    {
        $endpoint = $this->makeEndpoint();
        $succeeded = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $endpoint->id,
            'event' => 'invoice.paid',
            'payload' => ['invoice_id' => 2],
            'status_code' => 200,
            'success' => true,
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.webhook-deliveries.redeliver', $succeeded))
            ->assertSessionHasErrors('delivery');

        $paused = $this->makeEndpoint(['url' => 'https://hooks.example.com/paused', 'active' => false]);
        $failedPaused = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $paused->id,
            'event' => 'invoice.paid',
            'payload' => ['invoice_id' => 3],
            'status_code' => 503,
            'success' => false,
            'error' => 'HTTP 503',
        ]);

        $this->actingAs($this->admin)
            ->post(route('admin.webhook-deliveries.redeliver', $failedPaused))
            ->assertSessionHasErrors('delivery');

        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->post(route('admin.webhook-deliveries.redeliver', $failedPaused))
            ->assertForbidden();
    }

    public function test_owner_can_send_test_ping(): void
    {
        Http::fake(['hooks.example.com/*' => Http::response(['ok' => true], 200)]);
        $endpoint = $this->makeEndpoint();

        $this->actingAs($this->owner)
            ->post(route('developers.webhooks.test', $endpoint))
            ->assertRedirect()
            ->assertSessionHas('status', 'Test delivery succeeded.');

        Http::assertSent(fn ($r) => str_contains($r->url(), 'hooks.example.com')
            && $r->hasHeader('X-Devliopay-Event', 'test.ping'));

        $this->assertDatabaseHas('webhook_deliveries', [
            'webhook_endpoint_id' => $endpoint->id,
            'event' => 'test.ping',
            'success' => 1,
        ]);
    }

    public function test_test_ping_rejected_for_paused_endpoint_and_non_owner(): void
    {
        $paused = $this->makeEndpoint(['url' => 'https://hooks.example.com/paused', 'active' => false]);

        $this->actingAs($this->owner)
            ->post(route('developers.webhooks.test', $paused))
            ->assertSessionHasErrors('endpoint');

        $active = $this->makeEndpoint(['url' => 'https://hooks.example.com/active']);

        $stranger = User::query()->create([
            'name' => 'Stranger', 'email' => 'stranger@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $stranger->assignRole('client');

        $this->actingAs($stranger)
            ->post(route('developers.webhooks.test', $active))
            ->assertForbidden();
    }
}
