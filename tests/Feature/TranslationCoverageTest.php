<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class TranslationCoverageTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_used_key_has_an_arabic_translation(): void
    {
        $dirs = ['app', 'themes', 'resources/views', 'gateways', 'Servers', 'routes'];
        $strings = [];

        foreach ($dirs as $d) {
            $path = base_path($d);

            if (! is_dir($path)) {
                continue;
            }

            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($path));

            foreach ($it as $f) {
                if (! str_ends_with($f->getFilename(), '.php')) {
                    continue;
                }

                $c = (string) file_get_contents($f->getPathname());
                preg_match_all("/__\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $c, $m1);
                preg_match_all('/__\(\s*"((?:[^"\\\\]|\\\\.)*)"/', $c, $m2);
                preg_match_all("/->t\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $c, $m3);
                preg_match_all('/->t\(\s*"((?:[^"\\\\]|\\\\.)*)"/', $c, $m4);

                foreach (array_merge($m1[1], $m2[1], $m3[1], $m4[1]) as $x) {
                    $x = stripcslashes($x);

                    if (! str_contains($x, '$') && trim($x) !== '') {
                        $strings[$x] = true;
                    }
                }
            }
        }

        $ar = json_decode((string) file_get_contents(lang_path('ar.json')), true);
        $this->assertIsArray($ar);

        $missing = array_diff_key($strings, $ar);

        $this->assertSame([], array_keys($missing), 'Missing Arabic translations: '.implode(' | ', array_keys($missing)));
    }

    public function test_admin_pages_render_in_arabic(): void
    {
        Role::findOrCreate('admin');
        Role::findOrCreate('client');

        $admin = User::query()->create([
            'name' => 'Admin', 'email' => 'admin@test.com', 'password' => 'password', 'lang' => 'ar', 'email_verified_at' => now(),
        ]);
        $admin->assignRole('admin');

        $response = $this->actingAs($admin)->get(route('admin.dashboard', ['lang' => 'ar']));

        $response->assertOk();
        // Layout + dashboard strings come from ar.json, not English fallback.
        $this->assertStringContainsString('لوحة التحكم', $response->getContent());
        $this->assertStringContainsString('إجمالي الإيراد', $response->getContent());
    }
}
