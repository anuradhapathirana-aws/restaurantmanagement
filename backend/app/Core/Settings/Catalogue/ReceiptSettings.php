<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

final class ReceiptSettings extends SettingGroup
{
    public function name(): string
    {
        return 'receipts';
    }

    public function label(): string
    {
        return 'Receipts';
    }

    public function managerEditable(): bool
    {
        return true;
    }

    protected function settings(): array
    {
        return [
            $this->define('header_lines', T::List, [], self::ot(), 'Extra header lines', itemType: T::String),
            $this->define('footer', T::String, 'Thank you. Come again!', self::ot(), 'Footer'),
            $this->define('show_logo', T::Bool, true, self::ot(), 'Print the logo'),
            $this->define('auto_print', T::Bool, true, self::ot(), 'Print the receipt after payment'),
            $this->define('copies', T::Int, 1, self::ot(), 'Copies', min: 0, max: 5),
        ];
    }
}
