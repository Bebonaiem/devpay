<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductBulkTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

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
    }

    protected function makeProduct(string $slug, bool $active = true): Product
    {
        $product = Product::query()->create([
            'slug' => $slug, 'name' => ['en' => ucfirst(str_replace('-', ' ', $slug))],
            'server_type' => 'none', 'active' => $active,
        ]);
        $product->prices()->create(['cycle' => 'monthly', 'price' => 100]);

        return $product;
    }

    public function test_bulk_deactivate_hides_products_from_storefront(): void
    {
        $a = $this->makeProduct('bulk-a-plan');
        $b = $this->makeProduct('bulk-b-plan');
        $hidden = $this->makeProduct('bulk-c-plan', active: false);

        $this->actingAs($this->admin)
            ->post(route('admin.products.bulk'), [
                'action' => 'deactivate',
                'ids' => [$a->id, $b->id, $hidden->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('status', '2 done, 0 failed, 1 skipped.');

        $this->assertFalse($a->fresh()->active);
        $this->assertFalse($b->fresh()->active);
        $this->assertFalse($hidden->fresh()->active);
        $this->assertDatabaseHas('activity_logs', ['action' => 'product.bulk_deactivated']);

        $this->actingAs($this->admin)
            ->get(route('shop.index'))
            ->assertOk()
            ->assertDontSee('bulk-a-plan');
    }

    public function test_bulk_activate_surfaces_hidden_products(): void
    {
        $hidden = $this->makeProduct('bulk-d-plan', active: false);

        $this->actingAs($this->admin)
            ->post(route('admin.products.bulk'), [
                'action' => 'activate',
                'ids' => [$hidden->id],
            ])
            ->assertRedirect()
            ->assertSessionHas('status', '1 done, 0 failed, 0 skipped.');

        $this->assertTrue($hidden->fresh()->active);

        $this->actingAs($this->admin)
            ->get(route('shop.index'))
            ->assertOk()
            ->assertSee('bulk-d-plan');
    }

    public function test_bulk_validation_rejects_empty_oversized_and_unknown_actions(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.products.bulk'), ['action' => 'activate', 'ids' => []])
            ->assertSessionHasErrors('ids');

        $this->actingAs($this->admin)
            ->post(route('admin.products.bulk'), ['action' => 'delete', 'ids' => [1]])
            ->assertSessionHasErrors('action');

        $this->actingAs($this->admin)
            ->post(route('admin.products.bulk'), ['action' => 'activate', 'ids' => range(1, 51)])
            ->assertSessionHasErrors('ids');
    }

    public function test_support_cannot_bulk_toggle_products(): void
    {
        $product = $this->makeProduct('bulk-e-plan');

        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->post(route('admin.products.bulk'), ['action' => 'deactivate', 'ids' => [$product->id]])
            ->assertForbidden();

        $this->assertTrue($product->fresh()->active);
    }

    public function test_products_index_renders_bulk_controls(): void
    {
        $this->makeProduct('bulk-f-plan');

        $this->actingAs($this->admin)
            ->get(route('admin.products.index'))
            ->assertOk()
            ->assertSee('name="ids[]"', false)
            ->assertSee('Apply to selected');
    }
}
