<?php

namespace App\Core\Licensing;

use Carbon\CarbonImmutable;

/**
 * The signed licence of this installation: what the client has bought.
 * Created only by LicenceVerifier after the signature has been checked.
 */
final readonly class Licence
{
    /**
     * @param  list<string>  $modules  optional modules the client has paid for, e.g. ['Tables', 'Rooms', 'Kds']
     */
    public function __construct(
        public string $installationId,
        public string $client,
        public string $edition,
        public array $modules,
        public int $terminals,
        public ?CarbonImmutable $supportUntil,
        public CarbonImmutable $issuedAt,
    ) {}

    public function includes(string $module): bool
    {
        return in_array($module, $this->modules, true);
    }

    /** Support ended: the system keeps working, only updates stop (installation-profile §3). */
    public function supportEnded(?CarbonImmutable $now = null): bool
    {
        return $this->supportUntil !== null && $this->supportUntil->endOfDay()->isBefore($now ?? CarbonImmutable::now());
    }
}
