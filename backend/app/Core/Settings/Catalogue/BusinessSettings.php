<?php

namespace App\Core\Settings\Catalogue;

use App\Core\Settings\SettingGroup;
use App\Core\Settings\SettingType as T;

/** Name, address and logos: rail, sign-in, receipts (spec §0.5). The values are seeded per client. */
final class BusinessSettings extends SettingGroup
{
    public function name(): string
    {
        return 'business';
    }

    public function label(): string
    {
        return 'Business';
    }

    protected function settings(): array
    {
        return [
            $this->define('name', T::String, 'Restaurant POS', self::go(), 'Business name', help: 'Shown on the rail, the sign-in screen and receipts.'),
            $this->define('legal_name', T::String, null, self::g(), 'Legal name', nullable: true, help: 'Printed on receipts if set.'),
            $this->define('address', T::String, null, self::go(), 'Address', nullable: true, help: 'Printed on receipts.'),
            $this->define('phone', T::String, null, self::go(), 'Phone', nullable: true),
            $this->define('email', T::String, null, self::go(), 'Email', nullable: true),
            $this->define('tax_reg_no', T::String, null, self::g(), 'VAT registration no.', nullable: true, help: 'Printed on receipts.'),
            $this->define('business_day_cutoff', T::Time, '04:00', self::g(), 'Business day ends at', help: 'Sales before this time count for the previous day (reports, Z report).'),
            // Logos last: the two uploads sit side by side at the end of the Business tab.
            $this->define('logo_emblem', T::String, null, self::go(), 'Emblem logo', nullable: true, help: 'Rail, sign-in screen and the admin panel.', image: true),
            $this->define('logo_full', T::String, null, self::go(), 'Full logo', nullable: true, help: 'Bills, receipts and reports, printed in greyscale.', image: true),
            $this->define('login_background', T::String, null, self::go(), 'Sign-in photo', nullable: true, help: 'Fills the POS sign-in screen. A wide photo, about 1920 × 1080. Without one, the screen is plain.', image: true),
        ];
    }
}
