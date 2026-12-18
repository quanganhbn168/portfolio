<?php

namespace App\Filament\Resources\PricingPlans\Tables;

use App\Models\PricingPlan;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

final class PricingPlansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['group', 'tiers']))
            ->columns([
                TextColumn::make('name')->label('Tên')->searchable(),
                TextColumn::make('group.name')->label('Nhóm')->placeholder('—'),
                TextColumn::make('kind')->label('Loại')->formatStateUsing(fn (string $state): string => PricingPlan::KINDS[$state] ?? $state)->badge(),
                TextColumn::make('price')->label('Giá')->state(fn (PricingPlan $record): string => trim($record->priceLabel().' '.($record->pricing_mode === 'contact' ? '' : $record->priceSuffix()))),
                IconColumn::make('is_featured')->label('Nổi bật')->boolean(),
                ToggleColumn::make('is_active')->label('Hiển thị'),
            ])
            ->filters([
                SelectFilter::make('price_group_id')->label('Nhóm')->relationship('group', 'name'),
                SelectFilter::make('kind')->label('Loại')->options(PricingPlan::KINDS),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }
}
