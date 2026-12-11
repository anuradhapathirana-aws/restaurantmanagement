<?php

namespace App\Modules\Printing\Filament\Resources\PrintJobs;

use App\Modules\Billing\Models\Advance;
use App\Modules\Billing\Models\Receipt;
use App\Modules\Kitchen\Models\KitchenTicket;
use App\Modules\Orders\Models\Order;
use App\Modules\Printing\Actions\PrintAgain;
use App\Modules\Printing\Enums\PrintDocument;
use App\Modules\Printing\Enums\PrintJobStatus;
use App\Modules\Printing\Filament\Resources\PrintJobs\Pages\ListPrintJobs;
use App\Modules\Printing\Models\PrintJob;
use BackedEnum;
use Carbon\Carbon;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Enums\FontWeight;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;
use UnitEnum;

/**
 * Admin → Print jobs (F5 D6): every ticket sent to a printer, newest first, with failed prints
 * and Print again. Read only: jobs are made by Send, Reprint and (later) bills and receipts.
 */
class PrintJobResource extends Resource
{
    protected static ?string $model = PrintJob::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    protected static string|UnitEnum|null $navigationGroup = 'Settings';

    protected static ?int $navigationSort = 6;

    protected static ?string $navigationLabel = 'Print history';

    protected static ?string $pluralModelLabel = 'print history';

    protected static ?string $recordTitleAttribute = 'id';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['printer', 'requestedBy', 'printable']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('document')
                    ->label('What')
                    ->weight(FontWeight::Medium)
                    ->formatStateUsing(fn (PrintJob $record): string => self::what($record))
                    ->description(fn (PrintJob $record): string => $record->document->getLabel().($record->is_copy ? ', copy' : '')),
                TextColumn::make('printer.name')
                    ->label('Printer')
                    ->description(fn (PrintJob $record): string => $record->printer->address()),
                TextColumn::make('status')
                    ->badge()
                    ->tooltip(fn (PrintJob $record): ?string => $record->last_error),
                TextColumn::make('attempts')
                    ->label('Tries')
                    ->numeric(),
                TextColumn::make('requestedBy.name')
                    ->label('By')
                    ->placeholder('–'),
                TextColumn::make('created_at')
                    ->label('Sent')
                    ->dateTime('j M Y, H:i')
                    ->description(fn (PrintJob $record): string => $record->printed_at === null ? '' : 'Printed '.$record->printed_at->format('H:i:s')),
                IconColumn::make('is_copy')->label('Copy')->boolean(),
            ])
            ->filters([
                SelectFilter::make('printer_id')->label('Printer')->relationship('printer', 'name'),
                SelectFilter::make('document')->label('Document')->options(PrintDocument::class),
                SelectFilter::make('status')->options(PrintJobStatus::class),
                TernaryFilter::make('is_copy')->label('Copies')->trueLabel('Copies only')->falseLabel('First prints only'),
                SelectFilter::make('requested_by')->label('By')->relationship('requestedBy', 'name'),
                Filter::make('created_at')
                    ->label('Sent')
                    ->schema([
                        DatePicker::make('from')->label('Sent on or after')->native(false),
                        DatePicker::make('until')->label('Sent on or before')->native(false),
                    ])
                    ->columns(2)
                    ->columnSpan(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('created_at', '<=', $date)))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['from'] ?? null) ? 'From '.Carbon::parse($data['from'])->format('j M Y') : null,
                        filled($data['until'] ?? null) ? 'Until '.Carbon::parse($data['until'])->format('j M Y') : null,
                    ]))),
            ])
            ->recordActions([
                Action::make('print_again')
                    ->label('Print again')
                    ->icon(Heroicon::OutlinedArrowPath)
                    ->visible(fn (PrintJob $record): bool => $record->status === PrintJobStatus::Failed)
                    ->authorize(fn (PrintJob $record): bool => (bool) auth()->user()?->can('update', $record))
                    ->action(function (PrintJob $record): void {
                        try {
                            app(PrintAgain::class)->handle($record);
                            Notification::make()->title('Sent to the printer again.')->success()->send();
                        } catch (ValidationException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ]);
    }

    /** "KOT-0038" for a ticket, "B01-001087" for a receipt, "Bill, order A-0119" for a bill; the document's name otherwise. */
    private static function what(PrintJob $record): string
    {
        return match (true) {
            $record->document === PrintDocument::Drawer => $record->document->getLabel(),
            $record->printable instanceof KitchenTicket, $record->printable instanceof Receipt, $record->printable instanceof Advance => $record->printable->number,
            $record->printable instanceof Order => "Bill, order {$record->printable->number}",
            default => $record->document->getLabel(),
        };
    }

    public static function getPages(): array
    {
        return ['index' => ListPrintJobs::route('/')];
    }
}
