<?php

namespace App\Modules\Billing\Actions;

use App\Core\Catalog\Actions\BumpCatalogVersion;
use App\Core\Enums\CatalogKind;
use App\Core\Settings\Events\SettingsChanged;
use App\Models\User;
use App\Modules\Billing\Enums\PaymentMethodKind;
use App\Modules\Billing\Models\PaymentMethod;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Payment methods (F10): a chip of the POS payment dialog. The code is set when it is
 * added and never changes (payments and reports use it). Only cash gives change and opens the
 * drawer. The terminals reload their chips (the settings version goes up).
 */
final class SavePaymentMethod
{
    public function __construct(private readonly BumpCatalogVersion $bumpVersion) {}

    /**
     * @param  array{code?: string|null, name: string, kind: string|PaymentMethodKind, reference_label?: string|null, sort?: int|string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?PaymentMethod $method, array $data, User $by): PaymentMethod
    {
        $method ??= new PaymentMethod;
        $kind = $data['kind'] instanceof PaymentMethodKind ? $data['kind'] : PaymentMethodKind::from($data['kind']);
        $name = trim($data['name']);
        $code = $method->exists ? $method->code : strtolower(trim((string) ($data['code'] ?? '')));
        $reference = trim((string) ($data['reference_label'] ?? ''));

        return DB::transaction(function () use ($method, $kind, $name, $code, $reference, $data, $by): PaymentMethod {
            if (! $method->exists && PaymentMethod::withTrashed()->where('code', $code)->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['code' => 'Another payment method has this code.']);
            }
            if (PaymentMethod::withTrashed()->where('name', $name)->whereKeyNot($method->getKey())->exists()) {
                throw ValidationException::withMessages(['name' => 'Another payment method has this name.']);
            }

            $isNew = ! $method->exists;
            $method->fill([
                'code' => $code,
                'name' => $name,
                'kind' => $kind,
                'reference_label' => in_array($kind, [PaymentMethodKind::Bank, PaymentMethodKind::Cheque, PaymentMethodKind::Voucher], true) && $reference !== '' ? $reference : null,
                'allows_change' => $kind === PaymentMethodKind::Cash,
                'opens_drawer' => $kind === PaymentMethodKind::Cash,
                'sort' => (int) ($data['sort'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'updated_by' => $by->getKey(),
            ]);
            $old = array_intersect_key($method->getOriginal(), $method->getDirty());
            $method->save();

            activity('billing')->performedOn($method)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['old' => Arr::except($old, ['updated_at', 'updated_by']), 'new' => Arr::except($method->getChanges(), ['updated_at', 'updated_by'])])
                ->log("Payment method \"{$method->name}\" ".($isNew ? 'added' : 'changed'));

            foreach ($this->bumpVersion->handle(CatalogKind::Settings) as $outletId => $version) {
                SettingsChanged::dispatch($outletId, $version);
            }

            return $method;
        });
    }
}
