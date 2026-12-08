<?php

namespace App\Modules\Menu\Actions;

use App\Models\User;
use App\Modules\Menu\Enums\ModifierSelection;
use App\Modules\Menu\Models\Modifier;
use App\Modules\Menu\Models\ModifierGroup;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Admin → Menu → Option groups: the group and its options, saved together.
 * - An option left out of the list is switched off, never deleted (old bills name it).
 * - A price change on an option is a price change: logged with old and new.
 *
 * @phpstan-type OptionRow array{id?: ?string, name: string, price_delta: string|int|float|null, is_default?: bool, is_active?: bool}
 */
final class SaveModifierGroup
{
    public function __construct(private readonly PublishMenuChange $publish) {}

    /**
     * @param  array{name: string, selection: string|ModifierSelection, min_select?: ?int, max_select?: ?int, sort?: int, is_active?: bool, modifiers: list<OptionRow>}  $data
     *
     * @throws ValidationException
     */
    public function handle(?ModifierGroup $group, array $data, User $by): ModifierGroup
    {
        $group ??= new ModifierGroup;
        $selection = $data['selection'] instanceof ModifierSelection ? $data['selection'] : ModifierSelection::from($data['selection']);
        $rows = array_values(array_filter($data['modifiers'], fn (array $row): bool => trim($row['name']) !== ''));

        if ($rows === []) {
            throw ValidationException::withMessages(['modifiers' => 'Add at least one option.']);
        }
        $min = $selection === ModifierSelection::Single ? 1 : (int) ($data['min_select'] ?? 0);
        $max = $selection === ModifierSelection::Single ? 1 : ($data['max_select'] ?? null);
        if ($max !== null && $max < $min) {
            throw ValidationException::withMessages(['max_select' => 'The most choices can\'t be less than the fewest.']);
        }
        $deltas = [];
        foreach ($rows as $i => $row) {
            try {
                $deltas[$i] = (string) BigDecimal::of((string) ($row['price_delta'] ?? '0'))->toScale(2);
            } catch (MathException) {
                throw ValidationException::withMessages(["modifiers.{$i}.price_delta" => 'Enter a price change such as 350 or -150.']);
            }
        }

        return DB::transaction(function () use ($group, $data, $selection, $min, $max, $rows, $deltas, $by): ModifierGroup {
            $group->fill([...Arr::only($data, ['name', 'sort', 'is_active']), 'selection' => $selection, 'min_select' => $min, 'max_select' => $max]);
            $group->forceFill(['updated_by' => $by->getKey(), 'origin' => 'edge']);
            $isNew = ! $group->exists;
            $group->save();

            $existing = $group->modifiers()->get()->keyBy('id');
            $kept = [];
            $priceChanges = [];
            foreach ($rows as $i => $row) {
                $modifier = isset($row['id']) && $existing->has($row['id']) ? $existing->get($row['id']) : new Modifier(['modifier_group_id' => $group->getKey()]);
                $oldDelta = $modifier->exists ? $modifier->price_delta : null;
                $modifier->fill([
                    'name' => trim($row['name']),
                    'price_delta' => $deltas[$i],
                    'is_default' => (bool) ($row['is_default'] ?? false),
                    'is_active' => (bool) ($row['is_active'] ?? true),
                    'sort' => $i,
                ]);
                $modifier->forceFill(['updated_by' => $by->getKey(), 'origin' => 'edge'])->save();
                $kept[] = $modifier->getKey();
                if ($oldDelta !== null && $oldDelta !== $modifier->price_delta) {
                    $priceChanges[] = ['option' => $modifier->name, 'old' => $oldDelta, 'new' => $modifier->price_delta];
                }
            }
            $group->modifiers()->whereNotIn('id', $kept)->where('is_active', true)->update(['is_active' => false]);

            activity('menu')->performedOn($group)->causedBy($by)->event($isNew ? 'created' : 'updated')
                ->withProperties(['changes' => Arr::except($group->getChanges(), ['updated_at', 'updated_by']), 'price_changes' => $priceChanges])
                ->log("Option group {$group->name} ".($isNew ? 'added' : 'changed'));

            $this->publish->handle();

            return $group;
        });
    }
}
