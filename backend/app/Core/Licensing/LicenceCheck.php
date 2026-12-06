<?php

namespace App\Core\Licensing;

/**
 * The result of checking the licence file. Never throws: a broken licence must not stop
 * the POS during service (installation-profile §3), it only switches optional modules off.
 */
final readonly class LicenceCheck
{
    public function __construct(
        public LicenceState $state,
        public ?Licence $licence = null,
        public ?string $problem = null,
    ) {}

    public function isValid(): bool
    {
        return $this->state === LicenceState::Valid && $this->licence !== null;
    }
}
