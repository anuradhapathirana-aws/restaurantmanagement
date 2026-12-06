<?php

use App\Core\Licensing\Licence;
use App\Core\Licensing\LicenceCheck;
use App\Core\Licensing\LicenceState;
use App\Core\Licensing\Modules;
use Carbon\CarbonImmutable;

function licensedFor(array $modules): LicenceCheck
{
    return new LicenceCheck(LicenceState::Valid, new Licence(
        installationId: '01JTEST0000000000000000000',
        client: 'Test hotel',
        edition: 'hotel',
        modules: $modules,
        terminals: 2,
        supportUntil: null,
        issuedAt: CarbonImmutable::now(),
    ));
}

it('keeps core modules on whatever the licence says', function (): void {
    $modules = new Modules(['Tables' => true], new LicenceCheck(LicenceState::Invalid), allowUnlicensed: false);

    expect($modules->isEnabled('Orders'))->toBeTrue()
        ->and($modules->isEnabled('Billing'))->toBeTrue();
});

it('runs an optional module only when its flag is on and the licence includes it', function (bool $flag, array $licensed, bool $expected): void {
    $modules = new Modules(['Rooms' => $flag], licensedFor($licensed), allowUnlicensed: true);

    expect($modules->isEnabled('Rooms'))->toBe($expected);
})->with([
    'flag on, licensed' => [true, ['Rooms'], true],
    'flag on, not licensed (edited .env)' => [true, ['Tables'], false],
    'flag off, licensed' => [false, ['Rooms'], false],
]);

it('switches optional modules off with an invalid licence, even in development', function (): void {
    $modules = new Modules(['Tables' => true], new LicenceCheck(LicenceState::Invalid), allowUnlicensed: true);

    expect($modules->isEnabled('Tables'))->toBeFalse();
});

it('allows optional modules without a licence file only where unlicensed use is allowed', function (bool $allow): void {
    $modules = new Modules(['Tables' => true], new LicenceCheck(LicenceState::Missing), allowUnlicensed: $allow);

    expect($modules->isEnabled('Tables'))->toBe($allow);
})->with(['development' => true, 'production' => false]);

it('lists optional modules in lower case for the POS', function (): void {
    $modules = new Modules(['Tables' => true, 'Rooms' => false, 'Kds' => true], licensedFor(['Tables']), allowUnlicensed: false);

    expect($modules->optional())->toBe(['tables' => true, 'rooms' => false, 'kds' => false]);
});

it('reports support as ended only after the last day', function (): void {
    $licence = new Licence('id', 'c', 'hotel', [], 1, CarbonImmutable::parse('2027-01-31'), CarbonImmutable::now());

    expect($licence->supportEnded(CarbonImmutable::parse('2027-01-31 23:00')))->toBeFalse()
        ->and($licence->supportEnded(CarbonImmutable::parse('2027-02-01 00:01')))->toBeTrue();
});
