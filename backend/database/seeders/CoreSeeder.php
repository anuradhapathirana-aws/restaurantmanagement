<?php

namespace Database\Seeders;

use App\Core\Enums\OrderType;
use App\Core\Enums\OutletKind;
use App\Core\Enums\PrinterConnection;
use App\Core\Enums\PrinterPurpose;
use App\Core\Enums\SettingScope;
use App\Core\Enums\TerminalKind;
use App\Core\Licensing\Modules;
use App\Core\Models\DocumentSequence;
use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use App\Core\Models\Terminal;
use App\Core\Numbering\DocumentType;
use App\Core\Settings\Actions\UpdateSetting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * The prototype's sample data for one installation: outlet, order types, printers,
 * terminals, number sequences and branding. It follows the installed modules
 * (installation-profile §6): POS Lite gets one counter printer and no front desk.
 * Real client values are entered in the admin panel.
 */
class CoreSeeder extends Seeder
{
    /** Service charge 10% on Dine-in, Buffet and Room service (prototype SERVICE_RATE). */
    private const SERVICE_CHARGED = [OrderType::DineIn, OrderType::Buffet, OrderType::RoomService];

    public function run(UpdateSetting $updateSetting): void
    {
        $rooms = Modules::enabled('Rooms');
        $onePrinter = ! Modules::enabled('Kds') && ! Modules::enabled('Tables');

        $outlet = Outlet::query()->firstOrCreate(['code' => 'MAIN'], [
            'name' => 'Main restaurant',
            'kind' => OutletKind::Restaurant,
        ]);

        foreach (OrderType::cases() as $sort => $type) {
            $outlet->orderTypes()->firstOrCreate(['order_type' => $type], [
                'is_enabled' => $type !== OrderType::RoomService || $rooms,
                'service_charge_rate' => in_array($type, self::SERVICE_CHARGED, true) ? '10.00' : '0.00',
                'sort' => $sort,
            ]);
        }

        if ($onePrinter) {
            $counter = $this->printer($outlet, 'Counter printer', PrinterConnection::Windows, 'Counter printer', PrinterPurpose::Receipt);
        } else {
            $this->printer($outlet, 'Kitchen printer', PrinterConnection::Network, '192.168.1.51', PrinterPurpose::Ticket);
            $this->printer($outlet, 'Bar printer', PrinterConnection::Network, '192.168.1.52', PrinterPurpose::Ticket);
            $counter = $this->printer($outlet, 'Counter printer', PrinterConnection::Network, '192.168.1.50', PrinterPurpose::Receipt);
        }

        $pos = Terminal::query()->firstOrCreate(['code' => 'POS-01'], [
            'outlet_id' => $outlet->getKey(),
            'name' => 'front counter',
            'kind' => TerminalKind::Pos,
            'bill_prefix' => 'B01',
            'ticket_prefix' => 'P1',
            'receipt_printer_id' => $counter->getKey(),
        ]);

        if ($rooms) {
            Terminal::query()->firstOrCreate(['code' => 'FD-01'], [
                'outlet_id' => $outlet->getKey(),
                'name' => 'front desk',
                'kind' => TerminalKind::Desk,
                'bill_prefix' => 'B02',
                'ticket_prefix' => 'F1',
                'receipt_printer_id' => $counter->getKey(),
            ]);
        }

        // Continue from the prototype's sample numbers, so seeded screens match it.
        // Real installs start at 1 (pos:install, F22).
        $this->sequence(DocumentType::Order, '', 'A-', 119);
        $this->sequence(DocumentType::Receipt, (string) $pos->getKey(), 'B01-', 1087);
        $this->sequence(DocumentType::Advance, '', 'ADV-', 231);
        $this->sequence(DocumentType::Reservation, '', 'RS-', 12);
        $this->sequence(DocumentType::RoomBooking, '', 'BK-', 230);
        $this->sequence(DocumentType::ZReport, '', 'Z-', 42);

        $this->branding($updateSetting);
    }

    private function printer(Outlet $outlet, string $name, PrinterConnection $connection, string $host, PrinterPurpose $purpose): Printer
    {
        return Printer::query()->firstOrCreate(['outlet_id' => $outlet->getKey(), 'name' => $name], [
            'connection' => $connection,
            'host' => $host,
            'port' => $connection === PrinterConnection::Network ? 9100 : null,
            'purpose' => $purpose,
        ]);
    }

    private function sequence(DocumentType $type, string $scopeId, string $prefix, int $next): void
    {
        DocumentSequence::query()->firstOrCreate(
            ['doc_type' => $type->value, 'scope_type' => $type->scopeType(), 'scope_id' => $scopeId],
            ['prefix' => $prefix, 'padding' => $type->padding(), 'next_number' => $next],
        );
    }

    /** The prototype's hotel name and logos (spec §0.5), as installation settings. */
    private function branding(UpdateSetting $updateSetting): void
    {
        $disk = Storage::disk('public');
        foreach (['logo-emblem.png', 'logo-full.png'] as $file) {
            $source = base_path("../docs/prototype/assets/{$file}");
            if (File::exists($source) && ! $disk->exists("branding/{$file}")) {
                $disk->put("branding/{$file}", File::get($source));
            }
        }

        $updateSetting->handle('business.name', 'Lavinia Bay Beach Hotel', SettingScope::Global);
        $updateSetting->handle('business.logo_emblem', 'branding/logo-emblem.png', SettingScope::Global);
        $updateSetting->handle('business.logo_full', 'branding/logo-full.png', SettingScope::Global);
    }
}
