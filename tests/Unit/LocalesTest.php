<?php

namespace Tests\Unit;

use App\Support\Locales;
use Tests\TestCase;

class LocalesTest extends TestCase
{
    public function test_builtin_codes_include_arabic_and_english(): void
    {
        $this->assertContains('ar', Locales::codes());
        $this->assertContains('en', Locales::codes());
    }

    public function test_is_rtl_only_for_arabic(): void
    {
        $this->assertTrue(Locales::isRtl('ar'));
        $this->assertFalse(Locales::isRtl('en'));
        $this->assertFalse(Locales::isRtl('xx'));
        $this->assertFalse(Locales::isRtl(''));
    }

    public function test_pick_prefers_requested_locale(): void
    {
        $map = ['ar' => 'أهلًا', 'en' => 'Hello'];

        $this->assertEquals('Hello', Locales::pick($map, 'en'));
        $this->assertEquals('أهلًا', Locales::pick($map, 'ar'));
    }

    public function test_pick_falls_back_to_default_then_english_then_first(): void
    {
        // Unknown locale → content default (ar from config in tests).
        $this->assertEquals('أهلًا', Locales::pick(['ar' => 'أهلًا', 'en' => 'Hello'], 'fr'));

        // No arabic → english.
        $this->assertEquals('Hello', Locales::pick(['en' => 'Hello', 'de' => 'Hallo'], 'fr'));

        // Neither default nor english → first available value.
        $this->assertEquals('Hallo', Locales::pick(['de' => 'Hallo', 'es' => 'Hola'], 'fr'));
    }

    public function test_pick_handles_empty_maps(): void
    {
        $this->assertNull(Locales::pick(null));
        $this->assertNull(Locales::pick([]));
        $this->assertNull(Locales::pick(['en' => '']));
        $this->assertNull(Locales::pick(['en' => null]));
    }
}
