<?php

namespace Database\Seeders;

use App\Models\Employee;
use App\Models\Roles;
use App\Models\User;
use App\Http\Traits\Cognito;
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

        $data_user = [
            'name' => 'Ramadian Arditama',
            'email' => 'ramadianardtm@gmail.com',
            'role_id' => $getRole->id
        ];

        $createUser = User::create($data_user);

        if ($createUser) {
            $data = [
                'name' => 'Ramadian Arditama',
                'email' => 'ramadianardtm@gmail.com',
                'user_id' => $createUser->id,
                'nik' => '3173060912010301',
                'phone' => '085894954900',
                'address' => 'Jalan Duta Dharma 3 Ciputat',
                'status' => 1
            ];

            $createEmployee = Employee::create($data);

            // $createCognitoUser = $this->customCreateUser($data_user);
        }
    }
}
