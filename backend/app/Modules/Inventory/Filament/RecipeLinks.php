<?php

namespace App\Modules\Inventory\Filament;

use App\Modules\Inventory\Actions\SaveRecipe;
use App\Modules\Inventory\Filament\Resources\Recipes\RecipeOwners;
use App\Modules\Inventory\Filament\Resources\Recipes\RecipeResource;
use App\Modules\Menu\Enums\MenuItemKind;
use App\Modules\Menu\Models\MenuItem;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;

/**
 * Buttons on the Menu screens (while Inventory is on, for people with `inventory.recipes`) that
 * open the Recipes screen: a dish's own recipe (or a new one for it), and the options' recipes.
 */
final class RecipeLinks
{
    /** Admin → Menu → Dishes, edit page: **Recipe**. Not for bought-in items or buffet covers. */
    public static function dish(MenuItem $item): Action
    {
        return Action::make('recipe')
            ->label('Recipe')
            ->icon(Heroicon::OutlinedBookOpen)
            ->color('gray')
            ->visible(fn (): bool => RecipeResource::canViewAny() && ! in_array($item->kind, [MenuItemKind::Retail, MenuItemKind::BuffetCover], true))
            ->url(function () use ($item): string {
                $recipe = SaveRecipe::activeRecipe($item);

                return $recipe !== null
                    ? RecipeResource::getUrl('edit', ['record' => $recipe])
                    : RecipeResource::getUrl('create', ['owner_type' => RecipeOwners::DISH, 'owner_id' => $item->getKey()]);
            });
    }

    /** Admin → Menu → Option groups, each row: **Recipes**, the list of option recipes. */
    public static function options(): Action
    {
        return Action::make('recipes')
            ->label('Recipes')
            ->icon(Heroicon::OutlinedBookOpen)
            ->visible(fn (): bool => RecipeResource::canViewAny())
            ->url(fn (): string => RecipeResource::getUrl('index', ['filters' => ['recipeable_type' => ['value' => RecipeOwners::OPTION]]]));
    }
}
