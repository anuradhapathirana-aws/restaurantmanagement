<?php

namespace App\Modules\Orders\Http\Resources;

use App\Modules\Orders\Models\Customer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A saved guest for the "Saved guest: {name}." hint (spec §3.1): the name and address only,
 * never the id, phone or email.
 *
 * @mixin Customer
 */
final class SavedGuestResource extends JsonResource
{
    /** @return array{name: string, address: string|null} */
    public function toArray(Request $request): array
    {
        return [
            'name' => $this->name,
            'address' => $this->address,
        ];
    }
}
