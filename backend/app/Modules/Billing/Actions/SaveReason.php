<?php

namespace App\Modules\Billing\Actions;

use App\Core\Catalog\Actions\BumpCatalogVersion;
use App\Core\Enums\CatalogKind;
use App\Core\Settings\Events\SettingsChanged;
use App\Models\User;
use App\Modules\Billing\Enums\ReasonContext;
use App\Modules\Billing\Models\Reason;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Reasons (F9): a reason chip of the discount or void dialogs. The label is unique within
 * its dialog. The terminals reload their chips (the settings version goes up).
 * With Inventory (F15), a void reason also says what happens to the stock of a sent line voided
 * with it: `return` (back to stock) or `waste`. Left out of $data (the field isn't on the form),
 * it keeps its value; other dialogs never have one.
 */
final class SaveReason
{
    /** What a void reason can do to stock (Inventory's StockAction values). */
    public const STOCK_ACTIONS = ['return', 'waste'];

    public function __construct(private readonly BumpCatalogVersion $bumpVersion) {}

    /**
     * @param  array{context: string|ReasonContext, label: string, sort?: int|string|null, is_active?: bool, stock_action?: string|null}  $data
     *
     * @throws ValidationException
     */
    public function handle(?Reason $reason, array $data, User $by): Reason
    {
        $reason ??= new Reason;
        $context = $data['context'] instanceof ReasonContext ? $data['context'] : ReasonContext::from($data['context']);
        $label = trim($data['label']);
        $stockAction = array_key_exists('stock_action', $data) ? ($data['stock_action'] ?: null) : $reason->stock_action;
        if (! in_array($context, [ReasonContext::VoidLine, ReasonContext::VoidOrder], true)) {
            $stockAction = null;
        } elseif ($stockAction !== null && ! in_array($stockAction, self::STOCK_ACTIONS, true)) {
            throw ValidationException::withMessages(['stock_action' => 'Choose what happens to the stock.']);
        }

        return DB::transaction(function () use ($reason, $context, $label, $stockAction, $data, $by): Reason {
            $taken = Reason::withTrashed()->where('context', $context)->where('label', $label)
                ->whereKeyNot($reason->getKey())->lockForUpdate()->exists();
            if ($taken) {
                throw ValidationException::withMessages(['label' => 'This dialog already has this reason.']);
            }

            $isNew = ! $reason->exists;
            $reason->fill([
                'context' => $context,
                'label' => $label,
                'sort' => (int) ($data['sort'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'stock_action' => $stockAction,
                'updated_by' => $by->getKey(),
            ]);
            $old = array_intersect_key($reason->getOriginal(), $reason->getDirty());
            $reason->save();

            activity('billing')->performedOn($reason)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['old' => Arr::except($old, ['updated_at', 'updated_by']), 'new' => Arr::except($reason->getChanges(), ['updated_at', 'updated_by'])])
                ->log("Reason \"{$reason->label}\" ".($isNew ? 'added' : 'changed'));

            foreach ($this->bumpVersion->handle(CatalogKind::Settings) as $outletId => $version) {
                SettingsChanged::dispatch($outletId, $version);
            }

            return $reason;
        });
    }
}
