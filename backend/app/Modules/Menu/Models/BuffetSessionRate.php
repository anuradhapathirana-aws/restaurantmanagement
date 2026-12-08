<?php

namespace App\Modules\Menu\Models;

use App\Core\Models\CoreModel;
use App\Modules\Menu\Enums\GuestKind;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Which cover dish an adult or a child of a buffet session is sold as. A link row: changed in
 * place, never soft-deleted.
 *
 * @property string $buffet_session_id
 * @property GuestKind $guest_kind
 * @property string $menu_item_id
 */
class BuffetSessionRate extends CoreModel
{
    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['guest_kind' => GuestKind::class];
    }

    /** @return BelongsTo<MenuItem, $this> */
    public function menuItem(): BelongsTo
    {
        return $this->belongsTo(MenuItem::class);
    }
}
