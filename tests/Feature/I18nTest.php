<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Models\Product;
use App\Models\User;
use App\Support\Locales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class I18nTest extends TestCase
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

    public function test_only_arabic_and_english_are_offered(): void
    {
        $this->assertEquals(['ar', 'en'], Locales::codes());
        $this->assertEquals([], Locales::availableExtras());
    }

    public function test_product_form_shows_default_card_with_add_row(): void
    {
        $html = $this->actingAs($this->admin)->get(route('admin.products.create'))->assertOk()->getContent();

        // Default card visible, second language hidden until added...
        $this->assertStringContainsString('data-locale="ar"', $html);
        $this->assertMatchesRegularExpression('/data-locale="en"\s+hidden/', $html);
        // ...with the add-language row below the cards.
        $this->assertStringContainsString('<div class="card trans-add-row"', $html);
    }

    public function test_product_translations_ar_en_with_fallback(): void
    {
        $response = $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'trans' => [
                'ar' => ['name' => 'باقة', 'description' => 'وصف'],
                'en' => ['name' => 'Plan', 'description' => 'Desc'],
                'xx' => ['name' => 'Hacker', 'description' => 'dropped'],
            ],
            'server_type' => 'none',
        ]);

        $response->assertRedirect(route('admin.products.index'));

        $product = Product::first();
        $this->assertEquals('Plan', $product->name('en'));
        $this->assertEquals('باقة', $product->name('ar'));
        // Unknown locale falls back to default content locale (ar).
        $this->assertEquals('باقة', $product->name('de'));
        // Unknown submitted locale is dropped.
        $this->assertArrayNotHasKey('xx', $product->name);
    }

    public function test_default_locale_name_is_required(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.store'), [
            'trans' => ['en' => ['name' => 'Only English']],
            'server_type' => 'none',
        ])->assertSessionHasErrors('trans.ar.name');

        $this->assertEquals(0, Product::count());
    }

    public function test_announcement_translations(): void
    {
        $this->actingAs($this->admin)->post(route('admin.announcements.store'), [
            'trans' => [
                'ar' => ['title' => 'صيانة', 'body' => 'نص'],
                'en' => ['title' => 'Maintenance', 'body' => 'Body'],
            ],
            'type' => 'warning',
        ])->assertRedirect(route('admin.announcements.index'));

        $a = Announcement::first();
        $this->assertEquals('صيانة', $a->title('ar'));
        $this->assertEquals('Maintenance', $a->title('en'));
    }

    public function test_locale_management_routes(): void
    {
        $this->actingAs($this->admin);

        // No extras configured → nothing to enable.
        $this->post(route('admin.settings.locales.store'), ['code' => 'fr'])
            ->assertSessionHasErrors('code');

        // Default can switch between the two offered languages.
        $this->post(route('admin.settings.locales.default'), ['code' => 'en'])
            ->assertRedirect();
        $this->assertEquals('en', Locales::defaultContentLocale());

        $this->post(route('admin.settings.locales.default'), ['code' => 'ar'])
            ->assertRedirect();
        $this->assertEquals('ar', Locales::defaultContentLocale());

        // Unknown extra locale cannot be disabled.
        $this->delete(route('admin.settings.locales.destroy', 'fr'))->assertNotFound();
    }

    public function test_header_language_dropdown_lists_ar_en_only(): void
    {
        $html = $this->get('/')->assertOk()->getContent();

        $this->assertStringContainsString('العربية', $html);
        $this->assertStringContainsString('English', $html);
        $this->assertStringNotContainsString('Français', $html);
    }
}
