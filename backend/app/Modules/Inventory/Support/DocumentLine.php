<?php

namespace App\Modules\Inventory\Support;

use App\Modules\Inventory\Models\StockItem;
use App\Modules\Inventory\Models\StockItemUnit;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Illuminate\Validation\ValidationException;

/**
 * Checks shared by the lines of every stock document: the item is a live stock item, the pack
 * belongs to it, and the quantity is a number. Refusals go under "lines" with the row's number.
 */
final class DocumentLine
{
    /** @throws ValidationException */
    public static function item(?string $stockItemId, int $row): StockItem
    {
        $item = $stockItemId === null ? null : StockItem::query()->with('baseUnit')->find($stockItemId);
        if ($item === null || ! $item->is_active) {
            throw self::refuse($row, 'choose an active stock item.');
        }

        return $item;
    }

    /**
     * The base units in one of the line's packs; 1 when the line is in the base unit itself.
     *
     * @throws ValidationException
     */
    public static function factor(StockItem $item, ?string $packId, int $row): BigDecimal
    {
        if ($packId === null || $packId === '') {
            return BigDecimal::one();
        }
        $pack = StockItemUnit::query()->whereKey($packId)->where('stock_item_id', $item->getKey())->first();
        if ($pack === null) {
            throw self::refuse($row, "that pack doesn't belong to {$item->name}.");
        }

        return BigDecimal::of($pack->factor_to_base);
    }

    /**
     * A quantity to 3 decimals; with $positive it must be above zero.
     *
     * @throws ValidationException
     */
    public static function quantity(mixed $value, int $row, bool $positive = true): BigDecimal
    {
        try {
            $quantity = BigDecimal::of(trim((string) $value) === '' ? '0' : trim((string) $value))->toScale(3, RoundingMode::HalfUp);
        } catch (MathException) {
            throw self::refuse($row, 'enter the quantity as a number.');
        }
        if ($positive ? ! $quantity->isPositive() : $quantity->isZero()) {
            throw self::refuse($row, $positive ? 'enter a quantity above zero.' : 'enter a quantity other than zero.');
        }

        return $quantity;
    }

    /**
     * A price or cost, 0 or more, to $scale decimals.
     *
     * @throws ValidationException
     */
    public static function money(mixed $value, int $row, string $what, int $scale = 4): BigDecimal
    {
        try {
            $amount = BigDecimal::of(trim((string) $value))->toScale($scale, RoundingMode::HalfUp);
        } catch (MathException) {
            throw self::refuse($row, "enter the {$what} as a number.");
        }
        if ($amount->isNegative()) {
            throw self::refuse($row, "the {$what} can't be below zero.");
        }

        return $amount;
    }

    /** @param  list<mixed>  $lines */
    public static function requireSome(array $lines): void
    {
        if ($lines === []) {
            throw ValidationException::withMessages(['lines' => 'Add at least one item.']);
        }
    }

    public static function refuse(int $row, string $message): ValidationException
    {
        return ValidationException::withMessages(['lines' => "Line {$row}: {$message}"]);
    }
}
