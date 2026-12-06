<?php

namespace App\Core\Licensing;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Reads storage/app/licence.json and checks its Ed25519 signature offline.
 *
 * File format:
 *   {"payload": "<base64 of the licence JSON>", "signature": "<base64 Ed25519 signature of the payload string>"}
 *
 * The signature covers the base64 payload string exactly as stored, so no JSON
 * canonicalisation is needed. Licence JSON keys: installation_id, client, edition,
 * modules (list), terminals, support_until (Y-m-d or null), issued_at (ISO 8601).
 */
final class LicenceVerifier
{
    public function __construct(
        private readonly string $path,
        private readonly ?string $publicKey,
    ) {}

    public function check(): LicenceCheck
    {
        if (! is_file($this->path)) {
            return new LicenceCheck(LicenceState::Missing);
        }

        try {
            return $this->verify((string) file_get_contents($this->path));
        } catch (Throwable $e) {
            return $this->invalid('The licence file could not be read: '.$e->getMessage());
        }
    }

    private function verify(string $contents): LicenceCheck
    {
        $publicKey = base64_decode((string) $this->publicKey, true);
        if ($publicKey === false || strlen($publicKey) !== SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES) {
            return $this->invalid('No valid licence public key is configured (pos.licence.public_key).');
        }

        $file = json_decode($contents, true);
        if (! is_array($file) || ! is_string($file['payload'] ?? null) || ! is_string($file['signature'] ?? null)) {
            return $this->invalid('The licence file is not in the expected format.');
        }

        $signature = base64_decode($file['signature'], true);
        if ($signature === false || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
            || ! sodium_crypto_sign_verify_detached($signature, $file['payload'], $publicKey)) {
            return $this->invalid('The licence signature does not match. The file was changed or signed by another key.');
        }

        $data = json_decode((string) base64_decode($file['payload'], true), true);
        if (! is_array($data) || ! is_string($data['installation_id'] ?? null) || ! is_array($data['modules'] ?? null)) {
            return $this->invalid('The licence content is incomplete.');
        }

        return new LicenceCheck(LicenceState::Valid, new Licence(
            installationId: $data['installation_id'],
            client: (string) ($data['client'] ?? ''),
            edition: (string) ($data['edition'] ?? ''),
            modules: array_values(array_filter($data['modules'], 'is_string')),
            terminals: (int) ($data['terminals'] ?? 0),
            supportUntil: isset($data['support_until']) ? CarbonImmutable::parse((string) $data['support_until']) : null,
            issuedAt: CarbonImmutable::parse((string) ($data['issued_at'] ?? 'now')),
        ));
    }

    private function invalid(string $problem): LicenceCheck
    {
        return new LicenceCheck(LicenceState::Invalid, problem: $problem);
    }
}
