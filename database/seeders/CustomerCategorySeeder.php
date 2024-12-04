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

        $loyaltyProgram = [
            [
                'name' => 'Potential Customer',
                'description' => 'Potential customer for us.',
            ]
        ];

        $customerFirm = [
            [
                'name' => 'Private Company',
                'description' => 'Private company customer.',
            ]
        ];

        $customerSector = [
            [
                'name' => 'Owner',
                'description' => 'Owner perusahaan.',
                'level' => '1'
            ],
            [
                'name' => 'Konsultan Perencana',
                'description' => 'Konsultan perusahaan.',
                'level' => '2'
            ],
            [
                'name' => 'Arsitek',
                'description' => 'Arsitek perusahaan.',
                'level' => '3'
            ],
            [
                'name' => 'Konsultan MEP',
                'description' => 'Konsultan MEP perusahaan.',
                'level' => '4'
            ],
            [
                'name' => 'Konsultan Sipil',
                'description' => 'Konsultan Sipil perusahaan.',
                'level' => '5'
            ],
            [
                'name' => 'Konsultan QS',
                'description' => 'Konsultan QS perusahaan.',
                'level' => '6'
            ],
            [
                'name' => 'Konsultan MK',
                'description' => 'Konsultan MK perusahaan.',
                'level' => '7'
            ],
            [
                'name' => 'Kontraktor',
                'description' => 'Kontraktor QS perusahaan.',
                'level' => '8'
            ],
        ];

        $supplierProducts = [
            [
                'name' => 'Bracket Pipe',
                'description' => 'Bracket Pipe for Rainwater.',
            ],
            [
                'name' => 'Pipe 1M',
                'description' => 'Pipe for Rainwater.',
            ],
            [
                'name' => 'Pipa uPVC',
                'description' => 'Pipa Pralon.',
            ],
        ];

        $supplierSource = [
            [
                'name' => 'Manufacturer',
                'description' => 'Manufacturer supplier.',
            ]
        ];

        $manufacture = [
            [
                'name' => 'Manufacture A',
                'description' => 'Manufacturer A.',
            ]
        ];

        $sub_category = [
            [
                'name' => 'Pipa uPvc',
                'description' => 'Pipa uPvc',
            ]
        ];

        $createCategory = DB::table('customer_category')->insert($category);
        $createLoyalty = DB::table('loyal_customer_program')->insert($loyaltyProgram);
        $createFirm = DB::table('customer_firm')->insert($customerFirm);
        $createSector = DB::table('customer_sector')->insert($customerSector);
        $createSupProducts = DB::table('supplier_product')->insert($supplierProducts);
        $createSupSource = DB::table('supplier_source')->insert($supplierSource);
        $createManufacture = DB::table('manufacturer')->insert($manufacture);
        $createSubCategory = DB::table('sub_category')->insert($sub_category);
    }
}
