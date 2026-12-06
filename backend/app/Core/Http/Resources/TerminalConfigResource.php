<?php

namespace App\Core\Http\Resources;

use App\Core\Catalog\CatalogVersions;
use App\Core\Enums\OrderType;
use App\Core\Licensing\Modules;
use App\Core\Models\OutletOrderType;
use App\Core\Models\Terminal;
use App\Core\Settings\SettingsRepository;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * GET /api/terminal/config: everything a terminal caches in its local database
 * before it shows a screen. Only settings visible to terminals are sent.
 *
 * @property Terminal $resource
 */
final class TerminalConfigResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $terminal = $this->resource;
        $outlet = $terminal->outlet;
        $settings = app(SettingsRepository::class)->for($terminal);
        $modules = app(Modules::class);

        $orderTypes = $outlet->orderTypes
            ->filter(fn (OutletOrderType $type): bool => $type->is_enabled
                && ($type->order_type !== OrderType::RoomService || $modules->isEnabled('Rooms')))
            ->values()
            ->map(fn (OutletOrderType $type): array => [
                'type' => $type->order_type->value,
                'label' => $type->order_type->getLabel(),
                'service_charge_rate' => $type->service_charge_rate,
            ]);

        return [
            'terminal' => [
                'id' => $terminal->getKey(),
                'code' => $terminal->code,
                'name' => $terminal->name,
                'kind' => $terminal->kind->value,
                'bill_prefix' => $terminal->bill_prefix,
                'ticket_prefix' => $terminal->ticket_prefix,
                'has_cash_drawer' => $terminal->has_cash_drawer,
            ],
            'outlet' => [
                'id' => $outlet->getKey(),
                'code' => $outlet->code,
                'name' => $outlet->name,
                'order_types' => $orderTypes,
            ],
            'installation' => [
                'edition' => config('pos.edition'),
                'install_type' => config('pos.install_type'),
                'modules' => $modules->optional(),
            ],
            'branding' => [
                'name' => $settings->string('business.name'),
                'emblem_url' => $this->publicUrl($settings->string('business.logo_emblem')),
                'logo_url' => $this->publicUrl($settings->string('business.logo_full')),
            ],
            'settings' => [
                'version' => $settings->version,
                'values' => $settings->forTerminals(),
            ],
            'catalog_versions' => app(CatalogVersions::class)->forOutlet((string) $outlet->getKey()),
            'server_time' => now()->toIso8601String(),
        ];
    }

    private function publicUrl(?string $path): ?string
    {
        return $path === null ? null : Storage::disk('public')->url($path);
    }
}
