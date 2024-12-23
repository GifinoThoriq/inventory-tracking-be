<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\Inventory;
use App\Models\InventoryItemMapping;
use App\Models\POInventory;
use App\Models\Project;
use App\Models\ProjectCustomer;
use App\Models\Quotation;
use App\Models\QuotationCPAttention;
use App\Models\QuotationItems;
use App\Models\QuotationStack;
use App\Models\QuotationStackBOM;
use App\Models\QuotationStackItems;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

class QuotationController extends Controller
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

    public function createQuotation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'project_id' => 'required|exists:project,id',
            'customer_id' => [
                'required',
                function ($attribute, $value, $fail) use ($request) {
                    $isValid = ProjectCustomer::where('project_id', $request->project_id)
                        ->where('customer_id', $value)
                        ->exists();

                    if (!$isValid) {
                        $fail("The selected $attribute is invalid for the provided project.");
                    }
                },
            ],
            'customer_cp_ids' => 'required',
            'quotation_type' => 'required|in:automatic,manual',
            'issued_date' => 'required|date_format:Y-m-d',
            'quotation_stack' => 'nullable',
            'quotation_stack.*.quotation_stack_name' => 'required_with:quotation_stack|string',
            'quotation_stack.*.quotation_stack_is_active' => 'required_with:quotation_stack|boolean',
            'quotation_stack.*.quotation_stack_bom_quotation_file' => 'nullable',
            'quotation_stack.*.quotation_stack_bom_contract_rev_file' => 'nullable',
            'quotation_stack.*.quotation_stack_items' => 'required_with:quotation_stack',
            'quotation_stack.*.quotation_stack_items.*.inventory_id' => [
                'required_with:quotation_stack.*.quotation_stack_items',
                'string',
                'exists:inventory,id',
                function ($attribute, $value, $fail) use ($request) {
                    preg_match('/quotation_stack\.(\d+)\.quotation_stack_items\.\d+\.inventory_id/', $attribute, $matches);
                    $stackIndex = $matches[1] ?? null;

                    if ($stackIndex !== null) {
                        $items = $request->quotation_stack[$stackIndex]['quotation_stack_items'] ?? [];
                        $inventoryIds = array_column($items, 'inventory_id');

                        if (count(array_filter($inventoryIds)) !== count(array_unique(array_filter($inventoryIds)))) {
                            $fail("Duplicate inventory_id found in quotation_stack[$stackIndex].");
                        }
                    }
                },
            ],
            'quotation_stack.*.quotation_stack_items.*.qty' => 'required_with:quotation_stack.*.quotation_stack_items|string',
            'quotation_stack.*.quotation_stack_items.*.dn_1' => 'nullable|string',
            'quotation_stack.*.quotation_stack_items.*.dn_2' => 'nullable|string',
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
            $datePrefix = now()->format('y');
            $quotation = Quotation::where('quotation_no', 'like', 'SFM' . $datePrefix . '-Q%')
                ->orderBy('quotation_no', 'desc')
                ->first();

            if ($quotation) {
                $lastNumber = (int) substr($quotation->quotation_no, -4);
                $newNumber = str_pad($lastNumber + 1, 4, '0', STR_PAD_LEFT);
            } else {
                $newNumber = '0001';
            }

            //Generated Quotation No
            $quotationNo = 'SFM' . $datePrefix . '-Q' . $newNumber;

            $check_project = Project::find($request->project_id);

            if ($check_project) {
                if ($check_project->project_category === 'cat_awarded') {
                    $revision = 'R0';
                } else {
                    $revision = 'RA';
                }
            } else {
                Log::error('Project not found with ID:', ['project_id' => $request->project_id]);
                $revision = null;
            }

            $project = Project::where('id', $request->project_id)->first();

            $employee = Employee::where('user_id', $this->user->id)->first();

            $create_quotation = Quotation::create([
                'quotation_no' => $quotationNo,
                'project_id' => $request->project_id,
                'customer_id' => $request->customer_id,
                'prepared_by' => $employee->id,
                'revision' => $revision,
                'quotation_type' => $request->quotation_type,
                'issued_date' => $request->issued_date,
                'total_price' => '0',
                'is_published' => 0,
                'is_create_quotation_total' => 0
            ]);

            if ($create_quotation) {
                //Create CP Attention
                $customer_cp_ids = json_decode($request->customer_cp_ids, true);
                foreach ($customer_cp_ids as $cp_id) {
                    QuotationCPAttention::create([
                        'quotation_id' => $create_quotation->id,
                        'cp_id' => $cp_id,
                        'is_attention' => 1
                    ]);
                }

                //Handle Stack
                if (!empty($request->quotation_stack)) {
                    $counter = 1;
                    $check_project = Project::find($request->project_id);

                    if ($check_project) {
                        if ($check_project->project_category === 'cat_awarded') {
                            $revision = 'R1';
                        } else {
                            $revision = 'RA';
                        }
                    } else {
                        Log::error('Project not found with ID:', ['project_id' => $request->project_id]);
                        $revision = null;
                    }

                    foreach ($request->quotation_stack as $qs) {
                        $bom_quotation_document_path = null;
                        $bom_contract_rev_path = null;
                        $total_inventory_price = 0;

                        $quotation_stack = QuotationStack::create([
                            'quotation_id' => $create_quotation->id,
                            'stack_slug' => 'S' . $counter,
                            'name' => $qs['quotation_stack_name'],
                            'is_active' => $qs['quotation_stack_is_active']
                        ]);

                        if (isset($qs['quotation_stack_bom_quotation_file'])) {
                            $attachment = $qs['quotation_stack_bom_quotation_file'];
                            if ($attachment->isValid()) {
                                $fileName = $attachment->getClientOriginalName();
                                $bom_quotation_document_path = $attachment->storeAs(
                                    "quotation/{$project->project_pid}/{$quotationNo}/{$quotation_stack->stack_slug}/bom-quotation/{$revision}",
                                    $fileName,
                                    's3'
                                );
                            } else {
                                Log::error('Invalid project document attachment:', ['file' => $attachment]);
                            }
                        }

                        if (isset($qs['quotation_stack_bom_contract_rev_file'])) {
                            $attachment = $qs['quotation_stack_bom_contract_rev_file'];
                            if ($attachment->isValid()) {
                                $fileName = $attachment->getClientOriginalName();
                                $bom_contract_rev_path = $attachment->storeAs(
                                    "quotation/{$project->project_pid}/{$quotationNo}/{$quotation_stack->stack_slug}/stack-contract-rev/{$revision}",
                                    $fileName,
                                    's3'
                                );
                            } else {
                                Log::error('Invalid project document attachment:', ['file' => $attachment]);
                            }
                        }

                        $quotation_stack_bom = new QuotationStackBOM();
                        $quotation_stack_bom->quotation_stack_id = $quotation_stack->id;
                        if ($revision == 'R1') {
                            $quotation_stack_bom->revision_contract = $revision;
                            $quotation_stack_bom->stack_bom_contract = 'R0';
                            $quotation_stack_bom->stack_revision_quotation = null;
                        } else {
                            $quotation_stack_bom->stack_revision_quotation = $revision;
                            $quotation_stack_bom->stack_bom_contract = null;
                            $quotation_stack_bom->revision_contract = null;
                        }
                        $quotation_stack_bom->bom_quotation_path = $bom_quotation_document_path;
                        $quotation_stack_bom->bom_contract_rev_path = $bom_contract_rev_path;
                        $quotation_stack_bom->total_price = null;
                        $quotation_stack_bom->save();

                        // $quotation_stack_items = json_decode($request->customer_cp_ids, true);
                        foreach ($qs['quotation_stack_items'] as $item) {
                            $invent_item = InventoryItemMapping::where(['inventory_id' => $item['inventory_id'], 'is_default' => 1])->first();
                            $product_cost = floatval($invent_item->selling_price);
                            $qty = floatval($item['qty']);
                            $total_product_cost = $product_cost * $qty;
                            $total_inventory_price += floatval($total_product_cost);

                            $create_stack_item = QuotationStackItems::create([
                                'quotation_stack_bom_id' => $quotation_stack_bom->id,
                                'inventory_id' => $item['inventory_id'],
                                'qty' => $item['qty'],
                                'dn_1' => $item['dn_1'],
                                'dn_2' => $item['dn_2'],
                                'total_price_per_product' => strval($total_product_cost)
                            ]);
                        }

                        $quotation_stack_bom->total_price = $total_inventory_price;
                        $quotation_stack_bom->save();

                        $counter++;
                    }
                }

                // $quotation_items_data = [];
                // $total_inventory_price = 0;

                // $inventories = json_decode($request->inventories, true);
                // if ($inventories != null && !empty($inventories)) {
                //     foreach ($inventories as $item) {
                //         // $check_inventory = Inventory::where('id', $item['inventory_id'])->first();
                //         $invent_item = InventoryItemMapping::where(['inventory_id' => $item['inventory_id'], 'is_default' => 1])->first();
                //         $product_cost = floatval($invent_item->selling_price);
                //         $qty = floatval($item['qty']);
                //         $total_product_cost = $product_cost * $qty;

                //         $total_inventory_price += floatval($total_product_cost);

                //         //Create Quotation Items
                //         $quotation_items_data[] = [
                //             'inventory_id' => $item['inventory_id'],
                //             'qty' => $item['qty'],
                //             'dn_1' => $item['dn_1'],
                //             'dn_2' => $item['dn_2'],
                //             'total_price_per_product' => strval($total_product_cost)
                //         ];
                //     }
                // }

                // if (isset($quotation_items_data) && !empty($quotation_items_data)) {
                //     foreach ($quotation_items_data as $item) {
                //         QuotationItems::create([
                //             'quotation_id' => $create_quotation->id,
                //             'inventory_id' => $item['inventory_id'],
                //             'qty' => $item['qty'],
                //             'dn_1' => $item['dn_1'],
                //             'dn_2' => $item['dn_2'],
                //             'total_price_per_product' => $item['total_price_per_product']
                //         ]);
                //     }
                // }
            }

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create new quotation.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to add new quotation: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to add new quotation.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function createQuotationTotal(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'quotation_id' => 'required|exists:quotation,id',
            'selected_stack_ids' => 'required|array'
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
            $quotation = Quotation::where('id', $request->quotation_id)->first();
            $existingItemsToDelete = QuotationItems::where('quotation_id', $quotation->id)->exists();

            if ($existingItemsToDelete) {
                QuotationItems::where('quotation_id', $quotation->id)->delete();
            }

            $responseItems = [];

            if (!empty($request->selected_stack_ids)) {
                $mergedItems = collect();

                foreach ($request->selected_stack_ids as $stack_id) {
                    $stack = QuotationStack::where('id', $stack_id)->first();
                    $latest_stack_revision = QuotationStackBOM::where('quotation_stack_id', $stack->id)
                        ->orderBy('created_at', 'desc')
                        ->first();
                    $stack_items = QuotationStackItems::where('quotation_stack_bom_id', $latest_stack_revision->id)->get();

                    foreach ($stack_items as $item) {
                        $existingItem = $mergedItems->firstWhere('inventory_id', $item->inventory_id);

                        if ($existingItem) {
                            // Update qty and total_price_per_product
                            $existingItem['qty'] = floatval($existingItem['qty']) + floatval($item->qty);
                            $existingItem['total_price_per_product'] = floatval($existingItem['total_price_per_product']) + floatval($item->total_price_per_product);
                        } else {
                            // Add new item to the collection
                            $mergedItems->push([
                                'inventory_id' => $item->inventory_id,
                                'dn_1' => $item->dn_1,
                                'dn_2' => $item->dn_2,
                                'qty' => floatval($item->qty),
                                'total_price_per_product' => floatval($item->total_price_per_product),
                            ]);
                        }
                    }
                    $stack->is_used_for_quotation = 1;
                    $stack->save();
                }

                //Create Quotation Items
                if ($mergedItems->isNotEmpty()) {
                    $total_price = 0;
                    foreach ($mergedItems as $item) {
                        $total_price += $item['total_price_per_product'];
                        $create_items = QuotationItems::create([
                            'quotation_id' => $quotation->id,
                            'inventory_id' => $item['inventory_id'],
                            'dn_1' => $item['dn_1'],
                            'dn_2' => $item['dn_2'],
                            'qty' => strval($item['qty']),
                            'total_price_per_product' => strval($item['total_price_per_product']),
                        ]);

                        $inventory = Inventory::with(['unit', 'inventory_items', 'unit_report', 'inventoryInstallation'])
                            ->find($create_items->inventory_id);
                        $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
                        $default_selling_price = $default_item ? $default_item->selling_price : null;
                        $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
                        $default_gross_margin = $default_item ? $default_item->gross_margin : null;

                        $responseItems[] = [
                            'inventory' => [
                                'id' => $inventory->id,
                                'code' => $inventory->code,
                                'alias' => $inventory->alias,
                                'description' => $inventory->description,
                                'unit' => $inventory->unit,
                                'unit_report' => $inventory->unit_report ?? null,
                                'supplier_product' => $inventory->supplierProduct,
                                'sub_category' => $inventory->sub_category,
                                'manufacturer' => $inventory->manufacture,
                                'price_list' => $inventory->price_list,
                                'tax' => $inventory->tax,
                                'inventory_source' => $inventory->inventory_source,
                                'hs_code' => $inventory->hs_code,
                                'attachment' => $inventory->attachment,
                                'status' => $inventory->status,
                                'total_qty' => $inventory->total_qty,
                                'installation' => $inventory->inventoryInstallation,
                                'default_selling_price' => $default_selling_price,
                                'default_product_cost_2' => $default_product_cost_2,
                                'default_gross_margin' => $default_gross_margin,
                            ],
                            'dn_1' => $create_items->dn_1,
                            'dn_2' => $create_items->dn_2,
                            'qty' => $create_items->qty,
                            'total_price_per_product' => $create_items->total_price_per_product,
                        ];
                    }

                    $quotation->total_price = strval($total_price);
                    $quotation->save();
                } else {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Failed to merge selected stack items.',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                }
            } else {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'No stack selected.',
                        'status_code' => Response::HTTP_BAD_REQUEST
                    ]
                ];
                return response()->json($response, Response::HTTP_BAD_REQUEST);
            }

            DB::commit();
            $response = [
                'data' => $responseItems,
                'meta' => [
                    'message' => 'Successfully create new quotation total.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to add new quotation: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to add new quotation.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getAllQuotation(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);
        $project = Project::with([
            'pic.employee',
            'project_customer',
            'segmentation',
            'customer_firm',
            'dce_pic.employee',
            'specification',
            'material.material',
            'latest_quotation_revision'
        ])
            ->whereHas('latest_quotation_revision')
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

            $quotation = $project->latest_quotation_revision;
            $latest_quotation = $quotation ? [
                'id' => $quotation->id,
                'quotation_no' => $quotation->quotation_no,
                'project_id' => $quotation->project_id,
                'customer' => $quotation->customer_data ? [
                    'id' => $quotation->customer_data->id,
                    'name' => $quotation->customer_data->name,
                    'customer_pid' => $quotation->customer_data->customer_pid,
                    'email' => $quotation->customer_data->email,
                    'nib' => $quotation->customer_data->nib,
                    'phone' => $quotation->customer_data->phone,
                    'wa_phone' => $quotation->customer_data->wa_phone,
                    'address' => $quotation->customer_data->address,
                    'city' => $quotation->customer_data->city,
                    'province' => $quotation->customer_data->province,
                    'country' => $quotation->customer_data->country,
                    'postal_code' => $quotation->customer_data->postal_code,
                    'website' => $quotation->customer_data->website,
                    'maps_url' => $quotation->customer_data->maps_url,
                    'status' => $quotation->customer_data->status,
                    'type' => $quotation->customer_data->type,
                    'customer_firm_id' => $quotation->customer_data->customer_firm_id,
                    'loyal_customer_program_id' => $quotation->customer_data->loyal_customer_program_id,
                    'customer_sector_id' => $quotation->customer_data->customer_sector_id,
                    'contactPerson' => $quotation->customer_data->contactPerson->map(function ($contact) use ($quotation) {
                        // Check if this contact is marked as 'attention' in the quotation_cp_attention relationship
                        $isAttention = $quotation->quotation_cp_attention->contains('cp_id', $contact->id) ? 1 : 0;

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
                            'is_attention' => $isAttention,
                        ];
                    }),
                ] : null,
                'prepared_by' => $quotation->prepared_by_data ? [
                    'id' => $quotation->prepared_by_data->id,
                    'name' => $quotation->prepared_by_data->name,
                ] : null,
                'revision' => $quotation->revision ?? null,
                'issued_date' => $quotation->issued_date,
                'total_price' => $quotation->total_price ?? null,
                'is_published' => $quotation->is_published,
                'is_create_quotation_total' => $quotation->is_create_quotation_total,
                'quotation_items' => $quotation->quotation_items
                    ? $quotation->quotation_items->map(function ($item) {
                        $inventory = $item->inventory;

                        if ($inventory) {
                            $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
                            $default_selling_price = $default_item ? $default_item->selling_price : null;
                            $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
                            $default_gross_margin = $default_item ? $default_item->gross_margin : null;

                            $inventoryData = [
                                'id' => $inventory->id,
                                'code' => $inventory->code,
                                'alias' => $inventory->alias,
                                'description' => $inventory->description,
                                'unit' => $inventory->unit,
                                'unit_report' => $inventory->unit_report ?? null,
                                'supplier_product' => $inventory->supplierProduct,
                                'sub_category' => $inventory->sub_category,
                                'manufacturer' => $inventory->manufacture,
                                'price_list' => $inventory->price_list,
                                'tax' => $inventory->tax,
                                'inventory_source' => $inventory->inventory_source,
                                'hs_code' => $inventory->hs_code,
                                'attachment' => $inventory->attachment,
                                'status' => $inventory->status,
                                'total_qty' => $inventory->total_qty,
                                'default_selling_price' => $default_selling_price,
                                'default_product_cost_2' => $default_product_cost_2,
                                'default_gross_margin' => $default_gross_margin,
                            ];
                        } else {
                            $inventoryData = null;
                        }

                        return [
                            'id' => $item->id,
                            'quotation_id' => $item->quotation_id,
                            'inventory' => $inventoryData,
                            'dn_1' => $item->dn_1,
                            'dn_2' => $item->dn_2,
                            'qty' => $item->qty,
                            'total_price_per_product' => $item->total_price_per_product,
                        ];
                    })
                    : null,
                'quotation_stack' => $quotation->quotation_stack
                    ? $quotation->quotation_stack->map(function ($stack) {
                        return [
                            'id' => $stack->id,
                            'quotation_id' => $stack->quotation_id,
                            'stack_slug' => $stack->stack_slug,
                            'name' => $stack->name,
                            'is_active' => $stack->is_active,
                            'latest_quotation_bom' => $stack->latest_quotation_bom ? [
                                'id' => $stack->latest_quotation_bom->id,
                                'quotation_stack_id' => $stack->latest_quotation_bom->quotation_stack_id,
                                'revision_contract' => $stack->latest_quotation_bom->revision_contract,
                                'stack_bom_contract' => $stack->latest_quotation_bom->stack_bom_contract,
                                'stack_revision_quotation' => $stack->latest_quotation_bom->stack_revision_quotation,
                                'bom_quotation_file' => $stack->latest_quotation_bom->bom_quotation_path ? [
                                    'id' => null,
                                    'attachment_path' => $stack->latest_quotation_bom->bom_quotation_path,
                                    'type' => null,
                                    'file_name' => basename($stack->latest_quotation_bom->bom_quotation_path),
                                    'file_url' => Storage::disk('s3')->url($stack->latest_quotation_bom->bom_quotation_path),
                                ] : null,
                                'bom_contract_rev_file' => $stack->latest_quotation_bom->bom_contract_rev_path ? [
                                    'id' => null,
                                    'attachment_path' => $stack->latest_quotation_bom->bom_contract_rev_path,
                                    'type' => null,
                                    'file_name' => basename($stack->latest_quotation_bom->bom_contract_rev_path),
                                    'file_url' => Storage::disk('s3')->url($stack->latest_quotation_bom->bom_contract_rev_path),
                                ] : null,
                                'total_price' => $stack->latest_quotation_bom->total_price,
                                'quotation_stack_items' => $stack->latest_quotation_bom->quotation_stack_items ?
                                    $stack->latest_quotation_bom->quotation_stack_items->map(function ($item) {
                                        $inventory = $item->inventory;

                                        if ($inventory) {
                                            $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
                                            $default_selling_price = $default_item ? $default_item->selling_price : null;
                                            $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
                                            $default_gross_margin = $default_item ? $default_item->gross_margin : null;

                                            $inventoryData = [
                                                'id' => $inventory->id,
                                                'code' => $inventory->code,
                                                'alias' => $inventory->alias,
                                                'description' => $inventory->description,
                                                'unit' => $inventory->unit,
                                                'unit_report' => $inventory->unit_report ?? null,
                                                'supplier_product' => $inventory->supplierProduct,
                                                'sub_category' => $inventory->sub_category,
                                                'manufacturer' => $inventory->manufacture,
                                                'price_list' => $inventory->price_list,
                                                'tax' => $inventory->tax,
                                                'inventory_source' => $inventory->inventory_source,
                                                'hs_code' => $inventory->hs_code,
                                                'attachment' => $inventory->attachment,
                                                'status' => $inventory->status,
                                                'total_qty' => $inventory->total_qty,
                                                'installation' => $inventory->inventoryInstallation,
                                                'default_selling_price' => $default_selling_price,
                                                'default_product_cost_2' => $default_product_cost_2,
                                                'default_gross_margin' => $default_gross_margin,
                                            ];
                                        } else {
                                            $inventoryData = null;
                                        }

                                        return [
                                            'id' => $item->id,
                                            'quotation_stack_bom_id' => $item->quotation_stack_bom_id,
                                            'inventory' => $inventoryData,
                                            'dn_1' => $item->dn_1,
                                            'dn_2' => $item->dn_2,
                                            'qty' => $item->qty,
                                            'total_price_per_product' => $item->total_price_per_product,
                                        ];
                                    })
                                    : null,
                            ] : null,
                        ];
                    })
                    : null,
            ] : null;

            return [
                'id' => $project->id,
                'project_pid' => $project->project_pid,
                'name' => $project->name,
                'issue_date' => $project->issue_date,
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
                'quotation' => $latest_quotation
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

    public function getQuotationByProject($id)
    {
        $project = Project::with([
            'pic.employee',
            'project_customer',
            'segmentation',
            'customer_firm',
            'dce_pic.employee',
            'specification',
            'material.material',
            'quotation'
        ])
            ->where('id', $id)
            ->first();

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

        // Map the quotations
        $quotations = $project->quotation
            ? $project->quotation->map(function ($quotation) {
                return [
                    'id' => $quotation->id,
                    'quotation_no' => $quotation->quotation_no,
                    'project_id' => $quotation->project_id,
                    'customer' => $quotation->customer_data ? [
                        'id' => $quotation->customer_data->id,
                        'name' => $quotation->customer_data->name,
                        'customer_pid' => $quotation->customer_data->customer_pid,
                        'email' => $quotation->customer_data->email,
                        'nib' => $quotation->customer_data->nib,
                        'phone' => $quotation->customer_data->phone,
                        'wa_phone' => $quotation->customer_data->wa_phone,
                        'address' => $quotation->customer_data->address,
                        'city' => $quotation->customer_data->city,
                        'province' => $quotation->customer_data->province,
                        'country' => $quotation->customer_data->country,
                        'postal_code' => $quotation->customer_data->postal_code,
                        'website' => $quotation->customer_data->website,
                        'maps_url' => $quotation->customer_data->maps_url,
                        'status' => $quotation->customer_data->status,
                        'type' => $quotation->customer_data->type,
                        'customer_firm_id' => $quotation->customer_data->customer_firm_id,
                        'loyal_customer_program_id' => $quotation->customer_data->loyal_customer_program_id,
                        'customer_sector_id' => $quotation->customer_data->customer_sector_id,
                        'contactPerson' => $quotation->customer_data->contactPerson->map(function ($contact) use ($quotation) {
                            // Check if this contact is marked as 'attention' in the quotation_cp_attention relationship
                            $isAttention = $quotation->quotation_cp_attention->contains('cp_id', $contact->id) ? 1 : 0;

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
                                'is_attention' => $isAttention,
                            ];
                        }),
                    ] : null,
                    'prepared_by' => $quotation->prepared_by_data ? [
                        'id' => $quotation->prepared_by_data->id,
                        'name' => $quotation->prepared_by_data->name,
                    ] : null,
                    'quotation_type' => $quotation->quotation_type,
                    'revision' => $quotation->revision ?? null,
                    'issued_date' => $quotation->issued_date,
                    'total_price' => $quotation->total_price ?? null,
                    'is_published' => $quotation->is_published,
                    'is_create_quotation_total' => $quotation->is_create_quotation_total,
                    'quotation_items' => $quotation->quotation_items
                        ? $quotation->quotation_items->map(function ($item) {
                            $inventory = $item->inventory;

                            if ($inventory) {
                                $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
                                $default_selling_price = $default_item ? $default_item->selling_price : null;
                                $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
                                $default_gross_margin = $default_item ? $default_item->gross_margin : null;

                                $inventoryData = [
                                    'id' => $inventory->id,
                                    'code' => $inventory->code,
                                    'alias' => $inventory->alias,
                                    'description' => $inventory->description,
                                    'unit' => $inventory->unit,
                                    'unit_report' => $inventory->unit_report ?? null,
                                    'supplier_product' => $inventory->supplierProduct,
                                    'sub_category' => $inventory->sub_category,
                                    'manufacturer' => $inventory->manufacture,
                                    'price_list' => $inventory->price_list,
                                    'tax' => $inventory->tax,
                                    'inventory_source' => $inventory->inventory_source,
                                    'hs_code' => $inventory->hs_code,
                                    'attachment' => $inventory->attachment,
                                    'status' => $inventory->status,
                                    'total_qty' => $inventory->total_qty,
                                    'default_selling_price' => $default_selling_price,
                                    'default_product_cost_2' => $default_product_cost_2,
                                    'default_gross_margin' => $default_gross_margin,
                                ];
                            } else {
                                $inventoryData = null;
                            }

                            return [
                                'id' => $item->id,
                                'quotation_id' => $item->quotation_id,
                                'inventory' => $inventoryData,
                                'dn_1' => $item->dn_1,
                                'dn_2' => $item->dn_2,
                                'qty' => $item->qty,
                                'total_price_per_product' => $item->total_price_per_product,
                            ];
                        })
                        : null,
                    'quotation_stack' => $quotation->quotation_stack
                        ? $quotation->quotation_stack->map(function ($stack) {
                            return [
                                'id' => $stack->id,
                                'quotation_id' => $stack->quotation_id,
                                'stack_slug' => $stack->stack_slug,
                                'name' => $stack->name,
                                'is_active' => $stack->is_active,
                                'quotation_stack_bom' => $stack->quotation_stack_bom
                                    ? $stack->quotation_stack_bom->map(function ($bom) {
                                        return [
                                            'id' => $bom->id,
                                            'quotation_stack_id' => $bom->quotation_stack_id,
                                            'revision_contract' => $bom->revision_contract,
                                            'stack_bom_contract' => $bom->stack_bom_contract,
                                            'stack_revision_quotation' => $bom->stack_revision_quotation,
                                            'bom_quotation_file' => $bom->bom_quotation_path ? [
                                                'id' => null,
                                                'attachment_path' => $bom->bom_quotation_path,
                                                'type' => null,
                                                'file_name' => basename($bom->bom_quotation_path),
                                                'file_url' => Storage::disk('s3')->url($bom->bom_quotation_path),
                                            ] : null,
                                            'bom_contract_rev_file' => $bom->bom_contract_rev_path ? [
                                                'id' => null,
                                                'attachment_path' => $bom->bom_contract_rev_path,
                                                'type' => null,
                                                'file_name' => basename($bom->bom_contract_rev_path),
                                                'file_url' => Storage::disk('s3')->url($bom->bom_contract_rev_path),
                                            ] : null,
                                            'total_price' => $bom->total_price,
                                            'quotation_stack_items' => $bom->quotation_stack_items
                                                ? $bom->quotation_stack_items->map(function ($item) {
                                                    $inventory = $item->inventory;

                                                    if ($inventory) {
                                                        $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
                                                        $default_selling_price = $default_item ? $default_item->selling_price : null;
                                                        $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
                                                        $default_gross_margin = $default_item ? $default_item->gross_margin : null;

                                                        $inventoryData = [
                                                            'id' => $inventory->id,
                                                            'code' => $inventory->code,
                                                            'alias' => $inventory->alias,
                                                            'description' => $inventory->description,
                                                            'unit' => $inventory->unit,
                                                            'unit_report' => $inventory->unit_report ?? null,
                                                            'supplier_product' => $inventory->supplierProduct,
                                                            'sub_category' => $inventory->sub_category,
                                                            'manufacturer' => $inventory->manufacture,
                                                            'price_list' => $inventory->price_list,
                                                            'tax' => $inventory->tax,
                                                            'inventory_source' => $inventory->inventory_source,
                                                            'hs_code' => $inventory->hs_code,
                                                            'attachment' => $inventory->attachment,
                                                            'status' => $inventory->status,
                                                            'total_qty' => $inventory->total_qty,
                                                            'installation' => $inventory->inventoryInstallation,
                                                            'default_selling_price' => $default_selling_price,
                                                            'default_product_cost_2' => $default_product_cost_2,
                                                            'default_gross_margin' => $default_gross_margin,
                                                        ];
                                                    } else {
                                                        $inventoryData = null;
                                                    }

                                                    return [
                                                        'id' => $item->id,
                                                        'quotation_stack_bom_id' => $item->quotation_stack_bom_id,
                                                        'inventory' => $inventoryData,
                                                        'dn_1' => $item->dn_1,
                                                        'dn_2' => $item->dn_2,
                                                        'qty' => $item->qty,
                                                        'total_price_per_product' => $item->total_price_per_product,
                                                    ];
                                                })
                                                : null,
                                        ];
                                    })
                                    : null,
                            ];
                        })
                        : null,
                ];
            })
            : null;

        $data = [
            'id' => $project->id,
            'project_pid' => $project->project_pid,
            'name' => $project->name,
            'issue_date' => $project->issue_date,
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
            'quotation' => $quotations
        ];

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Project data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function updateQuotation(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:quotation,id',
            'edit_type' => 'required|in:revision,edit',
            'project_id' => 'required|exists:project,id',
            'customer_id' => [
                'required',
                function ($attribute, $value, $fail) use ($request) {
                    $isValid = ProjectCustomer::where('project_id', $request->project_id)
                        ->where('customer_id', $value)
                        ->exists();

                    if (!$isValid) {
                        $fail("The selected $attribute is invalid for the provided project.");
                    }
                },
            ],
            'customer_cp_ids_new' => 'nullable|array',
            'quotation_type' => 'required|in:automatic,manual',
            'issued_date' => 'required|date_format:Y-m-d',
            'inventories' => 'required',
            'inventories.*.inventory_id' => [
                'required_with:inventories',
                'string',
                'exists:inventory,id',
                function ($attribute, $value, $fail) use ($request) {
                    $inventories = array_column($request->inventories, 'inventory_id');
                    if (count(array_filter($inventories)) !== count(array_unique(array_filter($inventories)))) {
                        $fail('The ' . $attribute . ' has selected duplicate Inventory.');
                    }
                }
            ],
            'inventories.*.qty' => 'required_with:inventories|string',
            'inventories.*.dn_1' => 'required_with:inventories|string',
            'inventories.*.dn_2' => 'required_with:inventories|string',
            'project_document' => 'nullable',
            'quotation_stack_deleted_ids' => 'nullable',
            'quotation_stack' => 'nullable',
            'quotation_stack.*.id' => 'nullable',
            'quotation_stack.*.name' => 'required_with:quotation_stack|string',
            'quotation_stack.*.stack_document' => 'nullable'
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
            $project = Project::where('id', $request->project_id)->first();
            $quotation = Quotation::where('id', $request->id)->first();
            $employee = Employee::where('user_id', $this->user->id)->first();
            $quotation_items_data = [];
            $total_inventory_price = 0;

            if ($request->edit_type == 'edit') {
                $new_project_doc = false;
                if ($request->hasFile('project_document')) {
                    $remove_current_file = Storage::disk('s3')->delete($quotation->project_document_path);
                    if ($remove_current_file) {
                        $attachment = $request->file('project_document');
                        if ($attachment->isValid()) {
                            $fileName = $attachment->getClientOriginalName();
                            $path = $attachment->storeAs(
                                "quotation/{$project->project_pid}/{$quotation->quotation_no}/project-document/{$quotation->revision}",
                                $fileName,
                                's3'
                            );
                            $new_project_doc = true;
                        } else {
                            Log::error('Invalid supplier attachment:', ['file' => $attachment]);
                        }
                    } else {
                        Log::error('Failed to delete attachment in update inventory');
                    }
                }

                $existing_quotation_items = QuotationItems::where('quotation_id', $request->id)->get()->keyBy('inventory_id');
                $new_inventories = json_decode($request->inventories, true);
                $new_inventory_ids = array_column($new_inventories, 'inventory_id');

                foreach ($new_inventories as $item) {
                    $invent_item = InventoryItemMapping::where(['inventory_id' => $item['inventory_id'], 'is_default' => 1])->first();
                    $product_cost = floatval($invent_item->selling_price);
                    $qty = floatval($item['qty']);
                    $total_product_cost = $product_cost * $qty;

                    $total_inventory_price += floatval($total_product_cost);

                    if ($existing_quotation_items->isNotEmpty()) {
                        if ($existing_quotation_items->has($item['inventory_id'])) {
                            $quotItem = $existing_quotation_items->get($item['inventory_id']);
                            $quotItem->qty = $item['qty'];
                            $quotItem->dn_1 = $item['dn_1'];
                            $quotItem->dn_2 = $item['dn_2'];
                            $quotItem->total_price_per_product = strval($total_product_cost);
                            $quotItem->save();
                        } else {
                            QuotationItems::create([
                                'quotation_id' => $request->id,
                                'inventory_id' => $item['inventory_id'],
                                'qty' => $item['qty'],
                                'dn_1' => $item['dn_1'],
                                'dn_2' => $item['dn_2'],
                                'total_price_per_product' => strval($total_product_cost)
                            ]);
                        }
                    } else {
                        QuotationItems::create([
                            'quotation_id' => $request->id,
                            'inventory_id' => $item['inventory_id'],
                            'qty' => $item['qty'],
                            'dn_1' => $item['dn_1'],
                            'dn_2' => $item['dn_2'],
                            'total_price_per_product' => strval($total_product_cost)
                        ]);
                    }
                }

                // Handle deletion of removed PO Items
                foreach ($existing_quotation_items as $existingItem) {
                    if (!in_array($existingItem->inventory_id, $new_inventory_ids)) {
                        $existingItem->delete();
                    }
                }

                $update_quotation = Quotation::where('id', $request->id)->first();
                $update_quotation->project_id = $request->project_id;
                $update_quotation->customer_id = $request->customer_id;
                $update_quotation->quotation_type = $request->quotation_type;
                $update_quotation->prepared_by = $employee->id;
                $update_quotation->issued_date = $request->issued_date;
                if ($new_project_doc == true) {
                    $update_quotation->project_document_path = $path;
                }

                $update_quotation->total_price = strval($total_inventory_price);
                $update_quotation->save();

                $quotation_stack_to_delete_ids = json_decode($request->quotation_stack_deleted_ids, true);
                if (isset($quotation_stack_to_delete_ids)) {
                    foreach ($quotation_stack_to_delete_ids as $stack_id) {
                        $quotation_stack = QuotationStack::where('id', $stack_id)->first();
                        $remove_stack_file = Storage::disk('s3')->delete($quotation_stack->stack_file_path);
                        $quotation_stack->delete();
                    }
                }

                if (isset($request->quotation_stack)) {
                    foreach ($request->quotation_stack as $qs) {
                        $new_stack_file = false;
                        $qs_stack = QuotationStack::where('id', $qs['id'])->first();

                        if ($qs_stack) {
                            $qs_stack->name = $qs['name'];

                            // Check if project_pid has changed
                            $currentProjectPid = $project->project_pid;
                            $existingPathParts = explode('/', $qs_stack->stack_file_path);

                            if ($existingPathParts[1] !== $currentProjectPid) {
                                // Update the path if project_pid has changed
                                $newStackDocumentPath = "quotation/{$currentProjectPid}/{$quotation->quotation_no}/stack-document/{$quotation->revision}/" . basename($qs_stack->stack_file_path);

                                // Move the file in S3
                                Storage::disk('s3')->move($qs_stack->stack_file_path, $newStackDocumentPath);

                                // Update the path in the database
                                $qs_stack->stack_file_path = $newStackDocumentPath;
                            }

                            // Check if stack_document is updated
                            if ($qs['stack_document'] != null || $qs['stack_document'] != '') {
                                Storage::disk('s3')->delete($qs_stack->stack_file_path);
                                $attachment = $qs['stack_document'];
                                if ($attachment->isValid()) {
                                    $fileName = $attachment->getClientOriginalName();
                                    $stack_document_path = $attachment->storeAs(
                                        "quotation/{$currentProjectPid}/{$quotation->quotation_no}/stack-document/{$quotation->revision}",
                                        $fileName,
                                        's3'
                                    );
                                    $new_stack_file = true;
                                } else {
                                    Log::error('Invalid project document attachment:', ['file' => $attachment]);
                                }
                            }

                            if ($new_stack_file) {
                                $qs_stack->stack_file_path = $stack_document_path;
                            }

                            $qs_stack->save();
                        } else {
                            if (isset($qs['stack_document'])) {
                                $attachment = $qs['stack_document'];
                                if ($attachment->isValid()) {
                                    $fileName = $attachment->getClientOriginalName();
                                    $stack_document_path = $attachment->storeAs(
                                        "quotation/{$project->project_pid}/{$quotation->quotation_no}/stack-document/{$quotation->revision}",
                                        $fileName,
                                        's3'
                                    );
                                } else {
                                    Log::error('Invalid project document attachment:', ['file' => $attachment]);
                                }
                            }
                            QuotationStack::create([
                                'quotation_id' => $request->id,
                                'name' => $qs['name'],
                                'stack_file_path' => $stack_document_path
                            ]);
                        }
                    }
                }
            } else {
                $inventories = json_decode($request->inventories, true);
                if ($inventories != null && !empty($inventories)) {
                    foreach ($inventories as $item) {
                        // $check_inventory = Inventory::where('id', $item['inventory_id'])->first();
                        $invent_item = InventoryItemMapping::where(['inventory_id' => $item['inventory_id'], 'is_default' => 1])->first();
                        $product_cost = floatval($invent_item->selling_price);
                        $qty = floatval($item['qty']);
                        $total_product_cost = $product_cost * $qty;

                        $total_inventory_price += floatval($total_product_cost);

                        //Create Quotation Items
                        $quotation_items_data[] = [
                            'inventory_id' => $item['inventory_id'],
                            'qty' => $item['qty'],
                            'dn_1' => $item['dn_1'],
                            'dn_2' => $item['dn_2'],
                            'total_price_per_product' => strval($total_product_cost)
                        ];
                    }
                }

                $check_project = Project::find($request->project_id);

                if ($check_project) {
                    if ($check_project->project_category === 'cat_awarded') {
                        $last_quotation = Quotation::where('project_id', $check_project->id)
                            ->where('quotation_no', $quotation->quotation_no)
                            ->where('revision', 'like', 'R%')
                            ->where('revision', 'REGEXP', 'R[0-9]+')
                            ->orderBy('revision', 'desc')
                            ->first();

                        Log::info('Last Numeric Revision for cat_awarded:', ['revision' => $last_quotation->revision ?? 'None']);

                        if ($last_quotation && preg_match('/R(\d+)/', $last_quotation->revision, $matches)) {
                            // Increment the numeric part of the revision
                            $revision_number = (int) $matches[1] + 1;
                            $revision = 'R' . $revision_number;
                        } else {
                            // Default to R0 if no valid revision is found
                            $revision = 'R0';
                        }
                    } else {
                        $last_quotation = Quotation::where('project_id', $check_project->id)
                            ->where('quotation_no', $quotation->quotation_no)
                            ->where('revision', 'like', 'R%')
                            ->where('revision', 'REGEXP', 'R[A-Z]+')
                            ->orderBy('revision', 'desc')
                            ->first();

                        Log::info('Last Letter Revision for non-cat_awarded:', ['revision' => $last_quotation->revision ?? 'None']);

                        if ($last_quotation && preg_match('/R([A-Z])/', $last_quotation->revision, $matches)) {
                            $last_letter = $matches[1];
                            $new_letter = chr(ord($last_letter) + 1);
                            $revision = 'R' . $new_letter;
                        } else {
                            $revision = 'RA';
                        }
                    }

                    Log::info('Final Generated Revision:', ['revision' => $revision]);
                } else {
                    Log::error('Project not found with ID:', ['project_id' => $request->project_id]);
                    $revision = null;
                }

                //Store attachment to S3
                if ($request->hasFile('project_document')) {
                    $attachment = $request->file('project_document');
                    if ($attachment->isValid()) {
                        $fileName = $attachment->getClientOriginalName();
                        $project_document_path = $attachment->storeAs(
                            "quotation/{$project->project_pid}/{$quotation->quotation_no}/project-document/{$revision}",
                            $fileName,
                            's3'
                        );
                    } else {
                        Log::error('Invalid project document attachment:', ['file' => $attachment]);
                    }
                } else {
                    $oldFilePath = $quotation->project_document_path;
                    if (Storage::disk('s3')->exists($oldFilePath)) {
                        $newFilePath = "quotation/{$project->project_pid}/{$quotation->quotation_no}/project-document/{$revision}/" . basename($oldFilePath);
                        // Copy the file to the new path
                        Storage::disk('s3')->copy($oldFilePath, $newFilePath);
                    } else {
                        Log::error('Old file not found on S3:', ['path' => $oldFilePath]);
                    }
                }

                $create_quotation = Quotation::create([
                    'quotation_no' => $quotation->quotation_no,
                    'project_id' => $request->project_id,
                    'customer_id' => $request->customer_id,
                    'prepared_by' => $employee->id,
                    'revision' => $revision,
                    'quotation_type' => $request->quotation_type,
                    'issued_date' => $request->issued_date,
                    'project_document_path' => $newFilePath,
                    'total_price' => strval($total_inventory_price)
                ]);

                if (isset($quotation_items_data) && !empty($quotation_items_data)) {
                    foreach ($quotation_items_data as $item) {
                        QuotationItems::create([
                            'quotation_id' => $create_quotation->id,
                            'inventory_id' => $item['inventory_id'],
                            'qty' => $item['qty'],
                            'dn_1' => $item['dn_1'],
                            'dn_2' => $item['dn_2'],
                            'total_price_per_product' => $item['total_price_per_product']
                        ]);
                    }
                }

                $quotation_stack = $request->quotation_stack;
                if (isset($quotation_stack)) {
                    foreach ($quotation_stack as $qs) {
                        $qs_stack = QuotationStack::where('id', $qs['id'])->first();

                        if ($qs_stack) {
                            //Store stack attachment
                            if ($qs['stack_document'] != '' || $qs['stack_document'] != null) {
                                $attachment = $qs['stack_document'];
                                if ($attachment->isValid()) {
                                    $fileName = $attachment->getClientOriginalName();
                                    $stack_document_path = $attachment->storeAs(
                                        "quotation/{$project->project_pid}/{$create_quotation->quotation_no}/stack-document/{$revision}",
                                        $fileName,
                                        's3'
                                    );
                                } else {
                                    Log::error('Invalid project document attachment:', ['file' => $attachment]);
                                }
                            } else {
                                $old_stack_file_path = $qs_stack->stack_file_path;
                                if (Storage::disk('s3')->exists($old_stack_file_path)) {
                                    $stack_document_path = "quotation/{$project->project_pid}/{$quotation->quotation_no}/stack-document/{$revision}/" . basename($old_stack_file_path);
                                    // Copy the file to the new path
                                    Storage::disk('s3')->copy($old_stack_file_path, $stack_document_path);
                                } else {
                                    Log::error('Old file not found on S3:', ['path' => $old_stack_file_path]);
                                }
                            }

                            QuotationStack::create([
                                'quotation_id' => $create_quotation->id,
                                'name' => $qs['name'],
                                'stack_file_path' => $stack_document_path
                            ]);
                        } else {
                            if (isset($qs['stack_document'])) {
                                $attachment = $qs['stack_document'];
                                if ($attachment->isValid()) {
                                    $fileName = $attachment->getClientOriginalName();
                                    $stack_document_path = $attachment->storeAs(
                                        "quotation/{$project->project_pid}/{$quotation->quotation_no}/stack-document/{$revision}",
                                        $fileName,
                                        's3'
                                    );
                                } else {
                                    Log::error('Invalid project document attachment:', ['file' => $attachment]);
                                }
                            }
                            QuotationStack::create([
                                'quotation_id' => $request->id,
                                'name' => $qs['name'],
                                'stack_file_path' => $stack_document_path
                            ]);
                        }
                    }
                }
            }

            //Handle Update Quotation Attention
            $existingEntries = QuotationCPAttention::where('quotation_id', $request->id)->get();
            $existingCPIds = $existingEntries->pluck('cp_id')->toArray();

            // Get the new customer_cp_ids from the request
            $newCPIds = $request->customer_cp_ids_new ?? [];

            // Find IDs to create, keep, and delete
            $idsToCreate = array_diff($newCPIds, $existingCPIds); // In newCPIds but not in existingCPIds
            $idsToDelete = array_diff($existingCPIds, $newCPIds); // In existingCPIds but not in newCPIds

            // Create new entries
            foreach ($idsToCreate as $cp_id) {
                QuotationCPAttention::create([
                    'quotation_id' => $request->id,
                    'cp_id' => $cp_id,
                    'is_attention' => 1,
                ]);
            }

            // Delete removed entries
            QuotationCPAttention::where('quotation_id', $request->id)
                ->whereIn('cp_id', $idsToDelete)
                ->delete();

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully revised quotation.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to revised new quotation : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to revised quotation.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updateStackItem(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'stack_id' => 'required|exists:quotation_stack,id',
            'stack_revision_bom_id' => 'required|exists:quotation_stack_bom,id',
            'quotation_id' => 'required|exists:quotation,id',
            'name' => 'required|string',
            'is_active' => 'required|boolean',
            'edit_type' => 'required|in:edit,revision',
            'bom_quotation_file' => 'nullable',
            'bom_contract_rev_file' => 'nullable',
            'quotation_stack_items' => 'required',
            'quotation_stack_items.*.inventory_id' => [
                'required_with:quotation_stack_items',
                'string',
                'exists:inventory,id',
                function ($attribute, $value, $fail) use ($request) {
                    $inventories = array_column($request->quotation_stack_items, 'inventory_id');
                    if (count(array_filter($inventories)) !== count(array_unique(array_filter($inventories)))) {
                        $fail('The ' . $attribute . ' has selected duplicate Inventory.');
                    }
                }
            ],
            'quotation_stack_items.*.qty' => 'required_with:quotation_stack_items|string',
            'quotation_stack_items.*.dn_1' => 'nullable|string',
            'quotation_stack_items.*.dn_2' => 'nullable|string',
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
            $quotation_stack = QuotationStack::where('id', $request->stack_id)->first();
            $quotation_stack->name = $request->name;
            $quotation_stack->is_active = $request->is_active;
            $quotation_stack->save();

            $quotation_stack_bom = QuotationStackBOM::where('id', $request->stack_revision_bom_id)->first();
            $quotation = Quotation::where('id', $request->quotation_id)->first();
            $project = Project::where('id', $quotation->project_id)->first();
            $total_inventory_price = 0;

            if ($request->edit_type == 'edit') {
                //Check updated file
                if ($request->bom_quotation_file != null || $request->bom_quotation_file != '') {
                    Storage::disk('s3')->delete($quotation_stack_bom->bom_quotation_path);
                    $attachment = $request->bom_quotation_file;
                    if ($attachment->isValid()) {
                        $directory = dirname($quotation_stack_bom->bom_quotation_path);
                        $fileName = $attachment->getClientOriginalName();
                        $bom_quotation_path = $attachment->storeAs(
                            $directory,
                            $fileName,
                            's3'
                        );

                        $quotation_stack_bom->bom_quotation_path = $bom_quotation_path;
                        $quotation_stack_bom->save();
                    } else {
                        Log::error('Invalid project document attachment:', ['file' => $attachment]);
                    }
                }

                if ($request->bom_contract_rev_file != null || $request->bom_contract_rev_file != '') {
                    Storage::disk('s3')->delete($quotation_stack_bom->bom_contract_rev_path);
                    $attachment_contract_rev = $request->bom_contract_rev_file;
                    if ($attachment_contract_rev->isValid()) {
                        $directory_rev = dirname($quotation_stack_bom->bom_contract_rev_path);
                        $fileName_rev = $attachment_contract_rev->getClientOriginalName();
                        $bom_contract_rev_path = $attachment_contract_rev->storeAs(
                            $directory_rev,
                            $fileName_rev,
                            's3'
                        );

                        $quotation_stack_bom->bom_contract_rev_path = $bom_contract_rev_path;
                        $quotation_stack_bom->save();
                    } else {
                        Log::error('Invalid project document attachment:', ['file' => $attachment]);
                    }
                }

                $existing_stack_items = QuotationStackItems::where('quotation_stack_bom_id', $request->stack_revision_bom_id)->get()->keyBy('inventory_id');
                $new_stack_items = json_decode($request->quotation_stack_items, true);
                $new_stack_items_ids = array_column($new_stack_items, 'inventory_id');

                foreach ($new_stack_items as $item) {
                    $invent_item = InventoryItemMapping::where(['inventory_id' => $item['inventory_id'], 'is_default' => 1])->first();
                    $product_cost = floatval($invent_item->selling_price);
                    $qty = floatval($item['qty']);
                    $total_product_cost = $product_cost * $qty;

                    $total_inventory_price += floatval($total_product_cost);

                    if ($existing_stack_items->isNotEmpty()) {
                        if ($existing_stack_items->has($item['inventory_id'])) {
                            $stackItem = $existing_stack_items->get($item['inventory_id']);
                            $stackItem->qty = $item['qty'];
                            $stackItem->dn_1 = $item['dn_1'];
                            $stackItem->dn_2 = $item['dn_2'];
                            $stackItem->total_price_per_product = strval($total_product_cost);
                            $stackItem->save();
                        } else {
                            QuotationItems::create([
                                'quotation_stack_bom_id' => $request->stack_revision_bom_id,
                                'inventory_id' => $item['inventory_id'],
                                'qty' => $item['qty'],
                                'dn_1' => $item['dn_1'],
                                'dn_2' => $item['dn_2'],
                                'total_price_per_product' => strval($total_product_cost)
                            ]);
                        }
                    } else {
                        QuotationItems::create([
                            'quotation_stack_bom_id' => $request->stack_revision_bom_id,
                            'inventory_id' => $item['inventory_id'],
                            'qty' => $item['qty'],
                            'dn_1' => $item['dn_1'],
                            'dn_2' => $item['dn_2'],
                            'total_price_per_product' => strval($total_product_cost)
                        ]);
                    }
                }

                foreach ($existing_stack_items as $existingItem) {
                    if (!in_array($existingItem->inventory_id, $new_stack_items_ids)) {
                        $existingItem->delete();
                    }
                }

                $quotation_stack_bom->total_price = strval($total_inventory_price);
                $quotation_stack_bom->save();
            } else {
                //Create Quotation Stack BOM
                $check_project = Project::find($quotation->project_id);

                if ($check_project) {
                    $bom_quotation_path = null;
                    $bom_contract_rev_path = null;
                    $new_revision_contract = null;
                    $new_stack_revision_quotation = null;
                    $new_stack_bom_contract = null;

                    if ($check_project->project_category === 'cat_awarded') {
                        // Get the previous BOM
                        $previous_bom = QuotationStackBOM::where('id', $request->stack_revision_bom_id)->first();

                        if ($previous_bom) {
                            if ($previous_bom->revision_contract) {
                                preg_match('/R(\d+)/', $previous_bom->revision_contract, $matches);
                                $current_revision = isset($matches[1]) ? intval($matches[1]) : 0;
                                $new_revision_contract = 'R' . ($current_revision + 1);
                            } else {
                                $new_revision_contract = 'R1';
                            }

                            if ($previous_bom->stack_revision_quotation) {
                                $new_stack_revision_quotation = $previous_bom->stack_revision_quotation;
                                $new_stack_bom_contract = $new_stack_revision_quotation . '-R';
                            } else {
                                $new_stack_revision_quotation = null;
                                $new_stack_bom_contract = $previous_bom->stack_bom_contract;
                            }
                        }
                    } else {
                        // For non-awarded projects, handle stack_revision_quotation incrementally
                        $latest_bom = QuotationStackBOM::where('id', $request->stack_revision_bom_id)->first();

                        if ($latest_bom) {
                            if ($latest_bom->stack_revision_quotation) {
                                // Increment alphabetic part of stack_revision_quotation
                                preg_match('/R([A-Z])/', $latest_bom->stack_revision_quotation, $matches);
                                $current_revision = isset($matches[1]) ? $matches[1] : 'A';
                                $new_revision = ++$current_revision;
                                $new_stack_revision_quotation = 'R' . $new_revision;
                            } else {
                                $new_stack_revision_quotation = 'RA';
                            }
                        } else {
                            $new_stack_revision_quotation = 'RA';
                        }
                    }

                    if ($request->bom_quotation_file != null || $request->bom_quotation_file != '') {
                        $attachment = $request->bom_quotation_file;
                        if ($attachment->isValid()) {
                            $directory = "quotation/{$project->project_pid}/{$quotation->quotation_no}/{$quotation_stack->stack_slug}/bom-quotation/" . ($new_revision_contract ? $new_revision_contract : $new_stack_revision_quotation);
                            $fileName = $attachment->getClientOriginalName();
                            $bom_quotation_path = $attachment->storeAs(
                                $directory,
                                $fileName,
                                's3'
                            );
                        } else {
                            Log::error('Invalid project document attachment:', ['file' => $attachment]);
                        }
                    }

                    if ($request->bom_contract_rev_file != null || $request->bom_contract_rev_file != '') {
                        $attachment = $request->bom_contract_rev_file;
                        if ($attachment->isValid()) {
                            $directory = "quotation/{$project->project_pid}/{$quotation->quotation_no}/{$quotation_stack->stack_slug}/stack-contract-rev/" . ($new_revision_contract ? $new_revision_contract : $new_stack_revision_quotation);
                            $fileName = $attachment->getClientOriginalName();
                            $bom_contract_rev_path = $attachment->storeAs(
                                $directory,
                                $fileName,
                                's3'
                            );
                        } else {
                            Log::error('Invalid project document attachment:', ['file' => $attachment]);
                        }
                    }

                    // Create a new Quotation Stack BOM
                    $new_stack_quotation_bom = QuotationStackBOM::create([
                        'quotation_stack_id' => $request->stack_id,
                        'bom_quotation_path' => $bom_quotation_path,
                        'stack_revision_quotation' => $new_stack_revision_quotation,
                        'stack_bom_contract' => $new_stack_bom_contract,
                        'bom_contract_rev_path' => $bom_contract_rev_path,
                        'revision_contract' => $new_revision_contract,
                        'total_price' => '0',
                    ]);
                }

                $new_stack_items = json_decode($request->quotation_stack_items, true);

                foreach ($new_stack_items as $item) {
                    $invent_item = InventoryItemMapping::where(['inventory_id' => $item['inventory_id'], 'is_default' => 1])->first();
                    $product_cost = floatval($invent_item->selling_price);
                    $qty = floatval($item['qty']);
                    $total_product_cost = $product_cost * $qty;

                    $total_inventory_price += floatval($total_product_cost);

                    QuotationStackItems::create([
                        'quotation_stack_bom_id' => $new_stack_quotation_bom->id,
                        'inventory_id' => $item['inventory_id'],
                        'qty' => $item['qty'],
                        'dn_1' => $item['dn_1'],
                        'dn_2' => $item['dn_2'],
                        'total_price_per_product' => strval($total_product_cost)
                    ]);
                }

                $new_stack_quotation_bom->update([
                    'total_price' => strval($total_inventory_price)
                ]);
            }

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully revised stack.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to revised stack: " . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to revised stack.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }
}
