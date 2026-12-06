<?php

use App\Core\Filament\Resources\Outlets\Pages\EditOutlet;
use App\Core\Filament\Resources\Terminals\Pages\ManageTerminals;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Livewire\Livewire;

/**
 * Admin forms check a field as soon as the user leaves it (App\Core\Filament\LiveValidation),
 * with the same rules and messages as Save, without scrolling the page. Forms carry `novalidate`,
 * so Save reaches the server and shows the same messages instead of the browser's bubble.
 */
it('shows a field error as soon as the value is entered, and clears it once fixed', function (): void {
    signInAs('admin');

    Livewire::test(ManageTerminals::class)
        ->mountAction('create')
        ->fillForm(['code' => 'pos 02!'])
        ->assertHasErrors(['mountedActions.0.data.code' => 'Use letters, digits and - only.'])
        ->assertHasNoErrors(['mountedActions.0.data.name'])
        ->assertNotDispatched('form-validation-error')
        ->fillForm(['code' => 'POS-02'])
        ->assertHasNoErrors(['mountedActions.0.data.code']);
});

it('leaves checks to the server on Save, so the messages show under the fields instead of a browser bubble', function (): void {
    signInAs('admin');
    $outlet = Outlet::factory()->create();

    Livewire::test(EditOutlet::class, ['record' => $outlet->getKey()])
        ->assertSeeHtml('novalidate');

    expect(CreateAction::make()->getExtraModalWindowAttributes())->toMatchArray(['novalidate' => true])
        ->and(Action::make('pair')->extraModalWindowAttributes(['data-x' => '1'], merge: true)->getExtraModalWindowAttributes())
        ->toMatchArray(['novalidate' => true, 'data-x' => '1']);
});

it('checks rules that need the database, such as a code already in use', function (): void {
    signInAs('admin');
    Terminal::factory()->create(['code' => 'POS-07']);

    Livewire::test(ManageTerminals::class)
        ->mountAction('create')
        ->fillForm(['code' => 'POS-07'])
        ->assertHasErrors(['mountedActions.0.data.code']);
});
