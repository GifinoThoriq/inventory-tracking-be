<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\CustomerAttachment;
use App\Models\CustomerBillingAddress;
use App\Models\CustomerCategory;
use App\Models\CustomerContactPerson;
use App\Models\CustomerContactPersonPIC;
use App\Models\CustomerFirm;
use App\Models\CustomerPIC;
use App\Models\CustomerSector;
use App\Models\Employee;
use App\Models\EmployeeContract;
use App\Models\Inventory;
use App\Models\LoyalCustomerProgram;
use App\Models\ProjectCustomer;
use App\Models\Supplier;
use App\Models\SupplierContactPerson;
use App\Models\SupplierContactPersonPIC;
use App\Models\SupplierPIC;
use App\Models\SupplierProduct;
use App\Models\SupplierProductMapping;
use App\Models\SupplierSource;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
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
            'email' => 'required|unique:customers,email|email',
            'nib' => 'required|max:20|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'wa_phone' => 'required|string|regex:/^\d+$/',
            'address' => 'nullable|string',
            'address_line_2' => 'nullable|string',
            'address_line_3' => 'nullable|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'status' => 'required|boolean',
            'type' => 'required|in:person,company',
            'website' => 'required|string',
            'maps_url' => 'required|string',
            'customer_firm_id' => 'required|exists:customer_firm,id',
            'loyal_customer_program_id' => 'required|exists:loyal_customer_program,id',
            'customer_sector_id' => 'required|exists:customer_sector,id',
            'billing_address' => 'nullable|string',
            'billing_city' => 'nullable|string',
            'billing_postal_code' => 'nullable|regex:/^\d+$/|max:10',
            'billing_country' => 'nullable|string',
            'attachments' => 'required',
            'attachments.*' => 'required|file|max:10240',
            'profile_picture' => 'nullable|required_if:type,person',
            'profile_picture.*' => 'required_with:profile_picture|file|mimes:jpg,png|max:5120',
            'pic' => 'required',
            'pic.*.pic_id' => [
                'required_with:pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the PIC array.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'contactPerson' => 'nullable',
            'contactPerson.*.cp_name' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_email' => [
                'required_with:contactPerson',
                'email',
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
                'regex:/^\d+$/'
            ],
            'contactPerson.*.cp_category_id' => 'required_with:contactPerson|min:1|exists:customer_category,id',
            'contactPerson.*.cp_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_wa_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_address' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_city' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_province' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_country' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_postal_code' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.is_pic_company' => 'required_with:contactPerson',
            'contactPerson.*.cp_loyal_customer_program_id' => 'required_with:contactPerson',
            'contactPerson.*.cp_pic' => 'nullable',
            'contactPerson.*.cp_pic.*.pic_id' => [
                'required_with:contactPerson.*.cp_pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->contactPerson, 'cp_pic.pic_id'); // Adjusted to access nested cp_pic array
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the cp_pic array.');
                    }
                }
            ],
            'contactPerson.*.cp_pic.*.is_pic_head' => 'required_with:contactPerson.*.cp_pic',
            'contactPerson.*.cp_attachments' => 'required_with:contactPerson',
            'contactPerson.*.cp_attachments.*' => 'required_with:contactPerson.*.cp_attachments|file|max:10240',
            'contactPerson.*.cp_profile_picture' => 'required_with:contactPerson',
            'contactPerson.*.cp_profile_picture.*' => 'required_with:contactPerson.*.cp_profile_picture|file|mimes:jpg,png|max:5120'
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
            $createCustomer = Customer::create([
                'name' => $request->name,
                'email' => $request->email,
                'nib' => $request->nib,
                'phone' => $request->phone,
                'wa_phone' => $request->wa_phone,
                'type' => $request->type,
                'address' => $request->address ?? null,
                'address_line_2' => $request->address_line_2 ?? null,
                'address_line_3' => $request->address_line_3 ?? null,
                'city' => $request->city,
                'province' => $request->province,
                'country' => $request->country,
                'postal_code' => $request->postal_code,
                'website' => $request->website,
                'maps_url' => $request->maps_url,
                'status' => $request->status,
                'customer_firm_id' => $request->customer_firm_id,
                'loyal_customer_program_id' => $request->loyal_customer_program_id,
                'customer_sector_id' => $request->customer_sector_id,
            ]);

            $picData = json_decode($request->input('pic'), true);

            if ($request->hasFile('attachments')) {
                foreach ($request->file('attachments') as $attachment) {
                    if ($attachment->isValid()) {
                        $fileName = $attachment->getClientOriginalName();
                        $path = $attachment->storeAs(
                            "customers/{$createCustomer->customer_pid}/attachments",
                            $fileName,
                            's3'
                        );

                        $createCustomer->attachments()->create([
                            'attachment_path' => $path,
                            'type' => 'identity_document'
                        ]);
                    } else {
                        Log::error('Invalid Customer Attachment:', ['file' => $attachment]);
                    }
                }
            }

            if ($createCustomer && $request->type == 'person') {
                $custCategory = CustomerCategory::where('name', 'Owner')->first();

                $createContactPerson = CustomerContactPerson::create([
                    'name' => $request->name,
                    'customer_id' => $createCustomer->id,
                    'email' => $request->email,
                    'nik' => $request->nib,
                    'customer_category_id' => $custCategory->id,
                    'phone' => $request->phone,
                    'wa_phone' => $request->wa_phone,
                    'address' => $request->address,
                    'city' => $request->city,
                    'province' => $request->province,
                    'country' => $request->country,
                    'postal_code' => $request->postal_code,
                    'is_pic_company' => 1,
                    'loyal_customer_program_id' => $request->loyal_customer_program_id
                ]);

                foreach ($picData as $p) {
                    $createPic = CustomerContactPersonPIC::create([
                        'pic_id' => $p['pic_id'],
                        'contact_person_id' => $createContactPerson->id,
                        'is_pic_head' => $p['is_pic_internal']
                    ]);
                }

                foreach ($request->file('attachments') as $attachment) {
                    if ($attachment->isValid()) {
                        $fileName = $attachment->getClientOriginalName();
                        $path = $attachment->storeAs(
                            "customers/{$createCustomer->customer_pid}/contact-person/{$createContactPerson->cp_pid}/attachments",
                            $fileName,
                            's3'
                        );
                        $createContactPerson->attachments()->create([
                            'attachment_path' => $path,
                            'type' => 'identity_document'
                        ]);
                    } else {
                        Log::error('Invalid Contact Person Attachment:', ['file' => $attachment]);
                    }
                }

                if ($request->hasFile('profile_picture')) {
                    foreach ($request->file('profile_picture') as $profilePict) {
                        if ($profilePict->isValid()) {
                            $fileName = $profilePict->getClientOriginalName();
                            $path = $profilePict->storeAs(
                                "customers/{$createCustomer->customer_pid}/contact-person/{$createContactPerson->cp_pid}/profile-pictures",
                                $fileName,
                                's3'
                            );

                            $createContactPerson->profilePicture()->create([
                                'attachment_path' => $path,
                                'type' => 'profile_picture'
                            ]);
                        } else {
                            Log::error('Invalid Contact Person Profile Picture:', ['file' => $profilePict]);
                        }
                    }
                }
            } else {
                foreach ($request->contactPerson as $cp) {
                    $createContactPerson = CustomerContactPerson::create([
                        'name' => $cp['cp_name'],
                        'customer_id' => $createCustomer->id,
                        'email' => $cp['cp_email'],
                        'nik' => $cp['cp_nik'],
                        'customer_category_id' => $cp['cp_category_id'],
                        'phone' => $cp['cp_phone'],
                        'wa_phone' => $cp['cp_wa_phone'],
                        'address' => $cp['cp_address'],
                        'city' => $cp['cp_city'],
                        'province' => $cp['cp_province'],
                        'country' => $cp['cp_country'],
                        'postal_code' => $cp['cp_postal_code'],
                        'is_pic_company' => $cp['is_pic_company'],
                        'loyal_customer_program_id' => $cp['cp_loyal_customer_program_id']
                    ]);

                    $cp_pic_data = json_decode($cp['cp_pic'], true);
                    foreach ($cp_pic_data as $pic) {
                        // Create the pic record associated with the contact person
                        $create_pic = CustomerContactPersonPIC::create([
                            'contact_person_id' => $createContactPerson->id,
                            'pic_id' => $pic['pic_id'],
                            'is_pic_head' => $pic['is_pic_head'],
                        ]);
                    }

                    if (isset($cp['cp_attachments']) && is_array($cp['cp_attachments'])) {
                        foreach ($cp['cp_attachments'] as $attachment) {
                            if ($attachment->isValid()) {
                                $fileName = $attachment->getClientOriginalName();
                                $path = $attachment->storeAs(
                                    "customers/{$createCustomer->customer_pid}/contact-person/{$createContactPerson->cp_pid}/attachments",
                                    $fileName,
                                    's3'
                                );
                                $createContactPerson->attachments()->create([
                                    'attachment_path' => $path,
                                    'type' => 'identity_document'
                                ]);
                            } else {
                                Log::error('Invalid Contact Person Attachment:', ['file' => $attachment]);
                            }
                        }
                    }

                    if (isset($cp['cp_profile_picture'])) {
                        foreach ($cp['cp_profile_picture'] as $profilePicture) {
                            if ($profilePicture->isValid()) {
                                $fileName = $profilePicture->getClientOriginalName();
                                $path = $profilePicture->storeAs(
                                    "customers/{$createCustomer->customer_pid}/contact-person/{$createContactPerson->cp_pid}/profile-pictures",
                                    $fileName,
                                    's3'
                                );
                                $createContactPerson->profilePicture()->create([
                                    'attachment_path' => $path,
                                    'type' => 'profile_picture'
                                ]);
                            } else {
                                Log::error('Invalid Contact Person Profile Picture:', ['file' => $attachment]);
                            }
                        }
                    }
                }
            }

            foreach ($picData as $p) {
                $createPic = CustomerPIC::create([
                    'pic_id' => $p['pic_id'],
                    'customer_id' => $createCustomer->id,
                    'is_pic_internal' => $p['is_pic_internal']
                ]);
            }

            if ($request->billing_address != null) {
                $createBillingAddress = CustomerBillingAddress::create([
                    'customer_id' => $createCustomer->id,
                    'address' => $request->billing_address,
                    'city' => $request->billing_city,
                    'postal_code' => $request->billing_postal_code,
                    'country' => $request->billing_country
                ]);
            }

            DB::commit();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create customer.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error in customer creation:', ['exception' => $e]);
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
            $customers = Customer::with([
                'billingAddresses',
                'pic.employee',
                'contactPerson.customerCategory',
                'contactPerson.pic.employee',
                'contactPerson.loyalCustomer',
                'loyalCustomer',
                'customerSector',
                'customerFirm',
                'attachments',
                'contactPerson.attachments',
                'contactPerson.profilePicture'
            ])
                ->orderBy('customer_pid', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $customers = Customer::whereHas('pic', function ($query) {
                $query->where('pic_id', $this->user->id);
            })
                ->with([
                    'billingAddresses',
                    'pic.employee',
                    'contactPerson.customerCategory',
                    'contactPerson.pic.employee',
                    'contactPerson.loyalCustomer',
                    'loyalCustomer',
                    'customerSector',
                    'customerFirm',
                    'attachments',
                    'contactPerson.attachments',
                    'contactPerson.profilePicture'
                ])
                ->orderBy('customer_pid', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $customers->map(function ($customer) {
            // Map the PIC information
            $pic = $customer->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            // Map contact person details including their PIC and related data
            $contactPerson = $customer->contactPerson->map(function ($contactPerson) {
                $pic = $contactPerson->pic->map(function ($pic) {
                    return [
                        'pic_id' => $pic->pic_id,
                        'is_pic_head' => $pic->is_pic_head,
                        'name' => $pic->employee->name,
                    ];
                });

                $attachments = $contactPerson->attachments->map(function ($attachment) {
                    return [
                        'id' => $attachment->id,
                        'attachment_path' => $attachment->attachment_path,
                        'type' => $attachment->type,
                        'file_name' => basename($attachment->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                    ];
                });

                $profilePictures = $contactPerson->profilePicture->map(function ($profilePicture) {
                    return [
                        'id' => $profilePicture->id,
                        'attachment_path' => $profilePicture->attachment_path,
                        'type' => $profilePicture->type,
                        'file_name' => basename($profilePicture->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($profilePicture->attachment_path), // Generate URL for S3 storage
                    ];
                });

                return [
                    'id' => $contactPerson->id,
                    'name' => $contactPerson->name,
                    'customer_id' => $contactPerson->customer_id,
                    'customer_category_id' => $contactPerson->customer_category_id,
                    'email' => $contactPerson->email,
                    'nik' => $contactPerson->nik,
                    'phone' => $contactPerson->phone,
                    'wa_phone' => $contactPerson->wa_phone,
                    'address' => $contactPerson->address,
                    'city' => $contactPerson->city,
                    'province' => $contactPerson->province,
                    'country' => $contactPerson->country,
                    'postal_code' => $contactPerson->postal_code,
                    'is_pic_company' => $contactPerson->is_pic_company,
                    'loyal_customer_program_id' => $contactPerson->loyal_customer_program_id,
                    'customer_category' => [
                        'id' => $contactPerson->customerCategory->id,
                        'name' => $contactPerson->customerCategory->name,
                        'description' => $contactPerson->customerCategory->description,
                    ],
                    'cp_loyal_customer' => [
                        'id' => $contactPerson->loyalCustomer->id,
                        'name' => $contactPerson->loyalCustomer->name,
                        'description' => $contactPerson->loyalCustomer->description,
                    ],
                    'pic' => $pic,
                    'cp_attachments' => $attachments,
                    'cp_profile_picture' => $profilePictures
                ];
            });

            $attachments = $customer->attachments->map(function ($attachment) {
                return [
                    'id' => $attachment->id,
                    'attachment_path' => $attachment->attachment_path,
                    'type' => $attachment->type,
                    'file_name' => basename($attachment->attachment_path), // Extract file name from path
                    'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                ];
            });

            return [
                'id' => $customer->id,
                'customer_pid' => $customer->customer_pid,
                'name' => $customer->name,
                'email' => $customer->email,
                'nib' => $customer->nib,
                'phone' => $customer->phone,
                'wa_phone' => $customer->wa_phone,
                'type' => $customer->type,
                'address' => $customer->address,
                'address_line_2' => $customer->address_line_2,
                'address_line_3' => $customer->address_line_3,
                'city' => $customer->city,
                'province' => $customer->province,
                'country' => $customer->country,
                'postal_code' => $customer->postal_code,
                'website' => $customer->website,
                'maps_url' => $customer->maps_url,
                'status' => $customer->status,
                'created_at' => $customer->created_at,
                'updated_at' => $customer->updated_at,
                'billing_addresses' => $customer->billingAddresses,
                'pic' => $pic,
                'contactPerson' => $contactPerson, // Use the mapped contact person data
                'loyal_customer' => $customer->loyalCustomer,
                'customer_sector' => $customer->customerSector,
                'customer_firm' => $customer->customerFirm,
                'attachments' => $attachments,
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

    public function getCustomerDetailById($id)
    {
        $customer = Customer::with([
            'billingAddresses',
            'pic.employee',
            'contactPerson.customerCategory',
            'contactPerson.pic.employee',
            'contactPerson.loyalCustomer',
            'loyalCustomer',
            'customerSector',
            'customerFirm',
            'attachments',
            'contactPerson.attachments',
            'contactPerson.profilePicture'
        ])
            ->where('id', $id)
            ->orderBy('customer_pid', 'asc')
            ->first();


        // Map the PIC information
        $pic = $customer->pic->map(function ($pic) {
            return [
                'pic_id' => $pic->pic_id,
                'is_pic_internal' => $pic->is_pic_internal,
                'name' => $pic->employee->name,
            ];
        });

        // Map contact person details including their PIC and related data
        $contactPerson = $customer->contactPerson->map(function ($contactPerson) {
            $pic = $contactPerson->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_head' => $pic->is_pic_head,
                    'name' => $pic->employee->name,
                ];
            });

            $attachments = $contactPerson->attachments->map(function ($attachment) {
                return [
                    'id' => $attachment->id,
                    'attachment_path' => $attachment->attachment_path,
                    'type' => $attachment->type,
                    'file_name' => basename($attachment->attachment_path), // Extract file name from path
                    'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                ];
            });

            $profilePictures = $contactPerson->profilePicture->map(function ($profilePicture) {
                return [
                    'id' => $profilePicture->id,
                    'attachment_path' => $profilePicture->attachment_path,
                    'type' => $profilePicture->type,
                    'file_name' => basename($profilePicture->attachment_path), // Extract file name from path
                    'file_url' => Storage::disk('s3')->url($profilePicture->attachment_path), // Generate URL for S3 storage
                ];
            });

            return [
                'id' => $contactPerson->id,
                'name' => $contactPerson->name,
                'customer_id' => $contactPerson->customer_id,
                'customer_category_id' => $contactPerson->customer_category_id,
                'email' => $contactPerson->email,
                'nik' => $contactPerson->nik,
                'phone' => $contactPerson->phone,
                'wa_phone' => $contactPerson->wa_phone,
                'address' => $contactPerson->address,
                'city' => $contactPerson->city,
                'province' => $contactPerson->province,
                'country' => $contactPerson->country,
                'postal_code' => $contactPerson->postal_code,
                'is_pic_company' => $contactPerson->is_pic_company,
                'loyal_customer_program_id' => $contactPerson->loyal_customer_program_id,
                'customer_category' => [
                    'id' => $contactPerson->customerCategory->id,
                    'name' => $contactPerson->customerCategory->name,
                    'description' => $contactPerson->customerCategory->description,
                ],
                'cp_loyal_customer' => [
                    'id' => $contactPerson->loyalCustomer->id,
                    'name' => $contactPerson->loyalCustomer->name,
                    'description' => $contactPerson->loyalCustomer->description,
                ],
                'pic' => $pic,
                'cp_attachments' => $attachments,
                'cp_profile_picture' => $profilePictures
            ];
        });

        $attachments = $customer->attachments->map(function ($attachment) {
            return [
                'id' => $attachment->id,
                'attachment_path' => $attachment->attachment_path,
                'type' => $attachment->type,
                'file_name' => basename($attachment->attachment_path), // Extract file name from path
                'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
            ];
        });

        $data = [
            'id' => $customer->id,
            'customer_pid' => $customer->customer_pid,
            'name' => $customer->name,
            'email' => $customer->email,
            'nib' => $customer->nib,
            'phone' => $customer->phone,
            'wa_phone' => $customer->wa_phone,
            'type' => $customer->type,
            'address' => $customer->address,
            'address_line_2' => $customer->address_line_2,
            'address_line_3' => $customer->address_line_3,
            'city' => $customer->city,
            'province' => $customer->province,
            'country' => $customer->country,
            'postal_code' => $customer->postal_code,
            'website' => $customer->website,
            'maps_url' => $customer->maps_url,
            'status' => $customer->status,
            'created_at' => $customer->created_at,
            'updated_at' => $customer->updated_at,
            'billing_addresses' => $customer->billingAddresses,
            'pic' => $pic,
            'contactPerson' => $contactPerson,
            'loyal_customer' => $customer->loyalCustomer,
            'customer_sector' => $customer->customerSector,
            'customer_firm' => $customer->customerFirm,
            'attachments' => $attachments,
        ];

        $response = [
            'data' => $data
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function updateCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'name' => 'required|string',
            'email' => 'required|email',
            'nib' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'wa_phone' => 'required|string|regex:/^\d+$/',
            'address' => 'nullable|string',
            'address_line_2' => 'nullable|string',
            'address_line_3' => 'nullable|string',
            'type' => 'required|in:person,company',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'website' => 'required|string',
            'maps_url' => 'required|string',
            'status' => 'required',
            'customer_firm_id' => 'required|exists:customer_firm,id',
            'loyal_customer_program_id' => 'required|exists:loyal_customer_program,id',
            'customer_sector_id' => 'required|exists:customer_sector,id',
            'deletedCpIds' => 'nullable',
            'attachmentDeleteIds' => 'nullable',
            'attachments' => 'required',
            'attachments.*.id' => 'nullable|string',
            'attachments.*.attachment_file' => 'required_with:attachments',
            'billing_address' => 'nullable|string',
            'billing_city' => 'nullable|string',
            'billing_postal_code' => 'nullable|regex:/^\d+$/|max:10',
            'billing_country' => 'nullable|string',
            'pic' => 'required',
            'pic.*.id' => 'nullable|exists:customer_pic_internal,id',
            'pic.*.pic_id' => [
                'required_with:pic',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate PIC within the PIC array.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic',
            'pic_new' => 'required',
            'pic_new.*.pic_id' => [
                'required_with:pic_new',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $picsNew = array_column($request->pic_new, 'pic_id');
                    if (count(array_filter($picsNew)) !== count(array_unique(array_filter($picsNew)))) {
                        $fail('The ' . $attribute . ' has a duplicate PIC within the PIC_NEW array.');
                    }
                }
            ],
            'pic_new.*.is_pic_internal' => 'required_with:pic_new',
            'contactPerson' => 'required',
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
                'regex:/^\d+$/'
            ],
            'contactPerson.*.cp_category_id' => 'required_with:contactPerson|min:1|exists:customer_category,id',
            'contactPerson.*.cp_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_wa_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_address' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_city' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_province' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_country' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_postal_code' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.is_pic_company' => 'required_with:contactPerson',
            'contactPerson.*.cp_loyal_customer_program_id' => 'required_with:contactPerson',
            'contactPerson.*.cp_pic' => 'required',
            'contactPerson.*.cp_pic.*.pic_id' => [
                'required_with:contactPerson.*.cp_pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->contactPerson, 'cp_pic.pic_id'); // Adjusted to access nested cp_pic array
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the cp_pic array.');
                    }
                }
            ],
            'contactPerson.*.cp_pic.*.is_pic_head' => 'required_with:contactPerson.*.cp_pic',
            'contactPerson.*.cp_pic_new' => 'required',
            'contactPerson.*.cp_pic_new.*.pic_id' => [
                'required_with:contactPerson.*.cp_pic_new',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->contactPerson, 'cp_pic_new.pic_id'); // Adjusted to access nested cp_pic array
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the cp_pic_new array.');
                    }
                }
            ],
            'contactPerson.*.cp_pic_new.*.is_pic_head' => 'required_with:contactPerson.*.cp_pic_new',
            'contactPerson.*.cp_attachments' => 'nullable|required_if:type,company',
            'contactPerson.*.cp_attachments.*.id' => 'nullable|string',
            'contactPerson.*.cp_attachments.*.attachment_file' => 'required_with:contactPerson.*.cp_attachments',
            'contactPerson.*.cp_attachmentDeleteIds' => 'nullable',
            'contactPerson.*.cp_profile_picture' => 'required',
            'contactPerson.*.cp_profile_picture.*.id' => 'nullable|string',
            'contactPerson.*.cp_profile_picture.*.profile_picturefile' => 'required_with:contactPerson.*.cp_profile_picture',
            'contactPerson.*.cp_profile_pictureDeleteIds' => 'nullable'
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

        //Check for attachments
        foreach ($request->attachments as $index => $attachment) {
            // Only check file if it's present and if id is null or empty
            if (empty($attachment['id']) && isset($attachment['attachment_file'])) {
                $file = $attachment['attachment_file'];

                // Check if the file is valid
                if (!$file->isValid()) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Attachment file ' . $index . ' is not valid.',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                }

                // Check file size (e.g., max 5MB)
                if ($file->getSize() > 5120 * 1024) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Attachment file ' . $index . ' may not be greater than 5MB.',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                }
            }
        }

        // Check for attachments and profile pictures in contactPerson
        foreach ($request->contactPerson as $contactIndex => $contact) {
            // Check for cp_attachments
            if ($request->type == 'company') {
                if (isset($contact['cp_attachments'])) {
                    foreach ($contact['cp_attachments'] as $attachmentIndex => $attachment) {
                        // Only check file if it's present and if id is null or empty
                        if (empty($attachment['id']) && isset($attachment['attachment_file'])) {
                            $file = $attachment['attachment_file'];

                            // Check if the file is valid
                            if (!$file->isValid()) {
                                $response = [
                                    'data' => '',
                                    'meta' => [
                                        'message' => 'Attachment file ' . $index . ' is not valid.',
                                        'status_code' => Response::HTTP_BAD_REQUEST
                                    ]
                                ];
                                return response()->json($response, Response::HTTP_BAD_REQUEST);
                            }

                            // Check file size (e.g., max 5MB)
                            if ($file->getSize() > 5120 * 1024) {
                                $response = [
                                    'data' => '',
                                    'meta' => [
                                        'message' => 'Attachment file ' . $index . ' may not be greater than 5MB.',
                                        'status_code' => Response::HTTP_BAD_REQUEST
                                    ]
                                ];
                                return response()->json($response, Response::HTTP_BAD_REQUEST);
                            }
                        }
                    }
                }
            }

            // Check for cp_profile_picture
            if (isset($contact['cp_profile_picture'])) {
                foreach ($contact['cp_profile_picture'] as $profileIndex => $profile) {
                    // Only check file if it's present and if id is null or empty
                    if (empty($profile['id']) && isset($profile['profile_picturefile'])) {
                        $file = $profile['profile_picturefile'];

                        // Check if the file is valid
                        if (!$file->isValid()) {
                            $response = [
                                'data' => '',
                                'meta' => [
                                    'message' => 'Profile picture file for contact ' . $contactIndex . ', profile' . $profileIndex . ' is not valid.',
                                    'status_code' => Response::HTTP_BAD_REQUEST
                                ]
                            ];
                            return response()->json($response, Response::HTTP_BAD_REQUEST);
                        }

                        // Check file type (allowing jpg, png)
                        $allowedExtensions = ['jpg', 'png', 'jpeg'];
                        if (!in_array($file->getClientOriginalExtension(), $allowedExtensions)) {
                            $response = [
                                'data' => '',
                                'meta' => [
                                    'message' => 'Profile picture file for contact ' . $contactIndex . ', profile' . $profileIndex . ' must be a JPG or PNG.',
                                    'status_code' => Response::HTTP_BAD_REQUEST
                                ]
                            ];
                            return response()->json($response, Response::HTTP_BAD_REQUEST);
                        }

                        // Check file size (e.g., max 5MB)
                        if ($file->getSize() > 5120 * 1024) {  // 5MB limit
                            $response = [
                                'data' => '',
                                'meta' => [
                                    'message' => 'Profile picture file for contact ' . $contactIndex . ', profile' . $profileIndex . ' may not be greater than 5MB.',
                                    'status_code' => Response::HTTP_BAD_REQUEST
                                ]
                            ];
                            return response()->json($response, Response::HTTP_BAD_REQUEST);
                        }
                    }
                }
            }
        }


        DB::beginTransaction();

        try {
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
            $customer->nib = $request->nib;
            $customer->phone = $request->phone;
            $customer->wa_phone = $request->wa_phone;
            $customer->maps_url = $request->maps_url;
            $customer->website = $request->website;
            $customer->address = $request->address ?? null;
            $customer->address_line_2 = $request->address_line_2 ?? null;
            $customer->address_line_3 = $request->address_line_3 ?? null;
            $customer->city = $request->city;
            $customer->province = $request->province;
            $customer->country = $request->country;
            $customer->postal_code = $request->postal_code;
            $customer->status = $request->status;
            $customer->customer_firm_id = $request->customer_firm_id;
            $customer->loyal_customer_program_id = $request->loyal_customer_program_id;
            $customer->customer_sector_id = $request->customer_sector_id;
            $customer->save();

            foreach ($request->attachments as $attachment) {
                if (empty($attachment['id'])) {
                    if (isset($attachment['attachment_file'])) {
                        $file = $attachment['attachment_file'];
                        $fileName = $file->getClientOriginalName();
                        $path = $file->storeAs(
                            "customers/{$customer->customer_pid}/attachments",
                            $fileName,
                            's3'
                        );

                        // Create a new attachment record in the database
                        $customer->attachments()->create([
                            'attachment_path' => $path,
                            'type' => 'identity_document'
                        ]);
                    } else {
                        Log::error('Invalid customer attachment:', ['file' => $attachment['attachment_file']]);
                    }
                }
            }

            $attachmentPaths = [];

            //Delete attachment
            $idsToDeleteAttachment = json_decode($request->attachmentDeleteIds, true);
            foreach ($idsToDeleteAttachment as $attachment_id) {
                $existingAttachment = $customer->attachments()->find($attachment_id);
                $oldFilePath = $existingAttachment->attachment_path;
                $attachmentPaths[] = $oldFilePath;
                Storage::disk('s3')->delete($oldFilePath);
                $existingAttachment->delete();
            }

            //Remove contact person
            $idsToDeleteCpIds = json_decode($request->deletedCpIds, true);
            if (isset($idsToDeleteCpIds)) {
                foreach ($idsToDeleteCpIds as $cp_id) {
                    $contactPersonToDelete = CustomerContactPerson::where('id', $cp_id)->first();
                    CustomerContactPersonPIC::where('contact_person_id', $cp_id)->delete();
                    $cp_attachment = CustomerAttachment::where('attachable_id', $cp_id)->get();

                    foreach ($cp_attachment as $attachment) {
                        $path = $attachment->attachment_path;
                        Storage::disk('s3')->delete($path);
                        $attachment->delete();
                    }
                    $contactPersonToDelete->delete();
                }
            }

            foreach ($request->contactPerson as $cp) {
                if (isset($cp['cp_id'])) {
                    // Update existing contact person
                    $contactPerson = CustomerContactPerson::find($cp['cp_id']);
                    if ($contactPerson) {
                        if ($customer->type == 'person') {
                            $contactPerson->name = $request->name;
                            $contactPerson->email = $request->email;
                            $contactPerson->nik = $request->nib;
                            $contactPerson->customer_category_id = $cp['cp_category_id'];
                            $contactPerson->phone = $request->phone;
                            $contactPerson->wa_phone = $request->wa_phone;
                            $contactPerson->address = $request->address;
                            $contactPerson->city = $request->city;
                            $contactPerson->province = $request->province;
                            $contactPerson->country = $request->country;
                            $contactPerson->postal_code = $request->postal_code;
                            $contactPerson->is_pic_company = $cp['is_pic_company'];
                            $contactPerson->loyal_customer_program_id = $request->loyal_customer_program_id;
                            $contactPerson->save();

                            foreach ($request->attachments as $attachment) {
                                if (empty($attachment['id'])) {
                                    if (isset($attachment['attachment_file'])) {
                                        $file = $attachment['attachment_file'];
                                        $fileName = $file->getClientOriginalName();
                                        $path = $file->storeAs(
                                            "customers/{$customer->customer_pid}/contact-person/{$contactPerson->cp_pid}/attachments",
                                            $fileName,
                                            's3'
                                        );

                                        // Create a new attachment record in the database
                                        $contactPerson->attachments()->create([
                                            'attachment_path' => $path,
                                            'type' => 'identity_document'
                                        ]);
                                    } else {
                                        Log::error('Invalid contact person attachment:', ['file' => $attachment['attachment_file']]);
                                    }
                                }
                            }

                            //Delete attachment
                            foreach ($attachmentPaths as $attachment_path) {
                                $customer_pid = $customer->customer_pid;
                                $contact_person_pid = $contactPerson->cp_pid;
                                $pathParts = explode('attachments/', $attachment_path);
                                $filename = $pathParts[1];
                                $path = "customers/" . $customer_pid . "/contact-person/" . $contact_person_pid . "/attachments/" . $filename;
                                $existingAttachment = $contactPerson->attachments()->where('attachment_path', $path)->first();
                                $oldFilePath = $existingAttachment->attachment_path;
                                Storage::disk('s3')->delete($oldFilePath);
                                $existingAttachment->delete();
                            }
                        } else {
                            $contactPerson->name = $cp['cp_name'];
                            $contactPerson->email = $cp['cp_email'];
                            $contactPerson->nik = $cp['cp_nik'];
                            $contactPerson->customer_category_id = $cp['cp_category_id'];
                            $contactPerson->phone = $cp['cp_phone'];
                            $contactPerson->wa_phone = $cp['cp_wa_phone'];
                            $contactPerson->address = $cp['cp_address'];
                            $contactPerson->city = $cp['cp_city'];
                            $contactPerson->province = $cp['cp_province'];
                            $contactPerson->country = $cp['cp_country'];
                            $contactPerson->postal_code = $cp['cp_postal_code'];
                            $contactPerson->is_pic_company = $cp['is_pic_company'];
                            $contactPerson->loyal_customer_program_id = $cp['cp_loyal_customer_program_id'];
                            $contactPerson->save();
                        }
                    }
                } else {
                    $contactPerson = CustomerContactPerson::create([
                        'name' => $cp['cp_name'],
                        'customer_id' => $request->id,
                        'email' => $cp['cp_email'],
                        'nik' => $cp['cp_nik'],
                        'customer_category_id' => $cp['cp_category_id'],
                        'phone' => $cp['cp_phone'],
                        'wa_phone' => $cp['cp_wa_phone'],
                        'address' => $cp['cp_address'],
                        'city' => $cp['cp_city'],
                        'province' => $cp['cp_province'],
                        'country' => $cp['cp_country'],
                        'postal_code' => $cp['cp_postal_code'],
                        'is_pic_company' => $cp['is_pic_company'],
                        'loyal_customer_program_id' => $cp['cp_loyal_customer_program_id']
                    ]);
                }

                // Process PICs for the contact person
                if ($customer->type == 'company') {
                    $existingContactPersonPics = CustomerContactPersonPIC::where('contact_person_id', $contactPerson->id)
                        ->get()->keyBy('pic_id');

                    $cp_pic_new = json_decode($cp['cp_pic_new'], true);
                    foreach ($cp_pic_new as $cpPicNew) {
                        if ($existingContactPersonPics->has($cpPicNew['pic_id'])) {
                            // Update existing contactPerson PIC
                            $existingCpPic = $existingContactPersonPics->get($cpPicNew['pic_id']);
                            $existingCpPic->update([
                                'is_pic_head' => $cpPicNew['is_pic_head']
                            ]);
                        } else {
                            // Create new contactPerson PIC
                            CustomerContactPersonPIC::create([
                                'contact_person_id' => $contactPerson->id,
                                'pic_id' => $cpPicNew['pic_id'],
                                'is_pic_head' => $cpPicNew['is_pic_head']
                            ]);
                        }
                    }

                    $cpPicNewIds = array_column($cp_pic_new, 'pic_id');
                    $cpPicsToDelete = $existingContactPersonPics->filter(function ($cpPic) use ($cpPicNewIds) {
                        return !in_array($cpPic->pic_id, $cpPicNewIds);
                    })->pluck('id');

                    // Delete obsolete PICs for the contactPerson
                    CustomerContactPersonPIC::whereIn('id', $cpPicsToDelete)->delete();
                } else {
                    $existingPics = CustomerContactPersonPIC::where('contact_person_id', $contactPerson->id)
                        ->get()->keyBy('pic_id');

                    // Process PIC updates and creations
                    $pic_new = json_decode($request->pic_new, true);
                    foreach ($pic_new as $pic) {
                        if ($existingPics->has($pic['pic_id'])) {
                            // Update existing PIC
                            $existingPic = $existingPics->get($pic['pic_id']);
                            $existingPic->update([
                                'is_pic_head' => $pic['is_pic_internal']
                            ]);
                        } else {
                            // Create new PIC
                            CustomerContactPersonPIC::create([
                                'contact_person_id' => $contactPerson->id,
                                'pic_id' => $pic['pic_id'],
                                'is_pic_head' => $pic['is_pic_internal']
                            ]);
                        }
                    }

                    // Determine PICs to delete (those not in the `pic_new` array)
                    $picNewIds = array_column($pic_new, 'pic_id');
                    $picsToDelete = $existingPics->filter(function ($pic) use ($picNewIds) {
                        return !in_array($pic->pic_id, $picNewIds);
                    })->pluck('id');

                    // Delete obsolete PICs
                    CustomerContactPersonPIC::whereIn('id', $picsToDelete)->delete();
                }

                //Handle attachment
                if ($customer->type == 'company') {
                    foreach ($cp['cp_attachments'] as $attachment) {
                        if (empty($attachment['id'])) {
                            if (isset($attachment['attachment_file'])) {
                                $file = $attachment['attachment_file'];
                                $fileName = $file->getClientOriginalName();
                                $path = $file->storeAs(
                                    "customers/{$customer->customer_pid}/contact-person/{$contactPerson->cp_pid}/attachments",
                                    $fileName,
                                    's3'
                                );

                                // Create a new attachment record in the database
                                $contactPerson->attachments()->create([
                                    'attachment_path' => $path,
                                    'type' => 'identity_document'
                                ]);
                            } else {
                                Log::error('Invalid contact person attachment:', ['file' => $attachment['attachment_file']]);
                            }
                        }
                    }

                    //Delete CP attachment
                    $cpIdsToDeleteAttachment = json_decode($cp['cp_attachmentDeleteIds'], true);
                    foreach ($cpIdsToDeleteAttachment as $attachment_id) {
                        $existingAttachment = $contactPerson->attachments()->find($attachment_id);
                        $oldFilePath = $existingAttachment->attachment_path;
                        Storage::disk('s3')->delete($oldFilePath);
                        $existingAttachment->delete();
                    }
                }

                //Handle profile pict
                foreach ($cp['cp_profile_picture'] as $profilePicture) {
                    if (empty($profilePicture['id'])) {
                        if (isset($profilePicture['profile_picturefile'])) {
                            $file = $profilePicture['profile_picturefile'];
                            $fileName = $file->getClientOriginalName();
                            $path = $file->storeAs(
                                "customers/{$customer->customer_pid}/contact-person/{$contactPerson->cp_pid}/profile_pictures",
                                $fileName,
                                's3'
                            );

                            // Create a new profilePicture record in the database
                            $contactPerson->profilePicture()->create([
                                'attachment_path' => $path,
                                'type' => 'profile_picture'
                            ]);
                        } else {
                            Log::error('Invalid contact person profile picture:', ['file' => $profilePicture['profile_picturefile']]);
                        }
                    }
                }

                //Delete CP profile picture
                $cpIdsToDeleteProfilePicture = json_decode($cp['cp_profile_pictureDeleteIds'], true);
                foreach ($cpIdsToDeleteProfilePicture as $pp_id) {
                    $existingAttachment = $contactPerson->profilePicture()->find($pp_id);
                    $oldFilePath = $existingAttachment->attachment_path;
                    Storage::disk('s3')->delete($oldFilePath);
                    $existingAttachment->delete();
                }
            }

            // Get existing PICs for the customers
            $existingPics = CustomerPIC::where('customer_id', $request->id)->get()->keyBy('pic_id');

            // Process PIC updates and creations
            $pic_new = json_decode($request->pic_new, true);
            foreach ($pic_new as $pic) {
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
            $picNewIds = array_column($pic_new, 'pic_id');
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

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Update customer successful.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Error in customer update:', ['exception' => $e]);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to update customer.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function deleteCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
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

                //Delete customer attachment
                $idsToDeleteAttachment = CustomerAttachment::where('attachable_id', $customer->id)->get();
                foreach ($idsToDeleteAttachment as $attachment) {
                    $oldFilePath = $attachment->attachment_path;
                    Storage::disk('s3')->delete($oldFilePath);
                    $attachment->delete();
                }

                $customerContactPerson = CustomerContactPerson::where('customer_id', $request->id)->get();
                foreach ($customerContactPerson as $contactPerson) {
                    //Delete CP attachment
                    $idsToDeleteAttachment = CustomerAttachment::where('attachable_id', $contactPerson->id)->get();

                    foreach ($idsToDeleteAttachment as $attachment) {
                        if ($attachment->type == 'identity_document') {
                            $oldFilePath = $attachment->attachment_path;
                            Storage::disk('s3')->delete($oldFilePath);
                            $attachment->delete();
                        } elseif ($attachment->type == 'profile_picture') {
                            $oldFilePPPath = $attachment->attachment_path;
                            Storage::disk('s3')->delete($oldFilePPPath);
                            $attachment->delete();
                        }
                    }
                }

                CustomerContactPerson::where('customer_id', $request->id)->delete();
                $customerPIC = CustomerPIC::where('customer_id', $request->id)->delete();
                $customer->delete();

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Delete customer successful.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            Log::error('Error in delete customer ' . $e);
            DB::rollBack();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete customer.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }
    }

    public function filterCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'nullable|in:person,company',
            'loyal_customer' => 'nullable|exists:loyal_customer_program,id',
            'customer_sector' => 'nullable|exists:customer_sector,id',
            'customer_firm' => 'nullable|exists:customer_firm,id',
            'province' => 'nullable',
            'city' => 'nullable',
            'status' => 'nullable|boolean',
            'sort_by' => 'nullable|in:asc,desc'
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

        $type = $request->input('type');
        $status = $request->input('status');
        $sortBy = $request->input('sort_by');
        $loyal_customer = $request->input('loyal_customer');
        $customer_sector = $request->input('customer_sector');
        $customer_firm = $request->input('customer_firm');
        $province = $request->input('province');
        $city = $request->input('city');

        if ($this->user->role_id == 1) {
            $query = Customer::with([
                'billingAddresses',
                'pic.employee',
                'contactPerson.customerCategory',
                'contactPerson.pic.employee',
                'contactPerson.loyalCustomer',
                'loyalCustomer',
                'customerSector',
                'customerFirm',
                'attachments',
                'contactPerson.attachments',
                'contactPerson.profilePicture'
            ]);
        } else {
            $query = Customer::whereHas('pic', function ($query) {
                $query->where('pic_id', $this->user->id);
            })
                ->with([
                    'billingAddresses',
                    'pic.employee',
                    'contactPerson.customerCategory',
                    'contactPerson.pic.employee',
                    'contactPerson.loyalCustomer',
                    'loyalCustomer',
                    'customerSector',
                    'customerFirm',
                    'attachments',
                    'contactPerson.attachments',
                    'contactPerson.profilePicture'
                ]);
        }

        if ($status != null) {
            $query->where('status', $status);
        }

        if ($type != null) {
            $query->where('type', $type);
        }

        if ($loyal_customer != null) {
            $query->where('loyal_customer_program_id', $loyal_customer);
        }

        if ($customer_sector != null) {
            $query->where('customer_sector_id', $customer_sector);
        }

        if ($customer_firm != null) {
            $query->where('customer_firm_id', $customer_firm);
        }

        if ($province != null) {
            $query->where('province', $province);
        }

        if ($city != null) {
            $query->where('city', $city);
        }

        if ($sortBy != null) {
            $query->orderBy('created_at', $sortBy);
        } else {
            $query->orderBy('created_at', 'asc');
        }

        $customers = $query->paginate($perPage, ['*'], 'page', $page);

        $data = $customers->map(function ($customer) {
            // Map the PIC information
            $pic = $customer->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            // Map contact person details including their PIC and related data
            $contactPerson = $customer->contactPerson->map(function ($contactPerson) {
                $pic = $contactPerson->pic->map(function ($pic) {
                    return [
                        'pic_id' => $pic->pic_id,
                        'is_pic_head' => $pic->is_pic_head,
                        'name' => $pic->employee->name,
                    ];
                });

                $attachments = $contactPerson->attachments->map(function ($attachment) {
                    return [
                        'id' => $attachment->id,
                        'attachment_path' => $attachment->attachment_path,
                        'type' => $attachment->type,
                        'file_name' => basename($attachment->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                    ];
                });

                $profilePictures = $contactPerson->profilePicture->map(function ($profilePicture) {
                    return [
                        'id' => $profilePicture->id,
                        'attachment_path' => $profilePicture->attachment_path,
                        'type' => $profilePicture->type,
                        'file_name' => basename($profilePicture->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($profilePicture->attachment_path), // Generate URL for S3 storage
                    ];
                });

                return [
                    'id' => $contactPerson->id,
                    'name' => $contactPerson->name,
                    'customer_id' => $contactPerson->customer_id,
                    'customer_category_id' => $contactPerson->customer_category_id,
                    'email' => $contactPerson->email,
                    'nik' => $contactPerson->nik,
                    'phone' => $contactPerson->phone,
                    'wa_phone' => $contactPerson->wa_phone,
                    'address' => $contactPerson->address,
                    'city' => $contactPerson->city,
                    'province' => $contactPerson->province,
                    'country' => $contactPerson->country,
                    'postal_code' => $contactPerson->postal_code,
                    'is_pic_company' => $contactPerson->is_pic_company,
                    'loyal_customer_program_id' => $contactPerson->loyal_customer_program_id,
                    'customer_category' => [
                        'id' => $contactPerson->customerCategory->id,
                        'name' => $contactPerson->customerCategory->name,
                        'description' => $contactPerson->customerCategory->description,
                    ],
                    'cp_loyal_customer' => [
                        'id' => $contactPerson->loyalCustomer->id,
                        'name' => $contactPerson->loyalCustomer->name,
                        'description' => $contactPerson->loyalCustomer->description,
                    ],
                    'pic' => $pic,
                    'cp_attachments' => $attachments,
                    'cp_profile_picture' => $profilePictures
                ];
            });

            $attachments = $customer->attachments->map(function ($attachment) {
                return [
                    'id' => $attachment->id,
                    'attachment_path' => $attachment->attachment_path,
                    'type' => $attachment->type,
                    'file_name' => basename($attachment->attachment_path), // Extract file name from path
                    'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                ];
            });

            return [
                'id' => $customer->id,
                'customer_pid' => $customer->customer_pid,
                'name' => $customer->name,
                'email' => $customer->email,
                'nib' => $customer->nib,
                'phone' => $customer->phone,
                'wa_phone' => $customer->wa_phone,
                'type' => $customer->type,
                'address' => $customer->address,
                'city' => $customer->city,
                'province' => $customer->province,
                'country' => $customer->country,
                'postal_code' => $customer->postal_code,
                'website' => $customer->website,
                'maps_url' => $customer->maps_url,
                'status' => $customer->status,
                'created_at' => $customer->created_at,
                'updated_at' => $customer->updated_at,
                'billing_addresses' => $customer->billingAddresses,
                'pic' => $pic,
                'contactPerson' => $contactPerson, // Use the mapped contact person data
                'loyal_customer' => $customer->loyalCustomer,
                'customer_sector' => $customer->customerSector,
                'customer_firm' => $customer->customerFirm,
                'attachments' => $attachments,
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

        $searchTerm = $request->input('search');

        if ($request->filled('search')) {

            if ($this->user->role_id == 1) {
                $customers = Customer::with([
                    'billingAddresses',
                    'pic.employee',
                    'contactPerson.customerCategory',
                    'contactPerson.pic.employee',
                    'contactPerson.loyalCustomer',
                    'loyalCustomer',
                    'customerSector',
                    'customerFirm',
                    'attachments',
                    'contactPerson.attachments',
                    'contactPerson.profilePicture'
                ])
                    ->where('name', 'LIKE', "%{$searchTerm}%")
                    ->paginate($perPage, ['*'], 'page', $page);
            } else {
                $customers = Customer::whereHas('pic', function ($query) {
                    $query->where('pic_id', $this->user->id);
                })
                    ->with([
                        'billingAddresses',
                        'pic.employee',
                        'contactPerson.customerCategory',
                        'contactPerson.pic.employee',
                        'contactPerson.loyalCustomer',
                        'loyalCustomer',
                        'customerSector',
                        'customerFirm',
                        'attachments',
                        'contactPerson.attachments',
                        'contactPerson.profilePicture'
                    ])->where('name', 'LIKE', "%{$searchTerm}%")
                    ->paginate($perPage, ['*'], 'page', $page);
            }
        } else {

            if ($this->user->role_id == 1) {
                $customers = Customer::with([
                    'billingAddresses',
                    'pic.employee',
                    'contactPerson.customerCategory',
                    'contactPerson.pic.employee',
                    'contactPerson.loyalCustomer',
                    'loyalCustomer',
                    'customerSector',
                    'customerFirm',
                    'attachments',
                    'contactPerson.attachments',
                    'contactPerson.profilePicture'
                ])->paginate($perPage, ['*'], 'page', $page);
            } else {
                $customers = Customer::whereHas('pic', function ($query) {
                    $query->where('pic_id', $this->user->id);
                })
                    ->with([
                        'billingAddresses',
                        'pic.employee',
                        'contactPerson.customerCategory',
                        'contactPerson.pic.employee',
                        'contactPerson.loyalCustomer',
                        'loyalCustomer',
                        'customerSector',
                        'customerFirm',
                        'attachments',
                        'contactPerson.attachments',
                        'contactPerson.profilePicture'
                    ])->paginate($perPage, ['*'], 'page', $page);
            }
        }

        $data = $customers->map(function ($customer) {
            // Map the PIC information
            $pic = $customer->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            // Map contact person details including their PIC and related data
            $contactPerson = $customer->contactPerson->map(function ($contactPerson) {
                $pic = $contactPerson->pic->map(function ($pic) {
                    return [
                        'pic_id' => $pic->pic_id,
                        'is_pic_head' => $pic->is_pic_head,
                        'name' => $pic->employee->name,
                    ];
                });

                $attachments = $contactPerson->attachments->map(function ($attachment) {
                    return [
                        'id' => $attachment->id,
                        'attachment_path' => $attachment->attachment_path,
                        'type' => $attachment->type,
                        'file_name' => basename($attachment->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                    ];
                });

                $profilePictures = $contactPerson->profilePicture->map(function ($profilePicture) {
                    return [
                        'id' => $profilePicture->id,
                        'attachment_path' => $profilePicture->attachment_path,
                        'type' => $profilePicture->type,
                        'file_name' => basename($profilePicture->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($profilePicture->attachment_path), // Generate URL for S3 storage
                    ];
                });

                return [
                    'id' => $contactPerson->id,
                    'name' => $contactPerson->name,
                    'customer_id' => $contactPerson->customer_id,
                    'customer_category_id' => $contactPerson->customer_category_id,
                    'email' => $contactPerson->email,
                    'nik' => $contactPerson->nik,
                    'phone' => $contactPerson->phone,
                    'wa_phone' => $contactPerson->wa_phone,
                    'address' => $contactPerson->address,
                    'city' => $contactPerson->city,
                    'province' => $contactPerson->province,
                    'country' => $contactPerson->country,
                    'postal_code' => $contactPerson->postal_code,
                    'is_pic_company' => $contactPerson->is_pic_company,
                    'loyal_customer_program_id' => $contactPerson->loyal_customer_program_id,
                    'customer_category' => [
                        'id' => $contactPerson->customerCategory->id,
                        'name' => $contactPerson->customerCategory->name,
                        'description' => $contactPerson->customerCategory->description,
                    ],
                    'cp_loyal_customer' => [
                        'id' => $contactPerson->loyalCustomer->id,
                        'name' => $contactPerson->loyalCustomer->name,
                        'description' => $contactPerson->loyalCustomer->description,
                    ],
                    'pic' => $pic,
                    'cp_attachments' => $attachments,
                    'cp_profile_picture' => $profilePictures
                ];
            });

            $attachments = $customer->attachments->map(function ($attachment) {
                return [
                    'id' => $attachment->id,
                    'attachment_path' => $attachment->attachment_path,
                    'type' => $attachment->type,
                    'file_name' => basename($attachment->attachment_path), // Extract file name from path
                    'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                ];
            });

            return [
                'id' => $customer->id,
                'customer_pid' => $customer->customer_pid,
                'name' => $customer->name,
                'email' => $customer->email,
                'nib' => $customer->nib,
                'phone' => $customer->phone,
                'wa_phone' => $customer->wa_phone,
                'type' => $customer->type,
                'address' => $customer->address,
                'address_line_2' => $customer->address_line_2,
                'address_line_3' => $customer->address_line_3,
                'city' => $customer->city,
                'province' => $customer->province,
                'country' => $customer->country,
                'postal_code' => $customer->postal_code,
                'website' => $customer->website,
                'maps_url' => $customer->maps_url,
                'status' => $customer->status,
                'created_at' => $customer->created_at,
                'updated_at' => $customer->updated_at,
                'billing_addresses' => $customer->billingAddresses,
                'pic' => $pic,
                'contactPerson' => $contactPerson, // Use the mapped contact person data
                'loyal_customer' => $customer->loyalCustomer,
                'customer_sector' => $customer->customerSector,
                'customer_firm' => $customer->customerFirm,
                'attachments' => $attachments,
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
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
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

    public function editCustomerCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:customer_category,id',
            'name' => [
                'required',
                'string',
                Rule::unique('customer_category', 'name')->ignore($request->id),
            ],
            'description' => 'string|nullable'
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

        $data = CustomerCategory::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Customer category not found.',
                    'status_code' => Response::HTTP_NOT_FOUND
                ]
            ];
            return response()->json($response, Response::HTTP_NOT_FOUND);
        }

        $data->name = $request->name;
        $data->description = $request->description;
        $data->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update customer category.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function addLoyalCustomerProgram(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:loyal_customer_program,name',
            'description' => 'string|nullable'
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

        $loyalCustomer = LoyalCustomerProgram::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($loyalCustomer) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create loyal customer program.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create loyal customer program.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editLoyalCustomerProgram(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:loyal_customer_program,id',
            'name' => [
                'required',
                'string',
                Rule::unique('loyal_customer_program', 'name')->ignore($request->id),
            ],
            'description' => 'string|nullable'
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

        $data = LoyalCustomerProgram::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Loyal customer program not found.',
                    'status_code' => Response::HTTP_NOT_FOUND
                ]
            ];
            return response()->json($response, Response::HTTP_NOT_FOUND);
        }

        $data->name = $request->name;
        $data->description = $request->description;
        $data->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update loyal customer program.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getLoyalCustomerProgram(Request $request)
    {
        $loyalCustProgram = LoyalCustomerProgram::orderBy('name', 'asc')->get();

        $response = [
            'data' => $loyalCustProgram,
            'meta' => [
                'message' => 'Successfully get loyal customer program.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function addCustomerSector(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:customer_sector,name',
            'description' => 'string|nullable',
            'level' => 'string|regex:/^\d+$/'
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

        $result = CustomerSector::create([
            'name' => $request->name,
            'description' => $request->description,
            'level' => $request->level
        ]);

        if ($result) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create customer sector.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create customer sector.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editCustomerSector(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:customer_sector,id',
            'name' => [
                'required',
                'string',
                Rule::unique('customer_sector', 'name')->ignore($request->id),
            ],
            'description' => 'string|nullable',
            'level' => 'string|regex:/^\d+$/'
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

        $data = CustomerSector::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Customer sector not found.',
                    'status_code' => Response::HTTP_NOT_FOUND
                ]
            ];
            return response()->json($response, Response::HTTP_NOT_FOUND);
        }

        $data->name = $request->name;
        $data->description = $request->description;
        $data->level = $request->level;
        $data->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update customer sector.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getCustomerSector()
    {
        $data = CustomerSector::orderBy('level', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get customer sector.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function addCustomerFirm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:customer_firm,name',
            'description' => 'string|nullable'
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

        $result = CustomerFirm::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($result) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create customer firm.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create customer firm.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editCustomerFirm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:customer_firm,id',
            'name' => [
                'required',
                'string',
                Rule::unique('customer_firm', 'name')->ignore($request->id),
            ],
            'description' => 'string|nullable'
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

        $data = CustomerFirm::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Customer firm not found.',
                    'status_code' => Response::HTTP_NOT_FOUND
                ]
            ];
            return response()->json($response, Response::HTTP_NOT_FOUND);
        }

        $data->name = $request->name;
        $data->description = $request->description;
        $data->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update customer firm.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getCustomerFirm()
    {
        $data = CustomerFirm::orderBy('name', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get customer firm.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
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
            'id' => 'required|string|exists:customer_category,id'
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

        $checkCustomer = CustomerContactPerson::where('customer_category_id', $request->id)->first();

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

    public function deleteLoyalCustomer(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string|exists:loyal_customer_program,id'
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

        $checkCustomer = Customer::where('loyal_customer_program_id', $request->id)->first();

        if ($checkCustomer) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete loyal customer program. Loyal customer program is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = LoyalCustomerProgram::where('id', $request->id)->delete();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete loyal customer program.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function deleteCustomerSector(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string|exists:customer_sector,id'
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

        $checkCustomer = Customer::where('customer_sector_id', $request->id)->first();
        $checkCustomerProject = ProjectCustomer::where('customer_sector_id', $request->id)->first();

        if ($checkCustomer || $checkCustomerProject) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete customer sector. Customer sector is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = CustomerSector::where('id', $request->id)->delete();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete customer sector.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function deleteCustomerFirm(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string|exists:customer_firm,id'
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

        $checkCustomer = Customer::where('customer_firm_id', $request->id)->first();

        if ($checkCustomer) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete customer firm. Customer firm is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = CustomerFirm::where('id', $request->id)->delete();

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete customer firm.',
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
            'email' => 'required|unique:suppliers,email|email',
            'nib' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'wa_phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'website' => 'nullable|string',
            'maps_url' => 'nullable|string',
            'status' => 'required|boolean',
            'type' => 'required|in:person,company',
            'attachments' => 'required',
            'attachments.*' => 'required|file|max:10240',
            'profile_picture' => 'nullable|required_if:type,person',
            'profile_picture.*' => 'required_with:profile_picture|file|mimes:jpg,png|max:5120',
            'supplier_product' => 'required',
            'supplier_product.*.supplier_product_id' => [
                'required_with:supplier_product',
                'exists:supplier_product,id',
            ],
            'supplier_product.*.sub_category' => 'required_with:supplier_product|exists:sub_category,id',
            'supplier_product.*.manufacture' => 'required_with:supplier_product|exists:manufacturer,id',
            'pic' => 'required',
            'pic.*.pic_id' => [
                'required_with:pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the PIC array.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'contactPerson' => 'nullable',
            'contactPerson.*.cp_name' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_email' => [
                'required_with:contactPerson',
                'unique:supplier_contact_person,email',
                'email',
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
            ],
            'contactPerson.*.cp_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_wa_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_address' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_city' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_province' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_country' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_postal_code' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.is_pic_company' => 'required_with:contactPerson|boolean',
            'contactPerson.*.cp_pic' => 'nullable',
            'contactPerson.*.cp_pic.*.pic_id' => [
                'required_with:contactPerson.*.cp_pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->contactPerson, 'cp_pic.pic_id'); // Adjusted to access nested cp_pic array
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the cp_pic array.');
                    }
                }
            ],
            'contactPerson.*.cp_pic.*.is_pic_head' => 'required_with:contactPerson.*.cp_pic|boolean',
            'contactPerson.*.cp_attachments' => 'required_with:contactPerson',
            'contactPerson.*.cp_attachments.*' => 'required_with:contactPerson.*.cp_attachments|file|max:10240',
            'contactPerson.*.cp_profile_picture' => 'required_with:contactPerson',
            'contactPerson.*.cp_profile_picture.*' => 'required_with:contactPerson.*.cp_profile_picture|file|mimes:jpg,png|max:5120'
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

        //Check for profile picture
        if ($request->type == 'person' && !$request->hasFile('profile_picture')) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Profile picture is required.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        DB::beginTransaction();

        try {
            $createSupplier = Supplier::create([
                'name' => $request->name,
                'email' => $request->email,
                'nib' => $request->nib,
                'phone' => $request->phone,
                'wa_phone' => $request->wa_phone,
                'type' => $request->type,
                'address' => $request->address,
                'city' => $request->city,
                'province' => $request->province,
                'country' => $request->country,
                'postal_code' => $request->postal_code,
                'website' => $request->website,
                'maps_url' => $request->maps_url,
                'status' => $request->status
            ]);

            if ($createSupplier) {

                $picData = json_decode($request->input('pic'), true);

                //Add Supplier Attachments
                if ($request->hasFile('attachments')) {
                    foreach ($request->file('attachments') as $attachment) {
                        if ($attachment->isValid()) {
                            $fileName = $attachment->getClientOriginalName();
                            $path = $attachment->storeAs(
                                "suppliers/{$createSupplier->supplier_pid}/attachments",
                                $fileName,
                                's3'
                            );

                            $createSupplier->attachments()->create([
                                'attachment_path' => $path,
                                'type' => 'identity_document'
                            ]);
                        } else {
                            Log::error('Invalid supplier attachment:', ['file' => $attachment]);
                        }
                    }
                }

                $supplierProduct = json_decode($request->input('supplier_product'), true);
                foreach ($supplierProduct as $sp) {
                    $createSupplierProducts = SupplierProductMapping::create([
                        'product_id' => $sp['supplier_product_id'],
                        'supplier_id' => $createSupplier->id,
                        'sub_category' => $sp['sub_category'],
                        'manufacture' => $sp['manufacture'],
                    ]);
                }

                if ($request->type == 'person') {
                    $createContactPerson = SupplierContactPerson::create([
                        'name' => $request->name,
                        'supplier_id' => $createSupplier->id,
                        'email' => $request->email,
                        'nik' => $request->nib,
                        'phone' => $request->phone,
                        'wa_phone' => $request->wa_phone,
                        'address' => $request->address,
                        'city' => $request->city,
                        'province' => $request->province,
                        'country' => $request->country,
                        'postal_code' => $request->postal_code,
                        'is_pic_company' => 1
                    ]);

                    foreach ($picData as $p) {
                        $createPic = SupplierContactPersonPIC::create([
                            'pic_id' => $p['pic_id'],
                            'contact_person_id' => $createContactPerson->id,
                            'is_pic_head' => $p['is_pic_internal']
                        ]);
                    }

                    //Add CP Attachment
                    foreach ($request->file('attachments') as $attachment) {
                        if ($attachment->isValid()) {
                            $fileName = $attachment->getClientOriginalName();
                            $path = $attachment->storeAs(
                                "suppliers/{$createSupplier->supplier_pid}/contact-person/{$createContactPerson->cp_pid}/attachments",
                                $fileName,
                                's3'
                            );
                            $createContactPerson->attachments()->create([
                                'attachment_path' => $path,
                                'type' => 'identity_document'
                            ]);
                        } else {
                            Log::error('Invalid contact person attachment:', ['file' => $attachment]);
                        }
                    }

                    //Add CP Profile Pict
                    if ($request->hasFile('profile_picture')) {
                        foreach ($request->file('profile_picture') as $profilePict) {
                            if ($profilePict->isValid()) {
                                $fileName = $profilePict->getClientOriginalName();
                                $path = $profilePict->storeAs(
                                    "suppliers/{$createSupplier->supplier_pid}/contact-person/{$createContactPerson->cp_pid}/profile-pictures",
                                    $fileName,
                                    's3'
                                );

                                $createContactPerson->profilePicture()->create([
                                    'attachment_path' => $path,
                                    'type' => 'profile_picture'
                                ]);
                            } else {
                                Log::error('Invalid contact person profile picture:', ['file' => $profilePict]);
                            }
                        }
                    }
                } else {
                    foreach ($request->contactPerson as $cp) {
                        $createContactPerson = SupplierContactPerson::create([
                            'name' => $cp['cp_name'],
                            'supplier_id' => $createSupplier->id,
                            'email' => $cp['cp_email'],
                            'nik' => $cp['cp_nik'],
                            'phone' => $cp['cp_phone'],
                            'wa_phone' => $cp['cp_wa_phone'],
                            'address' => $cp['cp_address'],
                            'city' => $cp['cp_city'],
                            'province' => $cp['cp_province'],
                            'country' => $cp['cp_country'],
                            'postal_code' => $cp['cp_postal_code'],
                            'is_pic_company' => $cp['is_pic_company']
                        ]);

                        $cp_pic_data = json_decode($cp['cp_pic'], true);
                        if (isset($cp_pic_data) && is_array($cp_pic_data)) {
                            foreach ($cp_pic_data as $pic) {
                                // Create the pic record associated with the contact person
                                $create_pic = SupplierContactPersonPIC::create([
                                    'contact_person_id' => $createContactPerson->id,
                                    'pic_id' => $pic['pic_id'],
                                    'is_pic_head' => $pic['is_pic_head'],
                                ]);
                            }
                        }

                        //Add CP Attachments
                        if (isset($cp['cp_attachments']) && is_array($cp['cp_attachments'])) {
                            foreach ($cp['cp_attachments'] as $attachment) {
                                if ($attachment->isValid()) {
                                    $fileName = $attachment->getClientOriginalName();
                                    $path = $attachment->storeAs(
                                        "suppliers/{$createSupplier->supplier_pid}/contact-person/{$createContactPerson->cp_pid}/attachments",
                                        $fileName,
                                        's3'
                                    );
                                    $createContactPerson->attachments()->create([
                                        'attachment_path' => $path,
                                        'type' => 'identity_document'
                                    ]);
                                } else {
                                    Log::error('Invalid contact person attachment:', ['file' => $attachment]);
                                }
                            }
                        }

                        //Add CP Profile Pict
                        if (isset($cp['cp_profile_picture'])) {
                            foreach ($cp['cp_profile_picture'] as $profilePicture) {
                                if ($profilePicture->isValid()) {
                                    $fileName = $profilePicture->getClientOriginalName();
                                    $path = $profilePicture->storeAs(
                                        "suppliers/{$createSupplier->supplier_pid}/contact-person/{$createContactPerson->cp_pid}/profile-pictures",
                                        $fileName,
                                        's3'
                                    );
                                    $createContactPerson->profilePicture()->create([
                                        'attachment_path' => $path,
                                        'type' => 'profile_picture'
                                    ]);
                                } else {
                                    Log::error('Invalid contact person profile picture:', ['file' => $attachment]);
                                }
                            }
                        }
                    }
                }

                foreach ($picData as $p) {
                    $createPic = SupplierPIC::create([
                        'pic_id' => $p['pic_id'],
                        'supplier_id' => $createSupplier->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }

                DB::commit();

                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully create suppliers.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Security audit: Failed to add supplier ' . $e);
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
            $suppliers = Supplier::with([
                'pic.employee',
                'contactPerson.pic.employee',
                'supplierProducts',
                'attachments',
                'contactPerson.attachments',
                'contactPerson.profilePicture'
            ])
                ->orderBy('supplier_pid', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $suppliers = Supplier::whereHas('pic', function ($query) {
                $query->where('pic_id', $this->user->id);
            })
                ->with([
                    'pic.employee',
                    'contactPerson.pic.employee',
                    'supplierProducts',
                    'attachments',
                    'contactPerson.attachments',
                    'contactPerson.profilePicture'
                ])
                ->orderBy('supplier_pid', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $suppliers->map(function ($supplier) {
            // Map pic for the supplier
            $pic = $supplier->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $supplierProducts = $supplier->supplierProducts->map(function ($supplierProduct) {
                return [
                    'supplier_product_mapping_id' => $supplierProduct->id,
                    'product' => $supplierProduct->product,
                    'product_name' => $supplierProduct->product->name ?? null,
                    'product_description' => $supplierProduct->product->description ?? null,
                    'sub_category' => $supplierProduct->sub_category_relation,
                    'manufacture' => $supplierProduct->manufacture_relation,
                ];
            });

            // Map contact person with cp_pic for each contact person
            $contactPerson = $supplier->contactPerson->map(function ($contactPerson) {
                // Map cp_pic for each contactPerson
                $cpPic = $contactPerson->pic->map(function ($pic) {
                    return [
                        'pic_id' => $pic->pic_id,
                        'name' => $pic->employee->name,
                        'is_pic_head' => $pic->is_pic_head,
                    ];
                });

                $attachments = $contactPerson->attachments->map(function ($attachment) {
                    return [
                        'id' => $attachment->id,
                        'attachment_path' => $attachment->attachment_path,
                        'type' => $attachment->type,
                        'file_name' => basename($attachment->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                    ];
                });

                $profilePictures = $contactPerson->profilePicture->map(function ($profilePicture) {
                    return [
                        'id' => $profilePicture->id,
                        'attachment_path' => $profilePicture->attachment_path,
                        'type' => $profilePicture->type,
                        'file_name' => basename($profilePicture->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($profilePicture->attachment_path), // Generate URL for S3 storage
                    ];
                });

                return [
                    'cp_id' => $contactPerson->id,
                    'cp_name' => $contactPerson->name,
                    'cp_email' => $contactPerson->email,
                    'cp_nik' => $contactPerson->nik,
                    'cp_phone' => $contactPerson->phone,
                    'cp_wa_phone' => $contactPerson->wa_phone,
                    'cp_address' => $contactPerson->address,
                    'cp_city' => $contactPerson->city,
                    'cp_province' => $contactPerson->province,
                    'cp_country' => $contactPerson->country,
                    'cp_postal_code' => $contactPerson->postal_code,
                    'pic' => $cpPic,
                    'is_pic_company' => $contactPerson->is_pic_company,
                    'cp_attachments' => $attachments,
                    'cp_profile_picture' => $profilePictures
                ];
            });

            $attachments = $supplier->attachments->map(function ($attachment) {
                return [
                    'id' => $attachment->id,
                    'attachment_path' => $attachment->attachment_path,
                    'type' => $attachment->type,
                    'file_name' => basename($attachment->attachment_path), // Extract file name from path
                    'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                ];
            });

            return [
                'id' => $supplier->id,
                'supplier_pid' => $supplier->supplier_pid,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'nib' => $supplier->nib,
                'phone' => $supplier->phone,
                'wa_phone' => $supplier->wa_phone,
                'type' => $supplier->type,
                'address' => $supplier->address,
                'city' => $supplier->city,
                'province' => $supplier->province,
                'country' => $supplier->country,
                'postal_code' => $supplier->postal_code,
                'website' => $supplier->website,
                'maps_url' => $supplier->maps_url,
                'status' => $supplier->status,
                'created_at' => $supplier->created_at,
                'updated_at' => $supplier->updated_at,
                'pic' => $pic,
                'supplier_products' => $supplierProducts,
                'attachments' => $attachments,
                'contact_person' => $contactPerson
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

    public function getSupplierByProduct($id)
    {
        $suppliers = Supplier::whereHas('supplierProducts', function ($query) use ($id) {
            $query->where('product_id', $id);
        })
            ->orderBy('supplier_pid', 'asc')
            ->get(['id', 'name']);

        $response = [
            'data' => $suppliers,
            'meta' => [
                'message' => 'Successfully get suppliers by product.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSupplierBySource($id)
    {
        $suppliers = Supplier::where('supplier_source_id', $id)
            ->orderBy('supplier_pid', 'asc')
            ->get(['id', 'name']);

        $response = [
            'data' => $suppliers,
            'meta' => [
                'message' => 'Successfully get suppliers by source.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSupplierList()
    {
        $suppliers = Supplier::orderBy('supplier_pid', 'asc')
            ->get(['id', 'name']);

        $response = [
            'data' => $suppliers,
            'meta' => [
                'message' => 'Successfully get suppliers list.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getCustomerList()
    {
        $customers = Customer::orderBy('customer_pid', 'asc')
            ->get(['id', 'name']);

        $response = [
            'data' => $customers,
            'meta' => [
                'message' => 'Successfully get customers list.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function updateSupplier(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string|exists:suppliers,id',
            'name' => 'required|string',
            'email' => 'required|email',
            'nib' => 'required|max:20|string|regex:/^\d+$/',
            'phone' => 'required|string|regex:/^\d+$/',
            'wa_phone' => 'required|string|regex:/^\d+$/',
            'address' => 'required|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'website' => 'nullable|string',
            'maps_url' => 'nullable|string',
            'status' => 'required|boolean',
            'deletedCpIds' => 'nullable',
            'attachmentDeleteIds' => 'nullable',
            'attachments' => 'required',
            'attachments.*.id' => 'nullable|string',
            'attachments.*.attachment_file' => 'required_with:attachments',
            'pic' => 'required',
            'pic.*.pic_id' => [
                'required_with:pic',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate PIC within the PIC array.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'pic_new' => 'required',
            'pic_new.*.pic_id' => [
                'required_with:pic_new',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $picsNew = array_column($request->pic_new, 'pic_id');
                    if (count(array_filter($picsNew)) !== count(array_unique(array_filter($picsNew)))) {
                        $fail('The ' . $attribute . ' has a duplicate PIC within the PIC_NEW array.');
                    }
                }
            ],
            'pic_new.*.is_pic_internal' => 'required_with:pic_new|boolean',
            'supplier_products_new' => 'required',
            'supplier_products_new.*.product_id' => [
                'required_with:supplier_products_new',
                'exists:supplier_product,id',
            ],
            'supplier_products_new.*.sub_category' => 'required_with:supplier_products_new|exists:sub_category,id',
            'supplier_products_new.*.manufacture' => 'required_with:supplier_products_new|exists:manufacturer,id',
            'contactPerson' => 'required',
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
                'regex:/^\d+$/'
            ],
            'contactPerson.*.cp_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_wa_phone' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.cp_address' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_city' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_province' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_country' => 'required_with:contactPerson|string',
            'contactPerson.*.cp_postal_code' => 'required_with:contactPerson|string|regex:/^\d+$/',
            'contactPerson.*.is_pic_company' => 'required_with:contactPerson|boolean',
            'contactPerson.*.cp_pic' => 'required',
            'contactPerson.*.cp_pic.*.pic_id' => [
                'required_with:contactPerson.*.cp_pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->contactPerson, 'cp_pic.pic_id'); // Adjusted to access nested cp_pic array
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the cp_pic array.');
                    }
                }
            ],
            'contactPerson.*.cp_pic.*.is_pic_head' => 'required_with:contactPerson.*.cp_pic|boolean',
            'contactPerson.*.cp_pic_new' => 'required',
            'contactPerson.*.cp_pic_new.*.pic_id' => [
                'required_with:contactPerson.*.cp_pic_new',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->contactPerson, 'cp_pic_new.pic_id'); // Adjusted to access nested cp_pic array
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has a duplicate pic within the cp_pic_new array.');
                    }
                }
            ],
            'contactPerson.*.cp_pic_new.*.is_pic_head' => 'required_with:contactPerson.*.cp_pic_new|boolean',
            'contactPerson.*.cp_attachments' => 'nullable|required_if:type,company',
            'contactPerson.*.cp_attachments.*.id' => 'nullable|string',
            'contactPerson.*.cp_attachments.*.attachment_file' => 'required_with:contactPerson.*.cp_attachments',
            'contactPerson.*.cp_attachmentDeleteIds' => 'nullable',
            'contactPerson.*.cp_profile_picture' => 'required',
            'contactPerson.*.cp_profile_picture.*.id' => 'nullable|string',
            'contactPerson.*.cp_profile_picture.*.profile_picturefile' => 'required_with:contactPerson.*.cp_profile_picture',
            'contactPerson.*.cp_profile_pictureDeleteIds' => 'nullable'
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

        //Check for attachments
        foreach ($request->attachments as $index => $attachment) {
            // Only check file if it's present and if id is null or empty
            if (empty($attachment['id']) && isset($attachment['attachment_file'])) {
                $file = $attachment['attachment_file'];

                // Check if the file is valid
                if (!$file->isValid()) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Attachment file ' . $index . ' is not valid.',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                }

                // Check file size (e.g., max 10MB)
                if ($file->getSize() > 5120 * 1024) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Attachment file ' . $index . ' may not be greater than 5MB.',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                }
            }
        }

        foreach ($request->contactPerson as $contactIndex => $contact) {
            // Check for cp_attachments
            if ($request->type == 'company') {
                if (isset($contact['cp_attachments'])) {
                    foreach ($contact['cp_attachments'] as $attachmentIndex => $attachment) {
                        // Only check file if it's present and if id is null or empty
                        if (empty($attachment['id']) && isset($attachment['attachment_file'])) {
                            $file = $attachment['attachment_file'];

                            // Check if the file is valid
                            if (!$file->isValid()) {
                                $response = [
                                    'data' => '',
                                    'meta' => [
                                        'message' => 'Attachment file ' . $index . ' is not valid.',
                                        'status_code' => Response::HTTP_BAD_REQUEST
                                    ]
                                ];
                                return response()->json($response, Response::HTTP_BAD_REQUEST);
                            }

                            // Check file size (e.g., max 10MB)
                            if ($file->getSize() > 5120 * 1024) {  // 10MB limit
                                $response = [
                                    'data' => '',
                                    'meta' => [
                                        'message' => 'Attachment file ' . $index . ' may not be greater than 5MB.',
                                        'status_code' => Response::HTTP_BAD_REQUEST
                                    ]
                                ];
                                return response()->json($response, Response::HTTP_BAD_REQUEST);
                            }
                        }
                    }
                }
            }

            // Check for cp_profile_picture
            if (isset($contact['cp_profile_picture'])) {
                foreach ($contact['cp_profile_picture'] as $profileIndex => $profile) {
                    // Only check file if it's present and if id is null or empty
                    if (empty($profile['id']) && isset($profile['profile_picturefile'])) {
                        $file = $profile['profile_picturefile'];

                        // Check if the file is valid
                        if (!$file->isValid()) {
                            $response = [
                                'data' => '',
                                'meta' => [
                                    'message' => 'Profile picture file for contact ' . $contactIndex . ', profile' . $profileIndex . ' is not valid.',
                                    'status_code' => Response::HTTP_BAD_REQUEST
                                ]
                            ];
                            return response()->json($response, Response::HTTP_BAD_REQUEST);
                        }

                        // Check file type (allowing jpg, png)
                        $allowedExtensions = ['jpg', 'png', 'jpeg'];
                        if (!in_array($file->getClientOriginalExtension(), $allowedExtensions)) {
                            $response = [
                                'data' => '',
                                'meta' => [
                                    'message' => 'Profile picture file for contact ' . $contactIndex . ', profile' . $profileIndex . ' must be a JPG or PNG.',
                                    'status_code' => Response::HTTP_BAD_REQUEST
                                ]
                            ];
                            return response()->json($response, Response::HTTP_BAD_REQUEST);
                        }

                        // Check file size (e.g., max 5MB)
                        if ($file->getSize() > 5120 * 1024) {  // 5MB limit
                            $response = [
                                'data' => '',
                                'meta' => [
                                    'message' => 'Profile picture file for contact ' . $contactIndex . ', profile' . $profileIndex . ' may not be greater than 5MB.',
                                    'status_code' => Response::HTTP_BAD_REQUEST
                                ]
                            ];
                            return response()->json($response, Response::HTTP_BAD_REQUEST);
                        }
                    }
                }
            }
        }

        DB::beginTransaction();

        try {
            $supplier->name = $request->name;
            $supplier->email = $request->email;
            $supplier->nib = $request->nib;
            $supplier->phone = $request->phone;
            $supplier->wa_phone = $request->wa_phone;
            $supplier->address = $request->address;
            $supplier->city = $request->city;
            $supplier->province = $request->province;
            $supplier->country = $request->country;
            $supplier->postal_code = $request->postal_code;
            $supplier->website = $request->website;
            $supplier->maps_url = $request->maps_url;
            $supplier->status = $request->status;
            $supplier->save();

            // Get existing supplier products for the supplier
            $existingProducts = SupplierProductMapping::where('supplier_id', $request->id)
                ->get()
                ->keyBy('product_id');

            // Process new and existing supplier products
            $supplierProductNew = json_decode($request->input('supplier_products_new'), true);
            foreach ($supplierProductNew as $product) {
                if ($existingProducts->has($product['product_id'])) {
                    //Update existing supplier product
                    $existingProduct = $existingProducts->get($product['product_id']);
                    $existingProduct->update([
                        'sub_category' => $product['sub_category'],
                        'manufacture' => $product['manufacture']
                    ]);
                } else {
                    // Create new mapping if the product does not exist in current supplier mappings
                    SupplierProductMapping::create([
                        'product_id' => $product['product_id'],
                        'supplier_id' => $request->id,
                        'sub_category' => $product['sub_category'],
                        'manufacture' => $product['manufacture'],
                    ]);
                }
            }

            $supplierProductNewIds = array_column($supplierProductNew, 'product_id');
            $productsIdToDelete = $existingProducts->filter(function ($product) use ($supplierProductNewIds) {
                return !in_array($product->product_id, $supplierProductNewIds);
            })->pluck('product_id');

            $usedProductIdsInInventory = Inventory::whereIn('supplier_product_id', $productsIdToDelete)
                ->pluck('supplier_product_id')
                ->toArray();

            if (!empty($usedProductIdsInInventory)) {
                $supplier_product = SupplierProduct::where('id', $usedProductIdsInInventory[0])->first();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Failed to edit supplier. Supplier product ' . $supplier_product->name . ' is in used at inventory.',
                        'status_code' => Response::HTTP_BAD_REQUEST
                    ]
                ];
                return response()->json($response, Response::HTTP_BAD_REQUEST);
            }

            // Delete obsolete supplier products
            SupplierProductMapping::where('supplier_id', $request->id)
                ->whereIn('product_id', $productsIdToDelete)
                ->delete();

            //Update Supplier Attachment
            foreach ($request->attachments as $attachment) {
                if (empty($attachment['id'])) {
                    if (isset($attachment['attachment_file'])) {
                        $file = $attachment['attachment_file'];
                        $fileName = $file->getClientOriginalName();
                        $path = $file->storeAs(
                            "suppliers/{$supplier->supplier_pid}/attachments",
                            $fileName,
                            's3'
                        );

                        // Create a new attachment record in the database
                        $supplier->attachments()->create([
                            'attachment_path' => $path,
                            'type' => 'identity_document'
                        ]);
                    } else {
                        Log::error('Invalid supplier attachment:', ['file' => $attachment['attachment_file']]);
                    }
                }
            }

            $attachmentPaths = [];

            //Delete attachment
            $idsToDeleteAttachment = json_decode($request->attachmentDeleteIds, true);
            foreach ($idsToDeleteAttachment as $attachment_id) {
                $existingAttachment = $supplier->attachments()->find($attachment_id);
                $oldFilePath = $existingAttachment->attachment_path;
                $attachmentPaths[] = $oldFilePath;
                Storage::disk('s3')->delete($oldFilePath);
                $existingAttachment->delete();
            }

            //Remove contact person
            $idsToDeleteCpIds = json_decode($request->deletedCpIds, true);
            if (isset($idsToDeleteCpIds)) {
                foreach ($idsToDeleteCpIds as $cp_id) {
                    $contactPersonToDelete = SupplierContactPerson::where('id', $cp_id)->first();
                    SupplierContactPersonPIC::where('contact_person_id', $cp_id)->delete();
                    $cp_attachment = CustomerAttachment::where('attachable_id', $cp_id)->get();

                    foreach ($cp_attachment as $attachment) {
                        $path = $attachment->attachment_path;
                        Storage::disk('s3')->delete($path);
                        $attachment->delete();
                    }
                    $contactPersonToDelete->delete();
                }
            }

            foreach ($request->contactPerson as $cp) {
                $new_cp = false;
                if (isset($cp['cp_id'])) {
                    // Update existing contact person
                    $contactPerson = SupplierContactPerson::find($cp['cp_id']);
                    if ($contactPerson) {
                        if ($supplier->type == 'person') {
                            $contactPerson->name = $request->name;
                            $contactPerson->email = $request->email;
                            $contactPerson->nik = $request->nib;
                            $contactPerson->phone = $request->phone;
                            $contactPerson->wa_phone = $request->wa_phone;
                            $contactPerson->address = $request->address;
                            $contactPerson->city = $request->city;
                            $contactPerson->province = $request->province;
                            $contactPerson->country = $request->country;
                            $contactPerson->postal_code = $request->postal_code;
                            $contactPerson->is_pic_company = $cp['is_pic_company'];
                            $contactPerson->save();
                            foreach ($request->attachments as $attachment) {
                                if (empty($attachment['id'])) {
                                    if (isset($attachment['attachment_file'])) {
                                        $file = $attachment['attachment_file'];
                                        $fileName = $file->getClientOriginalName();
                                        $path = $file->storeAs(
                                            "suppliers/{$supplier->supplier_pid}/contact-person/{$contactPerson->cp_pid}/attachments",
                                            $fileName,
                                            's3'
                                        );

                                        // Create a new attachment record in the database
                                        $contactPerson->attachments()->create([
                                            'attachment_path' => $path,
                                            'type' => 'identity_document'
                                        ]);
                                    } else {
                                        Log::error('Invalid contact person attachment:', ['file' => $attachment['attachment_file']]);
                                    }
                                }
                            }

                            //Delete attachment
                            foreach ($attachmentPaths as $attachment_path) {
                                $supplier_pid = $supplier->supplier_pid;
                                $contact_person_pid = $contactPerson->cp_pid;
                                $pathParts = explode('attachments/', $attachment_path);
                                $filename = $pathParts[1];
                                $path = "suppliers/" . $supplier_pid . "/contact-person/" . $contact_person_pid . "/attachments/" . $filename;
                                $existingAttachment = $contactPerson->attachments()->where('attachment_path', $path)->first();
                                $oldFilePath = $existingAttachment->attachment_path;
                                Storage::disk('s3')->delete($oldFilePath);
                                $existingAttachment->delete();
                            }
                        } else {
                            $contactPerson->name = $cp['cp_name'];
                            $contactPerson->email = $cp['cp_email'];
                            $contactPerson->nik = $cp['cp_nik'];
                            $contactPerson->phone = $cp['cp_phone'];
                            $contactPerson->wa_phone = $cp['cp_wa_phone'];
                            $contactPerson->address = $cp['cp_address'];
                            $contactPerson->city = $cp['cp_city'];
                            $contactPerson->province = $cp['cp_province'];
                            $contactPerson->country = $cp['cp_country'];
                            $contactPerson->postal_code = $cp['cp_postal_code'];
                            $contactPerson->is_pic_company = $cp['is_pic_company'];
                            $contactPerson->save();
                        }
                    }
                } else {
                    $createContactPerson = SupplierContactPerson::create([
                        'name' => $cp['cp_name'],
                        'supplier_id' => $request->id,
                        'email' => $cp['cp_email'],
                        'nik' => $cp['cp_nik'],
                        'phone' => $cp['cp_phone'],
                        'wa_phone' => $cp['cp_wa_phone'],
                        'address' => $cp['cp_address'],
                        'city' => $cp['cp_city'],
                        'province' => $cp['cp_province'],
                        'country' => $cp['cp_country'],
                        'postal_code' => $cp['cp_postal_code'],
                        'is_pic_company' => $cp['is_pic_company']
                    ]);
                    $new_cp = true;
                }

                //Handle PIC
                if ($supplier->type == 'company') {
                    if ($new_cp == false) {
                        // Process PICs for the contact person
                        $existingContactPersonPics = SupplierContactPersonPIC::where('contact_person_id', $contactPerson->id)
                            ->get()->keyBy('pic_id');

                        $cp_pic_new = json_decode($cp['cp_pic_new'], true);
                        foreach ($cp_pic_new as $cpPicNew) {
                            if ($existingContactPersonPics->has($cpPicNew['pic_id'])) {
                                // Update existing contactPerson PIC
                                $existingCpPic = $existingContactPersonPics->get($cpPicNew['pic_id']);
                                $existingCpPic->update([
                                    'is_pic_head' => $cpPicNew['is_pic_head']
                                ]);
                            } else {
                                // Create new contactPerson PIC
                                SupplierContactPersonPIC::create([
                                    'contact_person_id' => $contactPerson->id,
                                    'pic_id' => $cpPicNew['pic_id'],
                                    'is_pic_head' => $cpPicNew['is_pic_head']
                                ]);
                            }
                        }

                        $cpPicNewIds = array_column($cp_pic_new, 'pic_id');
                        $cpPicsToDelete = $existingContactPersonPics->filter(function ($cpPic) use ($cpPicNewIds) {
                            return !in_array($cpPic->pic_id, $cpPicNewIds);
                        })->pluck('id');

                        // Delete obsolete PICs for the contactPerson
                        SupplierContactPersonPIC::whereIn('id', $cpPicsToDelete)->delete();

                        //If New CP
                    } else {
                        $cp_pic_new = json_decode($cp['cp_pic_new'], true);
                        foreach ($cp_pic_new as $cpPicNew) {
                            SupplierContactPersonPIC::create([
                                'contact_person_id' => $createContactPerson->id,
                                'pic_id' => $cpPicNew['pic_id'],
                                'is_pic_head' => $cpPicNew['is_pic_head']
                            ]);
                        }
                    }
                } else {
                    // Get existing PICs for the supplier contact person
                    $existingPics = SupplierContactPersonPIC::where('contact_person_id', $contactPerson->id)
                        ->get()->keyBy('pic_id');

                    // Process PIC updates and creations
                    $pic_new = json_decode($request->pic_new, true);
                    foreach ($pic_new as $pic) {
                        if ($existingPics->has($pic['pic_id'])) {
                            // Update existing PIC
                            $existingPic = $existingPics->get($pic['pic_id']);
                            $existingPic->update([
                                'is_pic_head' => $pic['is_pic_internal']
                            ]);
                        } else {
                            // Create new PIC
                            SupplierContactPersonPIC::create([
                                'pic_id' => $pic['pic_id'],
                                'contact_person_id' => $contactPerson->id,
                                'is_pic_head' => $pic['is_pic_internal']
                            ]);
                        }
                    }

                    // Determine PICs to delete (those not in the `pic_new` array)
                    $picNewIds = array_column($pic_new, 'pic_id');
                    $picsToDelete = $existingPics->filter(function ($pic) use ($picNewIds) {
                        return !in_array($pic->pic_id, $picNewIds);
                    })->pluck('id');

                    // Delete obsolete PICs
                    SupplierContactPersonPIC::whereIn('id', $picsToDelete)->delete();
                }

                //Handle Attachments
                if ($supplier->type == 'company') {
                    if ($new_cp == false) {
                        foreach ($cp['cp_attachments'] as $attachment) {
                            if (empty($attachment['id'])) {
                                if (isset($attachment['attachment_file'])) {
                                    $file = $attachment['attachment_file'];
                                    $fileName = $file->getClientOriginalName();
                                    $path = $file->storeAs(
                                        "suppliers/{$supplier->supplier_pid}/contact-person/{$contactPerson->cp_pid}/attachments",
                                        $fileName,
                                        's3'
                                    );

                                    // Create a new attachment record in the database
                                    $contactPerson->attachments()->create([
                                        'attachment_path' => $path,
                                        'type' => 'identity_document'
                                    ]);
                                } else {
                                    Log::error('Invalid contact person attachment:', ['file' => $attachment['attachment_file']]);
                                }
                            }
                        }

                        //Delete CP attachment
                        $cpIdsToDeleteAttachment = json_decode($cp['cp_attachmentDeleteIds'], true);
                        foreach ($cpIdsToDeleteAttachment as $attachment_id) {
                            $existingAttachment = $contactPerson->attachments()->find($attachment_id);
                            $oldFilePath = $existingAttachment->attachment_path;
                            Storage::disk('s3')->delete($oldFilePath);
                            $existingAttachment->delete();
                        }
                    } else {
                        foreach ($cp['cp_attachments'] as $attachment) {
                            if (empty($attachment['id'])) {
                                if (isset($attachment['attachment_file'])) {
                                    $file = $attachment['attachment_file'];
                                    $fileName = $file->getClientOriginalName();
                                    $path = $file->storeAs(
                                        "suppliers/{$supplier->supplier_pid}/contact-person/{$createContactPerson->cp_pid}/attachments",
                                        $fileName,
                                        's3'
                                    );

                                    // Create a new attachment record in the database
                                    $createContactPerson->attachments()->create([
                                        'attachment_path' => $path,
                                        'type' => 'identity_document'
                                    ]);
                                } else {
                                    Log::error('Invalid contact person attachment:', ['file' => $attachment['attachment_file']]);
                                }
                            }
                        }
                    }
                }

                //Handle Profile Pict
                if ($new_cp == false) {
                    foreach ($cp['cp_profile_picture'] as $profilePicture) {
                        if (empty($profilePicture['id'])) {
                            if (isset($profilePicture['profile_picturefile'])) {
                                $file = $profilePicture['profile_picturefile'];
                                $fileName = $file->getClientOriginalName();
                                $path = $file->storeAs(
                                    "suppliers/{$supplier->supplier_pid}/contact-person/{$contactPerson->cp_pid}/profile_pictures",
                                    $fileName,
                                    's3'
                                );

                                // Create a new profilePicture record in the database
                                $contactPerson->profilePicture()->create([
                                    'attachment_path' => $path,
                                    'type' => 'profile_picture'
                                ]);
                            } else {
                                Log::error('Invalid contact person profile picture:', ['file' => $profilePicture['profile_picturefile']]);
                            }
                        }
                    }

                    //Delete CP profile picture
                    $cpIdsToDeleteProfilePicture = json_decode($cp['cp_profile_pictureDeleteIds'], true);
                    foreach ($cpIdsToDeleteProfilePicture as $pp_id) {
                        $existingAttachment = $contactPerson->profilePicture()->find($pp_id);
                        $oldFilePath = $existingAttachment->attachment_path;
                        Storage::disk('s3')->delete($oldFilePath);
                        $existingAttachment->delete();
                    }
                } else {
                    foreach ($cp['cp_profile_picture'] as $profilePicture) {
                        if (empty($profilePicture['id'])) {
                            if (isset($profilePicture['profile_picturefile'])) {
                                $file = $profilePicture['profile_picturefile'];
                                $fileName = $file->getClientOriginalName();
                                $path = $file->storeAs(
                                    "suppliers/{$supplier->supplier_pid}/contact-person/{$createContactPerson->cp_pid}/profile_pictures",
                                    $fileName,
                                    's3'
                                );

                                // Create a new profilePicture record in the database
                                $createContactPerson->profilePicture()->create([
                                    'attachment_path' => $path,
                                    'type' => 'profile_picture'
                                ]);
                            } else {
                                Log::error('Invalid contact person profile picture:', ['file' => $profilePicture['profile_picturefile']]);
                            }
                        }
                    }
                }
            }

            // Get existing PICs for the supplier
            $existingPics = SupplierPIC::where('supplier_id', $request->id)->get()->keyBy('pic_id');

            // Process PIC updates and creations
            $pic_new = json_decode($request->pic_new, true);
            foreach ($pic_new as $pic) {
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
            $picNewIds = array_column($pic_new, 'pic_id');
            $picsToDelete = $existingPics->filter(function ($pic) use ($picNewIds) {
                return !in_array($pic->pic_id, $picNewIds);
            })->pluck('id');

            // Delete obsolete PICs
            SupplierPIC::whereIn('id', $picsToDelete)->delete();

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Update supplier successful.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error('Security audit: Failed to edit supplier ' . $e);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to edit suppliers.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function filterSupplier(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'type' => 'nullable|in:person,company',
            'status' => 'nullable|boolean',
            'sort_by' => 'nullable|string|in:asc,desc',
            'supplier_product' => 'nullable|exists:supplier_product,id',
            'province' => 'nullable',
            'city' => 'nullable'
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

        $type = $request->input('type');
        $status = $request->input('status');
        $sortBy = $request->input('sort_by');
        $supplierProduct = $request->input('supplier_product');
        $province = $request->input('province');
        $city = $request->input('city');

        $query = Supplier::with([
            'pic.employee',
            'contactPerson.pic.employee',
            'supplierProducts',
            'attachments',
            'contactPerson.attachments',
            'contactPerson.profilePicture'
        ]);

        if ($status != null) {
            $query->where('status', $status);
        }

        if ($type != null) {
            $query->where('type', $type);
        }

        if ($supplierProduct != null) {
            $query->whereHas('supplierProducts', function ($query) use ($supplierProduct) {
                $query->where('product_id', $supplierProduct);
            });
        }

        if ($province != null) {
            $query->where('province', $province);
        }

        if ($city != null) {
            $query->where('city', $city);
        }

        if ($sortBy != null) {
            $query->orderBy('created_at', $sortBy);
        } else {
            $query->orderBy('created_at', 'asc');
        }

        $suppliers = $query->paginate($perPage, ['*'], 'page', $page);

        $data = $suppliers->map(function ($supplier) {
            // Map pic for the supplier
            $pic = $supplier->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $supplierProducts = $supplier->supplierProducts->map(function ($supplierProduct) {
                return [
                    'supplier_product_mapping_id' => $supplierProduct->id,
                    'product' => $supplierProduct->product,
                    'product_name' => $supplierProduct->product->name ?? null,
                    'product_description' => $supplierProduct->product->description ?? null,
                    'sub_category' => $supplierProduct->sub_category_relation,
                    'manufacture' => $supplierProduct->manufacture_relation,
                ];
            });

            // Map contact person with cp_pic for each contact person
            $contactPerson = $supplier->contactPerson->map(function ($contactPerson) {
                // Map cp_pic for each contactPerson
                $cpPic = $contactPerson->pic->map(function ($pic) {
                    return [
                        'pic_id' => $pic->pic_id,
                        'name' => $pic->employee->name,
                        'is_pic_head' => $pic->is_pic_head,
                    ];
                });

                $attachments = $contactPerson->attachments->map(function ($attachment) {
                    return [
                        'id' => $attachment->id,
                        'attachment_path' => $attachment->attachment_path,
                        'type' => $attachment->type,
                        'file_name' => basename($attachment->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                    ];
                });

                $profilePictures = $contactPerson->profilePicture->map(function ($profilePicture) {
                    return [
                        'id' => $profilePicture->id,
                        'attachment_path' => $profilePicture->attachment_path,
                        'type' => $profilePicture->type,
                        'file_name' => basename($profilePicture->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($profilePicture->attachment_path), // Generate URL for S3 storage
                    ];
                });

                return [
                    'cp_id' => $contactPerson->id,
                    'cp_name' => $contactPerson->name,
                    'cp_email' => $contactPerson->email,
                    'cp_nik' => $contactPerson->nik,
                    'cp_phone' => $contactPerson->phone,
                    'cp_wa_phone' => $contactPerson->wa_phone,
                    'cp_address' => $contactPerson->address,
                    'cp_city' => $contactPerson->city,
                    'cp_province' => $contactPerson->province,
                    'cp_country' => $contactPerson->country,
                    'cp_postal_code' => $contactPerson->postal_code,
                    'pic' => $cpPic,
                    'is_pic_company' => $contactPerson->is_pic_company,
                    'cp_attachments' => $attachments,
                    'cp_profile_picture' => $profilePictures
                ];
            });

            $attachments = $supplier->attachments->map(function ($attachment) {
                return [
                    'id' => $attachment->id,
                    'attachment_path' => $attachment->attachment_path,
                    'type' => $attachment->type,
                    'file_name' => basename($attachment->attachment_path), // Extract file name from path
                    'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                ];
            });

            return [
                'id' => $supplier->id,
                'supplier_pid' => $supplier->supplier_pid,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'nib' => $supplier->nib,
                'phone' => $supplier->phone,
                'wa_phone' => $supplier->wa_phone,
                'type' => $supplier->type,
                'address' => $supplier->address,
                'city' => $supplier->city,
                'province' => $supplier->province,
                'country' => $supplier->country,
                'postal_code' => $supplier->postal_code,
                'website' => $supplier->website,
                'maps_url' => $supplier->maps_url,
                'status' => $supplier->status,
                'created_at' => $supplier->created_at,
                'updated_at' => $supplier->updated_at,
                'pic' => $pic,
                'supplier_products' => $supplierProducts,
                'attachments' => $attachments,
                'contact_person' => $contactPerson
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

        $searchTerm = $request->input('search');

        if ($request->filled('search')) {
            $suppliers = Supplier::with([
                'pic.employee',
                'contactPerson.pic.employee',
                'supplierProducts',
                'attachments',
                'contactPerson.attachments',
                'contactPerson.profilePicture'
            ])
                ->where('name', 'LIKE', "%{$searchTerm}%")->paginate($perPage, ['*'], 'page', $page);
        } else {
            $suppliers = Supplier::with([
                'pic.employee',
                'contactPerson.pic.employee',
                'supplierProducts',
                'attachments',
                'contactPerson.attachments',
                'contactPerson.profilePicture'
            ])->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $suppliers->map(function ($supplier) {
            // Map pic for the supplier
            $pic = $supplier->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->employee->user_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $supplierProducts = $supplier->supplierProducts->map(function ($supplierProduct) {
                return [
                    'supplier_product_mapping_id' => $supplierProduct->id,
                    'product' => $supplierProduct->product,
                    'product_name' => $supplierProduct->product->name ?? null,
                    'product_description' => $supplierProduct->product->description ?? null,
                    'sub_category' => $supplierProduct->sub_category_relation,
                    'manufacture' => $supplierProduct->manufacture_relation,
                ];
            });

            // Map contact person with cp_pic for each contact person
            $contactPerson = $supplier->contactPerson->map(function ($contactPerson) {
                // Map cp_pic for each contactPerson
                $cpPic = $contactPerson->pic->map(function ($pic) {
                    return [
                        'pic_id' => $pic->pic_id,
                        'name' => $pic->employee->name,
                        'is_pic_head' => $pic->is_pic_head,
                    ];
                });

                $attachments = $contactPerson->attachments->map(function ($attachment) {
                    return [
                        'id' => $attachment->id,
                        'attachment_path' => $attachment->attachment_path,
                        'type' => $attachment->type,
                        'file_name' => basename($attachment->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                    ];
                });

                $profilePictures = $contactPerson->profilePicture->map(function ($profilePicture) {
                    return [
                        'id' => $profilePicture->id,
                        'attachment_path' => $profilePicture->attachment_path,
                        'type' => $profilePicture->type,
                        'file_name' => basename($profilePicture->attachment_path), // Extract file name from path
                        'file_url' => Storage::disk('s3')->url($profilePicture->attachment_path), // Generate URL for S3 storage
                    ];
                });

                return [
                    'cp_id' => $contactPerson->id,
                    'cp_name' => $contactPerson->name,
                    'cp_email' => $contactPerson->email,
                    'cp_nik' => $contactPerson->nik,
                    'cp_phone' => $contactPerson->phone,
                    'cp_wa_phone' => $contactPerson->wa_phone,
                    'cp_address' => $contactPerson->address,
                    'cp_city' => $contactPerson->city,
                    'cp_province' => $contactPerson->province,
                    'cp_country' => $contactPerson->country,
                    'cp_postal_code' => $contactPerson->postal_code,
                    'pic' => $cpPic,
                    'is_pic_company' => $contactPerson->is_pic_company,
                    'cp_attachments' => $attachments,
                    'cp_profile_picture' => $profilePictures
                ];
            });

            $attachments = $supplier->attachments->map(function ($attachment) {
                return [
                    'id' => $attachment->id,
                    'attachment_path' => $attachment->attachment_path,
                    'type' => $attachment->type,
                    'file_name' => basename($attachment->attachment_path), // Extract file name from path
                    'file_url' => Storage::disk('s3')->url($attachment->attachment_path), // Generate URL for S3 storage
                ];
            });

            return [
                'id' => $supplier->id,
                'supplier_pid' => $supplier->supplier_pid,
                'name' => $supplier->name,
                'email' => $supplier->email,
                'nib' => $supplier->nib,
                'phone' => $supplier->phone,
                'wa_phone' => $supplier->wa_phone,
                'type' => $supplier->type,
                'address' => $supplier->address,
                'city' => $supplier->city,
                'province' => $supplier->province,
                'country' => $supplier->country,
                'postal_code' => $supplier->postal_code,
                'website' => $supplier->website,
                'maps_url' => $supplier->maps_url,
                'status' => $supplier->status,
                'created_at' => $supplier->created_at,
                'updated_at' => $supplier->updated_at,
                'pic' => $pic,
                'supplier_products' => $supplierProducts,
                'attachments' => $attachments,
                'contact_person' => $contactPerson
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

                //Delete supplier attachment
                $idsToDeleteAttachment = CustomerAttachment::where('attachable_id', $supplier->id)->get();
                foreach ($idsToDeleteAttachment as $attachment) {
                    $oldFilePath = $attachment->attachment_path;
                    Storage::disk('s3')->delete($oldFilePath);
                    $attachment->delete();
                }

                $supplierContactPerson = SupplierContactPerson::where('supplier_id', $request->id)->get();
                foreach ($supplierContactPerson as $contactPerson) {
                    //Delete CP attachment
                    $idsToDeleteAttachment = CustomerAttachment::where('attachable_id', $contactPerson->id)->get();
                    foreach ($idsToDeleteAttachment as $attachment) {
                        if ($attachment->type == 'identity_document') {
                            $oldFilePath = $attachment->attachment_path;
                            Storage::disk('s3')->delete($oldFilePath);
                            $attachment->delete();
                        } elseif ($attachment->type == 'profile_picture') {
                            $oldFilePPPath = $attachment->attachment_path;
                            Storage::disk('s3')->delete($oldFilePPPath);
                            $attachment->delete();
                        }
                    }
                }

                $supplierContactPerson = SupplierContactPerson::where('supplier_id', $request->id)->delete();
                $deletePIC = SupplierPIC::where('supplier_id', $request->id)->delete();
                $supplier->delete();

                DB::commit();

                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Delete supplier successful.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            Log::error('Failed to delete supplier ' . $e);
            DB::rollBack();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete supplier.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getEmployee(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $employee = Employee::with(['user.role.division', 'contract'])->orderBy('employee_pid', 'asc')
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

            $employee = Employee::where('user_id', $user->id)->first();
            $employee->name = $request->name;
            $employee->nik = $request->nik;
            $employee->phone = $request->phone;
            $employee->address = $request->address;
            $employee->status = $request->status;
            $employee->join_date = $request->join_date;
            $employee->employee_contract_id = $request->employee_contract_id;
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
            'division_id' => 'nullable|exists:role_division,id',
            'role_id' => 'nullable|exists:roles,id',
            'status' => 'nullable|boolean',
            'sort_by' => 'nullable|string|in:asc,desc'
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

        $status = $request->input('status');
        $role_id = $request->input('role_id');
        $division_id = $request->input('division_id');
        $sortBy = $request->input('sort_by');

        $query = Employee::with(['user.role.division', 'contract'])
            ->join('users', 'employee.user_id', '=', 'users.id')
            ->select('employee.*');

        // If both division_id and role_id are provided, filter by both
        if ($division_id != null && $role_id != null) {
            $query->join('role_division_mapping', 'users.role_id', '=', 'role_division_mapping.role_id')
                ->where('role_division_mapping.division_id', $division_id)
                ->where('users.role_id', $role_id);
        }
        // If only division_id is provided, filter by division_id through the mapping
        elseif ($division_id != null) {
            $query->join('role_division_mapping', 'users.role_id', '=', 'role_division_mapping.role_id')
                ->where('role_division_mapping.division_id', $division_id);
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

        $searchTerm = $request->input('search');

        if ($request->filled('search')) {
            $employee = Employee::with(['user.role.division', 'contract'])
                ->where('name', 'LIKE', "%{$searchTerm}%")->paginate($perPage, ['*'], 'page', $page);
        } else {
            $employee = Employee::with(['user.role.division', 'contract'])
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

    public function getEmployeeContract()
    {
        $data = EmployeeContract::orderBy('name', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get employee contract.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createEmployeeContract(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:employee_contract,name',
            'description' => 'string|nullable'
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

        $result = EmployeeContract::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($result) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create employee contract.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create employee contract.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editEmployeeContract(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:employee_contract,id',
            'name' => [
                'required',
                'string',
                Rule::unique('employee_contract', 'name')->ignore($request->id),
            ],
            'description' => 'string|nullable'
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

        $data = EmployeeContract::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Employee contract not found.',
                    'status_code' => Response::HTTP_NOT_FOUND
                ]
            ];
            return response()->json($response, Response::HTTP_NOT_FOUND);
        }

        $data->name = $request->name;
        $data->description = $request->description;
        $data->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update employee contract.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteEmployeeContract(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:employee_contract,id'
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

        $check = Employee::where('employee_contract_id', $request->id)->first();

        if ($check) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete contract. Contract is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = EmployeeContract::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete employee contract.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function addSupplierProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:supplier_product,name',
            'description' => 'string|nullable',
            'level' => 'string|regex:/^\d+$/'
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

        $result = SupplierProduct::create([
            'name' => $request->name,
            'description' => $request->description,
            'level' => $request->level
        ]);

        if ($result) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create supplier product.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create supplier product.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editSupplierProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:supplier_product,id',
            'name' => [
                'required',
                'string',
                Rule::unique('supplier_product', 'name')->ignore($request->id),
            ],
            'description' => 'string|nullable',
            'level' => 'string|regex:/^\d+$/'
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

        $data = SupplierProduct::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Supplier product not found.',
                    'status_code' => Response::HTTP_NOT_FOUND
                ]
            ];
            return response()->json($response, Response::HTTP_NOT_FOUND);
        }

        $data->name = $request->name;
        $data->description = $request->description;
        $data->level = $request->level;
        $data->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update supplier product.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSupplierProduct()
    {
        $data = SupplierProduct::orderBy('level', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get supplier product.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteSupplierProduct(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string'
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

        $check = SupplierProductMapping::where('product_id', $request->id)->first();

        if ($check) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete supplier product. Supplier product is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = SupplierProduct::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete supplier product.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function addSupplierSource(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:supplier_source,name',
            'description' => 'string|nullable'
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

        $result = SupplierSource::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($result) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create supplier source.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create supplier source.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editSupplierSource(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:supplier_source,id',
            'name' => [
                'required',
                'string',
                Rule::unique('supplier_source', 'name')->ignore($request->id),
            ],
            'description' => 'string|nullable'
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

        $data = SupplierSource::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Supplier source not found.',
                    'status_code' => Response::HTTP_NOT_FOUND
                ]
            ];
            return response()->json($response, Response::HTTP_NOT_FOUND);
        }

        $data->name = $request->name;
        $data->description = $request->description;
        $data->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update supplier source.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSupplierSource()
    {
        $data = SupplierSource::orderBy('name', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get supplier source.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteSupplierSource(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string'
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

        $check = Supplier::where('supplier_source_id', $request->id)->first();

        if ($check) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete supplier source. Supplier source is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = SupplierSource::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete supplier source.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }
}
