<?php

namespace App\Modules\Inventory\Filament;

use App\Models\User;
use App\Modules\Inventory\Filament\Clusters\StockReports\StockReportsCluster;
use Closure;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A stock report (Inventory → Reports): one table with the house filters, and "Download CSV" for
 * the rows the filters show. Filters can come in the link (?filters[…]), so the overview cards
 * open a report already narrowed. Needs inventory.reports.
 */
abstract class StockReportPage extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = StockReportsCluster::class;

    /** @var array<string, mixed>|null */
    #[Url(as: 'filters')]
    public ?array $tableFilters = null;

    /**
     * The CSV's columns: heading => the value of one row, plain (no currency, no unit).
     *
     * @return array<string, Closure>
     */
    abstract protected function csvColumns(): array;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->can('inventory.reports');
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([EmbeddedTable::make()]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('download')
                ->label('Download CSV')
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->action(fn (): StreamedResponse => $this->downloadCsv()),
        ];
    }

    public function downloadCsv(): StreamedResponse
    {
        $columns = $this->csvColumns();
        $records = $this->getFilteredSortedTableQuery()?->get() ?? collect();
        $name = str(static::getNavigationLabel())->slug().'-'.now()->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($columns, $records): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\u{FEFF}"); // so Excel reads the file as UTF-8
            fputcsv($out, array_keys($columns), escape: '');
            foreach ($records as $record) {
                fputcsv($out, array_map(fn (Closure $value): string => self::cell($value($record)), array_values($columns)), escape: '');
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A typed name starting with =, +, - or @ would run as a formula in a spreadsheet: it is kept as text. */
    private static function cell(mixed $value): string
    {
        $value = is_scalar($value) ? (string) $value : '';

        return preg_match('/^[=+\-@\t\r]/', $value) === 1 && ! is_numeric($value) ? "'".$value : $value;
    }
}
