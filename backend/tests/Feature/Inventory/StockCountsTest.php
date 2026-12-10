<?php

use App\Core\Enums\SettingScope;
use App\Core\Settings\Actions\UpdateSetting;
use App\Models\User;
use App\Modules\Billing\Enums\ApprovalAction;
use App\Modules\Billing\Models\Approval;
use App\Modules\Inventory\Actions\CancelStockCount;
use App\Modules\Inventory\Actions\FinishStockCount;
use App\Modules\Inventory\Actions\PostStockAdjustment;
use App\Modules\Inventory\Actions\PostStockCount;
use App\Modules\Inventory\Actions\ReopenStockCount;
use App\Modules\Inventory\Actions\SaveCountLines;
use App\Modules\Inventory\Actions\SaveStockAdjustment;
use App\Modules\Inventory\Actions\StartStockCount;
use App\Modules\Inventory\Enums\CountStatus;
use App\Modules\Inventory\Enums\StockDocStatus;
use App\Modules\Inventory\Enums\StockMovementType;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Models\StockCount;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockLevel;
use App\Modules\Inventory\Models\StockLocation;
use App\Modules\Inventory\Models\StockMovement;
use App\Modules\Inventory\Support\StockApprovals;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Validation\ValidationException;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $this->manager = User::factory()->create(['pin' => '9876']);
    $this->manager->assignRole('manager');
    $this->by = signInAs('storekeeper');
    $this->water = StockItem::query()->where('code', 'BEV-WATER500')->sole();
    $this->cola = StockItem::query()->where('code', 'BEV-COLA330')->sole();
    $this->store = StockLocation::query()->where('code', 'MAIN-STORE')->sole();

    $this->adjust = fn (string $type, StockItem $item, string $qty, ?string $cost = null): mixed => app(SaveStockAdjustment::class)->handle(null, [
        'type' => $type,
        'stock_location_id' => $this->store->getKey(),
        'note' => 'Test',
        'lines' => [['stock_item_id' => $item->getKey(), 'qty' => $qty, 'unit_cost' => $cost]],
    ], $this->by);
    // 48 water at 50 and 24 cola at 100 in the main store.
    app(UpdateSetting::class)->handle('inventory.adjustment_approval_threshold', '1000000.00', SettingScope::Global);
    app(PostStockAdjustment::class)->handle(($this->adjust)('opening', $this->water, '48', '50'), $this->by);
    app(PostStockAdjustment::class)->handle(($this->adjust)('opening', $this->cola, '24', '100'), $this->by);
    app(UpdateSetting::class)->handle('inventory.adjustment_approval_threshold', '10000.00', SettingScope::Global);

    $this->start = fn (array $data = []): StockCount => app(StartStockCount::class)->handle([
        'stock_location_id' => $this->store->getKey(),
        'scope' => 'full',
        ...$data,
    ], $this->by);
    $this->countAll = function (StockCount $count, array $byCode): void {
        $lines = $count->lines()->with('stockItem')->get();
        app(SaveCountLines::class)->handle($count, $lines->mapWithKeys(fn ($line): array => [$line->getKey() => $byCode[$line->stockItem->code] ?? (string) $line->expected_qty])->all(), $this->by);
    };
    $this->level = fn (StockItem $item): string => (string) StockLevel::query()->where('stock_item_id', $item->getKey())->where('stock_location_id', $this->store->getKey())->value('on_hand');
});

