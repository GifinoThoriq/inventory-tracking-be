<?php

namespace Database\Seeders;

use App\Models\Inventory;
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
        // $unit = [
        //     'name' => 'Meter',
        //     'measurement' => 'M',
        //     'unit' => '2',
        //     'description' => 'Meter Persegi.',
        // ];

        // DB::table('unit_of_measurement')->insert($unit);
        $inventories = Inventory::all();

        foreach($inventories as $i) {
            $i->update([
                'is_assembly' => 0,
                'assembly_id' => null
            ]);
        }
    }
}
