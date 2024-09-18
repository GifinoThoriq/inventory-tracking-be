<?php

namespace Database\Seeders;

use App\Models\RoleAction;
use App\Models\Roles;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class RoleSeeder extends Seeder
{

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $actions = [
            [
                'title' => 'Create Employee',
                'slug' => 'create_employee',
            ],
            [
                'title' => 'Detail Employee',
                'slug' => 'detail_employee',
            ],
            [
                'title' => 'Edit Employee',
                'slug' => 'edit_employee',
            ],
            [
                'title' => 'Create Customers',
                'slug' => 'create_customers',
            ],
            [
                'title' => 'Detail Customers',
                'slug' => 'detail_customers',
            ],
            [
                'title' => 'Edit Customers',
                'slug' => 'edit_customers',
            ],
            [
                'title' => 'Create Suppliers',
                'slug' => 'create_suppliers',
            ],
            [
                'title' => 'Detail Suppliers',
                'slug' => 'detail_suppliers',
            ],
            [
                'title' => 'Edit Suppliers',
                'slug' => 'edit_suppliers',
            ],
            [
                'title' => 'Create Roles',
                'slug' => 'create_roles',
            ],
            [
                'title' => 'View Roles',
                'slug' => 'view_roles',
            ],
        ];

        $createRoleAction = DB::table('role_action')->insert($actions);

        if ($createRoleAction) {
            $roles = [
                'title' => 'Super Admin',
                'slug' => 'super_admin',
                'status' => 1
            ];

            $createRole = DB::table('roles')->insert($roles);

            if ($createRole) {
                $roleAction = RoleAction::all();
                $role = Roles::where('slug', 'super_admin')->first();

                foreach ($roleAction as $action) {
                    $data = [
                        'role_id' => $role->id,
                        'action_slug' => $action->slug
                    ];

                    $createMapping = DB::table('role_mapping')->insert($data);
                }
            }
        }
    }
}
