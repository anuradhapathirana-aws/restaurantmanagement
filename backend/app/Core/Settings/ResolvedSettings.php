<?php

namespace App\Core\Settings;

use App\Core\Enums\SettingScope;

/**
 * The settings of one terminal, outlet or the whole installation, resolved:
 * terminal value → outlet value → installation value → default in code.
 */
final class ResolvedSettings
{
    /** The order in which stored values are looked up. */
    private const LOOKUP = [SettingScope::Terminal, SettingScope::Outlet, SettingScope::Global];

    /**
     * @param  array<string, array<string, mixed>>  $stored  scope value => [full key => value], for this target only
     */
    public function __construct(
        private readonly SettingsCatalogue $catalogue,
        private readonly array $stored,
        public readonly int $version = 0,
    ) {}

    public function get(string $fullKey): mixed
    {
        $definition = $this->catalogue->definition($fullKey);
        $scope = $this->source($fullKey);

        return $scope === null ? $definition->default : $this->stored[$scope->value][$fullKey];
    }

    /** Where the value comes from; null = the default in code. */
    public function source(string $fullKey): ?SettingScope
    {
        $definition = $this->catalogue->definition($fullKey);
        foreach (self::LOOKUP as $scope) {
            if ($definition->allows($scope) && array_key_exists($fullKey, $this->stored[$scope->value] ?? [])) {
                return $scope;
            }
        }

        return null;
    }

    public function int(string $fullKey): int
    {
        return (int) $this->get($fullKey);
    }

    public function bool(string $fullKey): bool
    {
        return (bool) $this->get($fullKey);
    }

    public function string(string $fullKey): ?string
    {
        $value = $this->get($fullKey);

        return $value === null ? null : (string) $value;
    }

    /** A money or decimal value as a string with 2 decimals, e.g. "10000.00". Never a float. */
    public function money(string $fullKey): string
    {
        return (string) $this->get($fullKey);
    }

    /** @return list<mixed> */
    public function list(string $fullKey): array
    {
        return (array) $this->get($fullKey);
    }

    /**
     * Every value terminals may see, keyed "group.key" (for GET /api/terminal/config).
     *
     * @return array<string, mixed>
     */
    public function forTerminals(): array
    {
        $values = [];
        foreach ($this->catalogue->definitions() as $fullKey => $definition) {
            if ($definition->isSentToTerminals()) {
                $values[$fullKey] = $this->get($fullKey);
            }
        }

        return $values;
    }
}
