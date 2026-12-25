<?php

namespace Tests\Unit;

use App\Models\ConfigOption;
use App\Models\Coupon;
use App\Models\NotificationTemplate;
use App\Models\Product;
use App\Services\BillingService;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\TestCase;

class PricingLogicTest extends TestCase
{
    public function test_cycle_days_mapping_and_fallback(): void
    {
        $this->assertEquals(1, BillingService::cycleDays('daily'));
        $this->assertEquals(7, BillingService::cycleDays('weekly'));
        $this->assertEquals(30, BillingService::cycleDays('monthly'));
        $this->assertEquals(90, BillingService::cycleDays('quarterly'));
        $this->assertEquals(180, BillingService::cycleDays('semiannually'));
        $this->assertEquals(365, BillingService::cycleDays('annually'));
        $this->assertEquals(30, BillingService::cycleDays('bogus'));
    }

    public function test_cycle_label_localizes_and_falls_back_to_key(): void
    {
        $this->assertEquals('Monthly', BillingService::cycleLabel('monthly', 'en'));
        $this->assertEquals('شهري', BillingService::cycleLabel('monthly', 'ar'));
        $this->assertEquals('bogus', BillingService::cycleLabel('bogus', 'en'));
    }

    public function test_coupon_discount_for_all_scope(): void
    {
        $percent = (new Coupon)->forceFill(['code' => 'P10', 'type' => 'percent', 'value' => 10, 'scope' => 'all']);
        $this->assertEquals(10.0, $percent->discountFor([['product_id' => 1, 'price' => 100.0]], 100.0));

        $fixed = (new Coupon)->forceFill(['code' => 'F5', 'type' => 'fixed', 'value' => 5, 'scope' => 'all']);
        $this->assertEquals(5.0, $fixed->discountFor([['product_id' => 1, 'price' => 100.0]], 100.0));

        // Fixed discount is capped at the eligible subtotal.
        $this->assertEquals(3.0, $fixed->discountFor([['product_id' => 1, 'price' => 3.0]], 3.0));

        // Percent values over 100 are clamped.
        $huge = (new Coupon)->forceFill(['code' => 'P150', 'type' => 'percent', 'value' => 150, 'scope' => 'all']);
        $this->assertEquals(100.0, $huge->discountFor([['product_id' => 1, 'price' => 100.0]], 100.0));
    }

    public function test_coupon_discount_respects_min_total(): void
    {
        $coupon = (new Coupon)->forceFill([
            'code' => 'MIN50', 'type' => 'percent', 'value' => 10,
            'scope' => 'all', 'min_total' => 50,
        ]);

        $this->assertEquals(0.0, $coupon->discountFor([['product_id' => 1, 'price' => 40.0]], 40.0));
        $this->assertEquals(5.0, $coupon->discountFor([['product_id' => 1, 'price' => 50.0]], 50.0));
    }

    public function test_coupon_product_scope_uses_loaded_products_relation(): void
    {
        $coupon = (new Coupon)->forceFill([
            'code' => 'ONE', 'type' => 'percent', 'value' => 10,
            'scope' => 'product',
        ]);
        $coupon->setRelation('products', collect([
            (new Product)->forceFill(['id' => 7]),
        ]));

        $lines = [
            ['product_id' => 7, 'price' => 200.0],
            ['product_id' => 8, 'price' => 100.0],
        ];

        // Only the eligible product's price is discounted.
        $this->assertEquals(20.0, $coupon->discountFor($lines, 300.0));
    }

    public function test_notification_template_render(): void
    {
        $template = new NotificationTemplate;

        $this->assertEquals(
            'Hello Sam, invoice #42 is ready.',
            $template->render('Hello :name, invoice #:id is ready.', ['name' => 'Sam', 'id' => 42])
        );

        // Unknown placeholders are preserved untouched.
        $this->assertEquals('Hi :missing', $template->render('Hi :missing', []));

        $this->assertNull($template->render(null, []));
        $this->assertNull($template->render('', []));
    }

    protected function makeOption(string $type, array $values): ConfigOption
    {
        return (new ConfigOption)->forceFill([
            'name' => ['en' => 'Slots', 'ar' => 'خانات'],
            'type' => $type,
            'values' => $values,
        ]);
    }

    public function test_config_option_checkbox_pricing(): void
    {
        $option = $this->makeOption('checkbox', ['price' => 5, 'setup' => 2]);

        $this->assertEquals(['price' => 5.0, 'setup' => 2.0, 'label' => __('Yes')], $option->priceFor(true));
        $off = $option->priceFor(false);
        $this->assertEquals(0.0, $off['price']);
        $this->assertEquals(0.0, $off['setup']);
    }

    public function test_config_option_number_pricing_and_bounds(): void
    {
        $option = $this->makeOption('number', ['min' => 1, 'max' => 10, 'price_per_unit' => 2.5, 'setup_per_unit' => 1]);

        $this->assertEquals(['price' => 10.0, 'setup' => 4.0, 'label' => '4'], $option->priceFor(4));

        try {
            $option->priceFor(0);
            $this->fail('Expected HttpException for qty below min.');
        } catch (HttpException $e) {
            $this->assertEquals(422, $e->getStatusCode());
        }

        try {
            $option->priceFor(11);
            $this->fail('Expected HttpException for qty above max.');
        } catch (HttpException $e) {
            $this->assertEquals(422, $e->getStatusCode());
        }
    }

    public function test_config_option_select_pricing_and_invalid_choice(): void
    {
        $option = $this->makeOption('select', [
            ['key' => 's', 'label' => 'Small', 'price' => 3, 'setup' => 0],
            ['key' => 'l', 'label' => 'Large', 'price' => 9, 'setup' => 4],
        ]);

        $this->assertEquals(['price' => 9.0, 'setup' => 4.0, 'label' => 'Large'], $option->priceFor('l'));

        try {
            $option->priceFor('nope');
            $this->fail('Expected HttpException for invalid select key.');
        } catch (HttpException $e) {
            $this->assertEquals(422, $e->getStatusCode());
        }
    }
}
