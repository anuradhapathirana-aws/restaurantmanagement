<?php

namespace App\Modules\Inventory\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;
use Filament\Support\Icons\Heroicon;

/**
 * Why an adjustment changes stock (inventory-plan §5). Opening stock only adds, at an entered
 * cost; waste, staff meal, damage and department issue only take out, at the average cost;
 * a correction does either.
 */
enum AdjustmentType: string implements HasColor, HasIcon, HasLabel
{
    case Opening = 'opening';
    case Waste = 'waste';
    case StaffMeal = 'staff_meal';
    case Damage = 'damage';
    case Correction = 'correction';
    case DepartmentIssue = 'department_issue';

    public function getLabel(): string
    {
        return match ($this) {
            self::Opening => 'Opening stock',
            self::Waste => 'Waste',
            self::StaffMeal => 'Staff meal',
            self::Damage => 'Damage',
            self::Correction => 'Correction',
            self::DepartmentIssue => 'Department issue',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Opening => 'success',
            self::Waste, self::Damage => 'danger',
            self::StaffMeal => 'warning',
            self::Correction => 'gray',
            self::DepartmentIssue => 'info',
        };
    }

    public function getIcon(): Heroicon
    {
        return match ($this) {
            self::Opening => Heroicon::OutlinedFlag,
            self::Waste => Heroicon::OutlinedTrash,
            self::StaffMeal => Heroicon::OutlinedUserGroup,
            self::Damage => Heroicon::OutlinedExclamationTriangle,
            self::Correction => Heroicon::OutlinedAdjustmentsHorizontal,
            self::DepartmentIssue => Heroicon::OutlinedBuildingOffice,
        };
    }

    public function movementType(): StockMovementType
    {
        return match ($this) {
            self::Opening => StockMovementType::Opening,
            self::Waste => StockMovementType::Waste,
            self::StaffMeal => StockMovementType::StaffMeal,
            self::Damage => StockMovementType::Damage,
            self::Correction => StockMovementType::Correction,
            self::DepartmentIssue => StockMovementType::DepartmentIssue,
        };
    }

    /** Stock only comes in (opening). */
    public function addsOnly(): bool
    {
        return $this === self::Opening;
    }

    /** Stock only goes out; the quantity is entered as a positive number and stored negative. */
    public function takesOutOnly(): bool
    {
        return ! in_array($this, [self::Opening, self::Correction], true);
    }
}
