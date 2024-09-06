<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\CustomerCategory;
use App\Models\CustomerContactPerson;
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
            'name' => "Daffa Monkey",
            'email' => "daffamonkey@gmail.com",
            'nik' => "3919391029103",
            'phone' => "081330729301",
            'type' => "person",
            'address' => "Villa bintaro regency",
            'website' => "www.daffamonkey.com",
            'maps_url' => "https://maps.app.goo.gl/1XY3w6bveL6xmdsj7",
            'status' => 1
        ];

        $customer = Customer::create($customer);

        if ($customer) {
            $custCategory = CustomerCategory::where('name', 'Owner')->first();

            $createContactPerson = CustomerContactPerson::create([
                'name' => $customer['name'],
                'customer_id' => $customer->id,
                'email' => $customer['email'],
                'nik' => $customer['nik'],
                'customer_category_id' => $custCategory->id,
                'phone' => $customer['phone'],
                'address' => $customer['address'],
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
