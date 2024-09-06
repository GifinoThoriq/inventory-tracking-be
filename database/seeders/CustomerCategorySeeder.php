<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class CustomerCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $category = [
            [
                'name' => 'Architect',
                'description' => 'Architect of the Company',
            ],
            [
                'name' => 'Owner',
                'description' => 'Owner of the Company',
            ],
        ];

        $createCustCategory = DB::table('customer_category')->insert($category);
    }
}
