<?php

namespace App\Modules\Orders\Http\Requests;

use App\Core\Enums\OrderType;
use App\Core\Settings\SettingsRepository;
use App\Core\Terminals\CurrentTerminal;
use App\Modules\Auth\CurrentStaff;
use App\Modules\Orders\Rules\DiscountRules;
use App\Modules\Orders\Rules\OrderGuestRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/orders/send (spec §5, F5 D2). The terminal sends the order's id and its unsent lines,
 * each with an id made on the terminal, so a retry updates the same rows. Prices are never sent:
 * the server prices every line from its own menu. Buffet covers come from the counters, not as lines.
 */
final class SendOrderRequest extends FormRequest
{
    public const MAX_LINES = 200;

    public const MAX_QUANTITY = 999;

    public function authorize(): bool
    {
        return CurrentStaff::user($this)->can('orders.bill');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = $this->orderType();

        return [
            'order_id' => ['required', 'ulid'],
            'order_type' => ['required', Rule::enum(OrderType::class)],
            'note' => ['nullable', 'string', 'max:255'],
            'guest' => ['sometimes', 'array'],
            ...($type === null ? [] : OrderGuestRules::rules($type, $this->countryCode(), 'guest.')),
            'buffet' => [Rule::requiredIf($type === OrderType::Buffet), 'array'],
            'buffet.session_id' => [Rule::requiredIf($type === OrderType::Buffet), 'ulid'],
            'buffet.adults' => [Rule::requiredIf($type === OrderType::Buffet), 'integer', 'min:0', 'max:99'],
            'buffet.children' => [Rule::requiredIf($type === OrderType::Buffet), 'integer', 'min:0', 'max:99'],
            'lines' => ['present', 'array', 'max:'.self::MAX_LINES],
            'lines.*.id' => ['required', 'ulid', 'distinct'],
            'lines.*.menu_item_id' => ['required', 'ulid'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:'.self::MAX_QUANTITY],
            'lines.*.modifier_ids' => ['sometimes', 'array', 'max:20'],
            'lines.*.modifier_ids.*' => ['ulid', 'distinct'],
            'lines.*.note' => ['nullable', 'string', 'max:255'],
            // F9: discounts. A missing `discount` leaves the order's discount as it is; null removes it.
            'lines.*.discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100', 'decimal:0,2'],
            'lines.*.discount_approval_id' => ['nullable', 'ulid'],
            ...DiscountRules::order(),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        $type = $this->orderType();

        return $type === null ? [] : OrderGuestRules::messages($type, 'guest.');
    }

    public function orderType(): ?OrderType
    {
        return OrderType::tryFrom((string) $this->input('order_type'));
    }

    private function countryCode(): int
    {
        return app(SettingsRepository::class)->for(CurrentTerminal::of($this))->int('privacy.phone_country_code');
    }
}
