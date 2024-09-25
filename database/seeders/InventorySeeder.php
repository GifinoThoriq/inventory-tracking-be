<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class InventorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $unit = [
            'name' => 'Meter',
            'measurement' => 'M',
            'unit' => '2',
            'description' => 'Nyolong di bangunan.',
        ];

        DB::table('unit_of_measurement')->insert($unit);
    }
}
