<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Gateways\Stripe\Gateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class StripeConnectTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['admin', 'client'] as $role) {
            Role::findOrCreate($role);
        }

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');
    }

    public function test_connection_test_fails_gracefully_without_key(): void
    {
        $result = (new Gateway)->testConnection();

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('No restricted key', $result['message']);
    }

    public function test_auto_webhook_requires_key(): void
    {
        $result = (new Gateway)->autoConfigureWebhook();

        $this->assertFalse($result['ok']);
    }

    public function test_auto_webhook_on_localhost_explains_cli_instead_of_calling_api(): void
    {
        Setting::set('gateway.stripe.restricted_key', 'rk_test_fake');

        $result = (new Gateway)->autoConfigureWebhook();

        $this->assertFalse($result['ok']);
        // Friendly guidance, not a raw Stripe error — and no API call was made.
        $this->assertStringContainsString('stripe listen', $result['message']);
    }

    public function test_admin_actions_handle_missing_key(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('admin.gateways.test', 'stripe'))
            ->assertRedirect()
            ->assertSessionHas('gateway_error');

        $this->post(route('admin.gateways.webhook-auto', 'stripe'))
            ->assertRedirect()
            ->assertSessionHas('gateway_error');
    }

    public function test_resaving_with_blank_passwords_keeps_stored_keys(): void
    {
        $this->actingAs($this->admin);

        // First setup with real values.
        $this->put(route('admin.gateways.update', 'stripe'), [
            'enabled' => true,
            'restricted_key' => 'rk_test_first',
            'publishable_key' => 'pk_test_first',
        ])->assertRedirect();

        $this->assertEquals('rk_test_first', Setting::get('gateway.stripe.restricted_key'));

        // Re-open and save again with blank passwords (keep stored secrets).
        $this->put(route('admin.gateways.update', 'stripe'), [
            'enabled' => true,
            'restricted_key' => '',
            'publishable_key' => 'pk_test_first',
        ])->assertRedirect()->assertSessionHasNoErrors();

        $this->assertEquals('rk_test_first', Setting::get('gateway.stripe.restricted_key'));
    }

    public function test_first_setup_still_requires_keys(): void
    {
        $this->actingAs($this->admin);

        $this->put(route('admin.gateways.update', 'stripe'), [
            'enabled' => true,
            'restricted_key' => '',
            'publishable_key' => 'pk_test_x',
        ])->assertSessionHasErrors('restricted_key');
    }

    public function test_unknown_gateway_actions_404(): void
    {
        $this->actingAs($this->admin);
        $this->actingAs($this->admin);

        $this->post(route('admin.gateways.test', 'nope'))->assertNotFound();
        $this->post(route('admin.gateways.webhook-auto', 'nope'))->assertNotFound();
    }

    public function test_stripe_edit_page_shows_connect_panel(): void
    {
        $response = $this->actingAs($this->admin)->get(route('admin.gateways.edit', 'stripe'));

        $response->assertOk();
        $this->assertStringContainsString('Auto-create webhook', $response->getContent());
        $this->assertStringContainsString('Restricted key permissions', $response->getContent());
    }
}
