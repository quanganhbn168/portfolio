<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Một mục của bảng giá: dịch vụ tính theo số lượng, gói trọn hoặc sản phẩm.
 * Giá có ba kiểu: một mức (fixed), theo bậc số lượng (tiered) hoặc liên hệ (contact).
 */
class PricingPlan extends Model
{
    use HasFactory;

    public const KINDS = [
        'service' => 'Dịch vụ (tính theo số lượng)',
        'package' => 'Gói trọn',
        'product' => 'Sản phẩm',
    ];

    public const MODES = [
        'fixed' => 'Một mức giá',
        'tiered' => 'Giá theo bậc số lượng',
        'contact' => 'Liên hệ báo giá',
    ];

    public const BILLINGS = [
        'one_time' => 'Trả một lần',
        'monthly' => 'Theo tháng',
        'yearly' => 'Theo năm',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['features' => 'array', 'is_featured' => 'boolean', 'is_active' => 'boolean', 'unit_price' => 'integer'];
    }

    public function group(): BelongsTo
    {
        return $this->belongsTo(PriceGroup::class, 'price_group_id');
    }

    public function tiers(): HasMany
    {
        return $this->hasMany(PricingTier::class)->orderBy('min_quantity');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }

    /** Các gói khách được thấy: đang bật, nhóm (nếu có) cũng đang bật; nạp sẵn nhóm và bậc giá. */
    public function scopeForSite(Builder $query): Builder
    {
        return $query->active()
            ->with(['group', 'tiers'])
            ->where(fn (Builder $query) => $query->whereNull('price_group_id')
                ->orWhereHas('group', fn (Builder $group) => $group->where('is_active', true)));
    }

    /** @return list<string> */
    public function getFeatureListAttribute(): array
    {
        return collect($this->features ?? [])->map(fn (mixed $item): string => trim(is_array($item) ? (string) ($item['text'] ?? '') : (string) $item))->filter()->values()->all();
    }

    public static function money(int $amount): string
    {
        return number_format($amount, 0, ',', '.').'đ';
    }

    /**
     * Tính tiền cho `$quantity` đơn vị. Bậc có `min_quantity` lớn nhất mà không vượt số lượng được áp cho cả đơn
     * (10 trang ở bậc 2.000.000đ/trang là 20.000.000đ). Bậc thấp nhất là giá niêm yết;
     * `saving_percent` là phần rẻ hơn so với giá đó. Null nếu gói báo giá riêng.
     *
     * @return array{quantity: int, unit_price: int, total: int, saving_percent: int}|null
     */
    public function quote(int $quantity): ?array
    {
        $quantity = max(1, $quantity);
        $unit = match ($this->pricing_mode) {
            'tiered' => $this->tiers->last(fn (PricingTier $tier): bool => $tier->min_quantity <= $quantity)?->unit_price
                ?? $this->tiers->first()?->unit_price,
            'fixed' => $this->unit_price,
            default => null,
        };

        if ($unit === null) {
            return null;
        }

        return [
            'quantity' => $quantity,
            'unit_price' => $unit,
            'total' => $unit * $quantity,
            'saving_percent' => $this->savingPercent($unit),
        ];
    }

    /** Giá niêm yết cho một đơn vị: bậc thấp nhất, hoặc mức giá duy nhất. */
    public function listUnitPrice(): int
    {
        return (int) match ($this->pricing_mode) {
            'tiered' => $this->tiers->first()?->unit_price,
            'fixed' => $this->unit_price,
            default => 0,
        };
    }

    /** Giá thấp nhất khách có thể gặp ("từ …"). */
    public function startingPrice(): ?int
    {
        return match ($this->pricing_mode) {
            'tiered' => $this->tiers->min('unit_price'),
            'fixed' => $this->unit_price,
            default => null,
        };
    }

    public function isTiered(): bool
    {
        return $this->pricing_mode === 'tiered' && $this->tiers->count() > 1;
    }

    /** Phần đuôi của giá: "/ trang", "/ tháng"… */
    public function priceSuffix(): string
    {
        $unit = ['monthly' => 'tháng', 'yearly' => 'năm'][$this->billing] ?? $this->unit;

        return filled($unit) ? '/ '.$unit : '';
    }

    public function priceLabel(): string
    {
        $starting = $this->startingPrice();

        if ($starting === null) {
            return __('Liên hệ');
        }

        return ($this->isTiered() ? __('Từ').' ' : '').self::money($starting);
    }

    /**
     * Các bậc để hiện thành bảng: khoảng số lượng và đơn giá.
     *
     * @return list<array{from: int, to: int|null, unit_price: int, saving_percent: int}>
     */
    public function tierRows(): array
    {
        $tiers = $this->tiers->values();

        return $tiers->map(function (PricingTier $tier, int $index) use ($tiers): array {
            $next = $tiers->get($index + 1);

            return [
                'from' => $tier->min_quantity,
                'to' => $next ? $next->min_quantity - 1 : null,
                'unit_price' => $tier->unit_price,
                'saving_percent' => $this->savingPercent($tier->unit_price),
            ];
        })->all();
    }

    private function savingPercent(int $unit): int
    {
        $list = $this->listUnitPrice();

        return $list > 0 && $unit < $list ? (int) round((1 - $unit / $list) * 100) : 0;
    }
}
