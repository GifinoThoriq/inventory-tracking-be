<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Http\Traits\Cognito;
use App\Models\CustomerContactPersonPIC;
use App\Models\CustomerPIC;
use App\Models\Employee;
use App\Models\InventoryPIC;
use App\Models\SupplierContactPersonPIC;
use App\Models\SupplierPIC;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class AwsCognitoAuthController extends Controller
{
    use Cognito;

    public function registerEmployeeUser(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'email' => 'required|unique:users,email|email',
            'nik' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'status' => 'required|boolean',
            'role_id' => 'required|min:1|exists:roles,id',
            'join_date' => 'required|date_format:Y-m-d',
            'employee_contract_id' => 'required|exists:employee_contract,id'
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

        //Create Cognito User
        $createCognitoUser = $this->customCreateUser($request->all());

        if ($createCognitoUser == 'SUCCESS') {

            $createUser = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'role_id' => $request->role_id
            ]);

            if ($createUser) {

                $createEmployee = Employee::create([
                    'name' => $request->name,
                    'email' => $request->email,
                    'user_id' => $createUser->id,
                    'nik' => $request->nik,
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'status' => $request->status,
                    'employee_contract_id' => $request->employee_contract_id,
                    'join_date' => $request->join_date
                ]);

                if ($createEmployee) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Successfully create employee.',
                            'status_code' => Response::HTTP_OK
                        ]
                    ];

                    return response()->json($response, Response::HTTP_OK);
                }
            } else {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Failed to create user.',
                        'status_code' => Response::HTTP_FORBIDDEN
                    ]
                ];

                return response()->json($response, Response::HTTP_FORBIDDEN);
            }
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create cognito user.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];

            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function login(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'password' => 'required|string',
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
        Log::info('Security Audit: User ' . $request->email . ' trying to login.');
        //Cognito initiate auth
        $result = $this->initiateAuth($request->email, $request->password);
        if ($result['status'] == 'NEW_PASSWORD_REQUIRED') {
            Log::info('Security Audit: User ' . $request->email . ' require new password login.');
            $data = [
                'id' => null,
                'name' => null,
                'email' => $request->email,
                'email_verified_at' => null,
                'role_id' => null,
                'status' => 'NEW_PASSWORD_REQUIRED'
            ];

            $response = [
                'data' => $data,
                'auth_token' => null,
                'session_token' => $result['session_token'],
                'meta' => [
                    'message' => 'Please set new password.',
                    'status_code' => Response::HTTP_OK
                ]
            ];

            return response()->json($response, Response::HTTP_OK);
        } elseif ($result['status'] == 'success') {
            $userData = User::where('email', $request->email)->first();
            if ($userData) {
                Auth::login($userData);
                $user = Auth::user();
                $userData->password = $request->password;
                $userData->auth_token = $result['access_token'];
                $userData->refresh_token = $result['refresh_token'];
                $userData->save();
                $status = "LOGIN_SUCCESSFUL";
                Log::info('Security Audit: User ' . $request->email . ' login successfully.');
                $data = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => null,
                    'role_id' => $user->role_id,
                    'status' => $status
                ];

                $response = [
                    'data' => $data,
                    'auth_token' => $result['access_token'],
                    'session_token' => null,
                    'meta' => [
                        'message' => 'Login successful',
                        'status_code' => Response::HTTP_OK
                    ]
                ];

                return response()->json($response, Response::HTTP_OK);
            } else {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Login failed. User not found.',
                        'status_code' => Response::HTTP_BAD_REQUEST
                    ]
                ];

                return response()->json($response, Response::HTTP_BAD_REQUEST);
            }
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Login failed. Wrong password.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];

            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function deleteEmployee(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'employee_id' => 'required|string',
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

        $user = User::where('id', $request->employee_id)->first();

        //Check for PIC
        $checkCustPIC = CustomerPIC::where('pic_id', $user->id)->first();
        $checkCustCPPic = CustomerContactPersonPIC::where('pic_id', $user->id)->first();
        $checkSupplierPIC = SupplierPIC::where('pic_id', $user->id)->first();
        $checkSupplierCPPic = SupplierContactPersonPIC::where('pic_id', $user->id)->first();
        $checkInventoryPIC = InventoryPIC::where('pic_id', $user->id)->first();

        if ($checkCustPIC || $checkCustCPPic || $checkSupplierPIC || $checkSupplierCPPic || $checkInventoryPIC) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete employee. Employee is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }

        if ($user) {
            $result = $this->adminDeleteUser($user);

            if ($result) {
                $deleteEmployee = Employee::where('user_id', $user->id)->delete();
                $user->delete();

                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Employee deleted successfully',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            } else {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Failed to delete employee from cognito.',
                        'status_code' => Response::HTTP_FORBIDDEN
                    ]
                ];
                return response()->json($response, Response::HTTP_FORBIDDEN);
            }
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Employee not found.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function forceChangePassword(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'email' => 'required|string|email',
            'session' => 'required|string',
            'new_password' => [
                'required',
                'string',
                'min:6'
            ]
        ]);

        if ($validator->fails()) {
            Log::info('Failed to add new passwrod: ' . $validator->errors()->first());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        // if (!preg_match('/^(?=.*[a-z])(?=.*[A-Z])(?=.*\d)(?=.*[\W_]).+$/', $request->new_password)) {
        //     Log::error('Failed to add new password: ' . $request->new_password);
        //     $response = [
        //         'data' => '',
        //         'meta' => [
        //             'message' => 'Invalid password format. New password must have uppercase, lowercase, symbol and number.',
        //             'status_code' => Response::HTTP_BAD_REQUEST
        //         ]
        //     ];
        //     return response()->json($response, Response::HTTP_BAD_REQUEST);
        // }

        $result = $this->respondToNewPasswordChallenge($request->email, $request->new_password, $request->session);

        if ($result['status'] != 'failed') {
            $userData = User::where('email', $request->email)->first();
            if ($userData) {
                Auth::login($userData);
                $user = Auth::user();
                $userData->password = $request->new_password;
                $userData->auth_token = $result['access_token'];
                $userData->refresh_token = $result['refresh_token'];
                $userData->save();
                $status = "LOGIN_SUCCESSFUL";

                $data = [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'email_verified_at' => null,
                    'role_id' => $user->role_id,
                    'status' => $status
                ];

                $response = [
                    'data' => $data,
                    'auth_token' => $result['access_token'],
                    'session_token' => null,
                    'meta' => [
                        'message' => 'Login successful',
                        'status_code' => Response::HTTP_OK
                    ]
                ];

                return response()->json($response, Response::HTTP_OK);
            } else {
                Log::error('Security Audit: Failed to find user.');
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Login failed. User not found.',
                        'status_code' => Response::HTTP_BAD_REQUEST
                    ]
                ];

                return response()->json($response, Response::HTTP_BAD_REQUEST);
            }
        } else {
            Log::error('Security Audit: Failed to change password.');
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to change password. Please try again, make sure password have numeric, symbol and 5 length characters.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];

            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }
    }

    public function logout(Request $request)
    {
        try {

            $token = $request->header('Authorization');

            if (strpos($token, 'Bearer ') === 0) {
                $token = substr($token, 7);
                $user = User::where('auth_token', $token)->first();

                if (!$user) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Logout failed',
                            'status_code' => Response::HTTP_UNAUTHORIZED
                        ]
                    ];
                    return response()->json($response, Response::HTTP_UNAUTHORIZED);
                }

                $refresh_token = $user->refresh_token;
                $revoke_token = $this->revokeTokenFromCognito($refresh_token);

                if (!$revoke_token) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Logout failed',
                            'status_code' => Response::HTTP_UNAUTHORIZED
                        ]
                    ];
                    return response()->json($response, Response::HTTP_UNAUTHORIZED);
                }

                $user->auth_token = null;
                $user->refresh_token = null;
                $user->save();
            }

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Logout successful',
                    'status_code' => Response::HTTP_OK
                ]
            ];

            return response()->json($response, Response::HTTP_OK);
        } catch (\Exception $e) {
            // Something went wrong whilst attempting to encode the token
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Logout failed : ' . $e,
                    'status_code' => Response::HTTP_UNAUTHORIZED
                ]
            ];

            return response()->json($response, Response::HTTP_UNAUTHORIZED);
        }
    }
}
