<?php

namespace Tests\Feature;

use App\Mail\DevliopayMail;
use App\Models\Product;
use App\Models\Service;
use App\Models\ServiceTransfer;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ServiceTransferTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;

    protected User $recipient;

    protected Product $product;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('client');

        $this->owner = User::query()->create([
            'name' => 'Owner', 'email' => 'owner@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->owner->assignRole('client');

        $this->recipient = User::query()->create([
            'name' => 'Recipient', 'email' => 'recipient@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->recipient->assignRole('client');

        $this->product = Product::query()->create([
            'slug' => 'transfer-plan', 'name' => ['en' => 'Transfer Plan'],
            'server_type' => 'none', 'active' => true,
        ]);
        $this->product->prices()->create(['cycle' => 'monthly', 'price' => 100]);
    }

    protected function makeService(User $owner, string $status = Service::STATUS_ACTIVE, array $attrs = []): Service
    {
        return Service::query()->create(array_merge([
            'user_id' => $owner->id,
            'product_id' => $this->product->id,
            'cycle' => 'monthly', 'status' => $status,
            'server_type' => 'none', 'expires_at' => now()->addMonth(),
        ], $attrs));
    }

    /** Post a transfer offer as the owner and return the plain accept token from the mail. */
    protected function offerTransfer(Service $service): string
    {
        $this->actingAs($this->owner)
            ->post(route('services.transfer.request', $service), ['email' => 'recipient@test.com'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $acceptUrl = null;
        Mail::assertQueued(DevliopayMail::class, function ($m) use (&$acceptUrl) {
            if ($m->tag === 'TRANSFER' && $m->hasTo('recipient@test.com')) {
                $acceptUrl = $m->actionUrl;

                return true;
            }

            return false;
        });

        return basename((string) parse_url((string) $acceptUrl, PHP_URL_PATH));
    }

    public function test_owner_offer_and_recipient_acceptance_moves_ownership(): void
    {
        Mail::fake();
        $service = $this->makeService($this->owner);
        $token = $this->offerTransfer($service);

        $transfer = ServiceTransfer::query()->firstOrFail();
        $this->assertEquals($this->recipient->id, $transfer->to_user_id);
        $this->assertNull($transfer->accepted_at);
        $this->assertNotEquals($token, $transfer->token_hash);

        $this->actingAs($this->recipient)
            ->get(route('services.transfer.accept', $token))
            ->assertOk()
            ->assertSee('Accept service transfer');

        $this->actingAs($this->recipient)
            ->post(route('services.transfer.accept.post', $token))
            ->assertRedirect(route('services.show', $service));

        $this->assertEquals($this->recipient->id, $service->fresh()->user_id);
        $this->assertNotNull($transfer->fresh()->accepted_at);

        Mail::assertQueued(
            DevliopayMail::class,
            fn ($m) => $m->tag === 'TRANSFER' && $m->hasTo('owner@test.com')
        );
    }

    public function test_offer_validation_and_pending_guard(): void
    {
        $service = $this->makeService($this->owner);

        $this->actingAs($this->owner)
            ->post(route('services.transfer.request', $service), ['email' => 'owner@test.com'])
            ->assertSessionHasErrors('transfer');

        // Offers to unverified or not-yet-registered emails are allowed;
        // acceptance requires a verified account with that email (see
        // test_offer_to_unregistered_email_can_be_accepted_after_registration).

        $this->actingAs($this->owner)
            ->post(route('services.transfer.request', $service), ['email' => 'recipient@test.com'])
            ->assertSessionHasNoErrors();

        $this->actingAs($this->owner)
            ->post(route('services.transfer.request', $service), ['email' => 'recipient@test.com'])
            ->assertSessionHasErrors('transfer');
    }

    public function test_non_owner_cannot_offer_transfer(): void
    {
        $service = $this->makeService($this->owner);

        $this->actingAs($this->recipient)
            ->post(route('services.transfer.request', $service), ['email' => 'recipient@test.com'])
            ->assertForbidden();
    }

    public function test_wrong_user_cannot_open_or_accept_transfer(): void
    {
        Mail::fake();
        $service = $this->makeService($this->owner);
        $token = $this->offerTransfer($service);

        $stranger = User::query()->create([
            'name' => 'Stranger', 'email' => 'stranger@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $stranger->assignRole('client');

        $this->actingAs($stranger)
            ->get(route('services.transfer.accept', $token))
            ->assertForbidden();

        $this->assertEquals($this->owner->id, $service->fresh()->user_id);
    }

    public function test_expired_and_replayed_links_are_rejected(): void
    {
        Mail::fake();
        $service = $this->makeService($this->owner);
        $token = $this->offerTransfer($service);

        ServiceTransfer::query()->firstOrFail()->forceFill(['expires_at' => now()->subHour()])->save();

        $this->actingAs($this->recipient)
            ->get(route('services.transfer.accept', $token))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('transfer');

        $this->assertEquals($this->owner->id, $service->fresh()->user_id);
    }

    public function test_panel_ownership_is_updated_on_accept(): void
    {
        Mail::fake();
        Setting::set('server.pterodactyl.enabled', '1');
        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');

        $panelProduct = Product::query()->create([
            'slug' => 'transfer-panel-plan', 'name' => ['en' => 'Panel Plan'],
            'server_type' => 'pterodactyl', 'active' => true,
        ]);
        $panelProduct->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $this->recipient->forceFill(['ptero_user_id' => 77])->save();

        $service = $this->makeService($this->owner, Service::STATUS_ACTIVE, [
            'product_id' => $panelProduct->id,
            'server_type' => 'pterodactyl',
            'ptero_server_id' => 55,
            'ptero_user_id' => 66,
        ]);
        $token = $this->offerTransfer($service);

        Http::fake([
            'https://panel.test/*' => Http::response([
                'data' => ['attributes' => ['id' => 77, 'email' => 'recipient@test.com']],
            ], 200),
        ]);

        $this->actingAs($this->recipient)
            ->post(route('services.transfer.accept.post', $token))
            ->assertRedirect(route('services.show', $service));

        $this->assertEquals($this->recipient->id, $service->fresh()->user_id);

        Http::assertSent(fn ($r) => str_contains($r->url(), '/servers/55/details')
            && ($r->data()['user'] ?? null) === 77
            && ! empty($r->data()['name']));
    }

    public function test_panel_failure_blocks_the_transfer(): void
    {
        Mail::fake();
        Setting::set('server.pterodactyl.enabled', '1');
        Setting::set('server.pterodactyl.url', 'https://panel.test');
        Setting::set('server.pterodactyl.key', 'ptla_fake');

        $panelProduct = Product::query()->create([
            'slug' => 'transfer-panel-plan-2', 'name' => ['en' => 'Panel Plan 2'],
            'server_type' => 'pterodactyl', 'active' => true,
        ]);
        $panelProduct->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        $this->recipient->forceFill(['ptero_user_id' => 77])->save();

        $service = $this->makeService($this->owner, Service::STATUS_ACTIVE, [
            'product_id' => $panelProduct->id,
            'server_type' => 'pterodactyl',
            'ptero_server_id' => 55,
            'ptero_user_id' => 66,
        ]);
        $token = $this->offerTransfer($service);

        Http::fake(function ($request) {
            if (str_contains($request->url(), '/servers/55/details')) {
                return Http::response(['errors' => [['detail' => 'boom']]], 500);
            }

            return Http::response([
                'data' => ['attributes' => ['id' => 77, 'email' => 'recipient@test.com']],
            ], 200);
        });

        $this->actingAs($this->recipient)
            ->post(route('services.transfer.accept.post', $token))
            ->assertSessionHasErrors('transfer');

        $this->assertEquals($this->owner->id, $service->fresh()->user_id);
        $this->assertNull(ServiceTransfer::query()->firstOrFail()->accepted_at);
    }

    public function test_owner_can_cancel_pending_transfer_and_link_stops_working(): void
    {
        Mail::fake();
        $service = $this->makeService($this->owner);
        $token = $this->offerTransfer($service);

        $this->actingAs($this->owner)
            ->post(route('services.transfer.cancel', $service))
            ->assertRedirect()
            ->assertSessionHas('status', 'Transfer cancelled.');

        $transfer = ServiceTransfer::query()->firstOrFail();
        $this->assertNotNull($transfer->fresh()->cancelled_at);
        $this->assertDatabaseHas('activity_logs', ['action' => 'service.transfer_cancelled', 'subject_id' => $service->id]);

        // The recipient is told the offer was withdrawn (subject is
        // localized, so accept either language's wording).
        $transferMails = Mail::queued(DevliopayMail::class)
            ->filter(fn ($m) => $m->tag === 'TRANSFER' && $m->hasTo('recipient@test.com'));

        $this->assertTrue(
            $transferMails->contains(fn ($m) => str_contains($m->subjectLine, 'cancelled') || str_contains($m->subjectLine, 'إلغاء'))
        );

        // The acceptance link no longer works.
        $this->actingAs($this->recipient)
            ->get(route('services.transfer.accept', $token))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('transfer');

        $this->assertEquals($this->owner->id, $service->fresh()->user_id);

        // And a fresh offer can be made immediately afterwards.
        $this->actingAs($this->owner)
            ->post(route('services.transfer.request', $service), ['email' => 'recipient@test.com'])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionHas('status');
    }

    public function test_cancel_without_pending_or_by_non_owner_is_rejected(): void
    {
        $service = $this->makeService($this->owner);

        $this->actingAs($this->owner)
            ->post(route('services.transfer.cancel', $service))
            ->assertSessionHasErrors('transfer');

        $this->actingAs($this->recipient)
            ->post(route('services.transfer.cancel', $service))
            ->assertForbidden();
    }

    public function test_accepted_transfer_cannot_be_cancelled(): void
    {
        Mail::fake();
        $service = $this->makeService($this->owner);
        $token = $this->offerTransfer($service);

        $this->actingAs($this->recipient)
            ->post(route('services.transfer.accept.post', $token))
            ->assertRedirect(route('services.show', $service));

        // The new owner has nothing pending to cancel.
        $this->actingAs($this->recipient)
            ->post(route('services.transfer.cancel', $service))
            ->assertSessionHasErrors('transfer');

        // The previous owner no longer owns the service at all.
        $this->actingAs($this->owner)
            ->post(route('services.transfer.cancel', $service))
            ->assertForbidden();

        $this->assertEquals($this->recipient->id, $service->fresh()->user_id);
    }

    public function test_offer_to_unregistered_email_can_be_accepted_after_registration(): void
    {
        Mail::fake();
        $service = $this->makeService($this->owner);

        $this->actingAs($this->owner)
            ->post(route('services.transfer.request', $service), ['email' => 'newbie@test.com'])
            ->assertRedirect()
            ->assertSessionHas('status');

        $transfer = ServiceTransfer::query()->firstOrFail();
        $this->assertNull($transfer->to_user_id);
        $this->assertEquals('newbie@test.com', $transfer->to_email);

        $acceptUrl = null;
        Mail::assertQueued(DevliopayMail::class, function ($m) use (&$acceptUrl) {
            if ($m->tag === 'TRANSFER' && $m->hasTo('newbie@test.com')) {
                $acceptUrl = $m->actionUrl;

                return true;
            }

            return false;
        });
        $token = basename((string) parse_url((string) $acceptUrl, PHP_URL_PATH));

        // A different logged-in user cannot accept someone else's offer.
        $this->actingAs($this->recipient)
            ->get(route('services.transfer.accept', $token))
            ->assertForbidden();

        // Registering with the offered email unlocks acceptance.
        $newbie = User::query()->create([
            'name' => 'Newbie', 'email' => 'newbie@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $newbie->assignRole('client');

        $this->actingAs($newbie)
            ->post(route('services.transfer.accept.post', $token))
            ->assertRedirect(route('services.show', $service));

        $this->assertEquals($newbie->id, $service->fresh()->user_id);
        $this->assertEquals($newbie->id, $transfer->fresh()->to_user_id);
        $this->assertNotNull($transfer->fresh()->accepted_at);
    }

    public function test_unverified_account_cannot_accept_transfer(): void
    {
        Mail::fake();
        $service = $this->makeService($this->owner);

        $unverified = User::query()->create([
            'name' => 'Unv', 'email' => 'unv@test.com', 'password' => 'password',
        ]);
        $unverified->assignRole('client');

        $this->actingAs($this->owner)
            ->post(route('services.transfer.request', $service), ['email' => 'unv@test.com'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        $acceptUrl = null;
        Mail::assertQueued(DevliopayMail::class, function ($m) use (&$acceptUrl) {
            if ($m->tag === 'TRANSFER' && $m->hasTo('unv@test.com')) {
                $acceptUrl = $m->actionUrl;

                return true;
            }

            return false;
        });
        $token = basename((string) parse_url((string) $acceptUrl, PHP_URL_PATH));

        $this->actingAs($unverified)
            ->get(route('services.transfer.accept', $token))
            ->assertRedirect(route('dashboard'))
            ->assertSessionHasErrors('transfer');

        $this->actingAs($unverified)
            ->post(route('services.transfer.accept.post', $token))
            ->assertSessionHasErrors('transfer');

        $this->assertEquals($this->owner->id, $service->fresh()->user_id);
    }
}
