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
 */
final class SaveReason
{
    public function __construct(private readonly BumpCatalogVersion $bumpVersion) {}

    /**
     * @param  array{context: string|ReasonContext, label: string, sort?: int|string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?Reason $reason, array $data, User $by): Reason
    {
        $reason ??= new Reason;
        $context = $data['context'] instanceof ReasonContext ? $data['context'] : ReasonContext::from($data['context']);
        $label = trim($data['label']);

        return DB::transaction(function () use ($reason, $context, $label, $data, $by): Reason {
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
