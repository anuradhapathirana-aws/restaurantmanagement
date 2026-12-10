<?php

namespace App\Modules\Inventory\Filament\Resources\Recipes\Pages;

use App\Modules\Inventory\Filament\Resources\Recipes\RecipeOwners;
use App\Modules\Inventory\Filament\StockDocumentForm;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\RecipeLine;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Support\StockLedger;
use App\Modules\Menu\Models\MenuItem;
use App\Modules\Menu\Models\Modifier;
use Brick\Math\BigDecimal;
use Illuminate\Validation\ValidationException;

/** Turns a recipe into the form's state, and the form back into SaveRecipe's data and owner. */
final class RecipeRows
{
    /** @return array<string, mixed> */
    public static function fromRecord(Recipe $recipe): array
    {
        $recipe->loadMissing('lines');

        return [
            'owner_type' => $recipe->recipeable_type,
            'owner_id' => $recipe->recipeable_id,
            'yield_qty' => StockLedger::trim($recipe->yield_qty),
            'yield_unit_id' => $recipe->yield_unit_id,
            'note' => $recipe->note,
            'lines' => $recipe->lines->map(fn (RecipeLine $line): array => [
                'stock_item_id' => $line->stock_item_id,
                'quantity' => StockLedger::trim($line->quantity),
                'unit_id' => $line->unit_id,
                'waste_percent' => BigDecimal::of($line->waste_percent)->isZero() ? null : rtrim(rtrim($line->waste_percent, '0'), '.'),
            ])->values()->all(),
        ];
    }

    /**
     * @throws ValidationException
     */
    public static function owner(?string $type, ?string $id): MenuItem|Modifier|StockItem
    {
        return RecipeOwners::find($type, $id)
            ?? throw ValidationException::withMessages(['owner_id' => 'Choose what the recipe is for.']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{yield_qty: ?string, yield_unit_id: ?string, note: ?string, lines: list<array{stock_item_id: string, quantity: string, unit_id: string, waste_percent: ?string}>}
     */
    public static function toAction(array $data): array
    {
        return [
            'yield_qty' => StockDocumentForm::blank($data['yield_qty'] ?? null),
            'yield_unit_id' => StockDocumentForm::blank($data['yield_unit_id'] ?? null),
            'note' => StockDocumentForm::blank($data['note'] ?? null),
            'lines' => array_values(array_map(fn (array $row): array => [
                'stock_item_id' => (string) ($row['stock_item_id'] ?? ''),
                'quantity' => (string) ($row['quantity'] ?? ''),
                'unit_id' => (string) ($row['unit_id'] ?? ''),
                'waste_percent' => StockDocumentForm::blank($row['waste_percent'] ?? null),
            ], (array) ($data['lines'] ?? []))),
        ];
    }
}
