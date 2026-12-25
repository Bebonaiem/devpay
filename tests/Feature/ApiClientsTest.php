<?php

namespace Tests\Feature;

use App\Models\OAuthClient;
use App\Models\Product;
use App\Models\Service;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ApiClientsTest extends TestCase
{
    use RefreshDatabase;

    protected User $client;

    protected Service $service;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->client = User::query()->create([
            'name' => 'Client', 'email' => 'client@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->client->assignRole('client');

        $product = Product::query()->create([
            'slug' => 'api-plan', 'name' => ['en' => 'API Plan'],
            'server_type' => 'none', 'active' => true,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $this->service = Service::query()->create([
            'user_id' => $this->client->id,
            'product_id' => $product->id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none', 'expires_at' => now()->addMonth(),
        ]);
    }

    /** Create a client through the UI endpoint and return [client, plain secret]. */
    protected function createClientViaHttp(array $abilities = ['services:read', 'invoices:read']): array
    {
        $this->actingAs($this->client)
            ->post(route('api-clients.store'), [
                'name' => 'Test Bot',
                'abilities' => $abilities,
                'expires' => 'never',
            ])
            ->assertRedirect();

        $secret = session('api_client.secret');
        $this->assertNotEmpty($secret, 'Client secret should be flashed once at creation.');

        $this->detachWebSession();

        return [OAuthClient::query()->firstOrFail(), $secret];
    }

    /**
     * Drop the web session user so later requests authenticate purely
     * from the Bearer secret (as a real machine client would).
     */
    protected function detachWebSession(): void
    {
        auth('web')->logout();
        $this->app['auth']->forgetGuards();
        session()->invalidate();
    }

    public function test_client_secret_authenticates_against_api(): void
    {
        [$client, $secret] = $this->createClientViaHttp();

        $this->assertNotEmpty($client->client_id);
        $this->assertEquals($this->client->id, $client->user_id);

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/v1/services')
            ->assertOk()
            ->assertJsonPath('data.0.id', $this->service->id);

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/user')
            ->assertOk()
            ->assertJsonPath('id', $this->client->id)
            ->assertJsonPath('oauth_client_id', $client->client_id);
    }

    public function test_client_token_respects_abilities(): void
    {
        [, $secret] = $this->createClientViaHttp(['invoices:read']);

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/v1/services')
            ->assertForbidden();

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/v1/invoices')
            ->assertOk();

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->postJson('/api/v1/services/'.$this->service->id.'/reinstall')
            ->assertForbidden();
    }

    public function test_client_cannot_access_other_users_service(): void
    {
        $other = User::query()->create([
            'name' => 'Other', 'email' => 'other@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $other->assignRole('client');

        $foreign = Service::query()->create([
            'user_id' => $other->id,
            'product_id' => $this->service->product_id,
            'cycle' => 'monthly', 'status' => Service::STATUS_ACTIVE,
            'server_type' => 'none', 'expires_at' => now()->addMonth(),
        ]);

        [, $secret] = $this->createClientViaHttp();

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/v1/services/'.$foreign->id)
            ->assertForbidden();
    }

    public function test_expired_client_token_is_rejected(): void
    {
        $client = OAuthClient::query()->create([
            'user_id' => $this->client->id,
            'name' => 'Old Bot',
            'abilities' => ['services:read'],
            'expires_at' => now()->subDay(),
        ]);

        $plain = $client->createToken('Old Bot', ['services:read'], now()->subMinute())->plainTextToken;

        $this->withHeaders(['Authorization' => 'Bearer '.$plain])
            ->getJson('/api/v1/services')
            ->assertUnauthorized();
    }

    public function test_revoking_client_kills_its_token(): void
    {
        [$client, $secret] = $this->createClientViaHttp();

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/v1/services')
            ->assertOk();

        $this->actingAs($this->client)
            ->delete(route('api-clients.destroy', $client))
            ->assertRedirect();

        $this->assertDatabaseMissing('oauth_clients', ['id' => $client->id]);

        $this->detachWebSession();

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/v1/services')
            ->assertUnauthorized();
    }

    public function test_cannot_revoke_another_users_client(): void
    {
        [$client] = $this->createClientViaHttp();

        $intruder = User::query()->create([
            'name' => 'Intruder', 'email' => 'intruder@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $intruder->assignRole('client');

        $this->actingAs($intruder)
            ->delete(route('api-clients.destroy', $client))
            ->assertForbidden();

        $this->assertDatabaseHas('oauth_clients', ['id' => $client->id]);
    }

    public function test_invalid_ability_is_rejected(): void
    {
        $this->actingAs($this->client)
            ->post(route('api-clients.store'), [
                'name' => 'Too powerful',
                'abilities' => ['*'],
                'expires' => 'never',
            ])
            ->assertSessionHasErrors('abilities.0');

        $this->assertDatabaseCount('oauth_clients', 0);
    }

    public function test_cards_page_lists_clients(): void
    {
        $this->createClientViaHttp();

        $this->actingAs($this->client)
            ->get(route('wallet.cards'))
            ->assertOk()
            ->assertSee('Test Bot')
            ->assertSee('API clients');
    }

    public function test_rotating_client_secret_revokes_old_and_mints_new(): void
    {
        [$client, $oldSecret] = $this->createClientViaHttp();

        $this->actingAs($this->client)
            ->post(route('api-clients.rotate', $client))
            ->assertRedirect();

        $newSecret = session('api_client.secret');
        $this->assertNotEmpty($newSecret);
        $this->assertNotEquals($oldSecret, $newSecret);

        $this->detachWebSession();

        $this->withHeaders(['Authorization' => 'Bearer '.$oldSecret])
            ->getJson('/api/v1/services')
            ->assertUnauthorized();

        $this->withHeaders(['Authorization' => 'Bearer '.$newSecret])
            ->getJson('/api/v1/services')
            ->assertOk();
    }

    public function test_cannot_rotate_another_users_client(): void
    {
        [$client] = $this->createClientViaHttp();

        $intruder = User::query()->create([
            'name' => 'Intruder', 'email' => 'intruder@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $intruder->assignRole('client');

        $this->actingAs($intruder)
            ->post(route('api-clients.rotate', $client))
            ->assertForbidden();
    }

    public function test_expired_client_cannot_be_rotated(): void
    {
        $client = OAuthClient::query()->create([
            'user_id' => $this->client->id,
            'name' => 'Old Bot',
            'abilities' => ['services:read'],
            'expires_at' => now()->subDay(),
        ]);
        $client->createToken('Old Bot', ['services:read'], now()->subDay());

        $this->actingAs($this->client)
            ->post(route('api-clients.rotate', $client))
            ->assertSessionHasErrors('client');

        // The existing (expired) token record is left untouched.
        $this->assertEquals(1, $client->fresh()->tokens()->count());
    }

    public function test_client_row_shows_last_used_after_api_call(): void
    {
        [, $secret] = $this->createClientViaHttp();

        $this->withHeaders(['Authorization' => 'Bearer '.$secret])
            ->getJson('/api/v1/services')
            ->assertOk();

        $this->actingAs($this->client)
            ->get(route('wallet.cards'))
            ->assertOk()
            ->assertSee('Last used')
            ->assertSee(now()->format('Y-m-d'));
    }
}
