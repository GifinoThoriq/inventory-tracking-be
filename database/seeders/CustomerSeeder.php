<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerCategory;
use App\Models\CustomerContactPerson;
use App\Models\CustomerContactPersonPIC;
use App\Models\CustomerPIC;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CustomerSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $customer = [
            'name' => "PT Pondok Indah Mall",
            'email' => "pim@gmail.com",
            'nib' => "391030105931193",
            'phone' => "081330729301",
            'wa_phone' => "081330729311",
            'type' => "company",
            'address' => "Jalan Taman Pondok Indah",
            'city' => "Jakarta",
            'province' => "DKI Jakarta",
            'country' => "Indonesia",
            'postal_code' => "15419",
            'website' => "www.daffamonkey.com",
            'maps_url' => "https://maps.app.goo.gl/1XY3w6bveL6xmdsj7",
            'status' => 1,
            'customer_firm_id' => 1,
            'loyal_customer_program_id' => 1,
            'customer_sector_id' => 1
        ];

        $customer = Customer::create($customer);

        if ($customer) {
            $users = User::take(2)->get();
            $contactPerson = [
                'name' => "John Doe",
                'email' => "john.doe@gmail.com",
                'nik' => "11202929201",
                'customer_category_id' => 1,
                'customer_id' => $customer->id,
                'phone' => "081939029302",
                'wa_phone' => "082139029302",
                'address' => "Jalan Kutilang 5",
                'city' => "Jakarta",
                'province' => "DKI Jakarta",
                'country' => "Indonesia",
                'postal_code' => "15419",
                'loyal_customer_program_id' => 1,
                'is_pic_company' => 1,
            ];

            $createContactPerson = CustomerContactPerson::create($contactPerson);

            $contactPersonId = $createContactPerson->id;

            $customerPIC = [
                [
                    'pic_id' => $users[0]->id,
                    'contact_person_id' => $contactPersonId,
                    'is_pic_head' => 1
                ],
                [
                    'pic_id' => $users[1]->id,
                    'contact_person_id' => $contactPersonId,
                    'is_pic_head' => 0
                ]
            ];

            foreach ($customerPIC as $pic) {
                CustomerContactPersonPIC::create($pic);
            }

            if ($createContactPerson) {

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
                    $createPic = CustomerPIC::create([
                        'pic_id' => $p['pic_id'],
                        'customer_id' => $customer->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }
            }
        }
    }
}
