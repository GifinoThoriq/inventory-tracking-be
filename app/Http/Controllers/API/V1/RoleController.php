<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\RoleAction;
use App\Models\RoleCategory;
use App\Models\RoleDivision;
use App\Models\RoleDivisionMapping;
use App\Models\RoleMapping;
use App\Models\Roles;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class RoleController extends Controller
{
    public function getAllRoles(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $roles = Roles::with(['actions', 'employees', 'division'])
            ->orderBy('id', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $roles->getCollection()->map(function ($role) {
            return [
                'id' => $role->id,
                'title' => $role->title,
                'slug' => $role->slug,
                'status' => $role->status,
                'actions' => $role->actions->map(function ($action) {
                    return [
                        'id' => $action->id,
                        'title' => $action->title,
                        'slug' => $action->slug,
                    ];
                }),
                'employees' => $role->employees->map(function ($employee) {
                    return [
                        'id' => $employee->id,
                        'name' => $employee->name
                    ];
                }),
                'division' => $role->division ? [
                    'id' => $role->division->id,
                    'name' => $role->division->name,
                ] : null,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $roles->currentPage(),
                'per_page' => $roles->perPage(),
                'total' => $roles->total(),
                'last_page' => $roles->lastPage(),
            ],
            'meta' => [
                'message' => 'Roles data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function searchAllRoles(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'search' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);
        $search = $request->input('search');

        $rolesQuery = Roles::with(['actions', 'employees', 'division'])->orderBy('id', 'asc');

        if (!empty($search)) {
            $rolesQuery->where('title', 'like', '%' . $search . '%');
        }

        $roles = $rolesQuery->paginate($perPage, ['*'], 'page', $page);

        $data = $roles->getCollection()->map(function ($role) {
            return [
                'id' => $role->id,
                'title' => $role->title,
                'slug' => $role->slug,
                'status' => $role->status,
                'actions' => $role->actions->map(function ($action) {
                    return [
                        'id' => $action->id,
                        'title' => $action->title,
                        'slug' => $action->slug,
                    ];
                }),
                'employees' => $role->employees->map(function ($employee) {
                    return [
                        'id' => $employee->id,
                        'name' => $employee->name
                    ];
                }),
                'division' => $role->division ? [
                    'id' => $role->division->id,
                    'name' => $role->division->name,
                ] : null,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $roles->currentPage(),
                'per_page' => $roles->perPage(),
                'total' => $roles->total(),
                'last_page' => $roles->lastPage(),
            ],
            'meta' => [
                'message' => 'Roles data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string',
            'action_slug' => 'required|array',
            'status' => 'required|boolean',
            'division_id' => 'required|exists:role_division,id'
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }


        $slug = strtolower(str_replace(' ', '_', $request->title));

        $checkRole = Roles::where('slug', $slug)->first();
        if ($checkRole) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create role. Duplicate role found.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }

        DB::beginTransaction();

        try {
            $result = Roles::create([
                'title' => $request->title,
                'slug' => $slug,
                'status' => $request->status
            ]);

            if ($result) {

                $createDivisionMapping = RoleDivisionMapping::create([
                    'division_id' => $request->division_id,
                    'role_id' => $result->id
                ]);

                $action_slugs = $request->action_slug;

                foreach ($action_slugs as $slug) {
                    $role_mapping = RoleMapping::create([
                        'role_id' => $result->id,
                        'action_slug' => $slug
                    ]);
                }

                DB::commit();

                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Role successfully created.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error in role creation:', ['exception' => $e]);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create role.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required',
            'title' => 'required|string',
            'status' => 'required|boolean',
            'action_slug' => 'required|array',
            'action_slug_new' => 'required|array',
            'division_id' => 'required|exists:role_division,id'
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        DB::beginTransaction();

        try {
            $role = Roles::where('id', $request->id)->first();
            $slug = strtolower(str_replace(' ', '_', $request->title));
            $role->title = $request->title;
            $role->slug = $slug;
            $role->status = $request->status;
            $role->save();

            $roleDivisionMapping = RoleDivisionMapping::where('role_id', $request->id)->first();
            $roleDivisionMapping->division_id = $request->division_id;
            $roleDivisionMapping->save();

            $currentActions = $role->actions->pluck('slug')->toArray();
            $actionsToAdd = array_diff($request->action_slug_new, $currentActions);
            $actionsToRemove = array_diff($currentActions, $request->action_slug_new);

            // Add new actions to the role
            if (!empty($actionsToAdd)) {
                $actions = RoleAction::whereIn('slug', $actionsToAdd)->get();

                foreach ($actions as $action) {
                    RoleMapping::create([
                        'role_id' => $role->id,
                        'action_slug' => $action->slug
                    ]);
                }
            }

            // Remove old actions from the role
            if (!empty($actionsToRemove)) {
                $actions = RoleAction::whereIn('slug', $actionsToRemove)->get();

                foreach ($actions as $action) {
                    RoleMapping::where('role_id', $role->id)
                        ->where('action_slug', $action->slug)
                        ->delete();
                }
            }

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Role successfully updated.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error in role update:', ['exception' => $e]);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to update role.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function assignRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'user_id' => 'required|exists:users,id',
            'role_id' => 'required|exists:roles,id',
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $user = User::where('id', $request->user_id)->first();
        $user->role_id = $request->role_id;
        $user->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Role assigned successfully.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:roles,id',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $checkUsers = User::where('role_id', $request->id)->first();

        if ($checkUsers) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete role. Role is in used by employee.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }

        DB::beginTransaction();

        try {
            $deleteMapping = RoleMapping::where('role_id', $request->id)->delete();
            $deleteRole = Roles::where('id', $request->id)->delete();
            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Role deleted successfully.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Failed to delete role ' . $e);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete role.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getUserByRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|exists:roles,id',
        ]);

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $role_id = $request->role_id;
        $users = User::whereHas('employeeProfile', function ($query) {
            $query->where('status', 1);
        })->paginate($perPage, ['*'], 'page', $page);

        $data = $users->getCollection()->map(function ($user) use ($role_id) {
            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'status' => $user->role_id == $role_id ? 1 : 0,
            ];
        });

        $users->setCollection($data);

        $response = [
            'data' => $users->items(),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'last_page' => $users->lastPage(),
            ],
            'meta' => [
                'message' => 'Users found.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getActionOptions(Request $request)
    {
        $actions = RoleAction::all();

        $response = [
            'data' => $actions,
            'meta' => [
                'message' => 'Role action options found.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function searchUserByRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|exists:roles,id',
            'search' => 'nullable|string'
        ]);

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $role_id = $request->role_id;
        $search = $request->search;

        $usersQuery = User::whereHas('employeeProfile', function ($query) {
            $query->where('status', 1); // Assuming status 1 means active employee
        });

        if (!empty($search)) {
            $usersQuery->where('name', 'like', '%' . $search . '%');
        }

        $users = $usersQuery->paginate($perPage, ['*'], 'page', $page);

        $data = $users->getCollection()->map(function ($user) use ($role_id) {
            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'status' => $user->role_id == $role_id ? 1 : 0,
            ];
        });

        $users->setCollection($data);

        $response = [
            'data' => $users->items(),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
                'last_page' => $users->lastPage(),
            ],
            'meta' => [
                'message' => 'Users found.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getRoleDivision(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $division = RoleDivision::with('roles')
            ->orderBy('id', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        $response = [
            'data' => $division->items(),
            'pagination' => [
                'current_page' => $division->currentPage(),
                'per_page' => $division->perPage(),
                'total' => $division->total(),
                'last_page' => $division->lastPage(),
            ],
            'meta' => [
                'message' => 'Roles division data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getRoleDivisionById($id)
    {
        $division = RoleDivision::with('roles')->where('id', $id)->first();

        if (!$division) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Roles division not found.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $response = [
            'data' => $division,
            'meta' => [
                'message' => 'Roles division data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getDivisionList(Request $request)
    {
        $division = RoleDivision::orderBy('name', 'asc')->get();

        $response = [
            'data' => $division,
            'meta' => [
                'message' => 'Roles division data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createRoleDivision(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|unique:role_division,name',
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $create = RoleDivision::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Role division created successfully.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function editRoleDivision(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required',
            'name' => [
                'required',
                'string',
                Rule::unique('role_division', 'name')->ignore($request->id),
            ],
            'description' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $division = RoleDivision::where('id', $request->id)->first();
        $division->name = $request->name;
        $division->description = $request->description;
        $division->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Role division updated successfully.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteRoleDivision(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:role_division,id'
        ]);

        if ($validator->fails()) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $division = RoleDivision::where('id', $request->id)->first();

        $checkDivisionMapping = RoleDivisionMapping::where('division_id', $division->id)->first();
        if ($checkDivisionMapping) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete division. Division is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }

        $division->delete();
        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Role division removed successfully.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }
}
