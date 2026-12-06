<?php

namespace App\Core\Filament\Resources\Terminals\Pages;

use App\Core\Filament\Resources\Terminals\TerminalResource;
use App\Core\Models\Terminal;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageTerminals extends ManageRecords
{
    protected static string $resource = TerminalResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Add a terminal')
                ->modalWidth('3xl')
                ->using(fn (array $data): Terminal => TerminalResource::save(null, $data)),
        ];
    }
}
