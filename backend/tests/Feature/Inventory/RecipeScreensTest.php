<?php

use App\Modules\Billing\Actions\SaveReason;
use App\Modules\Billing\Filament\Resources\Reasons\Pages\ManageReasons;
use App\Modules\Billing\Models\Reason;
use App\Modules\Inventory\Actions\SaveRecipe;
use App\Modules\Inventory\Filament\Resources\Recipes\Pages\CreateRecipe;
use App\Modules\Inventory\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Modules\Inventory\Filament\Resources\Recipes\Pages\ListRecipes;
use App\Modules\Inventory\Filament\Resources\Recipes\RecipeOwners;
use App\Modules\Inventory\Filament\Resources\Recipes\RecipeResource;
use App\Modules\Inventory\Models\Recipe;
use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\Unit;
use App\Modules\Menu\Filament\Resources\Dishes\Pages\EditDish;
use App\Modules\Menu\Models\MenuItem;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\ReasonSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;

/* F15 Admin → Inventory → Recipes, with the seeded sample recipes (InventorySeeder). */
beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
    $this->kottu = MenuItem::query()->where('name', 'Chicken Kottu')->sole();
    $this->hoppers = MenuItem::query()->where('name', 'Egg Hoppers (2)')->sole();
    $this->egg = StockItem::query()->where('code', 'ING-EGG')->sole();
    $this->pcs = Unit::query()->where('code', 'pcs')->value('id');
});

it('is for managers, not the storekeeper', function (): void {
    signInAs('storekeeper');
    $this->get(RecipeResource::getUrl())->assertForbidden();

    signInAs('manager');
    $this->get(RecipeResource::getUrl())->assertOk()->assertSee('Chicken Kottu')->assertSee('Curry sauce');
});

it('lists each owner\'s latest version, without the bought-in items', function (): void {
    signInAs('manager');
    $first = SaveRecipe::activeRecipe($this->kottu);
    $second = app(SaveRecipe::class)->handle($this->kottu, ['lines' => [['stock_item_id' => $this->egg->id, 'quantity' => '1', 'unit_id' => $this->pcs]]], auth()->user());
    $water = Recipe::query()->where('recipeable_type', RecipeOwners::DISH)
        ->where('recipeable_id', MenuItem::query()->where('name', 'Bottled water (500 ml)')->value('id'))->sole();

    Livewire::test(ListRecipes::class)
        ->assertCanSeeTableRecords([$second])
        ->assertCanNotSeeTableRecords([$first, $water])
        ->filterTable('earlier_versions', true)
        ->assertCanSeeTableRecords([$first, $second]);
});

it('adds a first recipe for a dish, which then takes stock', function (): void {
    signInAs('manager');

    Livewire::test(CreateRecipe::class)
        ->fillForm([
            'owner_type' => RecipeOwners::DISH,
            'owner_id' => $this->hoppers->id,
            'lines' => [['stock_item_id' => $this->egg->id, 'quantity' => '2', 'unit_id' => $this->pcs, 'waste_percent' => null]],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $recipe = SaveRecipe::activeRecipe($this->hoppers);
    expect($recipe->lines->sole()->quantity)->toBe('2.000')
        ->and($this->hoppers->refresh()->track_stock)->toBeTrue();
});

it('saves a change as the next version and opens it', function (): void {
    signInAs('manager');
    $first = SaveRecipe::activeRecipe($this->kottu);

    Livewire::test(EditRecipe::class, ['record' => $first->getKey()])
        ->assertSchemaStateSet(['owner_id' => $this->kottu->id])
        ->fillForm(['lines' => [['stock_item_id' => $this->egg->id, 'quantity' => '1', 'unit_id' => $this->pcs, 'waste_percent' => null]]])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertRedirect(RecipeResource::getUrl('edit', ['record' => SaveRecipe::activeRecipe($this->kottu)]));

    expect(SaveRecipe::activeRecipe($this->kottu)->version)->toBe(2)
        ->and($first->refresh()->is_active)->toBeFalse();
});

it('shows a refused line under the ingredients and saves nothing', function (): void {
    signInAs('manager');
    $curry = StockItem::query()->where('code', 'PRP-CURRY')->sole();
    $first = SaveRecipe::activeRecipe($curry);

    Livewire::test(EditRecipe::class, ['record' => $first->getKey()])
        ->fillForm(['lines' => [['stock_item_id' => $curry->id, 'quantity' => '100', 'unit_id' => Unit::query()->where('code', 'ml')->value('id'), 'waste_percent' => null]]])
        ->call('save')
        ->assertHasErrors(['data.lines' => fn (array $rules, array $messages): bool => in_array('Line 1: Curry sauce can\'t go into its own recipe.', $messages, true)]);

    expect(SaveRecipe::activeRecipe($curry)->id)->toBe($first->id);
});

it('stops a dish taking stock', function (): void {
    signInAs('manager');

    Livewire::test(EditRecipe::class, ['record' => SaveRecipe::activeRecipe($this->kottu)->getKey()])
        ->callAction('stop')
        ->assertNotified('Its sales take no stock now.');

    expect(SaveRecipe::activeRecipe($this->kottu))->toBeNull()
        ->and($this->kottu->refresh()->track_stock)->toBeFalse();
});

it('saves what a void reason does to stock, and keeps it when the field is left out', function (): void {
    $admin = signInAs('admin');
    $this->seed(ReasonSeeder::class);
    $reason = Reason::query()->where('context', 'void_line')->where('label', 'Customer changed mind')->sole();

    Livewire::test(ManageReasons::class)
        ->callAction(TestAction::make('edit')->table($reason), data: ['stock_action' => 'return'])
        ->assertHasNoFormErrors();
    expect($reason->refresh()->stock_action)->toBe('return');

    app(SaveReason::class)->handle($reason, ['context' => 'void_line', 'label' => 'Changed mind'], $admin);
    expect($reason->refresh()->stock_action)->toBe('return');

    $discount = app(SaveReason::class)->handle(null, ['context' => 'discount', 'label' => 'Birthday', 'stock_action' => 'return'], $admin);
    expect($discount->stock_action)->toBeNull();
});

it('opens a dish\'s recipe, or a new one for it, from the Dish page', function (): void {
    signInAs('manager');

    Livewire::test(EditDish::class, ['record' => $this->kottu->getKey()])
        ->assertActionHasUrl('recipe', RecipeResource::getUrl('edit', ['record' => SaveRecipe::activeRecipe($this->kottu)]));
    Livewire::test(EditDish::class, ['record' => $this->hoppers->getKey()])
        ->assertActionHasUrl('recipe', RecipeResource::getUrl('create', ['owner_type' => RecipeOwners::DISH, 'owner_id' => $this->hoppers->id]));
    Livewire::test(EditDish::class, ['record' => MenuItem::query()->where('name', 'Bottled water (500 ml)')->value('id')])
        ->assertActionHidden('recipe');
});

it('fills in what a new recipe is for from the link', function (): void {
    signInAs('manager');

    Livewire::withQueryParams(['owner_type' => RecipeOwners::DISH, 'owner_id' => $this->hoppers->id])
        ->test(CreateRecipe::class)
        ->assertSchemaStateSet(['owner_type' => RecipeOwners::DISH, 'owner_id' => $this->hoppers->id]);
});
