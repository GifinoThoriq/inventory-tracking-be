<?php

namespace Database\Seeders;

use App\Models\Inventory;
use App\Models\InventoryInstallation as ModelsInventoryInstallation;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class InventoryInstallation extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $inventories = Inventory::all();

        foreach ($inventories as $invent) {
            ModelsInventoryInstallation::create([
                'inventory_id' => $invent->id,
                'unit_inch_qty' => '2',
                'price' => '20000',
                'price_type' => 'price',
                'price_per_unit' => '40000',
                'price_factor' => '2',
                'selling_price' => '80000',
                'gross_margin' => '50'
            ]);
        }
    }
}
