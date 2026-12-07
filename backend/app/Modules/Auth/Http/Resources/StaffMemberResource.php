<?php

namespace App\Modules\Auth\Http\Resources;

use App\Models\User;
use App\Modules\Auth\StaffDirectory;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A staff member as the POS shows them: tile, PIN step, rail avatar.
 * Roles must be loaded (posRole).
 *
 * @property User $resource
 */
final class StaffMemberResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $user = $this->resource;
        $role = $user->posRole();

        return [
            'id' => $user->getKey(),
            'name' => $user->name,
            'short' => $user->shortName(),
            'role' => $role,
            'role_label' => $role === null ? null : User::ROLE_LABELS[$role],
            'photo_url' => StaffDirectory::photoUrl($user),
            // The PIN pad checks the PIN once this many digits are typed (null: the setting).
            'pin_length' => $user->pin_length,
        ];
    }
}
