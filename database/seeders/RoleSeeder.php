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

        $categories = [
            [
                'nav_name' => 'Users',
            ],
            [
                'nav_name' => 'Inventory',
            ],
            [
                'nav_name' => 'Projects',
            ],
            [
                'nav_name' => 'Reports',
            ],
            [
                'nav_name' => 'Roles',
            ],
        ];

        $createRoleCategories = DB::table('role_category')->insert($categories);

        if ($createRoleCategories) {

            $subCategories = [
                [
                    'category_id' => '1',
                    'name' => 'Employee',
                ],
                [
                    'category_id' => '1',
                    'name' => 'Customer',
                ],
                [
                    'category_id' => '1',
                    'name' => 'Supplier',
                ],
                [
                    'category_id' => '2',
                    'name' => 'General',
                ],
                [
                    'category_id' => '3',
                    'name' => 'General',
                ],
                [
                    'category_id' => '4',
                    'name' => 'General',
                ],
                [
                    'category_id' => '5',
                    'name' => 'General',
                ],
            ];

            $createRoleSubCategories = DB::table('role_sub_category')->insert($subCategories);

            if ($createRoleSubCategories) {

                $actions = [
                    [
                        'sub_category_id' => '1',
                        'title' => 'Create Employee',
                        'slug' => 'create_employee',
                    ],
                    [
                        'sub_category_id' => '1',
                        'title' => 'Detail Employee',
                        'slug' => 'detail_employee',
                    ],
                    [
                        'sub_category_id' => '1',
                        'title' => 'Edit Employee',
                        'slug' => 'edit_employee',
                    ],
                    [
                        'sub_category_id' => '2',
                        'title' => 'Create Customers',
                        'slug' => 'create_customers',
                    ],
                    [
                        'sub_category_id' => '2',
                        'title' => 'Detail Customers',
                        'slug' => 'detail_customers',
                    ],
                    [
                        'sub_category_id' => '2',
                        'title' => 'Edit Customers',
                        'slug' => 'edit_customers',
                    ],
                    [
                        'sub_category_id' => '3',
                        'title' => 'Create Suppliers',
                        'slug' => 'create_suppliers',
                    ],
                    [
                        'sub_category_id' => '3',
                        'title' => 'Detail Suppliers',
                        'slug' => 'detail_suppliers',
                    ],
                    [
                        'sub_category_id' => '3',
                        'title' => 'Edit Suppliers',
                        'slug' => 'edit_suppliers',
                    ],
                ];

                $createRoleAction = DB::table('role_action')->insert($actions);

                if ($createRoleAction) {
                    $roles = [
                        'title' => 'Super Admin',
                        'slug' => 'super_admin'
                    ];

                    $createRole = DB::table('roles')->insert($roles);

                    if ($createRole) {
                        $roleAction = RoleAction::all();
                        $role = Roles::where('slug', 'super_admin')->first();

                        foreach ($roleAction as $action) {
                            $data = [
                                'role_id' => $role->id,
                                'role_action_id' => $action->id
                            ];
    
                            $createMapping = DB::table('role_mapping')->insert($data);
                        }
                    }
                }
            }
        }
    }
}
