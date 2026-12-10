<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Models\Department;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Admin → Inventory → Departments: the cost centres a department issue goes to. */
final class SaveDepartment
{
    /**
     * @param  array{code: string, name: string, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?Department $department, array $data, User $by): Department
    {
        $department ??= new Department;
        $code = strtoupper(trim($data['code']));

        return DB::transaction(function () use ($department, $code, $data, $by): Department {
            if (Department::withTrashed()->where('code', $code)->whereKeyNot($department->getKey())->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['code' => 'Another department already has this code.']);
            }

            $isNew = ! $department->exists;
            $department->fill(['code' => $code, 'name' => trim($data['name']), 'is_active' => (bool) ($data['is_active'] ?? true)]);
            $old = array_intersect_key($department->getOriginal(), $department->getDirty());
            $department->save();
            Audit::saved($department, $by, $isNew, $old, "Department {$department->code}");

            return $department;
        });
    }
}
