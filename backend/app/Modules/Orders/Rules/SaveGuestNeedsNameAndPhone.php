<?php

namespace App\Modules\Orders\Rules;

use App\Modules\Orders\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\DataAwareRule;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Arr;

/** Save to guest list needs a name and a phone (spec §3.1: the chip is disabled without them). */
final class SaveGuestNeedsNameAndPhone implements DataAwareRule, ValidationRule
{
    /** @var array<string, mixed> */
    private array $data = [];

    public function __construct(private readonly int $countryCode, private readonly string $prefix = '') {}

    /** @param array<string, mixed> $data */
    public function setData(array $data): static
    {
        $this->data = $data;

        return $this;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
            return;
        }

        $name = Arr::get($this->data, $this->prefix.'customer_name');
        $phone = Arr::get($this->data, $this->prefix.'customer_phone');

        if (! is_string($name) || trim($name) === '' || PhoneNumber::normalize(is_string($phone) ? $phone : null, $this->countryCode) === null) {
            $fail('Enter a name and phone first.');
        }
    }
}
