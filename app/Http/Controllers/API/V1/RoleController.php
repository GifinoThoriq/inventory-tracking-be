<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\RoleCategory;
use App\Models\RoleMapping;
use App\Models\Roles;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class RoleController extends Controller
{
    public function getAllRoles()
    {
        $roles = Roles::orderBy('id', 'asc')->get();

        $response = [
            'data' => $roles,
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
            'slug' => 'required|string|unique:roles,slug|regex:/^[a-z_]+$/',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $result = Roles::create([
            'title' => $request->title,
            'slug' => $request->slug
        ]);

        if ($result) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Role successfully created.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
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

    public function assignRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'required|string',
            'role_action_id' => 'required|array',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $action_ids = $request->role_action_id;

        foreach ($action_ids as $id) {
            $data = [
                'role_id' => $request->role_id,
                'role_action_id' => $id
            ];


            $checkMapping = RoleMapping::where($data)->first();

            if ($checkMapping) {
                $checkMapping->delete();
            } else {
                $createMapping = RoleMapping::create($data);
            }
        }

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Roles mapped successfully.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required',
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

        $deleteMapping = RoleMapping::where('role_id', $request->id)->delete();
        $deleteRole = Roles::where('id', $request->id)->delete();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Role deleted successfully.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getRole(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $role_id = $request->id;
        $role = Roles::with([
            'categories.subCategories' => function ($query) use ($role_id) {
                $query->whereHas('actions', function ($q) use ($role_id) {
                    $q->whereHas('roles', function ($r) use ($role_id) {
                        $r->where('roles.id', $role_id);
                    });
                });
            },
            'categories.subCategories.actions' => function ($query) use ($role_id) {
                $query->whereHas('roles', function ($q) use ($role_id) {
                    $q->where('roles.id', $role_id);
                });
            }
        ])->find($role_id);

        if (!$role) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Role not found.',
                    'status_code' => Response::HTTP_NOT_FOUND
                ]
            ];
            return response()->json($response, Response::HTTP_NOT_FOUND);
        }

        $response = [
            'data' => $role,
            'meta' => [
                'message' => 'Role found.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getActionOptions(Request $request)
    {
        $categories = RoleCategory::with(['subCategories.actions'])->get();

        $response = [
            'data' => $categories,
            'meta' => [
                'message' => 'Role action options found.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }
}
