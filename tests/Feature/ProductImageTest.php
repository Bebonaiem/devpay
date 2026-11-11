<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class ProductImageTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('admin');

        $this->admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password',
            'email_verified_at' => now(),
        ]);
        $this->admin->assignRole('admin');

        Storage::fake('public');
    }

    protected function payload(array $overrides = []): array
    {
        return array_merge([
            'trans' => ['ar' => ['name' => 'باقة'], 'en' => ['name' => 'Plan']],
            'server_type' => 'none',
        ], $overrides);
    }

    public function test_image_upload_stores_file(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.store'), $this->payload([
            'image' => UploadedFile::fake()->image('plan.jpg'),
        ]))->assertRedirect(route('admin.products.index'));

        $product = Product::first();
        $this->assertNotNull($product->image);
        Storage::disk('public')->assertExists($product->image);
        $this->assertStringContainsString('products/', $product->image);
    }

    public function test_image_replace_deletes_old_file(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.store'), $this->payload([
            'image' => UploadedFile::fake()->image('old.jpg'),
        ]));

        $product = Product::first();
        $old = $product->image;

        $this->actingAs($this->admin)->put(route('admin.products.update', $product), $this->payload([
            'image' => UploadedFile::fake()->image('new.jpg'),
        ]))->assertRedirect();

        Storage::disk('public')->assertMissing($old);
        Storage::disk('public')->assertExists($product->fresh()->image);
    }

    public function test_product_delete_removes_image(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.store'), $this->payload([
            'image' => UploadedFile::fake()->image('plan.jpg'),
        ]));

        $image = Product::first()->image;

        $this->actingAs($this->admin)
            ->delete(route('admin.products.destroy', Product::first()))
            ->assertRedirect();

        Storage::disk('public')->assertMissing($image);
    }

    public function test_non_image_is_rejected(): void
    {
        $this->actingAs($this->admin)->post(route('admin.products.store'), $this->payload([
            'image' => UploadedFile::fake()->create('evil.exe', 100, 'application/x-msdownload'),
        ]))->assertSessionHasErrors('image');

        $this->assertEquals(0, Product::count());
    }

    public function test_storefront_shows_image_or_fallback(): void
    {
        $product = Product::query()->create([
            'slug' => 'with-img', 'image' => 'products/fake.jpg',
            'name' => ['ar' => 'ب', 'en' => 'With image'], 'server_type' => 'none', 'active' => true,
        ]);
        Product::query()->create([
            'slug' => 'no-img',
            'name' => ['ar' => 'ج', 'en' => 'No image'], 'server_type' => 'none', 'active' => true,
        ]);

        $html = $this->get(route('shop.index'))->assertOk()->getContent();
        $this->assertStringContainsString('products/fake.jpg', $html);
        // Fallback initial for products without images is covered by other fixtures.
        $this->assertStringContainsString('pimg-fallback', $html);

        // imageUrl() helper returns null without image.
        $product->update(['image' => null]);
        $this->assertNull($product->fresh()->imageUrl());
    }
}
