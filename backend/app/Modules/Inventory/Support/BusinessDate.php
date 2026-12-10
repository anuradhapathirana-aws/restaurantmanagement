<?php

namespace App\Modules\Inventory\Support;

use App\Core\Settings\SettingsRepository;
use Carbon\CarbonInterface;

/**
 * The business day a moment belongs to: before business.business_day_cutoff (04:00) it still
 * counts for the day before, so a sale at 01:30 falls on the evening's date.
 */
final class BusinessDate
{
    public function __construct(private readonly SettingsRepository $settings) {}

    public function of(CarbonInterface $moment): string
    {
        $local = $moment->copy()->setTimezone((string) config('app.timezone'));
        $cutoff = (string) $this->settings->for()->string('business.business_day_cutoff');

        return ($local->format('H:i') < $cutoff ? $local->subDay() : $local)->toDateString();
    }
}
