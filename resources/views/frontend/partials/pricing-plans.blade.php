{{-- Bảng giá: tab theo nhóm, mỗi gói có bậc giá theo số lượng và ô tính thử. Cần biến $plans (đã nạp group, tiers). --}}
@php
    $groups = $plans->groupBy(fn ($plan) => $plan->group?->id ?? 0)
        ->sortBy(fn ($items) => $items->first()->group?->sort_order ?? PHP_INT_MAX);
@endphp
<div class="pricing-wrap" data-price-wrap>
    @if ($groups->count() > 1)
        <div class="pf-tabs mb-4" role="group" aria-label="{{ __('Nhóm bảng giá') }}" data-price-tabs>
            @foreach ($groups as $groupId => $items)
                <button type="button" class="pf-tab @if ($loop->first) is-active @endif" data-group="{{ $groupId }}" aria-pressed="{{ $loop->first ? 'true' : 'false' }}"><span class="pf-tab__label">{{ $items->first()->group?->name ?? __('Khác') }}</span></button>
            @endforeach
        </div>
    @endif

    @foreach ($groups as $groupId => $items)
        <div class="row g-4 justify-content-center pricing-grid" data-price-group="{{ $groupId }}" @if (! $loop->first) hidden @endif>
            @foreach ($items as $plan)
                @php
                    $tierRows = $plan->tierRows();
                    $calc = $plan->isTiered() || ($plan->kind === 'service' && $plan->pricing_mode === 'fixed');
                @endphp
                <div class="col-12 col-md-6 col-xl-{{ max(3, intdiv(12, max(1, min($items->count(), 4)))) }}">
                    <article class="price-card @if ($plan->is_featured) price-card--featured @endif">
                        @if ($plan->is_featured)<span class="price-card__flag">{{ __('Phổ biến') }}</span>@endif
                        <h3>{{ $plan->name }}</h3>
                        @if ($plan->description)<p class="price-card__desc">{{ $plan->description }}</p>@endif
                        <p class="price-card__price"><strong>{{ $plan->priceLabel() }}</strong>@if ($plan->pricing_mode !== 'contact' && $plan->priceSuffix()) <small>{{ $plan->priceSuffix() }}</small>@endif</p>

                        @if (count($tierRows) > 1)
                            <table class="price-card__tiers">
                                <thead><tr><th>{{ __('Số lượng') }}</th><th>{{ __('Đơn giá') }}</th><th></th></tr></thead>
                                <tbody>
                                @foreach ($tierRows as $row)
                                    <tr>
                                        <td>{{ $row['to'] ? $row['from'].' – '.$row['to'] : __('Từ').' '.$row['from'] }} {{ $plan->unit }}</td>
                                        <td>{{ \App\Models\PricingPlan::money($row['unit_price']) }}</td>
                                        <td>@if ($row['saving_percent'] > 0)<span class="price-card__save">-{{ $row['saving_percent'] }}%</span>@endif</td>
                                    </tr>
                                @endforeach
                                </tbody>
                            </table>
                        @endif

                        @if ($calc)
                            <div class="price-card__calc" data-price-calc data-mode="{{ $plan->pricing_mode }}" data-fixed="{{ (int) $plan->unit_price }}" data-tiers='@json(collect($tierRows)->map(fn ($row) => ['min' => $row['from'], 'price' => $row['unit_price']])->values())'>
                                <label>{{ __('Số lượng') }} @if ($plan->unit)({{ $plan->unit }})@endif
                                    <input type="number" min="1" value="1" inputmode="numeric" data-price-qty>
                                </label>
                                <output data-price-total aria-live="polite"></output>
                            </div>
                        @endif

                        @if (count($plan->feature_list))
                            <ul class="price-card__features">
                                @foreach ($plan->feature_list as $feature)
                                    <li><i class="fa-solid fa-check" aria-hidden="true"></i>{{ $feature }}</li>
                                @endforeach
                            </ul>
                        @endif
                        <button type="button" class="btn @if ($plan->is_featured) btn-primary @else btn-outline-secondary @endif btn-lg w-100" data-bs-toggle="modal" data-bs-target="#quote-modal" data-plan="{{ $plan->name }}">{{ $plan->button_label ?: __('Nhận báo giá') }}</button>
                    </article>
                </div>
            @endforeach
        </div>
    @endforeach
</div>

@once
    <script>
        (() => {
            const money = (n) => new Intl.NumberFormat('vi-VN').format(n) + 'đ';

            // Tính thử: bậc đạt được áp cho cả đơn, giống cách báo giá thật.
            document.querySelectorAll('[data-price-calc]').forEach((box) => {
                const tiers = JSON.parse(box.dataset.tiers || '[]').sort((a, b) => a.min - b.min);
                const fixed = parseInt(box.dataset.fixed, 10) || 0;
                const input = box.querySelector('[data-price-qty]');
                const out = box.querySelector('[data-price-total]');
                const update = () => {
                    const qty = Math.max(1, parseInt(input.value, 10) || 1);
                    let unit = fixed;
                    if (box.dataset.mode === 'tiered' && tiers.length) {
                        unit = (tiers.filter((tier) => tier.min <= qty).pop() ?? tiers[0]).price;
                    }
                    out.textContent = money(unit) + ' × ' + qty + ' = ' + money(unit * qty);
                };
                input.addEventListener('input', update);
                update();
            });

            document.querySelectorAll('[data-price-wrap]').forEach((wrap) => {
                const tabs = wrap.querySelector('[data-price-tabs]');
                tabs?.addEventListener('click', (event) => {
                    const tab = event.target.closest('[data-group]');
                    if (!tab) return;
                    tabs.querySelectorAll('[data-group]').forEach((item) => {
                        const on = item === tab;
                        item.classList.toggle('is-active', on);
                        item.setAttribute('aria-pressed', on);
                    });
                    wrap.querySelectorAll('[data-price-group]').forEach((grid) => { grid.hidden = grid.dataset.priceGroup !== tab.dataset.group; });
                });
            });
        })();
    </script>
@endonce
