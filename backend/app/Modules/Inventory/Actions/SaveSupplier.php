<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Models\Supplier;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Admin → Inventory → Suppliers (F14 basic: who and how to reach them; F16 adds their items and prices). */
final class SaveSupplier
{
    private const FIELDS = ['contact_name', 'phone', 'email', 'address', 'tax_reg_no'];

    /**
     * @param  array{code: string, name: string, contact_name?: string|null, phone?: string|null, email?: string|null, address?: string|null, tax_reg_no?: string|null, payment_terms_days?: int|string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?Supplier $supplier, array $data, User $by): Supplier
    {
        $supplier ??= new Supplier;
        $code = strtoupper(trim($data['code']));

        return DB::transaction(function () use ($supplier, $code, $data, $by): Supplier {
            if (Supplier::withTrashed()->where('code', $code)->whereKeyNot($supplier->getKey())->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['code' => 'Another supplier already has this code.']);
            }

            $isNew = ! $supplier->exists;
            $values = ['code' => $code, 'name' => trim($data['name'])];
            foreach (self::FIELDS as $field) {
                $value = trim((string) ($data[$field] ?? ''));
                $values[$field] = $value === '' ? null : $value;
            }
            $values['payment_terms_days'] = (int) ($data['payment_terms_days'] ?? 0);
            $values['is_active'] = (bool) ($data['is_active'] ?? true);

            $supplier->fill($values);
            $old = array_intersect_key($supplier->getOriginal(), $supplier->getDirty());
            $supplier->save();
            Audit::saved($supplier, $by, $isNew, $old, "Supplier {$supplier->code}");

            return $supplier;
        });
    }
}
