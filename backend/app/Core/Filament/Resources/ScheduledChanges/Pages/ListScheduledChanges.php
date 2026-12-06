<?php

namespace App\Core\Filament\Resources\ScheduledChanges\Pages;

use App\Core\Filament\Resources\ScheduledChanges\ScheduledChangeResource;
use Filament\Resources\Pages\ListRecords;

class ListScheduledChanges extends ListRecords
{
    protected static string $resource = ScheduledChangeResource::class;
}
