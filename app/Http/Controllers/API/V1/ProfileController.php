<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Employee;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class ProfileController extends Controller
{
    protected $user;

    public function __construct(Request $request)
    {
        $this->user = $this->authenticateUser($request->header('Authorization'));
    }

    public function authenticateUser($token)
    {

        if (strpos($token, 'Bearer ') === 0) {
            $token = substr($token, 7);
            $user = User::where('auth_token', $token)->first();

            return $user;
        }
    }

    public function getProfile(Request $request)
    {
        $employee = User::where('id', $this->user->id)->with(['employeeProfile','role.actions'])->first();

        $response = [
            'data' => $employee,
            'meta' => [
                'message' => 'Profile data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function updateProfile(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'nik' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'status' => 'required|boolean',
            'role_id' => 'required|min:1|exists:roles,id',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }
        $user = User::where('id', $this->user->id)->first();

        if ($user) {
            $user->name = $request->name;
            $user->role_id = $request->role_id;
            $user->save();

            $employee = Employee::where('user_id', $this->user->id)->first();
            $employee->name = $request->name;
            $employee->nik = $request->nik;
            $employee->phone = $request->phone;
            $employee->address = $request->address;
            $employee->status = $request->status;
            $employee->save();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Profile data updated.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'User not found.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

    }
}
