<?php

namespace App\Support\Pricing;

use App\Models\PricingPlan;
use App\Models\PricingTier;

/** Dựng một gói giá tạm (chưa lưu) từ dữ liệu đang nhập trong form admin, để xem trước đúng như khách sẽ thấy. */
final class PlanPreview
{
    /** @param array<string, mixed> $state */
    public static function fromState(array $state): PricingPlan
    {
        $plan = new PricingPlan([
            'name' => $state['name'] ?? '',
            'description' => $state['description'] ?? null,
            'kind' => $state['kind'] ?? 'package',
            'pricing_mode' => $state['pricing_mode'] ?? 'fixed',
            'billing' => $state['billing'] ?? 'one_time',
            'unit' => $state['unit'] ?? null,
            'unit_price' => self::amount($state['unit_price'] ?? null),
            'features' => $state['features'] ?? [],
            'is_featured' => (bool) ($state['is_featured'] ?? false),
            'button_label' => $state['button_label'] ?? null,
        ]);

        $tiers = collect($state['tiers'] ?? [])
            ->filter(fn (mixed $row): bool => is_array($row) && filled($row['min_quantity'] ?? null) && filled($row['unit_price'] ?? null))
            ->map(fn (array $row): PricingTier => new PricingTier([
                'min_quantity' => max(1, (int) $row['min_quantity']),
                'unit_price' => (int) self::amount($row['unit_price']),
            ]))
            ->sortBy('min_quantity')
            ->values();

        return $plan->setRelation('tiers', $tiers);
    }

    /** Chấp nhận "3.000.000", "3000000đ" hoặc số thật. */
    public static function amount(mixed $value): ?int
    {
        $digits = preg_replace('/\D+/', '', (string) $value);

        return $digits === '' ? null : (int) $digits;
    }
}
