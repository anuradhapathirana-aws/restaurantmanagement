<?php

namespace Database\Factories\Core;

use App\Core\Enums\OutletKind;
use App\Core\Models\Outlet;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Outlet> */
class OutletFactory extends Factory
{
    protected $model = Outlet::class;

    public function definition(): array
    {
        return [
            'code' => strtoupper(fake()->unique()->lexify('OUT???')),
            'name' => fake()->words(2, true),
            'kind' => OutletKind::Restaurant,
        ];
    }
}
