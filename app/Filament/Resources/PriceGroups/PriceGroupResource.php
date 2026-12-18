<?php

namespace App\Filament\Resources\PriceGroups;

use App\Filament\Resources\PriceGroups\Pages\ManagePriceGroups;
use App\Models\PriceGroup;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;

/** Nhóm của bảng giá: mỗi nhóm là một tab ở trang bảng giá; kéo thả để đổi thứ tự. */
class PriceGroupResource extends Resource
{
    protected static ?string $model = PriceGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleGroup;

    protected static ?string $navigationLabel = 'Nhóm bảng giá';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): ?string
    {
        return 'Dịch vụ & bảng giá';
    }

    public static function getModelLabel(): string
    {
        return 'nhóm bảng giá';
    }

    public static function getPluralModelLabel(): string
    {
        return 'Nhóm bảng giá';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label('Tên nhóm')->required()->maxLength(120),
            Textarea::make('description')->label('Mô tả ngắn')->rows(2)->maxLength(300),
            Toggle::make('is_active')->label('Hiển thị')->default(true),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nhóm')->searchable(),
                TextColumn::make('plans_count')->label('Số gói')->counts('plans'),
                ToggleColumn::make('is_active')->label('Hiển thị'),
            ])
            ->defaultSort('sort_order')
            ->reorderable('sort_order')
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePriceGroups::route('/')];
    }
}
