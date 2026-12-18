<?php

namespace App\Filament\Resources\PricingPlans\Schemas;

use App\Models\PricingPlan;
use App\Support\Pricing\PlanPreview;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;

final class PricingPlanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Gói giá')->schema([
                Select::make('price_group_id')->label('Nhóm')->relationship('group', 'name')->native(false)->searchable()->preload()
                    ->createOptionForm([TextInput::make('name')->label('Tên nhóm')->required()->maxLength(120)])
                    ->helperText('Mỗi nhóm là một tab ở trang bảng giá: Thiết kế website, Phần mềm, Hosting…'),
                Select::make('kind')->label('Loại')->options(PricingPlan::KINDS)->default('package')->required()->native(false)
                    ->helperText('Dịch vụ tính theo số lượng (trang, bài…); gói trọn là một giá trọn gói; sản phẩm là bán đứt.'),
                TextInput::make('name')->label('Tên')->required()->maxLength(255)->live(onBlur: true)->placeholder('Landing Page, Website doanh nghiệp…'),
                Textarea::make('description')->label('Mô tả ngắn')->rows(3)->maxLength(500)->live(onBlur: true),
                Repeater::make('features')->label('Quyền lợi trong gói')->simple(
                    TextInput::make('text')->label('Quyền lợi')->required()->maxLength(255),
                )->defaultItems(0)->addActionLabel('Thêm dòng')->reorderable()->live(onBlur: true),
            ])->columns(1),

            Section::make('Giá')->schema([
                Select::make('pricing_mode')->label('Cách tính giá')->options(PricingPlan::MODES)->default('fixed')->required()->native(false)->live(),
                Select::make('billing')->label('Thu tiền')->options(PricingPlan::BILLINGS)->default('one_time')->required()->native(false)->live()
                    ->visible(fn (Get $get): bool => $get('pricing_mode') !== 'contact'),
                TextInput::make('unit')->label('Đơn vị tính')->maxLength(32)->placeholder('trang, website, bài…')->live(onBlur: true)
                    ->visible(fn (Get $get): bool => $get('pricing_mode') !== 'contact' && $get('billing') === 'one_time')
                    ->helperText('Hiện sau giá: "/ trang". Gói thu theo tháng hoặc năm tự hiện "/ tháng", "/ năm".'),
                TextInput::make('unit_price')->label('Giá (đồng)')->numeric()->integer()->minValue(0)->suffix('đ')->live(onBlur: true)
                    ->visible(fn (Get $get): bool => $get('pricing_mode') === 'fixed')
                    ->required(fn (Get $get): bool => $get('pricing_mode') === 'fixed'),
                Repeater::make('tiers')->label('Bậc giá theo số lượng')->relationship('tiers')
                    ->schema([
                        TextInput::make('min_quantity')->label('Từ số lượng')->numeric()->integer()->minValue(1)->required()->live(onBlur: true),
                        TextInput::make('unit_price')->label('Đơn giá (đồng)')->numeric()->integer()->minValue(0)->suffix('đ')->required()->live(onBlur: true),
                    ])->columns(2)->defaultItems(0)->addActionLabel('Thêm bậc')->live()
                    ->visible(fn (Get $get): bool => $get('pricing_mode') === 'tiered')
                    ->helperText('Ví dụ: từ 1 → 3.000.000đ, từ 10 → 2.000.000đ, từ 30 → 1.800.000đ. Bậc nào đạt thì áp cho cả đơn.'),
            ])->columns(1),

            Section::make('Xem trước')->schema([
                View::make('filament.pricing.preview')->viewData(fn (Get $get): array => [
                    'plan' => PlanPreview::fromState([
                        'name' => $get('name'), 'description' => $get('description'), 'kind' => $get('kind'),
                        'pricing_mode' => $get('pricing_mode'), 'billing' => $get('billing'), 'unit' => $get('unit'),
                        'unit_price' => $get('unit_price'), 'features' => $get('features'), 'tiers' => $get('tiers'),
                        'is_featured' => $get('is_featured'), 'button_label' => $get('button_label'),
                    ]),
                ]),
            ]),

            Section::make('Hiển thị')->schema([
                TextInput::make('button_label')->label('Chữ trên nút')->maxLength(60)->placeholder('Nhận báo giá')->live(onBlur: true),
                Toggle::make('is_featured')->label('Gói nổi bật (hiện nhãn "Phổ biến")')->live(),
                TextInput::make('sort_order')->label('Thứ tự')->numeric()->integer()->minValue(0)->default(fn (): int => ((int) PricingPlan::max('sort_order')) + 10),
                Toggle::make('is_active')->label('Hiển thị')->default(true),
            ])->columns(1),
        ]);
    }
}
