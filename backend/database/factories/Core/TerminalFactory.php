<?php

namespace Database\Factories\Core;

use App\Core\Enums\TerminalKind;
use App\Core\Models\Outlet;
use App\Core\Models\Terminal;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Terminal> */
class TerminalFactory extends Factory
{
    protected $model = Terminal::class;

    public function definition(): array
    {
        // From 10: CoreSeeder's terminals are POS-01/B01 and POS-02/B02, and many tests seed it first.
        $n = fake()->unique()->numberBetween(10, 99);

        return [
            'outlet_id' => Outlet::factory(),
            'code' => sprintf('POS-%02d', $n),
            'name' => 'front counter',
            'kind' => TerminalKind::Pos,
            'bill_prefix' => sprintf('B%02d', $n),
            'ticket_prefix' => "P{$n}",
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }
}
