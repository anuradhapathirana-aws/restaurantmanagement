<?php

namespace App\Modules\Orders\Models;

use App\Core\Models\BaseModel;
use Carbon\CarbonInterface;

/**
 * A guest saved with their agreement (guest_privacy = saved, F3). Looked up by phone_normalized.
 *
 * @property string $name
 * @property string|null $phone
 * @property string|null $phone_normalized
 * @property string|null $address
 * @property CarbonInterface|null $anonymised_at
 */
class Customer extends BaseModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'marketing_consent' => 'boolean',
            'consent_at' => 'datetime',
            'anonymised_at' => 'datetime',
        ];
    }
}
