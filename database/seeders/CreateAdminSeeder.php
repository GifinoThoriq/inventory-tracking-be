<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Roles;
use App\Models\User;
use App\Http\Traits\Cognito;
use App\Models\EmployeeContract;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class CreateAdminSeeder extends Seeder
{
    use Cognito;
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $getRole = Roles::where('slug', 'super_admin')->first();

        $employeeContract = [
            'name' => 'PKWT Contract',
            'description' => '1 year contract employee'
        ];

        $contract = EmployeeContract::create($employeeContract);

        $data_users = [
            [
                'name' => 'Ramadian Arditama',
                'email' => 'ramadianardtm@gmail.com',
                'role_id' => $getRole->id
            ],
            [
                'name' => 'Gifino Thoriq',
                'email' => 'gifino92@gmail.com',
                'role_id' => $getRole->id
            ],
            [
                'name' => 'Khadeja Amabel',
                'email' => 'khadejamabel@gmail.com',
                'role_id' => $getRole->id
            ],
            [
                'name' => 'Akhmad Zikri',
                'email' => 'zikri@siphonicflowmandiri.com',
                'role_id' => $getRole->id
            ],
            [
                'name' => 'Hendri Ramadhani',
                'email' => 'dhani@siphonicflowmandiri.com',
                'role_id' => $getRole->id
            ],
            [
                'name' => 'Hendrian Noviyanto',
                'email' => 'hendrian@siphonicflowmandiri.com',
                'role_id' => $getRole->id
            ],
            [
                'name' => 'Putra Yudha Pratama',
                'email' => 'putraydha2103@gmail.com',
                'role_id' => $getRole->id
            ]
        ];

        foreach ($data_users as $user_data) {
            $createUser = User::create($user_data);

            if ($createUser) {
                $employee_data = [
                    'name' => $user_data['name'],
                    'email' => $user_data['email'],
                    'user_id' => $createUser->id,
                    'nik' => $user_data['name'] === 'Ramadian Arditama' ? '3173060912010301' : '1234567890123456',
                    'phone' => $user_data['name'] === 'Ramadian Arditama' ? '085894954900' : '081234567890',
                    'address' => $user_data['name'] === 'Ramadian Arditama' ? 'Jalan Duta Dharma 3 Ciputat' : 'Jalan Kutilang',
                    'status' => 1,
                    'join_date' => '2023-04-12',
                    'employee_contract_id' => $contract->id
                ];

                $createEmployee = Employee::create($employee_data);
                // $createCognitoUser = $this->customCreateUser($data_user);
            }
        }
    }
}
