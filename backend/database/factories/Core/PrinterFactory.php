<?php

namespace Database\Factories\Core;

use App\Core\Enums\PrinterConnection;
use App\Core\Enums\PrinterPurpose;
use App\Core\Models\Outlet;
use App\Core\Models\Printer;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Printer> */
class PrinterFactory extends Factory
{
    protected $model = Printer::class;

    public function definition(): array
    {
        return [
            'outlet_id' => Outlet::factory(),
            'name' => 'Kitchen printer',
            'connection' => PrinterConnection::Network,
            'host' => fake()->localIpv4(),
            'port' => 9100,
            'purpose' => PrinterPurpose::Ticket,
        ];
    }
}
