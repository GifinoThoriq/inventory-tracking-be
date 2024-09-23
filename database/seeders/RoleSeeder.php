<?php

namespace Database\Seeders;

use App\Models\RoleAction;
use App\Models\RoleDivision;
use App\Models\RoleDivisionMapping;
use App\Models\RoleMapping;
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
                'title' => 'Users',
                'slug' => 'view_users',
            ],
            [
                'title' => 'Employee',
                'slug' => 'view_employee',
            ],
            [
                'title' => 'Add New Employee',
                'slug' => 'add_new_employee',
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
                'title' => 'Customer',
                'slug' => 'view_customer',
            ],
            [
                'title' => 'Add New Customer',
                'slug' => 'add_new_customer',
            ],
            [
                'title' => 'Detail Customer',
                'slug' => 'detail_customer',
            ],
            [
                'title' => 'Edit Customer',
                'slug' => 'edit_customer',
            ],
            [
                'title' => 'Supplier',
                'slug' => 'view_supplier',
            ],
            [
                'title' => 'Add New Supplier',
                'slug' => 'add_new_supplier',
            ],
            [
                'title' => 'Detail Supplier',
                'slug' => 'detail_supplier',
            ],
            [
                'title' => 'Edit Supplier',
                'slug' => 'edit_supplier',
            ],
            [
                'title' => 'Create Roles',
                'slug' => 'create_roles',
            ],
            [
                'title' => 'View Roles',
                'slug' => 'view_roles',
            ],
            [
                'title' => 'Inventory',
                'slug' => 'view_inventory',
            ],
            [
                'title' => 'Reports',
                'slug' => 'view_reports',
            ],
            [
                'title' => 'Projects',
                'slug' => 'view_projects',
            ],
            [
                'title' => 'Roles',
                'slug' => 'view_roles',
            ],
            [
                'title' => 'Add New Role',
                'slug' => 'add_new_role',
            ],
            [
                'title' => 'Edit Role',
                'slug' => 'edit_role',
            ],
            [
                'title' => 'Delete Role',
                'slug' => 'delete_role',
            ],
            [
                'title' => 'Settings',
                'slug' => 'view_settings',
            ],
            [
                'title' => 'Delete Employee',
                'slug' => 'delete_employee',
            ],
            [
                'title' => 'Delete Customer',
                'slug' => 'delete_customer',
            ],
            [
                'title' => 'Delete Supplier',
                'slug' => 'delete_supplier',
            ],
            [
                'title' => 'Detail Role',
                'slug' => 'detail_role',
            ]
        ];

        $createRoleAction = DB::table('role_action')->insert($actions);

        if ($createRoleAction) {

            $division = [
                'name' => 'Manager',
                'description' => 'Super admin or any access with full role'
            ];

            $createDiv = RoleDivision::create($division);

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

                $roleMapping = RoleDivisionMapping::create([
                    'division_id' => $createDiv->id,
                    'role_id' => $role->id
                ]);
            }
        }
    }
}
