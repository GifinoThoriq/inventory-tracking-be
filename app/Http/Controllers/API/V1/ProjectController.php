<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\CPProjectCustomer;
use App\Models\Material;
use App\Models\Project;
use App\Models\ProjectCustomer;
use App\Models\ProjectDCEPIC;
use App\Models\ProjectMaterial;
use App\Models\ProjectPIC;
use App\Models\ProjectSpecification;
use App\Models\Segmentation;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class ProjectController extends Controller
{
    public function createProject(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'issue_date' => 'required|date_format:Y-m-d',
            'pic' => 'required',
            'pic.*.pic_id' => [
                'required_with:pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'pic.*.is_pic_internal' => 'required_with:pic|boolean',
            'dce_pic' => 'required',
            'dce_pic.*.pic_id' => [
                'required_with:dce_pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->dce_pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'dce_pic.*.is_pic_internal' => 'required_with:dce_pic|boolean',
            'specification' => [
                'required',
                'array',
                function ($attribute, $value, $fail) {
                    $allowedValues = ['siphonic_system', 'gravity_system'];
                    foreach ($value as $item) {
                        if (!in_array($item, $allowedValues)) {
                            $fail("The $attribute contains an invalid value: $item.");
                        }
                    }
                },
            ],
            'material' => 'required|array',
            'project_category' => 'required|in:cat_awarded,cat_a_plus,cat_a,cat_b,cat_c,cat_d,cat_f',
            'remarks' => 'required|in:siphonic_system,fastflow',
            'address' => 'required|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'maps_url' => 'required|string',
            'segmentation_id' => 'required|exists:segmentation,id',
            'customer_firm_id' => 'required|exists:customer_firm,id',
            'competitor' => 'required|string',
            'year' => 'required|string',
            'month' => 'required|string',
            'status' => 'required|boolean',
            'reason_failed' => 'nullable',
            'project_customer' => 'required',
            'project_customer.*.customer_id' => [
                'required_with:project_customer',
                'string',
                'exists:customers,id'
            ],
            'project_customer.*.type' => 'required_with:project_customer|in:owner,architect,contractor,mep_consultant',
            'project_customer.*.cp_ids' => [
                'required_with:project_customer',
                'array',
                function ($attribute, $value, $fail) {
                    if (count(array_unique($value)) !== count($value)) {
                        $fail('The ' . $attribute . ' array contains duplicate IDs.');
                    }
                },
            ],
            'project_customer' => function ($attribute, $value, $fail) use ($request) {
                $combinations = [];
                foreach ($request->project_customer as $index => $customer) {
                    $customer_id = $customer['customer_id'] ?? null;
                    $type = $customer['type'] ?? null;

                    if ($customer_id && $type) {
                        $combination = "{$customer_id}:{$type}";
                        if (in_array($combination, $combinations)) {
                            $fail("The customer ID '{$customer_id}' cannot have duplicate entries for type '{$type}'.");
                            break;
                        }
                        $combinations[] = $combination;
                    }
                }
            }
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
            //Create Project
            $project = Project::create([
                'name' => $request->name,
                'issue_date' => $request->issue_date,
                'project_category' => $request->project_category,
                'remarks' => $request->remarks,
                'address' => $request->address,
                'city' => $request->city,
                'province' => $request->province,
                'country' => $request->country,
                'postal_code' => $request->postal_code,
                'maps_url' => $request->maps_url,
                'segmentation_id' => $request->segmentation_id,
                'customer_firm_id' => $request->customer_firm_id,
                'competitor' => $request->competitor,
                'year' => $request->year,
                'month' => $request->month,
                'status' => $request->status,
                'reason_failed' => $request->reason_failed
            ]);

            if ($project) {
                foreach ($request->project_customer as $pc) {
                    $project_customer = ProjectCustomer::create([
                        'project_id' => $project->id,
                        'customer_id' => $pc['customer_id'],
                        'type' => $pc['type']
                    ]);

                    foreach ($pc['cp_ids'] as $cp_id) {
                        CPProjectCustomer::create([
                            'project_customer_id' => $project_customer->id,
                            'cp_customer_id' => $cp_id
                        ]);
                    }
                }

                //Create Project PIC
                foreach ($request->pic as $p) {
                    ProjectPIC::create([
                        'pic_id' => $p['pic_id'],
                        'project_id' => $project->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }

                foreach ($request->dce_pic as $dce_p) {
                    ProjectDCEPIC::create([
                        'pic_id' => $dce_p['pic_id'],
                        'project_id' => $project->id,
                        'is_pic_internal' => $dce_p['is_pic_internal']
                    ]);
                }

                foreach ($request->specification as $spec) {
                    ProjectSpecification::create([
                        'project_id' => $project->id,
                        'specification' => $spec
                    ]);
                }

                foreach ($request->material as $material) {
                    ProjectMaterial::create([
                        'project_id' => $project->id,
                        'material_id' => $material
                    ]);
                }

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully create new project.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to add new project : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to add new project.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getProject(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);
        $project = Project::with(['pic.employee', 'project_customer', 'segmentation', 'customer_firm', 'dce_pic.employee', 'specification', 'material.material'])
            ->orderBy('project_pid', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $project->map(function ($project) {
            // Map the PIC information
            $pic = $project->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $dce_pic = $project->dce_pic->map(function ($dce_pic) {
                return [
                    'pic_id' => $dce_pic->pic_id,
                    'is_pic_internal' => $dce_pic->is_pic_internal,
                    'name' => $dce_pic->employee->name,
                    'phone' => $dce_pic->employee->phone
                ];
            });

            $projectCustomerGrouped = $project->project_customer->groupBy('type');

            $projectCustomer = [
                'owner' => $projectCustomerGrouped->get('owner', collect())->map(function ($projectCustomer) {
                    return [
                        'id' => $projectCustomer->id,
                        'project_id' => $projectCustomer->project_id,
                        'customer' => [
                            'id' => $projectCustomer->customer->id,
                            'name' => $projectCustomer->customer->name,
                            'customer_pid' => $projectCustomer->customer->customer_pid,
                            'email' => $projectCustomer->customer->email,
                            'nib' => $projectCustomer->customer->nib,
                            'phone' => $projectCustomer->customer->phone,
                            'wa_phone' => $projectCustomer->customer->wa_phone,
                            'address' => $projectCustomer->customer->address,
                            'city' => $projectCustomer->customer->city,
                            'province' => $projectCustomer->customer->province,
                            'country' => $projectCustomer->customer->country,
                            'postal_code' => $projectCustomer->customer->postal_code,
                            'website' => $projectCustomer->customer->website,
                            'maps_url' => $projectCustomer->customer->maps_url,
                            'status' => $projectCustomer->customer->status,
                            'type' => $projectCustomer->customer->type,
                            'customer_firm_id' => $projectCustomer->customer->customer_firm_id,
                            'loyal_customer_program_id' => $projectCustomer->customer->loyal_customer_program_id,
                            'customer_sector_id' => $projectCustomer->customer->customer_sector_id,
                            'contactPerson' => $projectCustomer->customer->contactPerson->map(function ($contact) {
                                return [
                                    'id' => $contact->id,
                                    'name' => $contact->name,
                                    'customer_id' => $contact->customer_id,
                                    'cp_pid' => $contact->cp_pid,
                                    'email' => $contact->email,
                                    'nik' => $contact->nik,
                                    'phone' => $contact->phone,
                                    'wa_phone' => $contact->wa_phone,
                                    'address' => $contact->address,
                                    'city' => $contact->city,
                                    'province' => $contact->province,
                                    'country' => $contact->country,
                                    'postal_code' => $contact->postal_code,
                                    'is_pic_company' => $contact->is_pic_company,
                                    'loyal_customer_program_id' => $contact->loyal_customer_program_id,
                                    'customer_category' => $contact->customerCategory,
                                ];
                            }),
                            'selected_contact_persons' => $projectCustomer->cp_customer->map(function ($contactPerson) {
                                return [
                                    'id' => $contactPerson->id,
                                    'name' => $contactPerson->name,
                                    'customer_id' => $contactPerson->customer_id,
                                    'cp_pid' => $contactPerson->cp_pid,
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
                                    'customer_category' => $contactPerson->customerCategory,
                                ];
                            }),
                        ],
                    ];
                }),
                'architect' => $projectCustomerGrouped->get('architect', collect())->map(function ($projectCustomer) {
                    return [
                        'id' => $projectCustomer->id,
                        'project_id' => $projectCustomer->project_id,
                        'customer' => [
                            'id' => $projectCustomer->customer->id,
                            'name' => $projectCustomer->customer->name,
                            'customer_pid' => $projectCustomer->customer->customer_pid,
                            'email' => $projectCustomer->customer->email,
                            'nib' => $projectCustomer->customer->nib,
                            'phone' => $projectCustomer->customer->phone,
                            'wa_phone' => $projectCustomer->customer->wa_phone,
                            'address' => $projectCustomer->customer->address,
                            'city' => $projectCustomer->customer->city,
                            'province' => $projectCustomer->customer->province,
                            'country' => $projectCustomer->customer->country,
                            'postal_code' => $projectCustomer->customer->postal_code,
                            'website' => $projectCustomer->customer->website,
                            'maps_url' => $projectCustomer->customer->maps_url,
                            'status' => $projectCustomer->customer->status,
                            'type' => $projectCustomer->customer->type,
                            'customer_firm_id' => $projectCustomer->customer->customer_firm_id,
                            'loyal_customer_program_id' => $projectCustomer->customer->loyal_customer_program_id,
                            'customer_sector_id' => $projectCustomer->customer->customer_sector_id,
                            'contactPerson' => $projectCustomer->customer->contactPerson->map(function ($contact) {
                                return [
                                    'id' => $contact->id,
                                    'name' => $contact->name,
                                    'customer_id' => $contact->customer_id,
                                    'cp_pid' => $contact->cp_pid,
                                    'email' => $contact->email,
                                    'nik' => $contact->nik,
                                    'phone' => $contact->phone,
                                    'wa_phone' => $contact->wa_phone,
                                    'address' => $contact->address,
                                    'city' => $contact->city,
                                    'province' => $contact->province,
                                    'country' => $contact->country,
                                    'postal_code' => $contact->postal_code,
                                    'is_pic_company' => $contact->is_pic_company,
                                    'loyal_customer_program_id' => $contact->loyal_customer_program_id,
                                    'customer_category' => $contact->customerCategory,
                                ];
                            }),
                            'selected_contact_persons' => $projectCustomer->cp_customer->map(function ($contactPerson) {
                                return [
                                    'id' => $contactPerson->id,
                                    'name' => $contactPerson->name,
                                    'customer_id' => $contactPerson->customer_id,
                                    'cp_pid' => $contactPerson->cp_pid,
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
                                    'customer_category' => $contactPerson->customerCategory,
                                ];
                            }),
                        ],
                    ];
                }),
                'contractor' => $projectCustomerGrouped->get('contractor', collect())->map(function ($projectCustomer) {
                    return [
                        'id' => $projectCustomer->id,
                        'project_id' => $projectCustomer->project_id,
                        'customer' => [
                            'id' => $projectCustomer->customer->id,
                            'name' => $projectCustomer->customer->name,
                            'customer_pid' => $projectCustomer->customer->customer_pid,
                            'email' => $projectCustomer->customer->email,
                            'nib' => $projectCustomer->customer->nib,
                            'phone' => $projectCustomer->customer->phone,
                            'wa_phone' => $projectCustomer->customer->wa_phone,
                            'address' => $projectCustomer->customer->address,
                            'city' => $projectCustomer->customer->city,
                            'province' => $projectCustomer->customer->province,
                            'country' => $projectCustomer->customer->country,
                            'postal_code' => $projectCustomer->customer->postal_code,
                            'website' => $projectCustomer->customer->website,
                            'maps_url' => $projectCustomer->customer->maps_url,
                            'status' => $projectCustomer->customer->status,
                            'type' => $projectCustomer->customer->type,
                            'customer_firm_id' => $projectCustomer->customer->customer_firm_id,
                            'loyal_customer_program_id' => $projectCustomer->customer->loyal_customer_program_id,
                            'customer_sector_id' => $projectCustomer->customer->customer_sector_id,
                            'contactPerson' => $projectCustomer->customer->contactPerson->map(function ($contact) {
                                return [
                                    'id' => $contact->id,
                                    'name' => $contact->name,
                                    'customer_id' => $contact->customer_id,
                                    'cp_pid' => $contact->cp_pid,
                                    'email' => $contact->email,
                                    'nik' => $contact->nik,
                                    'phone' => $contact->phone,
                                    'wa_phone' => $contact->wa_phone,
                                    'address' => $contact->address,
                                    'city' => $contact->city,
                                    'province' => $contact->province,
                                    'country' => $contact->country,
                                    'postal_code' => $contact->postal_code,
                                    'is_pic_company' => $contact->is_pic_company,
                                    'loyal_customer_program_id' => $contact->loyal_customer_program_id,
                                    'customer_category' => $contact->customerCategory,
                                ];
                            }),
                            'selected_contact_persons' => $projectCustomer->cp_customer->map(function ($contactPerson) {
                                return [
                                    'id' => $contactPerson->id,
                                    'name' => $contactPerson->name,
                                    'customer_id' => $contactPerson->customer_id,
                                    'cp_pid' => $contactPerson->cp_pid,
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
                                    'customer_category' => $contactPerson->customerCategory,
                                ];
                            }),
                        ],
                    ];
                }),
                'mep_consultant' => $projectCustomerGrouped->get('mep_consultant', collect())->map(function ($projectCustomer) {
                    return [
                        'id' => $projectCustomer->id,
                        'project_id' => $projectCustomer->project_id,
                        'customer' => [
                            'id' => $projectCustomer->customer->id,
                            'name' => $projectCustomer->customer->name,
                            'customer_pid' => $projectCustomer->customer->customer_pid,
                            'email' => $projectCustomer->customer->email,
                            'nib' => $projectCustomer->customer->nib,
                            'phone' => $projectCustomer->customer->phone,
                            'wa_phone' => $projectCustomer->customer->wa_phone,
                            'address' => $projectCustomer->customer->address,
                            'city' => $projectCustomer->customer->city,
                            'province' => $projectCustomer->customer->province,
                            'country' => $projectCustomer->customer->country,
                            'postal_code' => $projectCustomer->customer->postal_code,
                            'website' => $projectCustomer->customer->website,
                            'maps_url' => $projectCustomer->customer->maps_url,
                            'status' => $projectCustomer->customer->status,
                            'type' => $projectCustomer->customer->type,
                            'customer_firm_id' => $projectCustomer->customer->customer_firm_id,
                            'loyal_customer_program_id' => $projectCustomer->customer->loyal_customer_program_id,
                            'customer_sector_id' => $projectCustomer->customer->customer_sector_id,
                            'contactPerson' => $projectCustomer->customer->contactPerson->map(function ($contact) {
                                return [
                                    'id' => $contact->id,
                                    'name' => $contact->name,
                                    'customer_id' => $contact->customer_id,
                                    'cp_pid' => $contact->cp_pid,
                                    'email' => $contact->email,
                                    'nik' => $contact->nik,
                                    'phone' => $contact->phone,
                                    'wa_phone' => $contact->wa_phone,
                                    'address' => $contact->address,
                                    'city' => $contact->city,
                                    'province' => $contact->province,
                                    'country' => $contact->country,
                                    'postal_code' => $contact->postal_code,
                                    'is_pic_company' => $contact->is_pic_company,
                                    'loyal_customer_program_id' => $contact->loyal_customer_program_id,
                                    'customer_category' => $contact->customerCategory,
                                ];
                            }),
                            'selected_contact_persons' => $projectCustomer->cp_customer->map(function ($contactPerson) {
                                return [
                                    'id' => $contactPerson->id,
                                    'name' => $contactPerson->name,
                                    'customer_id' => $contactPerson->customer_id,
                                    'cp_pid' => $contactPerson->cp_pid,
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
                                    'customer_category' => $contactPerson->customerCategory,
                                ];
                            }),
                        ],
                    ];
                }),
            ];

            return [
                'id' => $project->id,
                'project_pid' => $project->project_pid,
                'name' => $project->name,
                'issue_date' => $project->issue_date,
                'project_customer' => $projectCustomer,
                'project_category' => $project->project_category,
                'remarks' => $project->remarks,
                'address' => $project->address,
                'city' => $project->city,
                'province' => $project->province,
                'country' => $project->country,
                'postal_code' => $project->postal_code,
                'maps_url' => $project->maps_url,
                'competitor' => $project->competitor,
                'reason_failed' => $project->reason_failed,
                'year' => $project->year,
                'month' => $project->month,
                'status' => $project->status,
                'pic' => $pic,
                'dce_pic' => $dce_pic,
                'segmentation' => $project->segmentation,
                'cluster' => $project->customer_firm,
                'specification' => $project->specification,
                'material' => $project->material,
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $project->currentPage(),
                'per_page' => $project->perPage(),
                'total' => $project->total(),
                'last_page' => $project->lastPage(),
            ],
            'meta' => [
                'message' => 'Project data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getAllProject(Request $request)
    {
        $project = Project::with(['pic.employee', 'project_customer', 'segmentation', 'customer_firm', 'dce_pic.employee', 'specification', 'material.material'])
            ->orderBy('project_pid', 'desc')
            ->get();

        $data = $project->map(function ($project) {
            // Map the PIC information
            $pic = $project->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $dce_pic = $project->dce_pic->map(function ($dce_pic) {
                return [
                    'pic_id' => $dce_pic->pic_id,
                    'is_pic_internal' => $dce_pic->is_pic_internal,
                    'name' => $dce_pic->employee->name,
                    'phone' => $dce_pic->employee->phone
                ];
            });

            $projectCustomerGrouped = $project->project_customer->groupBy('type');

            $projectCustomer = [
                'owner' => $projectCustomerGrouped->get('owner', collect())->map(function ($projectCustomer) {
                    return [
                        'id' => $projectCustomer->id,
                        'project_id' => $projectCustomer->project_id,
                        'customer' => [
                            'id' => $projectCustomer->customer->id,
                            'name' => $projectCustomer->customer->name,
                            'customer_pid' => $projectCustomer->customer->customer_pid,
                            'email' => $projectCustomer->customer->email,
                            'nib' => $projectCustomer->customer->nib,
                            'phone' => $projectCustomer->customer->phone,
                            'wa_phone' => $projectCustomer->customer->wa_phone,
                            'address' => $projectCustomer->customer->address,
                            'city' => $projectCustomer->customer->city,
                            'province' => $projectCustomer->customer->province,
                            'country' => $projectCustomer->customer->country,
                            'postal_code' => $projectCustomer->customer->postal_code,
                            'website' => $projectCustomer->customer->website,
                            'maps_url' => $projectCustomer->customer->maps_url,
                            'status' => $projectCustomer->customer->status,
                            'type' => $projectCustomer->customer->type,
                            'customer_firm_id' => $projectCustomer->customer->customer_firm_id,
                            'loyal_customer_program_id' => $projectCustomer->customer->loyal_customer_program_id,
                            'customer_sector_id' => $projectCustomer->customer->customer_sector_id,
                            'contactPerson' => $projectCustomer->customer->contactPerson->map(function ($contact) {
                                return [
                                    'id' => $contact->id,
                                    'name' => $contact->name,
                                    'customer_id' => $contact->customer_id,
                                    'cp_pid' => $contact->cp_pid,
                                    'email' => $contact->email,
                                    'nik' => $contact->nik,
                                    'phone' => $contact->phone,
                                    'wa_phone' => $contact->wa_phone,
                                    'address' => $contact->address,
                                    'city' => $contact->city,
                                    'province' => $contact->province,
                                    'country' => $contact->country,
                                    'postal_code' => $contact->postal_code,
                                    'is_pic_company' => $contact->is_pic_company,
                                    'loyal_customer_program_id' => $contact->loyal_customer_program_id,
                                    'customer_category' => $contact->customerCategory,
                                ];
                            }),
                            'selected_contact_persons' => $projectCustomer->cp_customer->map(function ($contactPerson) {
                                return [
                                    'id' => $contactPerson->id,
                                    'name' => $contactPerson->name,
                                    'customer_id' => $contactPerson->customer_id,
                                    'cp_pid' => $contactPerson->cp_pid,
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
                                    'customer_category' => $contactPerson->customerCategory,
                                ];
                            }),
                        ],
                    ];
                }),
                'architect' => $projectCustomerGrouped->get('architect', collect())->map(function ($projectCustomer) {
                    return [
                        'id' => $projectCustomer->id,
                        'project_id' => $projectCustomer->project_id,
                        'customer' => [
                            'id' => $projectCustomer->customer->id,
                            'name' => $projectCustomer->customer->name,
                            'customer_pid' => $projectCustomer->customer->customer_pid,
                            'email' => $projectCustomer->customer->email,
                            'nib' => $projectCustomer->customer->nib,
                            'phone' => $projectCustomer->customer->phone,
                            'wa_phone' => $projectCustomer->customer->wa_phone,
                            'address' => $projectCustomer->customer->address,
                            'city' => $projectCustomer->customer->city,
                            'province' => $projectCustomer->customer->province,
                            'country' => $projectCustomer->customer->country,
                            'postal_code' => $projectCustomer->customer->postal_code,
                            'website' => $projectCustomer->customer->website,
                            'maps_url' => $projectCustomer->customer->maps_url,
                            'status' => $projectCustomer->customer->status,
                            'type' => $projectCustomer->customer->type,
                            'customer_firm_id' => $projectCustomer->customer->customer_firm_id,
                            'loyal_customer_program_id' => $projectCustomer->customer->loyal_customer_program_id,
                            'customer_sector_id' => $projectCustomer->customer->customer_sector_id,
                            'contactPerson' => $projectCustomer->customer->contactPerson->map(function ($contact) {
                                return [
                                    'id' => $contact->id,
                                    'name' => $contact->name,
                                    'customer_id' => $contact->customer_id,
                                    'cp_pid' => $contact->cp_pid,
                                    'email' => $contact->email,
                                    'nik' => $contact->nik,
                                    'phone' => $contact->phone,
                                    'wa_phone' => $contact->wa_phone,
                                    'address' => $contact->address,
                                    'city' => $contact->city,
                                    'province' => $contact->province,
                                    'country' => $contact->country,
                                    'postal_code' => $contact->postal_code,
                                    'is_pic_company' => $contact->is_pic_company,
                                    'loyal_customer_program_id' => $contact->loyal_customer_program_id,
                                    'customer_category' => $contact->customerCategory,
                                ];
                            }),
                            'selected_contact_persons' => $projectCustomer->cp_customer->map(function ($contactPerson) {
                                return [
                                    'id' => $contactPerson->id,
                                    'name' => $contactPerson->name,
                                    'customer_id' => $contactPerson->customer_id,
                                    'cp_pid' => $contactPerson->cp_pid,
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
                                    'customer_category' => $contactPerson->customerCategory,
                                ];
                            }),
                        ],
                    ];
                }),
                'contractor' => $projectCustomerGrouped->get('contractor', collect())->map(function ($projectCustomer) {
                    return [
                        'id' => $projectCustomer->id,
                        'project_id' => $projectCustomer->project_id,
                        'customer' => [
                            'id' => $projectCustomer->customer->id,
                            'name' => $projectCustomer->customer->name,
                            'customer_pid' => $projectCustomer->customer->customer_pid,
                            'email' => $projectCustomer->customer->email,
                            'nib' => $projectCustomer->customer->nib,
                            'phone' => $projectCustomer->customer->phone,
                            'wa_phone' => $projectCustomer->customer->wa_phone,
                            'address' => $projectCustomer->customer->address,
                            'city' => $projectCustomer->customer->city,
                            'province' => $projectCustomer->customer->province,
                            'country' => $projectCustomer->customer->country,
                            'postal_code' => $projectCustomer->customer->postal_code,
                            'website' => $projectCustomer->customer->website,
                            'maps_url' => $projectCustomer->customer->maps_url,
                            'status' => $projectCustomer->customer->status,
                            'type' => $projectCustomer->customer->type,
                            'customer_firm_id' => $projectCustomer->customer->customer_firm_id,
                            'loyal_customer_program_id' => $projectCustomer->customer->loyal_customer_program_id,
                            'customer_sector_id' => $projectCustomer->customer->customer_sector_id,
                            'contactPerson' => $projectCustomer->customer->contactPerson->map(function ($contact) {
                                return [
                                    'id' => $contact->id,
                                    'name' => $contact->name,
                                    'customer_id' => $contact->customer_id,
                                    'cp_pid' => $contact->cp_pid,
                                    'email' => $contact->email,
                                    'nik' => $contact->nik,
                                    'phone' => $contact->phone,
                                    'wa_phone' => $contact->wa_phone,
                                    'address' => $contact->address,
                                    'city' => $contact->city,
                                    'province' => $contact->province,
                                    'country' => $contact->country,
                                    'postal_code' => $contact->postal_code,
                                    'is_pic_company' => $contact->is_pic_company,
                                    'loyal_customer_program_id' => $contact->loyal_customer_program_id,
                                    'customer_category' => $contact->customerCategory,
                                ];
                            }),
                            'selected_contact_persons' => $projectCustomer->cp_customer->map(function ($contactPerson) {
                                return [
                                    'id' => $contactPerson->id,
                                    'name' => $contactPerson->name,
                                    'customer_id' => $contactPerson->customer_id,
                                    'cp_pid' => $contactPerson->cp_pid,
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
                                    'customer_category' => $contactPerson->customerCategory,
                                ];
                            }),
                        ],
                    ];
                }),
                'mep_consultant' => $projectCustomerGrouped->get('mep_consultant', collect())->map(function ($projectCustomer) {
                    return [
                        'id' => $projectCustomer->id,
                        'project_id' => $projectCustomer->project_id,
                        'customer' => [
                            'id' => $projectCustomer->customer->id,
                            'name' => $projectCustomer->customer->name,
                            'customer_pid' => $projectCustomer->customer->customer_pid,
                            'email' => $projectCustomer->customer->email,
                            'nib' => $projectCustomer->customer->nib,
                            'phone' => $projectCustomer->customer->phone,
                            'wa_phone' => $projectCustomer->customer->wa_phone,
                            'address' => $projectCustomer->customer->address,
                            'city' => $projectCustomer->customer->city,
                            'province' => $projectCustomer->customer->province,
                            'country' => $projectCustomer->customer->country,
                            'postal_code' => $projectCustomer->customer->postal_code,
                            'website' => $projectCustomer->customer->website,
                            'maps_url' => $projectCustomer->customer->maps_url,
                            'status' => $projectCustomer->customer->status,
                            'type' => $projectCustomer->customer->type,
                            'customer_firm_id' => $projectCustomer->customer->customer_firm_id,
                            'loyal_customer_program_id' => $projectCustomer->customer->loyal_customer_program_id,
                            'customer_sector_id' => $projectCustomer->customer->customer_sector_id,
                            'contactPerson' => $projectCustomer->customer->contactPerson->map(function ($contact) {
                                return [
                                    'id' => $contact->id,
                                    'name' => $contact->name,
                                    'customer_id' => $contact->customer_id,
                                    'cp_pid' => $contact->cp_pid,
                                    'email' => $contact->email,
                                    'nik' => $contact->nik,
                                    'phone' => $contact->phone,
                                    'wa_phone' => $contact->wa_phone,
                                    'address' => $contact->address,
                                    'city' => $contact->city,
                                    'province' => $contact->province,
                                    'country' => $contact->country,
                                    'postal_code' => $contact->postal_code,
                                    'is_pic_company' => $contact->is_pic_company,
                                    'loyal_customer_program_id' => $contact->loyal_customer_program_id,
                                    'customer_category' => $contact->customerCategory,
                                ];
                            }),
                            'selected_contact_persons' => $projectCustomer->cp_customer->map(function ($contactPerson) {
                                return [
                                    'id' => $contactPerson->id,
                                    'name' => $contactPerson->name,
                                    'customer_id' => $contactPerson->customer_id,
                                    'cp_pid' => $contactPerson->cp_pid,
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
                                    'customer_category' => $contactPerson->customerCategory,
                                ];
                            }),
                        ],
                    ];
                }),
            ];

            return [
                'id' => $project->id,
                'project_pid' => $project->project_pid,
                'name' => $project->name,
                'issue_date' => $project->issue_date,
                'project_customer' => $projectCustomer,
                'project_category' => $project->project_category,
                'remarks' => $project->remarks,
                'address' => $project->address,
                'city' => $project->city,
                'province' => $project->province,
                'country' => $project->country,
                'postal_code' => $project->postal_code,
                'maps_url' => $project->maps_url,
                'competitor' => $project->competitor,
                'reason_failed' => $project->reason_failed,
                'year' => $project->year,
                'month' => $project->month,
                'status' => $project->status,
                'pic' => $pic,
                'dce_pic' => $dce_pic,
                'segmentation' => $project->segmentation,
                'cluster' => $project->customer_firm,
                'specification' => $project->specification,
                'material' => $project->material,
            ];
        });

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Project data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function updateProject(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'name' => 'required|string',
            'issue_date' => 'required|date_format:Y-m-d',
            'pic_new' => 'required',
            'pic_new.*.pic_id' => [
                'required_with:pic_new',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic_new, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'pic_new.*.is_pic_internal' => 'required_with:pic_new|boolean',
            'dce_pic_new' => 'required',
            'dce_pic_new.*.pic_id' => [
                'required_with:dce_pic_new',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->dce_pic_new, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'dce_pic_new.*.is_pic_internal' => 'required_with:dce_pic_new|boolean',
            'project_customer_new' => 'required',
            'project_customer_new.*.customer_id' => [
                'required_with:project_customer_new',
                'string',
                'exists:customers,id'
            ],
            'project_customer_new.*.type' => 'required_with:project_customer_new|in:owner,architect,contractor,mep_consultant',
            'project_customer_new.*.cp_ids' => [
                'required_with:project_customer_new',
                'array',
                function ($attribute, $value, $fail) {
                    if (count(array_unique($value)) !== count($value)) {
                        $fail('The ' . $attribute . ' array contains duplicate IDs.');
                    }
                },
            ],
            'project_customer_new' => function ($attribute, $value, $fail) use ($request) {
                $combinations = [];
                foreach ($request->project_customer_new as $index => $customer) {
                    $customer_id = $customer['customer_id'] ?? null;
                    $type = $customer['type'] ?? null;

                    if ($customer_id && $type) {
                        $combination = "{$customer_id}:{$type}";
                        if (in_array($combination, $combinations)) {
                            $fail("The customer ID '{$customer_id}' cannot have duplicate entries for type '{$type}'.");
                            break;
                        }
                        $combinations[] = $combination;
                    }
                }
            },
            'specification_new' => [
                'required',
                'array',
                function ($attribute, $value, $fail) {
                    $allowedValues = ['siphonic_system', 'gravity_system'];
                    foreach ($value as $item) {
                        if (!in_array($item, $allowedValues)) {
                            $fail("The $attribute contains an invalid value: $item.");
                        }
                    }
                },
            ],
            'material_new' => 'required|array',
            'project_category' => 'required|in:cat_awarded,cat_a_plus,cat_a,cat_b,cat_c,cat_d,cat_f',
            'remarks' => 'required|in:siphonic_system,fastflow',
            'address' => 'required|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'maps_url' => 'required|string',
            'segmentation_id' => 'required|exists:segmentation,id',
            'customer_firm_id' => 'required|exists:customer_firm,id',
            'competitor' => 'required|string',
            'year' => 'required|string',
            'month' => 'required|string',
            'status' => 'required|boolean',
            'reason_failed' => 'nullable'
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
            // Update Project
            $project = Project::where('id', $request->id)->first();

            if ($project) {
                $project->name = $request->name;
                $project->issue_date = $request->issue_date;
                $project->project_category = $request->project_category;
                $project->remarks = $request->remarks;
                $project->address = $request->address;
                $project->city = $request->city;
                $project->province = $request->province;
                $project->country = $request->country;
                $project->postal_code = $request->postal_code;
                $project->maps_url = $request->maps_url;
                $project->segmentation_id = $request->segmentation_id;
                $project->customer_firm_id = $request->customer_firm_id;
                $project->competitor = $request->competitor;
                $project->year = $request->year;
                $project->month = $request->month;
                $project->status = $request->status;
                $project->reason_failed = $request->reason_failed;
                $project->save();

                DB::transaction(function () use ($request) {
                    // Get existing Project Customers with related contact persons
                    $existingCustomers = ProjectCustomer::where('project_id', $request->id)
                        ->with('cp_customer')
                        ->get()
                        ->mapWithKeys(function ($item) {
                            return [
                                "{$item->customer_id}:{$item->type}" => [
                                    'model' => $item,
                                    'cp_ids' => $item->cp_customer->pluck('cp_customer_id')->toArray(),
                                ]
                            ];
                        });

                    // Prepare new combinations of "customer_id:type" with `cp_ids`
                    $newCustomerTypes = collect($request->project_customer_new)->mapWithKeys(function ($pc) {
                        return [
                            "{$pc['customer_id']}:{$pc['type']}" => $pc['cp_ids'],
                        ];
                    });

                    // Identify combinations to add
                    $newCombinations = $newCustomerTypes->diffKeys($existingCustomers);

                    // Identify combinations to update
                    $updateCombinations = $newCustomerTypes->intersectByKeys($existingCustomers);

                    // Identify combinations to delete
                    $deleteCombinations = $existingCustomers->keys()->diff($newCustomerTypes->keys());

                    // Add new customers
                    foreach ($newCombinations as $newCombinationKey => $cpIds) {
                        [$customer_id, $type] = explode(':', $newCombinationKey);
                        $projectCustomer = ProjectCustomer::create([
                            'customer_id' => $customer_id,
                            'project_id' => $request->id,
                            'type' => $type,
                        ]);

                        // Add cp_ids for the new customer
                        foreach ($cpIds as $cp_id) {
                            CPProjectCustomer::create([
                                'project_customer_id' => $projectCustomer->id,
                                'cp_customer_id' => $cp_id,
                            ]);
                        }
                    }

                    // Update existing customers
                    foreach ($updateCombinations as $updateCombinationKey => $newCpIds) {
                        [$customer_id, $type] = explode(':', $updateCombinationKey);
                        $existingCustomer = $existingCustomers[$updateCombinationKey]['model'];
                        $existingCpIds = $existingCustomers[$updateCombinationKey]['cp_ids'];

                        // Sync `cp_ids` for the existing customer
                        $cpIdsToAdd = array_diff($newCpIds, $existingCpIds);
                        $cpIdsToDelete = array_diff($existingCpIds, $newCpIds);

                        foreach ($cpIdsToAdd as $cp_id) {
                            CPProjectCustomer::create([
                                'project_customer_id' => $existingCustomer->id,
                                'cp_customer_id' => $cp_id,
                            ]);
                        }

                        CPProjectCustomer::where('project_customer_id', $existingCustomer->id)
                            ->whereIn('cp_customer_id', $cpIdsToDelete)
                            ->delete();
                    }

                    // Delete customers not in the new list
                    foreach ($deleteCombinations as $deleteCombination) {
                        [$customer_id, $type] = explode(':', $deleteCombination);
                        $projectCustomer = $existingCustomers[$deleteCombination]['model'];

                        // Delete related cp_ids
                        CPProjectCustomer::where('project_customer_id', $projectCustomer->id)->delete();

                        // Delete the customer
                        $projectCustomer->delete();
                    }
                });

                // Get existing PICs for the project
                $existingPics = ProjectPIC::where('project_id', $request->id)->get()->keyBy('pic_id');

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
                        ProjectPIC::create([
                            'pic_id' => $pic['pic_id'],
                            'project_id' => $request->id,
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
                ProjectPIC::whereIn('id', $picsToDelete)->delete();

                // Get existing DCE PICs for the project
                $existingDcePics = ProjectDCEPIC::where('project_id', $request->id)->get()->keyBy('pic_id');

                // Process DCE PIC updates and creations
                foreach ($request->dce_pic_new as $dce_pic) {
                    if ($existingDcePics->has($dce_pic['pic_id'])) {
                        // Update existing DCE PIC
                        $existingDcePic = $existingDcePics->get($dce_pic['pic_id']);
                        $existingDcePic->update([
                            'is_pic_internal' => $dce_pic['is_pic_internal']
                        ]);
                    } else {
                        // Create new DCE PIC
                        ProjectDCEPIC::create([
                            'pic_id' => $dce_pic['pic_id'],
                            'project_id' => $request->id,
                            'is_pic_internal' => $dce_pic['is_pic_internal']
                        ]);
                    }
                }

                // Determine DCE PICs to delete (those not in the `pic_new` array)
                $dcePicNewIds = array_column($request->dce_pic_new, 'pic_id');
                $dcePicsToDelete = $existingDcePics->filter(function ($pic) use ($dcePicNewIds) {
                    return !in_array($pic->pic_id, $dcePicNewIds);
                })->pluck('id');

                // Delete obsolete DCE PICs
                ProjectDCEPIC::whereIn('id', $dcePicsToDelete)->delete();

                //Handle Specification
                $existingSpecifications = ProjectSpecification::where('project_id', $request->id)->pluck('specification')->toArray();
                $newSpecifications = $request->input('specification_new');

                // Determine specifications to delete (present in the database but not in the new input)
                $specificationsToDelete = array_diff($existingSpecifications, $newSpecifications);
                ProjectSpecification::where('project_id', $request->id)
                    ->whereIn('specification', $specificationsToDelete)
                    ->delete();

                // Determine specifications to create (present in the new input but not in the database)
                $specificationsToCreate = array_diff($newSpecifications, $existingSpecifications);
                foreach ($specificationsToCreate as $specification) {
                    ProjectSpecification::create([
                        'project_id' => $request->id,
                        'specification' => $specification,
                    ]);
                }

                //Handle Materials
                $existingMaterials = ProjectMaterial::where('project_id', $request->id)->pluck('material_id')->toArray();
                $newMaterials = $request->input('material_new');

                // Determine specifications to delete (present in the database but not in the new input)
                $materialsToDelete = array_diff($existingMaterials, $newMaterials);
                ProjectMaterial::where('project_id', $request->id)
                    ->whereIn('material_id', $materialsToDelete)
                    ->delete();

                // Determine specifications to create (present in the new input but not in the database)
                $materialsToCreate = array_diff($newMaterials, $existingMaterials);
                foreach ($materialsToCreate as $material_id) {
                    ProjectMaterial::create([
                        'project_id' => $request->id,
                        'material_id' => $material_id,
                    ]);
                }

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully update project.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to update project : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to update project.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updateProjectCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'project_category' => 'required|in:cat_awarded,cat_a_plus,cat_a,cat_b,cat_c,cat_d,cat_f'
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

        $project = Project::where('id', $request->id)->first();
        $project->project_category = $request->project_category;
        $project->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully changed project category.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createSegmentation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:segmentation,name',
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

        $create = Segmentation::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($create) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create segmentation.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create segmentation.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updateSegmentation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:segmentation,id',
            'name' => [
                'required',
                'string',
                Rule::unique('segmentation', 'name')->ignore($request->id),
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

        $data = Segmentation::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Segmentation not found.',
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
                'message' => 'Successfully update segmentation.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSegmentation()
    {
        $data = Segmentation::orderBy('name', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get segmentation.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createMaterial(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:material,name',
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

        $create = Material::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($create) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create material.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create material.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updateMaterial(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:material,id',
            'name' => [
                'required',
                'string',
                Rule::unique('material', 'name')->ignore($request->id),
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

        $data = Material::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Material not found.',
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
                'message' => 'Successfully update material.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getMaterial()
    {
        $data = Material::orderBy('name', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get material.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }
}
