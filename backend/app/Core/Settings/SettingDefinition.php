<?php

namespace App\Core\Settings;

use App\Core\Enums\SettingScope;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * One setting, declared once in code (configuration-plan §3).
 *
 * The default is the prototype's value, so an empty `settings` table behaves like the
 * approved prototype. Money and decimal values are normalised to strings with 2 decimals,
 * never floats.
 */
final readonly class SettingDefinition
{
    /**
     * @param  list<SettingScope>  $scopes  where a value may be stored
     * @param  list<string|int>|null  $options  allowed values (enum, or a fixed list of ints / money)
     * @param  bool  $image  a String holding the path of an uploaded image on the public disk (admin shows an upload)
     * @param  array<string|int, string>  $optionLabels  how the admin panel names each option; missing ones are derived from the value
     */
    public function __construct(
        public string $group,
        public string $key,
        public SettingType $type,
        public mixed $default,
        public array $scopes,
        public string $label,
        public SettingVisibility $visibility = SettingVisibility::Pos,
        public ?array $options = null,
        public int|float|null $min = null,
        public int|float|null $max = null,
        public ?SettingType $itemType = null,
        public bool $nullable = false,
        public ?string $help = null,
        public bool $image = false,
        public array $optionLabels = [],
    ) {}

    /** @return array<string|int, string> option value => label, for the admin panel */
    public function optionsWithLabels(): array
    {
        $labels = [];
        foreach ($this->options ?? [] as $option) {
            $labels[$option] = $this->optionLabels[$option] ?? ucfirst(str_replace('_', ' ', (string) $option));
        }

        return $labels;
    }

    public function fullKey(): string
    {
        return "{$this->group}.{$this->key}";
    }

    public function allows(SettingScope $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }

    public function isSentToTerminals(): bool
    {
        return $this->visibility === SettingVisibility::Pos;
    }

    /**
     * Check a value against this definition and return it in its stored form.
     *
     * @throws ValidationException
     */
    public function normalize(mixed $value): mixed
    {
        if ($value === null) {
            if ($this->nullable) {
                return null;
            }
            $this->fail('A value is required.');
        }

        if ($this->type === SettingType::List) {
            if (! is_array($value) || ! array_is_list($value)) {
                $this->fail('Must be a list.');
            }

            return array_map(fn (mixed $item): mixed => $this->normalizeScalar($this->itemType ?? SettingType::String, $item), $value);
        }

        $normalized = $this->normalizeScalar($this->type, $value);

        if ($this->options !== null && ! in_array($normalized, $this->options, true)) {
            $this->fail('Must be one of: '.implode(', ', array_map('strval', $this->options)).'.');
        }

        return $normalized;
    }

    private function normalizeScalar(SettingType $type, mixed $value): mixed
    {
        return match ($type) {
            SettingType::Int => $this->normalizeInt($value),
            SettingType::Decimal, SettingType::Money => $this->normalizeDecimal($value),
            SettingType::Bool => is_bool($value) ? $value : $this->fail('Must be on or off.'),
            SettingType::String, SettingType::Enum => is_string($value) && mb_strlen($value) <= 1000
                ? $value : $this->fail('Must be text.'),
            SettingType::Time => is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $value) === 1
                ? $value : $this->fail('Must be a time like 20:00.'),
            SettingType::List => $this->fail('Lists can\'t be nested.'),
        };
    }

    private function normalizeInt(mixed $value): int
    {
        if (is_string($value) && preg_match('/^-?\d+$/', $value) === 1) {
            $value = (int) $value;
        }
        if (! is_int($value)) {
            $this->fail('Must be a whole number.');
        }
        $this->checkRange($value);

        return $value;
    }

    private function normalizeDecimal(mixed $value): string
    {
        if (! is_int($value) && ! is_string($value)) {
            $this->fail('Must be a number, sent as text (no floats).');
        }

        try {
            $decimal = BigDecimal::of($value)->toScale(2, RoundingMode::Unnecessary);
        } catch (MathException) {
            $this->fail('Must be a number with at most 2 decimals.');
        }

        if ($this->min !== null && $decimal->isLessThan((string) $this->min)) {
            $this->fail("Must be at least {$this->min}.");
        }
        if ($this->max !== null && $decimal->isGreaterThan((string) $this->max)) {
            $this->fail("Must be at most {$this->max}.");
        }

        return (string) $decimal;
    }

    private function checkRange(int $value): void
    {
        if ($this->min !== null && $value < $this->min) {
            $this->fail("Must be at least {$this->min}.");
        }
        if ($this->max !== null && $value > $this->max) {
            $this->fail("Must be at most {$this->max}.");
        }
    }

    /** @throws ValidationException */
    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['value' => "{$this->label}: {$message}"]);
    }
}
