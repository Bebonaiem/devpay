<?php

namespace Tests\Feature;

use App\Models\ConfigOption;
use App\Models\CustomProperty;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductDuplicateTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Product $source;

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

        $this->source = Product::query()->create([
            'slug' => 'dup-plan',
            'name' => ['en' => 'Dup Plan', 'ar' => 'خطة مكررة'],
            'server_type' => 'none', 'active' => true,
            'stock' => 5, 'setup_fee' => 5,
        ]);
        $this->source->prices()->create(['cycle' => 'monthly', 'price' => 100]);
        $this->source->prices()->create(['cycle' => 'annually', 'price' => 1000]);

        $option = ConfigOption::query()->create([
            'name' => ['en' => 'Extra RAM'],
            'type' => 'select',
            'values' => [['key' => 'ram2', 'label' => '+2GB', 'price' => 20, 'setup' => 5]],
            'required' => false,
            'active' => true,
        ]);
        $option->products()->sync([$this->source->id]);

        $field = CustomProperty::query()->create([
            'target' => 'product', 'name' => 'server_location',
            'label' => 'Location', 'type' => 'text', 'active' => true,
        ]);
        $this->source->customValues()->create([
            'custom_property_id' => $field->id, 'value' => 'Frankfurt',
        ]);
    }

    public function test_duplicate_clones_relations_as_hidden_draft(): void
    {
        $response = $this->actingAs($this->admin)
            ->post(route('admin.products.duplicate', $this->source));

        $copy = Product::query()->where('slug', 'dup-plan-copy')->firstOrFail();
        $response->assertRedirect(route('admin.products.edit', $copy));

        $this->assertFalse($copy->active);
        $this->assertNull($copy->stock);
        $this->assertEquals('Dup Plan (Copy)', $copy->name('en'));
        $this->assertEquals(2, $copy->prices()->count());
        $this->assertEquals('1000.00', (string) $copy->priceFor('annually')->price);
        $this->assertEquals(1, $copy->configOptions()->count());
        $this->assertEquals('Frankfurt', $copy->customValues()->firstOrFail()->value);
        $this->assertDatabaseHas('activity_logs', ['action' => 'product.duplicated', 'subject_id' => $copy->id]);

        // Original is untouched.
        $this->assertTrue($this->source->fresh()->active);
        $this->assertEquals(5, $this->source->fresh()->stock);
        $this->assertEquals(2, Product::query()->count());
    }

    public function test_second_duplicate_gets_the_next_suffix(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.products.duplicate', $this->source))
            ->assertRedirect();

        $this->actingAs($this->admin)
            ->post(route('admin.products.duplicate', $this->source))
            ->assertRedirect();

        $this->assertDatabaseHas('products', ['slug' => 'dup-plan-copy']);
        $this->assertDatabaseHas('products', ['slug' => 'dup-plan-copy-2']);
    }

    public function test_support_cannot_duplicate_products(): void
    {
        $support = User::query()->create([
            'name' => 'Support', 'email' => 'support@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $support->assignRole('support');

        $this->actingAs($support)
            ->post(route('admin.products.duplicate', $this->source))
            ->assertForbidden();

        $this->assertEquals(1, Product::query()->count());
    }
}
