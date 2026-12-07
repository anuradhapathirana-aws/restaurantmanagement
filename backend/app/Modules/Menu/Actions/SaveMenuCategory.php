<?php

namespace App\Modules\Menu\Actions;

use App\Models\User;
use App\Modules\Menu\Models\MenuCategory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Menu → Categories. The code digit is the first digit of the category's dish codes
 * (1xx Sri Lankan); two active categories can't share one. Colours are the menu button's
 * left border in light and dark (spec §2.1).
 */
final class SaveMenuCategory
{
    public function __construct(private readonly PublishMenuChange $publish) {}

    /**
     * @param  array{name: string, code_digit?: ?string, colour_light: string, colour_dark: string, sort?: int, is_active?: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(?MenuCategory $category, array $data, User $by): MenuCategory
    {
        $category ??= new MenuCategory;
        $digit = isset($data['code_digit']) && $data['code_digit'] !== '' ? (string) $data['code_digit'] : null;

        foreach (['colour_light', 'colour_dark'] as $field) {
            if (! preg_match('/^#[0-9A-Fa-f]{6}$/', (string) $data[$field])) {
                throw ValidationException::withMessages([$field => 'Pick a colour.']);
            }
        }
        if ($digit !== null && ! preg_match('/^[1-9]$/', $digit)) {
            throw ValidationException::withMessages(['code_digit' => 'Use one digit from 1 to 9.']);
        }
        if ($digit !== null && ($data['is_active'] ?? true) && MenuCategory::query()
            ->where('code_digit', $digit)->where('is_active', true)
            ->when($category->exists, fn ($q) => $q->whereKeyNot($category->getKey()))
            ->exists()) {
            throw ValidationException::withMessages(['code_digit' => "Another category already uses {$digit}xx codes."]);
        }

        return DB::transaction(function () use ($category, $data, $digit, $by): MenuCategory {
            $category->fill([...Arr::only($data, ['name', 'colour_light', 'colour_dark', 'sort', 'is_active']), 'code_digit' => $digit]);
            $category->forceFill(['updated_by' => $by->getKey(), 'origin' => 'edge']);
            $isNew = ! $category->exists;
            $category->save();

            activity('menu')->performedOn($category)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['changes' => Arr::except($category->getChanges(), ['updated_at', 'updated_by'])])
                ->log("Category {$category->name} ".($isNew ? 'added' : 'changed'));

            $this->publish->handle();

            return $category;
        });
    }
}
