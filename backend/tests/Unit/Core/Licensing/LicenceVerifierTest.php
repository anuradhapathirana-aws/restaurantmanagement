<?php

use App\Core\Licensing\LicenceState;
use App\Core\Licensing\LicenceVerifier;

/**
 * @param  array<string, mixed>  $licence
 * @return array{path: string, public: string}
 */
function signedLicenceFile(array $licence, ?string $signWith = null): array
{
    $keypair = sodium_crypto_sign_keypair();
    $payload = base64_encode((string) json_encode($licence));
    $signature = sodium_crypto_sign_detached($payload, $signWith ?? sodium_crypto_sign_secretkey($keypair));

    $path = tempnam(sys_get_temp_dir(), 'licence');
    file_put_contents($path, json_encode(['payload' => $payload, 'signature' => base64_encode($signature)]));

    return ['path' => $path, 'public' => base64_encode(sodium_crypto_sign_publickey($keypair))];
}

function sampleLicence(): array
{
    return [
        'installation_id' => '01JTEST0000000000000000000',
        'client' => 'Lavinia Bay Beach Hotel',
        'edition' => 'restaurant',
        'modules' => ['Tables', 'Kds'],
        'terminals' => 3,
        'support_until' => '2027-12-31',
        'issued_at' => '2026-12-06T10:00:00+05:30',
    ];
}

it('accepts a licence signed with the configured key', function (): void {
    ['path' => $path, 'public' => $public] = signedLicenceFile(sampleLicence());

    $check = (new LicenceVerifier($path, $public))->check();

    expect($check->state)->toBe(LicenceState::Valid)
        ->and($check->licence->client)->toBe('Lavinia Bay Beach Hotel')
        ->and($check->licence->includes('Tables'))->toBeTrue()
        ->and($check->licence->includes('Rooms'))->toBeFalse()
        ->and($check->licence->terminals)->toBe(3);
});

it('reports a missing licence file as missing', function (): void {
    $check = (new LicenceVerifier(sys_get_temp_dir().'/no-such-licence.json', null))->check();

    expect($check->state)->toBe(LicenceState::Missing);
});

it('rejects a licence whose content was changed after signing', function (): void {
    ['path' => $path, 'public' => $public] = signedLicenceFile(sampleLicence());
    $file = json_decode((string) file_get_contents($path), true);
    $file['payload'] = base64_encode((string) json_encode([...sampleLicence(), 'modules' => ['Tables', 'Kds', 'Rooms']]));
    file_put_contents($path, json_encode($file));

    expect((new LicenceVerifier($path, $public))->check()->state)->toBe(LicenceState::Invalid);
});

it('rejects a licence signed by another key', function (): void {
    $otherKey = sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair());
    ['path' => $path, 'public' => $public] = signedLicenceFile(sampleLicence(), $otherKey);

    expect((new LicenceVerifier($path, $public))->check()->state)->toBe(LicenceState::Invalid);
});

it('rejects any licence when no public key is configured', function (?string $key): void {
    ['path' => $path] = signedLicenceFile(sampleLicence());

    expect((new LicenceVerifier($path, $key))->check()->state)->toBe(LicenceState::Invalid);
})->with([null, 'not-base64!', 'c2hvcnQ=']);

it('rejects a file that is not a licence', function (): void {
    $path = tempnam(sys_get_temp_dir(), 'licence');
    file_put_contents($path, 'hello');
    ['public' => $public] = signedLicenceFile(sampleLicence());

    expect((new LicenceVerifier($path, $public))->check()->state)->toBe(LicenceState::Invalid);
});
