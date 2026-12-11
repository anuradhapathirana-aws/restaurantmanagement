<?php

namespace App\Modules\Inventory\Enums;

/**
 * What a void reason does to the stock of a sent line that is not a bought-in item
 * (`reasons.stock_action`, inventory-plan §6): back to stock, or written off (it was made).
 * A reason without one writes it off (F15 D2).
 */
enum StockAction: string
{
    case Return = 'return';
    case Waste = 'waste';
}
