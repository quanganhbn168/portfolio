<?php

namespace Tests\Feature;

use App\Models\PricingPlan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TieredPricingTest extends TestCase
{
    use RefreshDatabase;

    private function landing(): PricingPlan
    {
        $plan = PricingPlan::create([
            'name' => 'Landing Page QA', 'kind' => 'service', 'pricing_mode' => 'tiered', 'unit' => 'trang',
            'sort_order' => 10, 'is_active' => true,
        ]);
        foreach ([1 => 3_000_000, 10 => 2_000_000, 30 => 1_800_000] as $min => $price) {
            $plan->tiers()->create(['min_quantity' => $min, 'unit_price' => $price]);
        }

        return $plan->fresh('tiers');
    }

    public function test_quote_applies_the_tier_reached_to_the_whole_order(): void
    {
        $plan = $this->landing();

        $this->assertSame(['quantity' => 1, 'unit_price' => 3_000_000, 'total' => 3_000_000, 'saving_percent' => 0], $plan->quote(1));
        $this->assertSame(3_000_000, $plan->quote(9)['unit_price']);
        $this->assertSame(['quantity' => 10, 'unit_price' => 2_000_000, 'total' => 20_000_000, 'saving_percent' => 33], $plan->quote(10));
        $this->assertSame(2_000_000, $plan->quote(29)['unit_price']);
        $this->assertSame(['quantity' => 30, 'unit_price' => 1_800_000, 'total' => 54_000_000, 'saving_percent' => 40], $plan->quote(30));
        $this->assertSame(1_800_000, $plan->quote(100)['unit_price']);
    }

    public function test_labels_and_tier_ranges(): void
    {
        $plan = $this->landing();

        $this->assertSame('Từ 1.800.000đ', $plan->priceLabel());
        $this->assertSame('/ trang', $plan->priceSuffix());
        $this->assertSame([
            ['from' => 1, 'to' => 9, 'unit_price' => 3_000_000, 'saving_percent' => 0],
            ['from' => 10, 'to' => 29, 'unit_price' => 2_000_000, 'saving_percent' => 33],
            ['from' => 30, 'to' => null, 'unit_price' => 1_800_000, 'saving_percent' => 40],
        ], $plan->tierRows());
    }

    public function test_fixed_recurring_and_contact_plans(): void
    {
        $hosting = PricingPlan::create(['name' => 'Hosting QA', 'pricing_mode' => 'fixed', 'billing' => 'yearly', 'unit_price' => 1_500_000, 'is_active' => true]);
        $this->assertSame('1.500.000đ', $hosting->priceLabel());
        $this->assertSame('/ năm', $hosting->priceSuffix());
        $this->assertSame(3_000_000, $hosting->quote(2)['total']);

        $custom = PricingPlan::create(['name' => 'Phần mềm QA', 'pricing_mode' => 'contact', 'is_active' => true]);
        $this->assertSame('Liên hệ', $custom->priceLabel());
        $this->assertNull($custom->quote(5));
    }
}
