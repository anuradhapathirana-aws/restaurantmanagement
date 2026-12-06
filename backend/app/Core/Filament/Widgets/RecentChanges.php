<?php

namespace App\Core\Filament\Widgets;

use App\Core\Enums\SettingScope;
use App\Models\User;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Spatie\Activitylog\Models\Activity;

/**
 * Dashboard: the latest audited changes (settings, outlets, terminals). Only admins
 * see it; the full audit screen comes with F23 reports.
 */
class RecentChanges extends TableWidget
{
    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'Recent changes';

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->hasRole('admin');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Activity::query()->with('causer')->latest('id'))
            ->paginated([8])
            ->defaultPaginationPageOption(8)
            ->columns([
                TextColumn::make('created_at')
                    ->label('When')
                    ->since()
                    ->dateTimeTooltip('D j M Y, H:i'),
                TextColumn::make('log_name')
                    ->label('Area')
                    ->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst(str_replace('_', ' ', (string) $state)))
                    ->color(fn (?string $state): string => match ($state) {
                        'settings' => 'primary',
                        'terminals' => 'info',
                        'outlets' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('description')
                    ->label('What')
                    ->description(fn (Activity $record): ?string => self::detail($record))
                    ->wrap(),
                TextColumn::make('causer.name')
                    ->label('By')
                    ->placeholder('System'),
            ]);
    }

    /** For a setting: which one and its new value, e.g. "orders.after_send → clear (Outlet)". */
    private static function detail(Activity $activity): ?string
    {
        $key = $activity->getExtraProperty('key');
        if (! is_string($key)) {
            return null;
        }

        $new = $activity->getExtraProperty('new');
        $value = match (true) {
            $new === null => 'reset',
            is_bool($new) => $new ? 'on' : 'off',
            is_array($new) => implode(', ', array_map('strval', $new)),
            default => (string) $new,
        };

        $scope = SettingScope::tryFrom((string) $activity->getExtraProperty('scope'))?->getLabel() ?? 'Installation';

        return "{$key} → {$value} ({$scope})";
    }
}