describe('stock counts', function (): void {
    it('freezes what each stocked item should be at the start', function (): void {
        $count = ($this->start)(['blind' => true]);

        $expected = $count->lines()->with('stockItem')->get()->mapWithKeys(fn ($l): array => [$l->stockItem->code => $l->expected_qty]);
        expect($count->number)->toBe('CNT-000001')
            ->and($count->status)->toBe(CountStatus::Counting)
            ->and($count->blind)->toBeTrue()
            ->and($expected->sortKeys()->all())->toBe(['BEV-COLA330' => '24.000', 'BEV-WATER500' => '48.000', 'DAI-MILK180' => '0.000']);
    });

    it('counts one category, or chosen items only', function (): void {
        $dairy = StockCategory::query()->where('name', 'Dairy')->sole();

        $byCategory = ($this->start)(['scope' => 'category', 'stock_category_id' => $dairy->getKey()]);
        $chosen = ($this->start)(['scope' => 'selected', 'stock_item_ids' => [$this->cola->getKey()]]);

        expect($byCategory->lines()->sole()->stock_item_id)->toBe(StockItem::query()->where('code', 'DAI-MILK180')->value('id'))
            ->and($chosen->lines()->sole()->stock_item_id)->toBe($this->cola->getKey())
            ->and(fn () => ($this->start)(['scope' => 'selected', 'stock_item_ids' => []]))
            ->toThrow(ValidationException::class, 'Choose the items to count.');
    });

    it('keeps what was sold after the snapshot: posts counted − expected, not counted − now', function (): void {
        $count = ($this->start)();
        app(PostStockAdjustment::class)->handle(($this->adjust)('waste', $this->water, '5'), $this->by); // 43 left

        ($this->countAll)($count, ['BEV-WATER500' => '40']);
        app(FinishStockCount::class)->handle($count, $this->by);
        $line = $count->lines()->where('stock_item_id', $this->water->getKey())->sole();
        expect($line->variance_qty)->toBe('-8.000')
            ->and($line->variance_cost)->toBe('-400.00');

        app(PostStockCount::class)->handle($count, $this->by);

        // 40 on the shelf at the snapshot, 5 wasted since.
        expect(($this->level)($this->water))->toBe('35.000')
            ->and(StockMovement::query()->where('type', StockMovementType::CountVariance->value)->count())->toBe(1)
            ->and($count->refresh()->status)->toBe(CountStatus::Posted)
            ->and($count->approval_id)->toBeNull();
    });

    it('finishes only when every line is counted, and saves 0 as none found', function (): void {
        $count = ($this->start)();
        $water = $count->lines()->where('stock_item_id', $this->water->getKey())->sole();

        app(SaveCountLines::class)->handle($count, [$water->getKey() => '0'], $this->by);

        expect($water->refresh()->counted_qty)->toBe('0.000')
            ->and($water->counted_by)->toBe($this->by->getKey())
            ->and(fn () => app(FinishStockCount::class)->handle($count, $this->by))
            ->toThrow(ValidationException::class, 'Count every item first: 2 are not counted. Enter 0 where none were found.');
    });

    it('goes back to counting from review, and cancels without moving stock', function (): void {
        $count = ($this->start)();
        ($this->countAll)($count, ['BEV-WATER500' => '47']);
        app(FinishStockCount::class)->handle($count, $this->by);

        app(ReopenStockCount::class)->handle($count, $this->by);
        expect($count->refresh()->status)->toBe(CountStatus::Counting)
            ->and($count->lines()->whereNotNull('variance_qty')->exists())->toBeFalse();

        app(CancelStockCount::class)->handle($count, $this->by);
        expect($count->refresh()->status)->toBe(CountStatus::Cancelled)
            ->and(($this->level)($this->water))->toBe('48.000')
            ->and(fn () => app(SaveCountLines::class)->handle($count, [], $this->by))->toThrow(ValidationException::class, 'is Cancelled');
    });

    it('needs a manager when the differences add up to more than the limit, counting shortages and surpluses alike', function (): void {
        $count = ($this->start)();
        // Water −100 × 50 = −5,000; cola +60 × 100 = +6,000: 11,000 of differences, net +1,000.
        ($this->countAll)($count, ['BEV-WATER500' => '0', 'BEV-COLA330' => '84']);
        $count->lines()->where('stock_item_id', $this->water->getKey())->update(['expected_qty' => '100']);
        app(FinishStockCount::class)->handle($count, $this->by);

        expect(PostStockCount::value($count)->__toString())->toBe('11000.00')
            ->and(app(PostStockCount::class)->needsApproval($count, $this->by))->toBeTrue()
            ->and(app(PostStockCount::class)->needsApproval($count, $this->manager))->toBeFalse();

        app(PostStockCount::class)->handle($count, $this->by, '9876', 'Year-end count');

        $approval = Approval::query()->sole();
        expect($approval->action)->toBe(ApprovalAction::StockCount)
            ->and($approval->approvable_type)->toBe('stock_count')
            ->and($approval->approved_by)->toBe($this->manager->getKey())
            ->and($approval->terminal_id)->toBeNull()
            ->and($count->refresh()->approval_id)->toBe($approval->getKey());
    });
});

