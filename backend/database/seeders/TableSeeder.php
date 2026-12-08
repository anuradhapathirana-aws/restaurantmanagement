<?php

namespace Database\Seeders;

use App\Core\Licensing\Modules;
use App\Core\Models\Outlet;
use App\Modules\Tables\Enums\TableShape;
use App\Modules\Tables\Models\DiningTable;
use App\Modules\Tables\Models\FloorSection;
use Illuminate\Database\Seeder;

/**
 * The prototype's floor plan (spec §6): Indoor T1–T8, Terrace P1–P6, Bar counter B1–B4, with
 * their seats and styles. Only with the Tables module on, and only for an outlet that has no
 * sections yet (switched-off ones count), so a rerun never adds them twice.
 */
class TableSeeder extends Seeder
{
    /** @var array<string, list<array{string, int, TableShape}>> */
    private const FLOOR = [
        'Indoor' => [
            ['T1', 2, TableShape::Rect], ['T2', 4, TableShape::Round], ['T3', 4, TableShape::Rect], ['T4', 6, TableShape::UShape],
            ['T5', 4, TableShape::Round], ['T6', 2, TableShape::Rect], ['T7', 6, TableShape::Long], ['T8', 6, TableShape::TShape],
        ],
        'Terrace' => [
            ['P1', 4, TableShape::Round], ['P2', 4, TableShape::Round], ['P3', 2, TableShape::Rect],
            ['P4', 2, TableShape::Rect], ['P5', 6, TableShape::UShape], ['P6', 4, TableShape::Round],
        ],
        'Bar counter' => [
            ['B1', 2, TableShape::Long], ['B2', 2, TableShape::Long], ['B3', 2, TableShape::Long], ['B4', 2, TableShape::Long],
        ],
    ];

    public function run(): void
    {
        if (! Modules::enabled('Tables')) {
            return;
        }

        $outlet = Outlet::query()->where('code', 'MAIN')->first();
        if ($outlet === null || FloorSection::withTrashed()->where('outlet_id', $outlet->getKey())->exists()) {
            return;
        }

        $sectionSort = 0;
        foreach (self::FLOOR as $name => $tables) {
            $section = FloorSection::query()->create(['outlet_id' => $outlet->getKey(), 'name' => $name, 'sort' => ++$sectionSort]);
            foreach ($tables as $i => [$code, $seats, $shape]) {
                DiningTable::query()->create([
                    'outlet_id' => $outlet->getKey(),
                    'floor_section_id' => $section->getKey(),
                    'code' => $code,
                    'seats' => $seats,
                    'shape' => $shape,
                    'sort' => $i + 1,
                ]);
            }
        }
    }
}
