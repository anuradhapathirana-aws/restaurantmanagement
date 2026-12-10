<?php

namespace App\Modules\Inventory\Actions;

use App\Models\User;
use App\Modules\Inventory\Models\StockCategory;
use App\Modules\Inventory\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Admin → Inventory → Stock categories: one level of parent at most; the name is unique within its parent. */
final class SaveStockCategory
{
    /**
     * @param  array{name: string, parent_id?: string|null, sort?: int|string|null, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?StockCategory $category, array $data, User $by): StockCategory
    {
        $category ??= new StockCategory;
        $name = trim($data['name']);
        $parentId = ($data['parent_id'] ?? null) ?: null;

        return DB::transaction(function () use ($category, $name, $parentId, $data, $by): StockCategory {
            if ($parentId !== null) {
                $parent = StockCategory::query()->find($parentId);
                if ($parent === null || $parent->getKey() === $category->getKey()) {
                    throw ValidationException::withMessages(['parent_id' => 'Choose another category as the parent.']);
                }
                if ($parent->parent_id !== null) {
                    throw ValidationException::withMessages(['parent_id' => 'A category can only sit one level down. Choose a top-level category.']);
                }
                if ($category->exists && StockCategory::query()->where('parent_id', $category->getKey())->exists()) {
                    throw ValidationException::withMessages(['parent_id' => 'This category has its own sub-categories, so it must stay at the top level.']);
                }
            }

            $taken = StockCategory::withTrashed()->where('name', $name)->where('parent_id', $parentId)
                ->whereKeyNot($category->getKey())->lockForUpdate()->exists();
            if ($taken) {
                throw ValidationException::withMessages(['name' => 'There is already a category with this name here.']);
            }

            $isNew = ! $category->exists;
            $category->fill([
                'name' => $name,
                'parent_id' => $parentId,
                'sort' => (int) ($data['sort'] ?? 0),
                'is_active' => (bool) ($data['is_active'] ?? true),
            ]);
            $old = array_intersect_key($category->getOriginal(), $category->getDirty());
            $category->save();
            Audit::saved($category, $by, $isNew, $old, "Stock category \"{$category->name}\"");

            return $category;
        });
    }
}