describe('manager PIN on large adjustments', function (): void {
    beforeEach(function (): void {
        // 240 water at 50 is 12,000, above the 10,000 limit.
        $this->big = ($this->adjust)('correction', $this->water, '-240');
    });

    it('refuses a large adjustment without a manager, and says what it is worth', function (): void {
        expect(app(PostStockAdjustment::class)->needsApproval($this->big, $this->by))->toBeTrue()
            ->and(fn () => app(PostStockAdjustment::class)->handle($this->big, $this->by))
            ->toThrow(ValidationException::class, 'This is worth LKR 12,000.00, above the LKR 10,000.00 limit. Ask a manager to enter their PIN.')
            ->and($this->big->refresh()->status)->toBe(StockDocStatus::Draft);
    });

    it('refuses a wrong PIN and logs it, and a PIN without a reason', function (): void {
        expect(fn () => app(PostStockAdjustment::class)->handle($this->big, $this->by, '1111', 'Broken case'))
            ->toThrow(ValidationException::class, StockApprovals::WRONG_PIN)
            ->and(Activity::query()->where('event', 'approval-pin-wrong')->exists())->toBeTrue()
            ->and(fn () => app(PostStockAdjustment::class)->handle($this->big, $this->by, '9876', ' '))
            ->toThrow(ValidationException::class, StockApprovals::NO_REASON);
    });

    it('refuses the PIN of someone who can\'t approve', function (): void {
        $cashier = User::factory()->create(['pin' => '5678']);
        $cashier->assignRole('cashier');

        expect(fn () => app(PostStockAdjustment::class)->handle($this->big, $this->by, '5678', 'Broken case'))
            ->toThrow(ValidationException::class, StockApprovals::WRONG_PIN);
    });

    it('posts with a manager\'s PIN and a reason, and records who approved how much', function (): void {
        app(PostStockAdjustment::class)->handle($this->big, $this->by, '9876', 'Broken case');

        $approval = Approval::query()->sole();
        expect($this->big->refresh()->status)->toBe(StockDocStatus::Posted)
            ->and($this->big->approval_id)->toBe($approval->getKey())
            ->and($approval->action)->toBe(ApprovalAction::StockAdjust)
            ->and($approval->amount)->toBe('12000.00')
            ->and($approval->requested_by)->toBe($this->by->getKey())
            ->and($approval->approved_by)->toBe($this->manager->getKey())
            ->and($approval->reason_text)->toBe('Broken case')
            ->and($approval->terminal_id)->toBeNull();
    });

    it('lets a manager post it without a PIN, still recording the approval', function (): void {
        app(PostStockAdjustment::class)->handle($this->big, $this->manager);

        expect(Approval::query()->sole()->approved_by)->toBe($this->manager->getKey());
    });

    it('needs no approval within the limit', function (): void {
        $small = ($this->adjust)('waste', $this->water, '2');

        expect(app(PostStockAdjustment::class)->needsApproval($small, $this->by))->toBeFalse();
        app(PostStockAdjustment::class)->handle($small, $this->by);

        expect(Approval::query()->exists())->toBeFalse()
            ->and($small->refresh()->status)->toBe(StockDocStatus::Posted);
    });
});
