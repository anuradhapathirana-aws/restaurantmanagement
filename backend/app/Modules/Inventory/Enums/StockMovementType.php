<?php

namespace App\Modules\Inventory\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Why stock moved (schema.dbml `stock_movements.type`). The quantity on the row is signed;
 * the type only names the cause, for the stock card and the reports.
 */
enum StockMovementType: string implements HasColor, HasLabel
{
    case Opening = 'opening';
    case Purchase = 'purchase';
    case PurchaseReturn = 'purchase_return';
    case Sale = 'sale';
    case SaleReversal = 'sale_reversal';
    case TransferOut = 'transfer_out';
    case TransferIn = 'transfer_in';
    case TransferVariance = 'transfer_variance';
    case Waste = 'waste';
    case StaffMeal = 'staff_meal';
    case Damage = 'damage';
    case Correction = 'correction';
    case DepartmentIssue = 'department_issue';
    case CountVariance = 'count_variance';
    case ProductionOut = 'production_out';
    case ProductionIn = 'production_in';

    public function getLabel(): string
    {
        return match ($this) {
            self::Opening => 'Opening stock',
            self::Purchase => 'Received',
            self::PurchaseReturn => 'Returned to supplier',
            self::Sale => 'Sold',
            self::SaleReversal => 'Sale voided',
            self::TransferOut => 'Transfer out',
            self::TransferIn => 'Transfer in',
            self::TransferVariance => 'Transfer difference',
            self::Waste => 'Waste',
            self::StaffMeal => 'Staff meal',
            self::Damage => 'Damage',
            self::Correction => 'Correction',
            self::DepartmentIssue => 'Department issue',
            self::CountVariance => 'Count difference',
            self::ProductionOut => 'Used in production',
            self::ProductionIn => 'Produced',
        };
    }

    /** Stock in green, sales copper, waste red, other use amber, moves between places purple, the rest grey. */
    public function getColor(): string
    {
        return match ($this) {
            self::Opening, self::Purchase, self::TransferIn, self::ProductionIn, self::SaleReversal => 'success',
            self::Sale => 'primary',
            self::Waste, self::Damage, self::PurchaseReturn => 'danger',
            self::StaffMeal, self::DepartmentIssue, self::ProductionOut => 'warning',
            self::TransferOut => 'info',
            self::TransferVariance, self::Correction, self::CountVariance => 'gray',
        };
    }
}
