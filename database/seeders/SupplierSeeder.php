<?php

namespace Database\Seeders;

use App\Models\Supplier;
use App\Models\SupplierContactPerson;
use App\Models\SupplierPIC;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SupplierSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $suppliers = [
            'name' => "Farras Monkey",
            'email' => "farrasmonkey@gmail.com",
            'nik' => "3919391029103",
            'phone' => "081330729301",
            'type' => "person",
            'address' => "Villa bintaro regency",
            'status' => 1
        ];

        $supplier = Supplier::create($suppliers);

        if ($supplier) {

            $createContactPerson = SupplierContactPerson::create([
                'name' => $suppliers['name'],
                'supplier_id' => $supplier->id,
                'email' => $suppliers['email'],
                'nik' => $suppliers['nik'],
                'phone' => $suppliers['phone'],
                'address' => $suppliers['address'],
                'is_pic_company' => 1
            ]);

            if ($createContactPerson) {
                $users = User::take(2)->get();
                $pics = [
                    [
                        'pic_id' => $users[0]->id,
                        'is_pic_internal' => 0,
                    ],
                    [
                        'pic_id' => $users[1]->id,
                        'is_pic_internal' => 1,
                    ],
                ];

                foreach ($pics as $p) {
                    $createPic = SupplierPIC::create([
                        'pic_id' => $p['pic_id'],
                        'supplier_id' => $supplier->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }
            }
        }
    }
}
