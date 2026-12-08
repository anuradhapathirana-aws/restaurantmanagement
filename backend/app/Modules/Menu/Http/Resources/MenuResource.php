<?php

namespace App\Modules\Menu\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * GET /api/menu: the outlet's menu as MenuForTerminal builds it (categories, Popular,
 * stations, dishes with their prices per order type, option groups, buffet sessions, tax rates).
 *
 * @property array<string, mixed> $resource
 */
final class MenuResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
