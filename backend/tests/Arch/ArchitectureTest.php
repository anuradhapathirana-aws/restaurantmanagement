<?php

/**
 * Architecture rules from CLAUDE.md, checked on every test run.
 * Module rules cover each folder under app/Modules/<Name>/ that exists.
 */

/**
 * Namespaces like App\Modules\Orders\Models for every module that has the given sub-folder.
 *
 * @return array<int, string>
 */
function moduleNamespaces(string $subFolder): array
{
    $dirs = glob(__DIR__.'/../../app/Modules/*/'.$subFolder, GLOB_ONLYDIR) ?: [];

    return array_map(
        fn (string $dir): string => 'App\\Modules\\'.basename(dirname($dir, substr_count($subFolder, '/') + 1)).'\\'.str_replace('/', '\\', $subFolder),
        $dirs,
    );
}

arch('application code passes the security preset')
    ->preset()->security();

arch('no debugging helpers are left in')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'die'])
    ->not->toBeUsed();

arch('app code is strict about env(): only config files read it')
    ->expect('App')
    ->not->toUse('env');

arch('core base model keeps ULIDs and soft deletes')
    ->expect('App\Core\Models\BaseModel')
    ->toBeAbstract()
    ->toUseTraits([
        'Illuminate\Database\Eloquent\Concerns\HasUlids',
        'Illuminate\Database\Eloquent\SoftDeletes',
    ]);

arch('core models extend BaseModel, or CoreModel for rows that are never soft-deleted')
    ->expect('App\Core\Models')
    ->classes()
    ->toExtend('App\Core\Models\CoreModel')
    ->ignoring(['App\Core\Models\BaseModel', 'App\Core\Models\CoreModel', 'App\Core\Models\Outlet', 'App\Core\Models\Printer', 'App\Core\Models\Terminal']);

arch('core master data extends BaseModel (soft deletes)')
    ->expect(['App\Core\Models\Outlet', 'App\Core\Models\Printer', 'App\Core\Models\Terminal'])
    ->toExtend('App\Core\Models\BaseModel');

arch('core never depends on a module: modules depend on core')
    ->expect('App\Core')
    ->not->toUse('App\Modules');

arch('core actions are final single-purpose classes')
    ->expect(['App\Core\Settings\Actions', 'App\Core\Numbering\Actions', 'App\Core\Catalog\Actions', 'App\Core\Scheduling\Actions'])
    ->classes()
    ->toBeFinal()
    ->toHaveMethod('handle');

arch('core controllers stay thin: no DB facade')
    ->expect('App\Core\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');

$models = moduleNamespaces('Models');
if ($models !== []) {
    // Money and link rows are never soft-deleted (database-plan.md: orders are voided, a dish
    // stops being sold at an outlet by removing its link): they extend CoreModel, by name.
    $neverSoftDeleted = [
        'App\Modules\Billing\Models\Advance',
        'App\Modules\Billing\Models\Approval',
        'App\Modules\Billing\Models\BillSplit',
        'App\Modules\Billing\Models\BillSplitPart',
        'App\Modules\Billing\Models\BillSplitPartLine',
        'App\Modules\Billing\Models\CashDrawerEvent',
        'App\Modules\Billing\Models\Payment',
        'App\Modules\Billing\Models\Receipt',
        // F11: a closed shift's count and its frozen X / Z reports.
        'App\Modules\Billing\Models\ShiftCashCount',
        'App\Modules\Billing\Models\ShiftReport',
        // F14: the stock ledger and levels, units, packs and per-location settings (no soft deletes);
        // stock documents and their lines (a draft is cancelled, never deleted).
        'App\Modules\Inventory\Models\GoodsReceipt',
        'App\Modules\Inventory\Models\GoodsReceiptLine',
        'App\Modules\Inventory\Models\StockAdjustment',
        'App\Modules\Inventory\Models\StockAdjustmentLine',
        'App\Modules\Inventory\Models\StockCount',
        'App\Modules\Inventory\Models\StockCountLine',
        'App\Modules\Inventory\Models\Recipe',
        'App\Modules\Inventory\Models\RecipeLine',
        'App\Modules\Inventory\Models\StockItemLocation',
        'App\Modules\Inventory\Models\StockItemUnit',
        'App\Modules\Inventory\Models\StockLevel',
        'App\Modules\Inventory\Models\StockMovement',
        'App\Modules\Inventory\Models\StockTransfer',
        'App\Modules\Inventory\Models\StockTransferLine',
        'App\Modules\Inventory\Models\Unit',
        'App\Modules\Kitchen\Models\KitchenTicket',
        'App\Modules\Kitchen\Models\KitchenTicketLine',
        'App\Modules\Menu\Models\BuffetSessionRate',
        'App\Modules\Menu\Models\MenuItemOutlet',
        'App\Modules\Menu\Models\MenuItemPrice',
        'App\Modules\Orders\Models\Order',
        'App\Modules\Orders\Models\OrderLine',
        'App\Modules\Orders\Models\OrderLineModifier',
        'App\Modules\Orders\Models\OrderTaxLine',
        'App\Modules\Printing\Models\PrintJob',
        'App\Modules\Tables\Models\OrderTable',
        // F8: a reservation ends completed, cancelled or no-show; its table rows keep their history.
        'App\Modules\Tables\Models\ReservationTable',
        'App\Modules\Tables\Models\TableReservation',
    ];

    arch('domain models extend BaseModel')
        ->expect($models)
        ->classes()
        ->toExtend('App\Core\Models\BaseModel')
        ->ignoring($neverSoftDeleted);

    arch('money and link rows extend CoreModel (never soft-deleted)')
        ->expect($neverSoftDeleted)
        ->toExtend('App\Core\Models\CoreModel');
}

$controllers = moduleNamespaces('Http/Controllers');
if ($controllers !== []) {
    arch('module controllers stay thin: no DB facade, logic lives in Actions')
        ->expect($controllers)
        ->not->toUse('Illuminate\Support\Facades\DB');
}

$actions = moduleNamespaces('Actions');
if ($actions !== []) {
    arch('actions are final single-purpose classes')
        ->expect($actions)
        ->classes()
        ->toBeFinal()
        ->toHaveMethod('handle');
}
