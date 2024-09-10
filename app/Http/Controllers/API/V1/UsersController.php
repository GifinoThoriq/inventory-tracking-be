<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerBillingAddress;
use App\Models\CustomerCategory;
use App\Models\CustomerContactPerson;
use App\Models\CustomerPIC;
use App\Models\Employee;
use App\Models\Supplier;
use App\Models\SupplierContactPerson;
use App\Models\SupplierPIC;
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

    public function getPIC(Request $request)
    {
        $users = Employee::where('status', 1)->get();

        $data = $users->map(function ($user) {
            return [
                'pic_id' => $user->user_id,
                'is_pic_internal' => null,
                'name' => $user->name
            ];
        });

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'PIC data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function addCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'email' => 'required|unique:customers,email',
            'nik' => 'required|max:20|string|regex:/^\d+$/|unique:customers,nik',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'status' => 'required|boolean',
            'type' => 'required|in:person,company',
            'website' => 'required|string',
            'maps_url' => 'required|string',
            'billing_address' => 'nullable|string',
            'billing_city' => 'nullable|string',
            'billing_postal_code' => 'nullable|regex:/^\d+$/|max:10',
            'billing_country' => 'nullable|string',
            'pic' => 'required|array',
            'pic.*.pic_id' => [
                'required_with:pic|string|exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the PIC array.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'contactPerson' => 'nullable|array',
            'contactPerson.*.cp_name' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_email' => [
                'required_with:contactPerson',
                'unique:customer_contact_person,email',
                function ($attribute, $value, $fail) use ($request) {
                    $emails = array_column($request->contactPerson, 'cp_email');
                    if (count(array_filter($emails)) !== count(array_unique(array_filter($emails)))) {
                        $fail('The ' . $attribute . ' has a duplicate email within the contactPerson array.');
                    }
                }
            ],
            'contactPerson.*.cp_nik' => [
                'required_with:contactPerson',
                'max:20',
                'string',
                'regex:/^\d+$/',
                'unique:customer_contact_person,nik',
                function ($attribute, $value, $fail) use ($request) {
                    $niks = array_column($request->contactPerson, 'cp_nik');
                    if (count(array_filter($niks)) !== count(array_unique(array_filter($niks)))) {
                        $fail('The ' . $attribute . ' has a duplicate NIK within the contactPerson array.');
                    }
                }
            ],
            'contactPerson.*.cp_category_id' => 'required_with:contactPerson|min:1|exists:customer_category,id',
            'contactPerson.*.cp_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_address' => 'required_with:contactPerson|string',
            'contactPerson.*.is_pic_company' => 'required_with:contactPerson|boolean',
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
            'phone' => $request->phone,
            'type' => $request->type,
            'address' => $request->address,
            'website' => $request->website,
            'maps_url' => $request->maps_url,
            'status' => $request->status
        ]);

        if ($createCustomer) {

            if ($request->type == 'person') {
                $custCategory = CustomerCategory::where('name', 'Owner')->first();

                $createContactPerson = CustomerContactPerson::create([
                    'name' => $request->name,
                    'customer_id' => $createCustomer->id,
                    'email' => $request->email,
                    'nik' => $request->nik,
                    'customer_category_id' => $custCategory->id,
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'is_pic_company' => 1
                ]);
            } else {
                foreach ($request->contactPerson as $cp) {
                    $createContactPerson = CustomerContactPerson::create([
                        'name' => $cp['cp_name'],
                        'customer_id' => $createCustomer->id,
                        'email' => $cp['cp_email'],
                        'nik' => $cp['cp_nik'],
                        'customer_category_id' => $cp['cp_category_id'],
                        'phone' => $cp['cp_phone'],
                        'address' => $cp['cp_address'],
                        'is_pic_company' => $cp['is_pic_company']
                    ]);
                }
            }

            foreach ($request->pic as $p) {
                $createPic = CustomerPIC::create([
                    'pic_id' => $p['pic_id'],
                    'customer_id' => $createCustomer->id,
                    'is_pic_internal' => $p['is_pic_internal']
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
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        if ($this->user->role_id == 1) {
            $customers = Customer::with(['billingAddresses', 'pic.employee', 'contactPerson.customerCategory'])
                ->orderBy('customer_pid', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $customers = Customer::whereHas('pic', function ($query) {
                $query->where('pic_id', $this->user->id);
            })
                ->with(['billingAddresses', 'pic.employee', 'contactPerson.customerCategory'])
                ->orderBy('customer_pid', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $customers->map(function ($customer) {
            $pic = $customer->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $customer->id,
                'customer_pid' => $customer->customer_pid,
                'name' => $customer->name,
                'email' => $customer->email,
                'nik' => $customer->nik,
                'phone' => $customer->phone,
                'type' => $customer->type,
                'address' => $customer->address,
                'website' => $customer->website,
                'maps_url' => $customer->maps_url,
                'status' => $customer->status,
                'created_at' => $customer->created_at,
                'updated_at' => $customer->updated_at,
                'pic' => $pic,
                'contactPerson' => $customer->contactPerson,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $customers->currentPage(),
                'per_page' => $customers->perPage(),
                'total' => $customers->total(),
                'last_page' => $customers->lastPage(),
            ],
            'meta' => [
                'message' => 'Customers data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function updateCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'name' => 'required|string',
            'email' => 'required|email',
            'nik' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'website' => 'required|string',
            'maps_url' => 'required|string',
            'status' => 'required|boolean',
            'billing_address' => 'nullable|string',
            'billing_city' => 'nullable|string',
            'billing_postal_code' => 'nullable|regex:/^\d+$/|max:10',
            'billing_country' => 'nullable|string',
            'pic' => 'required|array',
            'pic.*.id' => 'nullable|exists:customer_pic_internal,id',
            'pic.*.pic_id' => [
                'required_with:pic|string',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate PIC within the PIC array.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'pic_new' => 'required|array',
            'pic_new.*.pic_id' => [
                'required_with:pic_new|string',
                function ($attribute, $value, $fail) use ($request) {
                    $picsNew = array_column($request->pic_new, 'pic_id');
                    if (count(array_filter($picsNew)) !== count(array_unique(array_filter($picsNew)))) {
                        $fail('The ' . $attribute . ' has a duplicate PIC within the PIC_NEW array.');
                    }
                }
            ],
            'pic_new.*.is_pic_internal' => 'required_with:pic_new|boolean',
            'contactPerson' => 'required|array',
            'contactPerson.*.cp_id' => 'nullable|exists:customer_contact_person,id',
            'contactPerson.*.cp_name' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_email' => [
                'required_with:contactPerson',
                'string',
                'email',
                function ($attribute, $value, $fail) use ($request) {
                    $contactPersonIds = array_column($request->contactPerson, 'cp_id');

                    if (!empty($contactPersonIds)) {
                        $existingEmails = CustomerContactPerson::where('email', $value)
                            ->whereNotIn('id', $contactPersonIds)
                            ->exists();

                        if ($existingEmails) {
                            $fail('The email address is already in use.');
                        }
                    } else {
                        $uniqueForCustomer = CustomerContactPerson::where('email', $value)
                            ->where('customer_id', $request->input('id'))
                            ->exists();

                        if ($uniqueForCustomer) {
                            $fail('The email address is already in use.');
                        }
                    }

                    $emails = array_column($request->contactPerson, 'cp_email');
                    if (count(array_filter($emails)) !== count(array_unique(array_filter($emails)))) {
                        $fail('The ' . $attribute . ' has a duplicate email within the contactPerson array.');
                    }
                }
            ],
            'contactPerson.*.cp_nik' => [
                'required_with:contactPerson',
                'max:20',
                'string',
                'regex:/^\d+$/',
                function ($attribute, $value, $fail) use ($request) {
                    $contactPersonIds = array_column($request->contactPerson, 'cp_id');

                    if (!empty($contactPersonIds)) {
                        $existingNIKs = CustomerContactPerson::where('nik', $value)
                            ->whereNotIn('id', $contactPersonIds) // Exclude current contact person
                            ->exists();

                        if ($existingNIKs) {
                            $fail('The NIK is already in use.');
                        }
                    } else {
                        $uniqueForCustomer = CustomerContactPerson::where('nik', $value)
                            ->where('customer_id', $request->input('id'))
                            ->exists();

                        if ($uniqueForCustomer) {
                            $fail('The NIK is already in use.');
                        }
                    }

                    $niks = array_column($request->contactPerson, 'cp_nik');
                    if (count(array_filter($niks)) !== count(array_unique(array_filter($niks)))) {
                        $fail('The ' . $attribute . ' has a duplicate NIK within the contactPerson array.');
                    }
                }
            ],
            'contactPerson.*.cp_category_id' => 'required_with:contactPerson|min:1|exists:customer_category,id',
            'contactPerson.*.cp_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_address' => 'required_with:contactPerson|string',
            'contactPerson.*.is_pic_company' => 'required_with:contactPerson|boolean',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $customer = Customer::where('id', $request->id)->first();
        $authorized = $customer->pic()->where('pic_id', $this->user->id)->exists();

        if (!$authorized && $this->user->role_id != 1) {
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
        $customer->email = $request->email;
        $customer->nik = $request->nik;
        $customer->phone = $request->phone;
        $customer->address = $request->address;
        $customer->status = $request->status;
        $customer->save();

        foreach ($request->contactPerson as $cp) {
            if (isset($cp['cp_id'])) {
                // Update existing contact person
                $contactPerson = CustomerContactPerson::find($cp['cp_id']);
                if ($contactPerson) {
                    $contactPerson->name = $cp['cp_name'];
                    $contactPerson->email = $cp['cp_email'];
                    $contactPerson->nik = $cp['cp_nik'];
                    $contactPerson->customer_category_id = $cp['cp_category_id'];
                    $contactPerson->phone = $cp['cp_phone'];
                    $contactPerson->address = $cp['cp_address'];
                    $contactPerson->is_pic_company = $cp['is_pic_company'];
                    $contactPerson->save();
                }
            } else {
                $createContactPerson = CustomerContactPerson::create([
                    'name' => $cp['cp_name'],
                    'customer_id' => $request->id,
                    'email' => $cp['cp_email'],
                    'nik' => $cp['cp_nik'],
                    'customer_category_id' => $cp['cp_category_id'],
                    'phone' => $cp['cp_phone'],
                    'address' => $cp['cp_address'],
                    'is_pic_company' => $cp['is_pic_company']
                ]);
            }
        }

        // Get existing PICs for the supplier
        $existingPics = CustomerPIC::where('customer_id', $request->id)->get()->keyBy('pic_id');

        // Process PIC updates and creations
        foreach ($request->pic_new as $pic) {
            if ($existingPics->has($pic['pic_id'])) {
                // Update existing PIC
                $existingPic = $existingPics->get($pic['pic_id']);
                $existingPic->update([
                    'is_pic_internal' => $pic['is_pic_internal']
                ]);
            } else {
                // Create new PIC
                CustomerPIC::create([
                    'pic_id' => $pic['pic_id'],
                    'customer_id' => $request->id,
                    'is_pic_internal' => $pic['is_pic_internal']
                ]);
            }
        }

        // Determine PICs to delete (those not in the `pic_new` array)
        $picNewIds = array_column($request->pic_new, 'pic_id');
        $picsToDelete = $existingPics->filter(function ($pic) use ($picNewIds) {
            return !in_array($pic->pic_id, $picNewIds);
        })->pluck('id');

        // Delete obsolete PICs
        CustomerPIC::whereIn('id', $picsToDelete)->delete();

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

            $authorized = $customer->pic()->where('pic_id', $this->user->id)->exists();

            if (!$authorized && $this->user->role_id != 1) {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'You are not authorized to update this customer.',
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
            $customerPIC = CustomerPIC::where('customer_id', $request->id)->delete();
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

    public function filterCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'nullable',
            'status' => 'nullable',
            'sort_by' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $type = $request->input('type');
        $status = $request->input('status');
        $sortBy = $request->input('sort_by');

        $query = Customer::with(['billingAddresses', 'pic', 'contactPerson.customerCategory']);

        if ($status != null) {
            $query->where('status', $status);
        }

        if ($type != null) {
            $query->where('type', $type);
        }

        if ($sortBy != null) {
            $query->orderBy('created_at', $sortBy);
        } else {
            $query->orderBy('created_at', 'asc');
        }

        $customers = $query->paginate($perPage, ['*'], 'page', $page);

        $data = $customers->map(function ($customer) {
            $pic = $customer->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $customer->id,
                'customer_pid' => $customer->customer_pid,
                'name' => $customer->name,
                'email' => $customer->email,
                'nik' => $customer->nik,
                'phone' => $customer->phone,
                'type' => $customer->type,
                'address' => $customer->address,
                'website' => $customer->website,
                'maps_url' => $customer->maps_url,
                'status' => $customer->status,
                'created_at' => $customer->created_at,
                'updated_at' => $customer->updated_at,
                'pic' => $pic,
                'contactPerson' => $customer->contactPerson,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $customers->currentPage(),
                'per_page' => $customers->perPage(),
                'total' => $customers->total(),
                'last_page' => $customers->lastPage(),
            ],
            'meta' => [
                'message' => 'Customers data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function searchCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'search' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $searchTerm = $request->input('search');

        if ($request->filled('search')) {
            $customers = Customer::with(['billingAddresses', 'pic', 'contactPerson.customerCategory'])
                ->where('name', 'LIKE', "%{$searchTerm}%")
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $customers = Customer::with(['billingAddresses', 'pic', 'contactPerson.customerCategory'])
                ->paginate($perPage, ['*'], 'page', $page);
        }


        $data = $customers->map(function ($customer) {
            $pic = $customer->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $customer->id,
                'customer_pid' => $customer->customer_pid,
                'name' => $customer->name,
                'email' => $customer->email,
                'nik' => $customer->nik,
                'phone' => $customer->phone,
                'type' => $customer->type,
                'address' => $customer->address,
                'website' => $customer->website,
                'maps_url' => $customer->maps_url,
                'status' => $customer->status,
                'created_at' => $customer->created_at,
                'updated_at' => $customer->updated_at,
                'pic' => $pic,
                'contactPerson' => $customer->contactPerson,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $customers->currentPage(),
                'per_page' => $customers->perPage(),
                'total' => $customers->total(),
                'last_page' => $customers->lastPage(),
            ],
            'meta' => [
                'message' => 'Customers data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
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
            'nik' => 'required|max:20|string|regex:/^\d+$/|unique:suppliers,nik',
            'phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'website' => 'nullable|string',
            'maps_url' => 'nullable|string',
            'status' => 'required|boolean',
            'type' => 'required|in:person,company',
            'pic' => 'required|array',
            'pic.*.pic_id' => [
                'required_with:pic|string|exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the PIC array.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'contactPerson' => 'nullable|array',
            'contactPerson.*.cp_name' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_email' => [
                'required_with:contactPerson',
                'unique:supplier_contact_person,email',
                function ($attribute, $value, $fail) use ($request) {
                    $emails = array_column($request->contactPerson, 'cp_email');
                    if (count(array_filter($emails)) !== count(array_unique(array_filter($emails)))) {
                        $fail('The ' . $attribute . ' has a duplicate email within the contactPerson array.');
                    }
                }
            ],
            'contactPerson.*.cp_nik' => [
                'required_with:contactPerson',
                'max:20',
                'string',
                'regex:/^\d+$/',
                'unique:supplier_contact_person,nik',
                function ($attribute, $value, $fail) use ($request) {
                    $niks = array_column($request->contactPerson, 'cp_nik');
                    if (count(array_filter($niks)) !== count(array_unique(array_filter($niks)))) {
                        $fail('The ' . $attribute . ' has a duplicate NIK within the contactPerson array.');
                    }
                }
            ],
            'contactPerson.*.cp_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_address' => 'required_with:contactPerson|string',
            'contactPerson.*.is_pic_company' => 'required_with:contactPerson|boolean',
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
            'type' => $request->type,
            'address' => $request->address,
            'website' => $request->website,
            'maps_url' => $request->maps_url,
            'status' => $request->status
        ]);

        if ($createSupplier) {

            if ($request->type == 'person') {
                $createContactPerson = SupplierContactPerson::create([
                    'name' => $request->name,
                    'supplier_id' => $createSupplier->id,
                    'email' => $request->email,
                    'nik' => $request->nik,
                    'phone' => $request->phone,
                    'address' => $request->address,
                    'is_pic_company' => 1
                ]);
            } else {
                foreach ($request->contactPerson as $cp) {
                    $createContactPerson = SupplierContactPerson::create([
                        'name' => $cp['cp_name'],
                        'supplier_id' => $createSupplier->id,
                        'email' => $cp['cp_email'],
                        'nik' => $cp['cp_nik'],
                        'phone' => $cp['cp_phone'],
                        'address' => $cp['cp_address'],
                        'is_pic_company' => $cp['is_pic_company']
                    ]);
                }
            }

            foreach ($request->pic as $p) {
                $createPic = SupplierPIC::create([
                    'pic_id' => $p['pic_id'],
                    'supplier_id' => $createSupplier->id,
                    'is_pic_internal' => $p['is_pic_internal']
                ]);
            }

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create suppliers.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create suppliers.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getSuppliers(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        if ($this->user->role_id == 1) {
            $suppliers = Supplier::with(['pic.employee', 'contactPerson'])
                ->orderBy('supplier_pid', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $suppliers = Supplier::whereHas('pic', function ($query) {
                $query->where('pic_id', $this->user->id);
            })
                ->with(['pic.employee', 'contactPerson'])
                ->orderBy('supplier_pid', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $suppliers->map(function ($supplier) {
            $pic = $supplier->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $supplier->id,
                'supplier_pid' => $supplier->supplier_pid,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'nik' => $supplier->nik,
                'phone' => $supplier->phone,
                'type' => $supplier->type,
                'address' => $supplier->address,
                'status' => $supplier->status,
                'created_at' => $supplier->created_at,
                'updated_at' => $supplier->updated_at,
                'pic' => $pic,
                'contactPerson' => $supplier->contactPerson,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $suppliers->currentPage(),
                'per_page' => $suppliers->perPage(),
                'total' => $suppliers->total(),
                'last_page' => $suppliers->lastPage(),
            ],
            'meta' => [
                'message' => 'Suppliers data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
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
            'website' => 'nullable|string',
            'maps_url' => 'nullable|string',
            'status' => 'required|boolean',
            'pic' => 'required|array',
            'pic.*.pic_id' => [
                'required_with:pic|string',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate PIC within the PIC array.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'pic_new' => 'required|array',
            'pic_new.*.pic_id' => [
                'required_with:pic_new|string',
                function ($attribute, $value, $fail) use ($request) {
                    $picsNew = array_column($request->pic_new, 'pic_id');
                    if (count(array_filter($picsNew)) !== count(array_unique(array_filter($picsNew)))) {
                        $fail('The ' . $attribute . ' has a duplicate PIC within the PIC_NEW array.');
                    }
                }
            ],
            'pic_new.*.is_pic_internal' => 'required_with:pic_new|boolean',
            'contactPerson' => 'required|array',
            'contactPerson.*.cp_id' => 'nullable|exists:supplier_contact_person,id',
            'contactPerson.*.cp_name' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_email' => [
                'required_with:contactPerson',
                'string',
                'email',
                function ($attribute, $value, $fail) use ($request) {
                    $contactPersonIds = array_column($request->contactPerson, 'cp_id');

                    if (!empty($contactPersonIds)) {
                        $existingEmails = SupplierContactPerson::where('email', $value)
                            ->whereNotIn('id', $contactPersonIds)
                            ->exists();

                        if ($existingEmails) {
                            $fail('The email address is already in use.');
                        }
                    } else {
                        $uniqueForCustomer = SupplierContactPerson::where('email', $value)
                            ->where('supplier_id', $request->input('id'))
                            ->exists();

                        if ($uniqueForCustomer) {
                            $fail('The email address is already in use.');
                        }
                    }

                    $emails = array_column($request->contactPerson, 'cp_email');
                    if (count(array_filter($emails)) !== count(array_unique(array_filter($emails)))) {
                        $fail('The ' . $attribute . ' has a duplicate email within the contactPerson array.');
                    }
                }
            ],
            'contactPerson.*.cp_nik' => [
                'required_with:contactPerson',
                'max:20',
                'string',
                'regex:/^\d+$/',
                function ($attribute, $value, $fail) use ($request) {
                    $contactPersonIds = array_column($request->contactPerson, 'cp_id');

                    if (!empty($contactPersonIds)) {
                        $existingNIKs = SupplierContactPerson::where('nik', $value)
                            ->whereNotIn('id', $contactPersonIds) // Exclude current contact person
                            ->exists();

                        if ($existingNIKs) {
                            $fail('The NIK is already in use.');
                        }
                    } else {
                        $uniqueForCustomer = SupplierContactPerson::where('nik', $value)
                            ->where('supplier_id', $request->input('id'))
                            ->exists();

                        if ($uniqueForCustomer) {
                            $fail('The NIK is already in use.');
                        }
                    }

                    $niks = array_column($request->contactPerson, 'cp_nik');
                    if (count(array_filter($niks)) !== count(array_unique(array_filter($niks)))) {
                        $fail('The ' . $attribute . ' has a duplicate NIK within the contactPerson array.');
                    }
                }
            ],
            'contactPerson.*.cp_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_address' => 'required_with:contactPerson|string',
            'contactPerson.*.is_pic_company' => 'required_with:contactPerson|boolean',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $supplier = Supplier::where('id', $request->id)->first();
        $authorized = $supplier->pic()->where('pic_id', $this->user->id)->exists();

        if (!$authorized && $this->user->role_id != 1) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'You are not authorized to update this customer.',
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
        $supplier->website = $request->website;
        $supplier->maps_url = $request->maps_url;
        $supplier->status = $request->status;
        $supplier->save();

        foreach ($request->contactPerson as $cp) {
            if (isset($cp['cp_id'])) {
                // Update existing contact person
                $contactPerson = SupplierContactPerson::find($cp['cp_id']);
                if ($contactPerson) {
                    $contactPerson->name = $cp['cp_name'];
                    $contactPerson->email = $cp['cp_email'];
                    $contactPerson->nik = $cp['cp_nik'];
                    $contactPerson->phone = $cp['cp_phone'];
                    $contactPerson->address = $cp['cp_address'];
                    $contactPerson->is_pic_company = $cp['is_pic_company'];
                    $contactPerson->save();
                }
            } else {
                $createContactPerson = SupplierContactPerson::create([
                    'name' => $cp['cp_name'],
                    'supplier_id' => $request->id,
                    'email' => $cp['cp_email'],
                    'nik' => $cp['cp_nik'],
                    'phone' => $cp['cp_phone'],
                    'address' => $cp['cp_address'],
                    'is_pic_company' => $cp['is_pic_company']
                ]);
            }
        }

        // Get existing PICs for the supplier
        $existingPics = SupplierPIC::where('supplier_id', $request->id)->get()->keyBy('pic_id');

        // Process PIC updates and creations
        foreach ($request->pic_new as $pic) {
            if ($existingPics->has($pic['pic_id'])) {
                // Update existing PIC
                $existingPic = $existingPics->get($pic['pic_id']);
                $existingPic->update([
                    'is_pic_internal' => $pic['is_pic_internal']
                ]);
            } else {
                // Create new PIC
                SupplierPIC::create([
                    'pic_id' => $pic['pic_id'],
                    'supplier_id' => $request->id,
                    'is_pic_internal' => $pic['is_pic_internal']
                ]);
            }
        }

        // Determine PICs to delete (those not in the `pic_new` array)
        $picNewIds = array_column($request->pic_new, 'pic_id');
        $picsToDelete = $existingPics->filter(function ($pic) use ($picNewIds) {
            return !in_array($pic->pic_id, $picNewIds);
        })->pluck('id');

        // Delete obsolete PICs
        SupplierPIC::whereIn('id', $picsToDelete)->delete();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Update supplier successful.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function filterSupplier(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'nullable',
            'status' => 'nullable',
            'sort_by' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $type = $request->input('type');
        $status = $request->input('status');
        $sortBy = $request->input('sort_by');

        $query = Supplier::with(['pic', 'contactPerson']);

        if ($status != null) {
            $query->where('status', $status);
        }

        if ($type != null) {
            $query->where('type', $type);
        }

        if ($sortBy != null) {
            $query->orderBy('created_at', $sortBy);
        } else {
            $query->orderBy('created_at', 'asc');
        }

        $suppliers = $query->paginate($perPage, ['*'], 'page', $page);

        $data = $suppliers->map(function ($supplier) {
            $pic = $supplier->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $supplier->id,
                'supplier_pid' => $supplier->supplier_pid,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'nik' => $supplier->nik,
                'phone' => $supplier->phone,
                'type' => $supplier->type,
                'address' => $supplier->address,
                'status' => $supplier->status,
                'created_at' => $supplier->created_at,
                'updated_at' => $supplier->updated_at,
                'pic' => $pic,
                'contactPerson' => $supplier->contactPerson,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $suppliers->currentPage(),
                'per_page' => $suppliers->perPage(),
                'total' => $suppliers->total(),
                'last_page' => $suppliers->lastPage(),
            ],
            'meta' => [
                'message' => 'Suppliers data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function searchSupplier(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'search' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $searchTerm = $request->input('search');

        if ($request->filled('search')) {
            $suppliers = Supplier::with(['pic', 'contactPerson'])
                ->where('name', 'LIKE', "%{$searchTerm}%")->paginate($perPage, ['*'], 'page', $page);
        } else {
            $suppliers = Supplier::with(['pic', 'contactPerson'])->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $suppliers->map(function ($supplier) {
            $pic = $supplier->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $supplier->id,
                'supplier_pid' => $supplier->supplier_pid,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'nik' => $supplier->nik,
                'phone' => $supplier->phone,
                'type' => $supplier->type,
                'address' => $supplier->address,
                'status' => $supplier->status,
                'created_at' => $supplier->created_at,
                'updated_at' => $supplier->updated_at,
                'pic' => $pic,
                'contactPerson' => $supplier->contactPerson,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $suppliers->currentPage(),
                'per_page' => $suppliers->perPage(),
                'total' => $suppliers->total(),
                'last_page' => $suppliers->lastPage(),
            ],
            'meta' => [
                'message' => 'Suppliers data retrieved.',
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

            $authorized = $supplier->pic()->where('pic_id', $this->user->id)->exists();

            if (!$authorized && $this->user->role_id != 1) {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'You are not authorized to update this customer.',
                        'status_code' => Response::HTTP_UNAUTHORIZED
                    ]
                ];
                return response()->json($response, Response::HTTP_UNAUTHORIZED);
            }

            $supplierContactPerson = SupplierContactPerson::where('supplier_id', $request->id)->delete();
            $deletePIC = SupplierPIC::where('supplier_id', $request->id)->delete();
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
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $employee = Employee::with('user.role')->orderBy('employee_pid', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        if ($employee->isNotEmpty()) {
            $response = [
                'data' => $employee->items(),
                'pagination' => [
                    'current_page' => $employee->currentPage(),
                    'per_page' => $employee->perPage(),
                    'total' => $employee->total(),
                    'last_page' => $employee->lastPage(),
                ],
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
            'status' => 'nullable',
            'sort_by' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $status = $request->input('status');
        $role_id = $request->input('role_id');
        $sortBy = $request->input('sort_by');

        $query = Employee::with('user.role')
            ->join('users', 'employee.user_id', '=', 'users.id')
            ->select('employee.*');

        if ($role_id != null) {
            $query->where('users.role_id', $role_id);
        }

        if ($status != null) {
            $query->where('employee.status', $status);
        }

        if ($sortBy != null) {
            $query->orderBy('employee.created_at', $sortBy);
        } else {
            $query->orderBy('employee.name', 'asc');
        }


        $employees = $query->paginate($perPage, ['*'], 'page', $page);

        $response = [
            'data' => $employees->items(),
            'pagination' => [
                'current_page' => $employees->currentPage(),
                'per_page' => $employees->perPage(),
                'total' => $employees->total(),
                'last_page' => $employees->lastPage(),
            ],
            'meta' => [
                'message' => 'Successfully filter employee.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function searchEmployee(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'search' => 'nullable|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $searchTerm = $request->input('search');

        if ($request->filled('search')) {
            $employee = Employee::with('user.role')
                ->where('name', 'LIKE', "%{$searchTerm}%")->paginate($perPage, ['*'], 'page', $page);
        } else {
            $employee = Employee::with('user.role')
                ->paginate($perPage, ['*'], 'page', $page);
        }



        $response = [
            'data' => $employee->items(),
            'pagination' => [
                'current_page' => $employee->currentPage(),
                'per_page' => $employee->perPage(),
                'total' => $employee->total(),
                'last_page' => $employee->lastPage(),
            ],
            'meta' => [
                'message' => 'Employee data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }
}
