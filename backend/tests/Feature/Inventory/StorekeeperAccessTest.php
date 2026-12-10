<?php

use App\Core\Filament\Pages\Dashboard;
use App\Core\Licensing\Modules;
use App\Models\User;
use Database\Seeders\CoreSeeder;
use Database\Seeders\InventorySeeder;
use Database\Seeders\MenuSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Filament\Facades\Filament;

beforeEach(function (): void {
    $this->seed([RolesAndPermissionsSeeder::class, CoreSeeder::class, MenuSeeder::class, InventorySeeder::class]);
});

it('lets the storekeeper into the Inventory screens', function (): void {
    signInAs('storekeeper');

    foreach (['/admin/stock-items', '/admin/stock-items/create', '/admin/stock-locations', '/admin/stock-categories', '/admin/units', '/admin/departments', '/admin/suppliers'] as $url) {
        $this->get($url)->assertOk();
    }
});

it('keeps the storekeeper out of every admin screen outside Inventory', function (): void {
    signInAs('storekeeper');
    $panel = Filament::getPanel('admin');
    $outside = fn (string $class): bool => ! str_starts_with($class, 'App\\Modules\\Inventory\\');

    $urls = [];
    foreach (array_filter($panel->getResources(), $outside) as $resource) {
        $urls[] = $resource::getUrl('index', panel: 'admin');
    }
    foreach (array_filter($panel->getPages(), $outside) as $page) {
        if ($page !== Dashboard::class) {
            $urls[] = $page::getUrl(panel: 'admin');
        }
    }

    expect($urls)->not->toBeEmpty();
    foreach ($urls as $url) {
        expect($this->get($url)->status())->toBe(403, "Storekeeper reached {$url}");
    }
});

it('sends the storekeeper from the dashboard to their first screen', function (): void {
    signInAs('storekeeper');

    $this->get('/admin')->assertRedirectContains('/admin/stock-items');
});

it('keeps a manager on the dashboard and in the Inventory screens', function (): void {
    signInAs('manager');

    $this->get('/admin')->assertOk();
    $this->get('/admin/stock-items')->assertOk();
});

it('keeps cashiers and waiters out of Inventory', function (string $role): void {
    signInAs($role);

    $this->get('/admin/stock-items')->assertForbidden();
})->with(['cashier', 'waiter']);

it('lets a storekeeper into the admin panel only while Inventory is on', function (): void {
    (new RolesAndPermissionsSeeder)->run();
    $storekeeper = User::factory()->create();
    $storekeeper->assignRole('storekeeper');
    $panel = Filament::getPanel('admin');

    expect($storekeeper->canAccessPanel($panel))->toBeTrue();

    config(['pos.modules.Inventory' => false]);
    app()->forgetInstance(Modules::class);

    expect($storekeeper->canAccessPanel($panel))->toBeFalse();
});
