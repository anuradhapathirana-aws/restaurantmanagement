<?php

namespace App\Core\Licensing;

/**
 * Which optional modules run on this installation (installation-profile §5).
 *
 * A module runs only when its .env flag (config pos.modules) is on AND the licence
 * includes it, so editing .env can't switch on a module that wasn't bought.
 * Modules not listed in pos.modules are core and always on.
 *
 * Use Modules::enabled('Tables'). Never check a client's name.
 */
final class Modules
{
    /**
     * @param  array<string, bool>  $flags  config('pos.modules')
     */
    public function __construct(
        private readonly array $flags,
        private readonly LicenceCheck $licence,
        private readonly bool $allowUnlicensed,
    ) {}

    public static function enabled(string $module): bool
    {
        return app(self::class)->isEnabled($module);
    }

    public function isEnabled(string $module): bool
    {
        if (! array_key_exists($module, $this->flags)) {
            return true;
        }

        if (! $this->flags[$module]) {
            return false;
        }

        if ($this->licence->isValid()) {
            return $this->licence->licence->includes($module);
        }

        return $this->licence->state === LicenceState::Missing && $this->allowUnlicensed;
    }

    /**
     * Every optional module with its state, keyed in lower case for the POS
     * (GET /api/terminal/config: {tables: true, rooms: false, ...}).
     *
     * @return array<string, bool>
     */
    public function optional(): array
    {
        $modules = [];
        foreach (array_keys($this->flags) as $module) {
            $modules[strtolower($module)] = $this->isEnabled($module);
        }

        return $modules;
    }

    public function licence(): LicenceCheck
    {
        return $this->licence;
    }
}
