<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/** Nhóm của bảng giá (Thiết kế website, Phần mềm, Hosting, Bảo trì…): hiện thành tab ở trang giá. */
class PriceGroup extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Nhóm tạo nhanh từ form gói giá chỉ có tên: slug và thứ tự tự sinh, slug không trùng.
        static::creating(function (self $group): void {
            $base = Str::slug((string) ($group->slug ?: $group->name)) ?: 'nhom';
            $slug = $base;
            for ($suffix = 2; self::query()->where('slug', $slug)->exists(); $suffix++) {
                $slug = $base.'-'.$suffix;
            }
            $group->slug = $slug;
            $group->sort_order ??= ((int) self::max('sort_order')) + 10;
        });
    }

    public function plans(): HasMany
    {
        return $this->hasMany(PricingPlan::class)->orderBy('sort_order')->orderBy('id');
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('sort_order')->orderBy('id');
    }
}
