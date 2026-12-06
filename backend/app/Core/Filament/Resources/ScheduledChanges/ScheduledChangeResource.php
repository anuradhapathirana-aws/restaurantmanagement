<?php

namespace App\Core\Filament\Resources\ScheduledChanges;

use App\Core\Enums\ScheduledChangeStatus;
use App\Core\Enums\SettingScope;
use App\Core\Filament\Resources\ScheduledChanges\Pages\ListScheduledChanges;
use App\Core\Models\Outlet;
use App\Core\Models\ScheduledChange;
use App\Core\Models\Terminal;
use App\Core\Scheduling\Actions\ApplyScheduledChange;
use App\Core\Scheduling\Actions\CancelScheduledChange;
use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingsCatalogue;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * "Apply from" changes (configuration-plan §3.1a): what, when, who. Made from POS settings
 * (and the menu, F2); applied every minute by ApplyScheduledChanges.
 */
class ScheduledChangeResource extends Resource
{
    protected static ?string $model = ScheduledChange::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 5;

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('creator'))
            ->defaultSort('apply_at', 'desc')
            ->columns([
                TextColumn::make('what')
                    ->label('What')
                    ->state(fn (ScheduledChange $record): string => self::describe($record))
                    ->description(fn (ScheduledChange $record): string => self::where($record)),
                TextColumn::make('new_value')
                    ->label('New value')
                    ->badge()
                    ->color('gray')
                    ->state(fn (ScheduledChange $record): string => self::formatValue($record->payload['value'] ?? null)),
                TextColumn::make('apply_at')
                    ->label('Apply from')
                    ->dateTime('D j M Y, H:i')
                    ->sortable(),
                TextColumn::make('creator.name')
                    ->label('By')
                    ->placeholder('System'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (ScheduledChangeStatus $state): string => match ($state) {
                        ScheduledChangeStatus::Pending => 'warning',
                        ScheduledChangeStatus::Applied => 'success',
                        ScheduledChangeStatus::Failed => 'danger',
                        ScheduledChangeStatus::Cancelled => 'gray',
                    })
                    ->icon(fn (ScheduledChangeStatus $state): Heroicon => match ($state) {
                        ScheduledChangeStatus::Pending => Heroicon::OutlinedClock,
                        ScheduledChangeStatus::Applied => Heroicon::OutlinedCheckCircle,
                        ScheduledChangeStatus::Failed => Heroicon::OutlinedExclamationTriangle,
                        ScheduledChangeStatus::Cancelled => Heroicon::OutlinedXCircle,
                    })
                    ->tooltip(fn (ScheduledChange $record): ?string => $record->last_error),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(ScheduledChangeStatus::class)
                    ->default(ScheduledChangeStatus::Pending->value),
                SelectFilter::make('outlet_id')
                    ->label('Outlet')
                    ->options(fn (): array => Outlet::query()->orderBy('sort')->pluck('name', 'id')->all()),
                SelectFilter::make('scope')
                    ->label('Level')
                    ->options(SettingScope::class)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where('payload->scope', $data['value'])
                        : $query),
                SelectFilter::make('group')
                    ->label('Settings group')
                    ->options(fn (): array => array_map(
                        fn (SettingGroup $group): string => $group->label(),
                        app(SettingsCatalogue::class)->groups(),
                    ))
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->where('payload->key', 'like', $data['value'].'.%')
                        : $query),
                SelectFilter::make('created_by')
                    ->label('By')
                    ->relationship('creator', 'name'),
                Filter::make('apply_at')
                    ->label('Apply from')
                    ->schema([
                        DatePicker::make('from')->label('Apply from, on or after')->native(false),
                        DatePicker::make('until')->label('Apply from, on or before')->native(false),
                    ])
                    ->columns(2)
                    ->columnSpan(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('apply_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('apply_at', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['from'] ?? null) ? 'From '.Carbon::parse($data['from'])->format('j M Y') : null,
                        filled($data['until'] ?? null) ? 'Until '.Carbon::parse($data['until'])->format('j M Y') : null,
                    ]))),
            ])
            ->recordActions([
                Action::make('apply_now')
                    ->label('Apply now')
                    ->icon(Heroicon::OutlinedBolt)
                    ->authorize(fn (ScheduledChange $record): bool => (bool) auth()->user()?->can('manage', $record))
                    ->requiresConfirmation()
                    ->modalDescription('The change is saved now instead of at its time, and the terminals reload.')
                    ->action(function (ScheduledChange $record): void {
                        $applied = app(ApplyScheduledChange::class)->handle($record->loadMissing('creator'));

                        $applied
                            ? Notification::make()->title('Change applied.')->success()->send()
                            : Notification::make()->title('The change could not be applied.')->body($record->last_error)->danger()->send();
                    }),
                Action::make('cancel')
                    ->label('Cancel')
                    ->icon(Heroicon::OutlinedXCircle)
                    ->color('danger')
                    ->authorize(fn (ScheduledChange $record): bool => (bool) auth()->user()?->can('manage', $record))
                    ->requiresConfirmation()
                    ->modalHeading('Cancel this change?')
                    ->modalDescription('It will not be applied. The current value stays.')
                    ->modalSubmitActionLabel('Cancel the change')
                    ->modalCancelActionLabel('Keep it')
                    ->action(function (ScheduledChange $record): void {
                        /** @var User $user */
                        $user = auth()->user();
                        app(CancelScheduledChange::class)->handle($record, $user);

                        Notification::make()->title('Change cancelled.')->success()->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListScheduledChanges::route('/'),
        ];
    }

    private static function describe(ScheduledChange $change): string
    {
        if ($change->target_type !== ScheduledChange::TARGET_SETTING) {
            return ucfirst($change->target_type);
        }

        $catalogue = app(SettingsCatalogue::class);
        $key = (string) ($change->payload['key'] ?? '');

        return $catalogue->has($key)
            ? $catalogue->group($catalogue->definition($key)->group)->label().' → '.$catalogue->definition($key)->label
            : $key;
    }

    private static function where(ScheduledChange $change): string
    {
        $scope = SettingScope::tryFrom((string) ($change->payload['scope'] ?? '')) ?? SettingScope::Global;
        $ref = (string) ($change->payload['scope_ref'] ?? '');

        return match ($scope) {
            SettingScope::Global => 'Whole installation',
            SettingScope::Outlet => 'Outlet '.(Outlet::query()->whereKey($ref)->value('name') ?? '(removed)'),
            SettingScope::Terminal => 'Terminal '.(Terminal::query()->whereKey($ref)->value('code') ?? '(removed)'),
        };
    }

    private static function formatValue(mixed $value): string
    {
        return match (true) {
            $value === null => 'Empty',
            is_bool($value) => $value ? 'On' : 'Off',
            is_array($value) => implode(', ', array_map('strval', $value)),
            default => (string) $value,
        };
    }
}
