{{-- Xem trước gói giá ngay trong form admin: đúng chữ, đúng bậc giá, kèm ô thử số lượng. Cần biến $plan. --}}
@php
    $tiers = collect($plan->tierRows());
    $suffix = $plan->priceSuffix();
    $quoteData = [
        'mode' => $plan->pricing_mode,
        'fixed' => (int) $plan->unit_price,
        'tiers' => $tiers->map(fn (array $row): array => ['min' => $row['from'], 'price' => $row['unit_price']])->values()->all(),
    ];
@endphp
<div wire:key="plan-preview-{{ md5(json_encode($quoteData)) }}" style="border:1px solid rgba(120,113,108,.35);border-radius:12px;padding:20px;max-width:420px"
     x-data="{
        q: 1,
        d: @js($quoteData),
        get unit() {
            if (this.d.mode === 'fixed') return this.d.fixed;
            if (this.d.mode !== 'tiered' || !this.d.tiers.length) return null;
            const hit = [...this.d.tiers].reverse().find(t => t.min <= Math.max(1, this.q));
            return (hit ?? this.d.tiers[0]).price;
        },
        money(n) { return new Intl.NumberFormat('vi-VN').format(n) + 'đ'; },
     }">
    <p style="font-size:12px;opacity:.65;margin:0 0 6px">Xem trước, như khách sẽ thấy</p>
    @if ($plan->is_featured)
        <p style="display:inline-block;background:#d97706;color:#fff;border-radius:999px;font-size:11px;padding:2px 10px;margin:0 0 6px">{{ __('Phổ biến') }}</p>
    @endif
    <h3 style="font-size:18px;font-weight:600;margin:0">{{ filled($plan->name) ? $plan->name : 'Tên gói' }}</h3>
    @if (filled($plan->description))
        <p style="margin:4px 0 0;opacity:.75;font-size:14px">{{ $plan->description }}</p>
    @endif
    <p style="font-size:26px;font-weight:700;margin:12px 0 0">
        {{ $plan->priceLabel() }}
        @if ($suffix && $plan->pricing_mode !== 'contact')<small style="font-size:14px;font-weight:400;opacity:.7">{{ $suffix }}</small>@endif
    </p>

    @if ($tiers->count() > 1)
        <table style="width:100%;margin-top:12px;font-size:14px;border-collapse:collapse">
            <thead><tr style="text-align:left;opacity:.7"><th style="padding:4px 0">Số lượng</th><th>Đơn giá</th><th style="text-align:right">Tiết kiệm</th></tr></thead>
            <tbody>
            @foreach ($tiers as $row)
                <tr style="border-top:1px solid rgba(120,113,108,.25)">
                    <td style="padding:6px 0">{{ $row['to'] ? $row['from'].' – '.$row['to'] : 'Từ '.$row['from'] }} {{ $plan->unit }}</td>
                    <td>{{ \App\Models\PricingPlan::money($row['unit_price']) }}</td>
                    <td style="text-align:right">{{ $row['saving_percent'] > 0 ? '-'.$row['saving_percent'].'%' : '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if (in_array($plan->pricing_mode, ['fixed', 'tiered'], true))
        <div style="margin-top:14px;display:flex;align-items:center;gap:8px;font-size:14px">
            <label>Thử số lượng</label>
            <input type="number" min="1" x-model.number="q" style="width:80px;border:1px solid rgba(120,113,108,.5);border-radius:6px;padding:4px 8px;background:transparent">
            <span x-show="unit !== null" x-text="money(unit) + ' × ' + Math.max(1, q) + ' = ' + money(unit * Math.max(1, q))" style="font-weight:600"></span>
        </div>
    @endif

    @if (count($plan->feature_list))
        <ul style="margin:12px 0 0;padding-left:18px;font-size:14px">
            @foreach ($plan->feature_list as $feature)<li>{{ $feature }}</li>@endforeach
        </ul>
    @endif
</div>
