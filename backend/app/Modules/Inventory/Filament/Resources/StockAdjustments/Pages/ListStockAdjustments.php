<?php

namespace App\Modules\Inventory\Filament\Resources\StockAdjustments\Pages;

use App\Modules\Inventory\Enums\AdjustmentType;
use App\Modules\Inventory\Filament\Resources\StockAdjustments\StockAdjustmentResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListStockAdjustments extends ListRecords
{
    protected static string $resource = StockAdjustmentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('opening')
                ->label('Enter opening stock')
                ->icon(Heroicon::OutlinedFlag)
                ->color('gray')
                ->authorize(fn (): bool => StockAdjustmentResource::canCreate())
                ->url(fn (): string => StockAdjustmentResource::getUrl('create', ['type' => AdjustmentType::Opening->value])),
            CreateAction::make()->label('Add an adjustment'),
        ];
    }
}
