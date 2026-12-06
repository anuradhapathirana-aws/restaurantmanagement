<?php

namespace App\Core\Filament;

use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Field;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Support\Facades\Validator;
use Livewire\Component;

/**
 * Checks a form field as soon as the user leaves it (text) or picks a value (select, date),
 * with the field's own rules, messages and label, the same ones Save uses. The error shows
 * under the field at once and clears as soon as the value is fixed (CLAUDE.md, "Admin panel UI").
 *
 * It validates quietly: Filament's own validateOnly() would also scroll the page to the first
 * error, which is right on Save but makes the page jump while the user is still typing.
 */
final class LiveValidation
{
    /** @var list<class-string<Field>> */
    public const FIELDS = [TextInput::class, Textarea::class, Select::class, DateTimePicker::class];

    /**
     * Set on every form (AdminPanelProvider::boot()). Without it the browser's own check on
     * `required` / `maxlength` stops Save with its "Please fill out this field" bubble, so the
     * server never runs and our messages never show under the fields.
     *
     * @var array<string, bool>
     */
    public const NO_BROWSER_CHECKS = ['novalidate' => true];

    /**
     * Applied to every field type in FIELDS (AdminPanelProvider::boot()). A field with no rule
     * other than "nullable" (such as a table filter) stays as it is and costs no request.
     */
    public static function apply(Field $field): void
    {
        $field
            ->live(
                onBlur: $field instanceof TextInput || $field instanceof Textarea,
                condition: fn (Field $component): bool => self::rulesOf($component) !== [],
            )
            ->afterStateUpdated(fn (Field $component, Component $livewire) => self::check($component, $livewire));
    }

    public static function check(Field $field, Component $livewire): void
    {
        $rules = self::rulesOf($field);

        if ($rules === []) {
            return;
        }

        $messages = [];
        $attributes = [];
        $field->dehydrateValidationMessages($messages);
        $field->dehydrateValidationAttributes($attributes);

        $livewire->resetErrorBag(array_keys($rules));

        $errors = Validator::make($livewire->all(), $rules, $messages, $attributes)->errors();

        foreach ($errors->messages() as $statePath => $fieldErrors) {
            $livewire->addError($statePath, $fieldErrors[0]);
        }
    }

    /**
     * The field's rules keyed by state path, without the ones that never fail on their own.
     *
     * @return array<string, array<mixed>>
     */
    private static function rulesOf(Field $field): array
    {
        $rules = [];
        $field->dehydrateValidationRules($rules);

        return array_filter(
            array_map(fn (array $pathRules): array => array_values(array_filter($pathRules, fn (mixed $rule): bool => $rule !== 'nullable')), $rules),
            fn (array $pathRules): bool => $pathRules !== [],
        );
    }
}
