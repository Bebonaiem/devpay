<?php

namespace Tests\Feature;

use App\Contracts\GameServer;
use App\Contracts\PaymentGateway;
use App\Models\Product;
use App\Services\GatewayManager;
use App\Services\ServerManager;
use App\Services\ThemeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class DiscoveryTest extends TestCase
{
    use RefreshDatabase;

    public function test_stripe_gateway_is_discovered(): void
    {
        $manager = app(GatewayManager::class);
        $slugs = $manager->all()->pluck('slug');

        $this->assertContains('stripe', $slugs);
        $this->assertInstanceOf(PaymentGateway::class, $manager->find('stripe'));
    }

    public function test_paypal_gateway_is_discovered(): void
    {
        $manager = app(GatewayManager::class);
        $slugs = $manager->all()->pluck('slug');

        $this->assertContains('paypal', $slugs);
        $this->assertInstanceOf(PaymentGateway::class, $manager->find('paypal'));
    }

    public function test_pterodactyl_server_is_discovered(): void
    {
        $manager = app(ServerManager::class);
        $slugs = $manager->all()->pluck('slug');

        $this->assertContains('pterodactyl', $slugs);
        $this->assertInstanceOf(GameServer::class, $manager->find('pterodactyl'));
    }

    public function test_default_theme_is_discovered(): void
    {
        $themes = app(ThemeService::class);
        $slugs = $themes->all()->pluck('slug');

        $this->assertContains('default', $slugs);
        $this->assertEquals('default', $themes->active());
    }

    public function test_custom_theme_is_discovered_and_activatable(): void
    {
        $slug = 'qa-temp-theme';
        $dir = base_path('themes/'.$slug);

        File::makeDirectory($dir.'/assets/css', 0755, true);
        File::put($dir.'/theme.json', json_encode([
            'name' => 'QA Temp Theme',
            'version' => '1.0.0',
            'author' => 'Devliopay',
        ]));
        File::put($dir.'/assets/css/app.css', '/* qa temp theme */');

        try {
            $themes = app(ThemeService::class);
            $meta = $themes->metaFor($slug);

            $this->assertNotNull($meta);
            $this->assertEquals('QA Temp Theme', $meta['name']);
            $this->assertContains($slug, $themes->all()->pluck('slug'));

            $this->assertTrue($themes->activate($slug));
            $this->assertEquals($slug, $themes->active());
            $this->assertStringContainsString($slug, $themes->asset('css/app.css'));

            $this->get(route('theme.asset', ['slug' => $slug, 'path' => 'css/app.css']))
                ->assertOk()
                ->assertHeader('Content-Type', 'text/css; charset=utf-8');
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_product_without_upload_falls_back_to_bundled_artwork(): void
    {
        $product = new Product;
        $product->forceFill(['slug' => 'starter-plan-ohei', 'image' => null]);

        $this->assertStringContainsString('img/products/starter-plan-ohei.webp', (string) $product->imageUrl());

        $bare = new Product;
        $bare->forceFill(['slug' => 'definitely-no-artwork-xyz', 'image' => null]);
        $this->assertNull($bare->imageUrl());
    }

    public function test_homepage_renders(): void
    {
        $this->get('/')->assertOk();
    }

    public function test_game_images_exist_and_serve(): void
    {
        foreach (['minecraft.webp', 'rust.jpg', 'ark.jpg', 'fivem.png', 'palworld.jpg', 'cs2.jpg', 'valheim.jpg', 'dayz.jpg'] as $img) {
            $file = base_path('themes/default/assets/img/games/'.$img);
            $this->assertFileExists($file);
            $this->assertGreaterThan(1024, filesize($file), $img.' looks empty');
        }

        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('img/games/minecraft.webp', $home);
        // Marquee is duplicated for a seamless loop.
        $this->assertEquals(2, substr_count($home, 'img/games/rust.jpg'));

        $this->get(route('theme.asset', ['slug' => 'default', 'path' => 'img/games/rust.jpg']))
            ->assertOk()
            ->assertHeader('Content-Type', 'image/jpeg');
    }

    /**
     * User pages must all span the full container — no per-page max-width
     * on outer sections (the recurring "different sizes" bug).
     */
    public function test_user_pages_share_full_width(): void
    {
        $files = glob(base_path('themes/default/views/*.blade.php'))
            + glob(base_path('themes/default/views/*/*.blade.php'));

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            if (str_contains($file, 'pdf.blade.php')) {
                continue;
            }

            $content = (string) file_get_contents($file);

            if (preg_match('/<section[^>]*style="[^"]*max-width/', $content)) {
                $this->fail(basename($file).' constrains section width');
            }
        }

        $this->assertTrue(true);
    }

    public function test_theme_assets_are_served(): void
    {
        $response = $this->get(route('theme.asset', ['slug' => 'default', 'path' => 'css/app.css']));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'text/css; charset=utf-8');

        // Fallback: unknown theme slug falls back to the default theme.
        $this->get(route('theme.asset', ['slug' => 'nope', 'path' => 'css/app.css']))->assertOk();

        // Security: path traversal and non-asset extensions are blocked.
        $this->get('/themes/default/../config.json')->assertNotFound();
        $this->get(route('theme.asset', ['slug' => 'default', 'path' => 'theme.json']))->assertNotFound();
        $this->get(route('theme.asset', ['slug' => 'default', 'path' => 'css/missing.css']))->assertNotFound();
    }
}
