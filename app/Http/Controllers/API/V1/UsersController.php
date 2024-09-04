<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerBillingAddress;
use App\Models\CustomerCategory;
use App\Models\CustomerContactPerson;
use App\Models\Employee;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class UsersController extends Controller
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

            if (!$user) {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Unauthorized: Invalid token.',
                        'status_code' => Response::HTTP_UNAUTHORIZED
                    ]
                ];
                return response()->json($response, Response::HTTP_UNAUTHORIZED);
            }
            return $user;
        }
    }

    public function addCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'email' => 'required|unique:customers,email',
            'nik' => 'required|max:20|string|regex:/^\d+$/|unique:customers,nik',
            'customer_category_id' => 'required|min:1|exists:customer_category,id',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'status' => 'required|boolean',
            'type' => 'required|in:person,company',
            'billing_address' => 'nullable|string',
            'billing_city' => 'nullable|string',
            'billing_postal_code' => 'nullable|regex:/^\d+$/|max:10',
            'billing_country' => 'nullable|string',
            'cp_name' => 'nullable|string',
            'cp_email' => 'nullable|unique:customer_contact_person,email',
            'cp_nik' => 'nullable|max:20|string|regex:/^\d+$/',
            'cp_category_id' => 'nullable|min:1|exists:customer_category,id',
            'cp_phone' => 'nullable|string|regex:/^\d+$/',
            'cp_address' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $createCustomer = Customer::create([
            'name' => $request->name,
            'email' => $request->email,
            'nik' => $request->nik,
            'customer_category_id' => $request->customer_category_id,
            'phone' => $request->phone,
            'pic' => $this->user->id,
            'type' => $request->type,
            'address' => $request->address,
            'status' => $request->status
        ]);

        if ($createCustomer) {

            if ($request->type == 'person') {
                $createContactPerson = CustomerContactPerson::create([
                    'name' => $request->name,
                    'customer_id' => $createCustomer->id,
                    'email' => $request->email,
                    'nik' => $request->nik,
                    'customer_category_id' => $request->customer_category_id,
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'is_pic_company' => 1
                ]);
            } else {
                $createContactPerson = CustomerContactPerson::create([
                    'name' => $request->cp_name,
                    'customer_id' => $createCustomer->id,
                    'email' => $request->cp_email,
                    'nik' => $request->cp_nik,
                    'customer_category_id' => $request->cp_category_id,
                    'phone' => $request->cp_phone,
                    'address' => $request->cp_address,
                    'is_pic_company' => 1
                ]);
            }

            if ($request->billing_address == null) {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully create customer.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            } else {
                $createBillingAddress = CustomerBillingAddress::create([
                    'customer_id' => $createCustomer->id,
                    'address' => $request->billing_address,
                    'city' => $request->billing_city,
                    'postal_code' => $request->billing_postal_code,
                    'country' => $request->billing_country
                ]);

                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully create customer.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create customer.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getCustomers(Request $request)
    {
        if ($this->user->role_id == 1) {
            $customers = Customer::with(['billingAddresses', 'pic', 'customerCategory', 'contactPerson'])->orderBy('customer_pid', 'asc')->get();

            $response = [
                'data' => $customers,
                'meta' => [
                    'message' => 'Customers data retrieved.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $customers = Customer::where('pic', $this->user->id)->with(['billingAddresses', 'category'])
                ->orderBy('customer_pid', 'asc')->get();

            $response = [
                'data' => $customers,
                'meta' => [
                    'message' => 'Customers data retrieved.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function updateCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'name' => 'required|string',
            'customer_category_id' => 'required',
            'email' => 'required|email',
            'nik' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'status' => 'required|boolean',
            'billing_address' => 'nullable|string',
            'billing_city' => 'nullable|string',
            'billing_postal_code' => 'nullable|regex:/^\d+$/|max:10',
            'billing_country' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $customer = Customer::where('id', $request->id)->first();

        if ($customer->pic != $this->user->id) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'You are not authorized to update this customer.',
                    'status_code' => Response::HTTP_UNAUTHORIZED
                ]
            ];
            return response()->json($response, Response::HTTP_UNAUTHORIZED);
        }

        $customer->name = $request->name;
        $customer->customer_category_id = $request->customer_category_id;
        $customer->email = $request->email;
        $customer->nik = $request->nik;
        $customer->phone = $request->phone;
        $customer->address = $request->address;
        $customer->status = $request->status;
        $customer->save();

        if ($request->billing_address != null) {
            $custBilling = CustomerBillingAddress::where('customer_id', $customer->id)->first();

            if ($custBilling) {
                $custBilling->address = $request->billing_address;
                $custBilling->city = $request->billing_city;
                $custBilling->postal_code = $request->billing_postal_code;
                $custBilling->country = $request->billing_country;
                $custBilling->save();
            } else {
                $createBillingAddress = CustomerBillingAddress::create([
                    'customer_id' => $customer->id,
                    'address' => $request->billing_address,
                    'city' => $request->billing_city,
                    'postal_code' => $request->billing_postal_code,
                    'country' => $request->billing_country
                ]);
            }
        }

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Update customer successful.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $customer = Customer::where('id', $request->id)->first();

        if ($customer) {

            if ($customer->pic != $this->user->id) {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'You are not authorized to delete this customer.',
                        'status_code' => Response::HTTP_UNAUTHORIZED
                    ]
                ];
                return response()->json($response, Response::HTTP_UNAUTHORIZED);
            }

            $custBilling = CustomerBillingAddress::where('customer_id', $customer->id)->first();
            if ($custBilling) {
                $custBilling->delete();
            }

            $customerContactPerson = CustomerContactPerson::where('customer_id', $request->id)->delete();
            $customer->delete();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Delete customer successful.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Customer not found.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }
    }

    public function editCustomerContactPerson(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'customer_id' => 'required',
            'name' => 'required|string',
            'email' => 'required|email',
            'nik' => 'required|max:20|string|regex:/^\d+$/',
            'customer_category_id' => 'required|min:1|exists:customer_category,id',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'is_pic_company' => 'required|boolean'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $contactPerson = CustomerContactPerson::where('id', $request->id)->first();

        if ($request->is_pic_company == 1) {

            if ($contactPerson->is_pic_company != 1) {
                $checkCP = CustomerContactPerson::where(['customer_id' => $request->customer_id, 'is_pic_company' => 1])->first();
                if ($checkCP) {
                    $checkCP->is_pic_company = 0;
                    $checkCP->save();
                }
            }

            $contactPerson->name = $request->name;
            $contactPerson->email = $request->email;
            $contactPerson->nik = $request->nik;
            $contactPerson->customer_category_id = $request->customer_category_id;
            $contactPerson->phone = $request->phone;
            $contactPerson->address = $request->address;
            $contactPerson->is_pic_company = $request->is_pic_company;
            $contactPerson->save();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Update contact person successful.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {

            if ($contactPerson->is_pic_company == 1) {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Failed to disable default PIC. You need to have at least 1 active PIC.',
                        'status_code' => Response::HTTP_BAD_REQUEST
                    ]
                ];
                return response()->json($response, Response::HTTP_BAD_REQUEST);
            }

            $contactPerson->name = $request->name;
            $contactPerson->email = $request->email;
            $contactPerson->nik = $request->nik;
            $contactPerson->customer_category_id = $request->customer_category_id;
            $contactPerson->phone = $request->phone;
            $contactPerson->address = $request->address;
            $contactPerson->is_pic_company = $request->is_pic_company;
            $contactPerson->save();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Update contact person successful.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function createCustomerContactPerson(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'customer_id' => 'required|string',
            'name' => 'required|string',
            'email' => 'required',
            'nik' => 'required|max:20|string|regex:/^\d+$/|unique:customer_contact_person,nik',
            'customer_category_id' => 'required|min:1|exists:customer_category,id',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'is_pic_company' => 'required|boolean'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        if ($request->is_pic_company == 1) {
            $checkCP = CustomerContactPerson::where('is_pic_company', 1)->first();
            if ($checkCP) {
                $checkCP->is_pic_company = 0;
                $checkCP->save();
            }
        }

        $createContactPerson = CustomerContactPerson::create([
            'name' => $request->name,
            'customer_id' => $request->customer_id,
            'customer_category_id' => $request->customer_category_id,
            'email' => $request->email,
            'nik' => $request->nik,
            'phone' => $request->phone,
            'address' => $request->address,
            'is_pic_company' => $request->is_pic_company,
        ]);

        if ($createContactPerson) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Create contact person successful.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create contact person.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function addCustomerCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:customer_category,name',
            'description' => 'string|nullable'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $customerCategory = CustomerCategory::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($customerCategory) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create customer category.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create customer category.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getCustomerCategory(Request $request)
    {
        $customerCategory = CustomerCategory::orderBy('name', 'asc')->get();

        $response = [
            'data' => $customerCategory,
            'meta' => [
                'message' => 'Successfully get customer category.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteCustomerCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $checkCustomer = Customer::where('customer_category_id', $request->id)->first();

        if ($checkCustomer) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete customer category. Customer is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = CustomerCategory::where('id', $request->id)->delete();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete customer category.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function addSuppliers(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'email' => 'required|unique:suppliers,email',
            'nik' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'status' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $createSupplier = Supplier::create([
            'name' => $request->name,
            'email' => $request->email,
            'nik' => $request->nik,
            'phone' => $request->phone,
            'pic' => $this->user->id,
            'address' => $request->address,
            'status' => $request->status
        ]);

        if ($createSupplier) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create supplier.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create supplier.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getSuppliers(Request $request)
    {
        if ($this->user->role_id == 1) {
            $suppliers = Supplier::orderBy('supplier_pid', 'asc')->get();

            $response = [
                'data' => $suppliers,
                'meta' => [
                    'message' => 'Suppliers data retrieved.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $suppliers = Supplier::where('pic', $this->user->id)->orderBy('name', 'asc')->get();

            $response = [
                'data' => $suppliers,
                'meta' => [
                    'message' => 'Suppliers data retrieved.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function updateSupplier(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'name' => 'required|string',
            'email' => 'required|email',
            'nik' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'status' => 'required|boolean',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $supplier = Supplier::where('id', $request->id)->first();

        if ($supplier->pic != $this->user->id) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'You are not authorized to delete this supplier.',
                    'status_code' => Response::HTTP_UNAUTHORIZED
                ]
            ];
            return response()->json($response, Response::HTTP_UNAUTHORIZED);
        }

        $supplier->name = $request->name;
        $supplier->email = $request->email;
        $supplier->nik = $request->nik;
        $supplier->phone = $request->phone;
        $supplier->address = $request->address;
        $supplier->status = $request->status;
        $supplier->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update supplier.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteSupplier(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $supplier = Supplier::where('id', $request->id)->first();

        if ($supplier) {

            if ($supplier->pic != $this->user->id) {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'You are not authorized to delete this supplier.',
                        'status_code' => Response::HTTP_UNAUTHORIZED
                    ]
                ];
                return response()->json($response, Response::HTTP_UNAUTHORIZED);
            }

            $supplier->delete();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Delete supplier successful.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Supplier not found.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }
    }

    public function getEmployee(Request $request)
    {
        $employee = Employee::with('user.role')->orderBy('employee_pid', 'asc')->get();

        if ($employee->isNotEmpty()) {
            $response = [
                'data' => $employee,
                'meta' => [
                    'message' => 'Employee data retrieved.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'No employee found.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function updateEmployee(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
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

        if ($this->user->role_id != 1) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'You are not authorized to update employee.',
                    'status_code' => Response::HTTP_UNAUTHORIZED
                ]
            ];
            return response()->json($response, Response::HTTP_UNAUTHORIZED);
        }

        $user = User::where('id', $request->id)->first();
        if ($user) {
            $user->name = $request->name;
            $user->role_id = $request->role_id;
            $user->save();

            $employee = Employee::where('user_id', $request->user_id)->first();
            $employee->name = $request->name;
            $employee->nik = $request->nik;
            $employee->phone = $request->phone;
            $employee->address = $request->address;
            $employee->status = $request->status;
            $employee->save();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully update employee.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Employee not found.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }
    }

    public function filterEmployee(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'role_id' => 'nullable',
            'status' => 'required',
            'sort_by' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $status = $request->input('status', 1);

        $query = Employee::join('users', 'employee.user_id', '=', 'users.id')
            ->select('employee.*', 'users.role_id');

        if ($request->has('role_id') && !empty($request->input('role_id'))) {
            $query->where('users.role_id', $request->input('role_id'));
        }

        $query->where('employee.status', $status);

        if ($request->has('sort_by') && !empty($request->input('sort_by'))) {
            $query->orderBy('employee.name', $request->input('sort_by'));
        } else {
            $query->orderBy('employee.name', 'asc');
        }

        $employees = $query->get();

        $response = [
            'data' => $employees,
            'meta' => [
                'message' => 'Successfully filter employee.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }
}
