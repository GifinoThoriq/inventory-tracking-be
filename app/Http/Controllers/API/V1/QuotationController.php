<?php

namespace App\Http\Controllers\API\V1;

use App\Helpers\Calculation;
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
use App\Models\QuotationRevision;
use App\Models\QuotationRevisionLog;
use App\Models\QuotationStack;
use App\Models\QuotationStackBOM;
use App\Models\QuotationStackItems;
use App\Models\SupplierProduct;
use App\Models\User;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Barryvdh\Snappy\Facades\SnappyPdf;
use DOMDocument;
use DOMElement;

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
            'delivery_duration' => 'nullable|string',
            'offer_applies' => 'nullable|string',
            'type_of_work' => 'nullable|string',
            'termin_payment' => 'nullable|string',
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
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Failed to add new quotation. Choosen Project not Found',
                        'status_code' => Response::HTTP_BAD_REQUEST
                    ]
                ];
                return response()->json($response, Response::HTTP_BAD_REQUEST);
            }

            $project = Project::where('id', $request->project_id)->first();

            $employee = Employee::where('user_id', $this->user->id)->first();

            $create_quotation = Quotation::create([
                'quotation_no' => $quotationNo,
                'project_id' => $request->project_id,
                'customer_id' => $request->customer_id,
                'prepared_by' => $employee->id,
                'quotation_type' => $request->quotation_type,
                'issued_date' => $request->issued_date,
                'is_create_quotation_total' => 0
            ]);

            if ($create_quotation) {

                $create_quotation_revision = QuotationRevision::create([
                    'quotation_id' => $create_quotation->id,
                    'revision' => $revision,
                    'total_price' => '0',
                    'total_price_after_discount' => '0',
                    'total_price_list' => '0',
                    'total_price_list_after_discount' => '0',
                    'gross_margin' => '0',
                    'is_published' => 0,
                    'installation_gross_margin' => '0',
                    'total_installation_price' => '0',
                    'total_installation_price_after_discount' => '0',
                    'tax' => '0',
                    'tax_price' => '0',
                    'total_price_after_tax' => '0',
                    'preliminaries' => '0',
                    'supervision' => '0',
                    'test_commisioning' => '0',
                    'discount_preliminaries' => '0',
                    'discount_supervision' => '0',
                    'discount_test_commisioning' => '0',
                    'grand_total_cost' => '0',
                    'grand_total_selling_price' => '0',
                    'grand_total_gross_margin' => '0',
                    'preliminaries_cost' => '0',
                    'preliminaries_price_factor' => '0',
                    'preliminaries_gross_margin' => '0',
                    'supervision_cost' => '0',
                    'supervision_price_factor' => '0',
                    'supervision_gross_margin' => '0',
                    'test_commisioning_cost' => '0',
                    'test_commisioning_price_factor' => '0',
                    'test_commisioning_gross_margin' => '0',
                    'total_installation_addon_price' => '0',
                    'total_installation_addon_price_after_discount' => '0',
                    'total_installation_addon_gross_margin' => '0',
                    'delivery_duration' => $request->delivery_duration ?? null,
                    'offer_applies' => $request->offer_applies ?? null,
                    'type_of_work' => $request->type_of_work ?? null,
                    'termin_payment' => $request->termin_payment ?? null
                ]);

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

                $createLog = $this->createQuotationRevisionLog($create_quotation->id, $revision, 1, $create_quotation->quotation_no, $project->name, '', '');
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
            'quotation_revision_id' => 'required|exists:quotation_revision,id',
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
            $latest_quotation_revision = QuotationRevision::where('id', $request->quotation_revision_id)->first();
            $quotation = Quotation::where('id', $latest_quotation_revision->quotation_id)->first();
            $existingItemsToDelete = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)->exists();

            if ($existingItemsToDelete) {
                QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)->delete();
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
                        $existingItemIndex = $mergedItems->search(function ($mergedItem) use ($item) {
                            return $mergedItem['inventory_id'] === $item->inventory_id;
                        });

                        if ($existingItemIndex !== false) {
                            // Retrieve the existing item
                            $existingItem = $mergedItems[$existingItemIndex];

                            // Update the values
                            $existingItem['qty'] += floatval($item->qty);
                            $existingItem['total_price_per_product'] += floatval($item->total_price_per_product);

                            // Preserve the first dn_1 and dn_2
                            if (!isset($existingItem['dn_1'])) {
                                $existingItem['dn_1'] = $item->dn_1;
                            }
                            if (!isset($existingItem['dn_2'])) {
                                $existingItem['dn_2'] = $item->dn_2;
                            }

                            // Replace the item in the collection
                            $mergedItems[$existingItemIndex] = $existingItem;
                        } else {
                            // Add new item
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

                QuotationStack::where('quotation_id', $quotation->id)
                    ->whereNotIn('id', $request->selected_stack_ids)
                    ->update(['is_used_for_quotation' => 0]);

                //Create Quotation Items
                if ($mergedItems->isNotEmpty()) {
                    $total_price = 0;
                    $total_cost_per_product = 0;
                    $total_cost = 0;
                    $total_installation_price = 0;
                    $total_installation_cost_per_product = 0;
                    $total_installation_cost = 0;

                    foreach ($mergedItems as $item) {
                        $total_price += $item['total_price_per_product'];
                        $invent = Inventory::where('id', $item['inventory_id'])->first();
                        $invent_item = InventoryItemMapping::where(['inventory_id' => $item['inventory_id'], 'is_default' => 1])->first();
                        $total_installation_price_after_discount = floatval($invent->inventoryInstallation->selling_price) * $item['qty'];
                        $total_cost_per_product = floatval($invent->price_list) * $item['qty'];
                        $total_cost += $total_cost_per_product;

                        $total_installation_price += $total_installation_price_after_discount;
                        $total_installation_cost_per_product = floatval($invent->inventoryInstallation->price_per_unit) * $item['qty'];
                        $total_installation_cost += $total_installation_cost_per_product;

                        $create_items = QuotationItems::create([
                            'quotation_revision_id' => $latest_quotation_revision->id,
                            'inventory_id' => $item['inventory_id'],
                            'dn_1' => $item['dn_1'],
                            'dn_2' => $item['dn_2'],
                            'qty' => strval($item['qty']),
                            'discount' => '0',
                            'discount_installation' => '0',
                            'gross_margin' => $invent_item->gross_margin,
                            'total_price_per_product' => strval($item['total_price_per_product']),
                            'total_price_per_product_after_discount' => strval($item['total_price_per_product']),
                            'total_price_list_per_product' => strval($total_cost_per_product),
                            'total_price_list_per_product_after_discount' => strval($total_cost_per_product),
                            'unit_installation_price_after_discount' => strval($total_installation_cost_per_product),
                            'total_installation_price' => strval($total_installation_price_after_discount),
                            'total_installation_price_after_discount' => strval($total_installation_price_after_discount),
                            'installation_gross_margin' => $invent->inventoryInstallation->gross_margin,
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
                            'discount' => $create_items->discount,
                            'discount_installation' => $create_items->discount_installation,
                            'total_price_per_product' => $create_items->total_price_per_product,
                            'total_price_per_product_after_discount' => $create_items->total_price_per_product_after_discount,
                            'unit_installation_price_after_discount' => $create_items->unit_installation_price_after_discount,
                            'total_installation_price_after_discount' => $create_items->total_installation_price_after_discount,
                            'installation_gross_margin' => $create_items->installation_gross_margin,
                        ];
                    }

                    $quotation->is_create_quotation_total = 1;
                    $quotation->save();

                    $latest_quotation_revision->total_price = strval($total_price);
                    $latest_quotation_revision->total_price_after_discount = strval($total_price);
                    $latest_quotation_revision->total_price_after_tax = strval($total_price);
                    $revision_gross_margin = Calculation::calculateGrossMargin($total_price, $total_cost);
                    $latest_quotation_revision->gross_margin = $revision_gross_margin;
                    $latest_quotation_revision->total_price_list = strval($total_cost);
                    $latest_quotation_revision->total_price_list_after_discount = strval($total_cost);

                    $latest_quotation_revision->total_installation_price = strval($total_installation_price);
                    $latest_quotation_revision->total_installation_price_after_discount = strval($total_installation_price);
                    $revision_installation_gross_margin = Calculation::calculateGrossMargin($total_installation_price, $total_installation_cost);
                    $latest_quotation_revision->installation_gross_margin = $revision_installation_gross_margin;

                    $grand_total_selling_price =  $total_price + $total_installation_price;
                    $grand_total_cost = $total_cost + $total_installation_cost;
                    $grand_total_gross_margin = Calculation::calculateGrossMargin($grand_total_selling_price, $grand_total_cost);

                    $latest_quotation_revision->grand_total_cost = strval($grand_total_cost);
                    $latest_quotation_revision->grand_total_selling_price = strval($grand_total_selling_price);
                    $latest_quotation_revision->grand_total_gross_margin = $grand_total_gross_margin;
                    $latest_quotation_revision->save();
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

            $createLog = $this->createQuotationRevisionLog($quotation->id, $latest_quotation_revision->revision, 2, $quotation->quotation_no, '', '', '');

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
        $quotation = Quotation::with([
            'project',
            'customer_data',
            'latest_quotation_revision',
            'quotation_stack',
            'prepared_by_data',
            'quotation_cp_attention'
        ])
            ->orderBy('quotation_no', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $quotation->map(function ($quotation) {
            return [
                'id' => $quotation->id,
                'quotation_no' => $quotation->quotation_no,
                'project' => $quotation->project ? [
                    'id' => $quotation->project->id,
                    'project_pid' => $quotation->project->project_pid,
                    'name' => $quotation->project->name,
                    'issue_date' => $quotation->project->issue_date,
                    'project_category' => $quotation->project->project_category,
                    'remarks' => $quotation->project->remarks,
                    'address' => $quotation->project->address,
                    'city' => $quotation->project->city,
                    'province' => $quotation->project->province,
                    'country' => $quotation->project->country,
                    'postal_code' => $quotation->project->postal_code,
                    'maps_url' => $quotation->project->maps_url,
                    'competitor' => $quotation->project->competitor,
                    'reason_failed' => $quotation->project->reason_failed,
                    'year' => $quotation->project->year,
                    'month' => $quotation->project->month,
                    'status' => $quotation->project->status,
                    'pic' => $quotation->project->pic->map(function ($pic) {
                        return [
                            'pic_id' => $pic->pic_id,
                            'is_pic_internal' => $pic->is_pic_internal,
                            'name' => $pic->employee->name,
                        ];
                    }),
                    'dce_pic' => $quotation->project->dce_pic->map(function ($dce_pic) {
                        return [
                            'pic_id' => $dce_pic->pic_id,
                            'is_pic_internal' => $dce_pic->is_pic_internal,
                            'name' => $dce_pic->employee->name,
                            'phone' => $dce_pic->employee->phone
                        ];
                    }),
                    'segmentation' => $quotation->project->segmentation,
                    'cluster' => $quotation->project->customer_firm,
                    'specification' => $quotation->project->specification,
                    'material' => $quotation->project->material,
                ] : null,
                'prepared_by' => $quotation->prepared_by_data ? [
                    'id' => $quotation->prepared_by_data->id,
                    'name' => $quotation->prepared_by_data->name,
                ] : null,
                'issued_date' => $quotation->issued_date,
                'is_create_quotation_total' => $quotation->is_create_quotation_total,
                'quotation_log' => $quotation->quotation_log->isNotEmpty() ? $quotation->quotation_log->map(function ($log) {
                    return [
                        'name' => $log->employee->name,  // Access employee for each log
                        'revision' => $log->quotation_revision,
                        'message' => $log->message,
                        'date' => $log->date,
                    ];
                }) : null,
                'customer' => $quotation->customer_data ? [
                    'id' => $quotation->customer_data->id,
                    'name' => $quotation->customer_data->name,
                    'customer_pid' => $quotation->customer_data->customer_pid,
                    'email' => $quotation->customer_data->email,
                    'nib' => $quotation->customer_data->nib,
                    'phone' => $quotation->customer_data->phone,
                    'wa_phone' => $quotation->customer_data->wa_phone,
                    'address' => $quotation->customer_data->address,
                    'address_line_2' => $quotation->customer_data->address_line_2,
                    'address_line_3' => $quotation->customer_data->address_line_3,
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
                'latest_quotation_revision' => $quotation->latest_quotation_revision ? [
                    'id' => $quotation->latest_quotation_revision->id,
                    'quotation_id' => $quotation->latest_quotation_revision->quotation_id,
                    'revision' => $quotation->latest_quotation_revision->revision,
                    'total_price_list' => $quotation->latest_quotation_revision->total_price_list,
                    'total_price_list_after_discount' => $quotation->latest_quotation_revision->total_price_list_after_discount,
                    'total_price' => $quotation->latest_quotation_revision->total_price,
                    'total_price_after_discount' => $quotation->latest_quotation_revision->total_price_after_discount,
                    'gross_margin' => number_format($quotation->latest_quotation_revision->gross_margin, 2),
                    'is_published' => $quotation->latest_quotation_revision->is_published,
                    'installation_gross_margin' => $quotation->latest_quotation_revision->installation_gross_margin,
                    'total_installation_price' => $quotation->latest_quotation_revision->total_installation_price,
                    'total_installation_price_after_discount' => $quotation->latest_quotation_revision->total_installation_price_after_discount,
                    'tax' => $quotation->latest_quotation_revision->tax,
                    'tax_price' => $quotation->latest_quotation_revision->tax_price,
                    'total_price_after_tax' => $quotation->latest_quotation_revision->total_price_after_tax,
                    'preliminaries_cost' => $quotation->latest_quotation_revision->preliminaries_cost,
                    'preliminaries_price_factor' => $quotation->latest_quotation_revision->preliminaries_price_factor,
                    'preliminaries' => $quotation->latest_quotation_revision->preliminaries,
                    'discount_preliminaries' => $quotation->latest_quotation_revision->discount_preliminaries,
                    'preliminaries_gross_margin' => number_format($quotation->latest_quotation_revision->preliminaries_gross_margin, 2),
                    'supervision_cost' => $quotation->latest_quotation_revision->supervision_cost,
                    'supervision_price_factor' => $quotation->latest_quotation_revision->supervision_price_factor,
                    'supervision' => $quotation->latest_quotation_revision->supervision,
                    'discount_supervision' => $quotation->latest_quotation_revision->discount_supervision,
                    'supervision_gross_margin' => number_format($quotation->latest_quotation_revision->supervision_gross_margin, 2),
                    'test_commisioning_cost' => $quotation->latest_quotation_revision->test_commisioning_cost,
                    'test_commisioning_price_factor' => $quotation->latest_quotation_revision->test_commisioning_price_factor,
                    'test_commisioning' => $quotation->latest_quotation_revision->test_commisioning,
                    'discount_test_commisioning' => $quotation->latest_quotation_revision->discount_test_commisioning,
                    'test_commisioning_gross_margin' => number_format($quotation->latest_quotation_revision->test_commisioning_gross_margin, 2),
                    'total_installation_addon_price' => $quotation->latest_quotation_revision->total_installation_addon_price,
                    'total_installation_addon_price_after_discount' => $quotation->latest_quotation_revision->total_installation_addon_price_after_discount,
                    'total_installation_addon_gross_margin' => number_format($quotation->latest_quotation_revision->total_installation_addon_gross_margin, 2),
                    'grand_total_cost' => $quotation->latest_quotation_revision->grand_total_cost,
                    'grand_total_selling_price' => $quotation->latest_quotation_revision->grand_total_selling_price,
                    'grand_total_gross_margin' => number_format($quotation->latest_quotation_revision->grand_total_gross_margin, 2),
                    'delivery_duration' => $quotation->latest_quotation_revision->delivery_duration,
                    'offer_applies' => $quotation->latest_quotation_revision->offer_applies,
                    'type_of_work' => $quotation->latest_quotation_revision->type_of_work,
                    'termin_payment' => $quotation->latest_quotation_revision->termin_payment,
                    'quotation_items' => $quotation->latest_quotation_revision->quotation_items
                        ? $quotation->latest_quotation_revision->quotation_items->map(function ($item) {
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
                                    'default_gross_margin' => number_format($default_gross_margin, 2),
                                ];
                            } else {
                                $inventoryData = null;
                            }

                            return [
                                'id' => $item->id,
                                'quotation_revision_id' => $item->quotation_revision_id,
                                'inventory' => $inventoryData,
                                'dn_1' => $item->dn_1,
                                'dn_2' => $item->dn_2,
                                'qty' => $item->qty,
                                'discount' => $item->discount,
                                'discount_installation' => $item->discount_installation,
                                'gross_margin' => number_format($item->gross_margin, 2),
                                'total_price_list_per_product' => $item->total_price_list_per_product,
                                'total_price_list_per_product_after_discount' => $item->total_price_list_per_product_after_discount,
                                'total_price_per_product' => $item->total_price_per_product,
                                'total_price_per_product_after_discount' => $item->total_price_per_product_after_discount,
                                'unit_installation_price_after_discount' => $item->unit_installation_price_after_discount,
                                'total_installation_price' => $item->total_installation_price,
                                'total_installation_price_after_discount' => $item->total_installation_price_after_discount,
                                'installation_gross_margin' => number_format($item->installation_gross_margin, 2),
                            ];
                        })
                        : null,
                ] : null,
                'total_supplier_product' => $allSupplierProducts = SupplierProduct::all()->map(function ($supplierProduct) use ($quotation) {
                    $groupedItems = $quotation->latest_quotation_revision->quotation_items
                        ? $quotation->latest_quotation_revision->quotation_items
                        ->where('inventory.supplierProduct.id', $supplierProduct->id)
                        : collect();

                    $totalPrice = $groupedItems->sum('total_price_per_product_after_discount');
                    $totalPriceList = $groupedItems->sum('total_price_list_per_product_after_discount');
                    $totalInstallationPrice = $groupedItems->sum('total_installation_price_after_discount');
                    $totalCost = $groupedItems->sum(function ($item) {
                        return ($item->inventory->price_list ?? 0) * $item->qty;
                    });
                    $grossMargin = $totalCost > 0 ? (($totalPrice - $totalCost) / $totalPrice) * 100 : 0;

                    return [
                        'id' => $supplierProduct->id,
                        'name' => $supplierProduct->name,
                        'total_price' => $groupedItems->isEmpty() ? 0 : $totalPrice,
                        'total_price_list' => $groupedItems->isEmpty() ? 0 : $totalPriceList,
                        'total_installation_price' => $groupedItems->isEmpty() ? 0 : $totalInstallationPrice,
                        'gross_margin' => $groupedItems->isEmpty() ? 0 : number_format($grossMargin, 2),
                    ];
                }),
                'quotation_stack' => $quotation->quotation_stack
                    ? $quotation->quotation_stack->map(function ($stack) {
                        return [
                            'id' => $stack->id,
                            'quotation_id' => $stack->quotation_id,
                            'stack_slug' => $stack->stack_slug,
                            'name' => $stack->name,
                            'is_active' => $stack->is_active,
                            'is_used_for_quotation' => $stack->is_used_for_quotation,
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
                                                'default_gross_margin' => number_format($default_gross_margin, 2),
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
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $quotation->currentPage(),
                'per_page' => $quotation->perPage(),
                'total' => $quotation->total(),
                'last_page' => $quotation->lastPage(),
            ],
            'meta' => [
                'message' => 'All Quotation data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getQuotationByID($id)
    {
        $quotation = Quotation::with([
            'project',
            'customer_data',
            'quotation_revision',
            'quotation_stack',
            'prepared_by_data',
            'quotation_cp_attention'
        ])
            ->where('id', $id)
            ->first();

        $data = [
            'id' => $quotation->id,
            'quotation_no' => $quotation->quotation_no,
            'project' => $quotation->project ? [
                'id' => $quotation->project->id,
                'project_pid' => $quotation->project->project_pid,
                'name' => $quotation->project->name,
                'issue_date' => $quotation->project->issue_date,
                'project_category' => $quotation->project->project_category,
                'remarks' => $quotation->project->remarks,
                'address' => $quotation->project->address,
                'city' => $quotation->project->city,
                'province' => $quotation->project->province,
                'country' => $quotation->project->country,
                'postal_code' => $quotation->project->postal_code,
                'maps_url' => $quotation->project->maps_url,
                'competitor' => $quotation->project->competitor,
                'reason_failed' => $quotation->project->reason_failed,
                'year' => $quotation->project->year,
                'month' => $quotation->project->month,
                'status' => $quotation->project->status,
                'pic' => $quotation->project->pic->map(function ($pic) {
                    return [
                        'pic_id' => $pic->pic_id,
                        'is_pic_internal' => $pic->is_pic_internal,
                        'name' => $pic->employee->name,
                    ];
                }),
                'dce_pic' => $quotation->project->dce_pic->map(function ($dce_pic) {
                    return [
                        'pic_id' => $dce_pic->pic_id,
                        'is_pic_internal' => $dce_pic->is_pic_internal,
                        'name' => $dce_pic->employee->name,
                        'phone' => $dce_pic->employee->phone
                    ];
                }),
                'segmentation' => $quotation->project->segmentation,
                'cluster' => $quotation->project->customer_firm,
                'specification' => $quotation->project->specification,
                'material' => $quotation->project->material,
            ] : null,
            'prepared_by' => $quotation->prepared_by_data ? [
                'id' => $quotation->prepared_by_data->id,
                'name' => $quotation->prepared_by_data->name,
            ] : null,
            'issued_date' => $quotation->issued_date,
            'is_create_quotation_total' => $quotation->is_create_quotation_total,
            'quotation_log' => $quotation->quotation_log->isNotEmpty() ? $quotation->quotation_log->map(function ($log) {
                return [
                    'name' => $log->employee->name,  // Access employee for each log
                    'revision' => $log->quotation_revision,
                    'message' => $log->message,
                    'date' => $log->date,
                ];
            }) : null,
            'customer' => $quotation->customer_data ? [
                'id' => $quotation->customer_data->id,
                'name' => $quotation->customer_data->name,
                'customer_pid' => $quotation->customer_data->customer_pid,
                'email' => $quotation->customer_data->email,
                'nib' => $quotation->customer_data->nib,
                'phone' => $quotation->customer_data->phone,
                'wa_phone' => $quotation->customer_data->wa_phone,
                'address' => $quotation->customer_data->address,
                'address_line_2' => $quotation->customer_data->address_line_2,
                'address_line_3' => $quotation->customer_data->address_line_3,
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
            'quotation_revision' => $quotation->quotation_revision
                ? $quotation->quotation_revision->map(function ($revision) {
                    return [
                        'id' => $revision->id,
                        'quotation_id' => $revision->quotation_id,
                        'revision' => $revision->revision,
                        'total_price_list' => $revision->total_price_list,
                        'total_price_list_after_discount' => $revision->total_price_list_after_discount,
                        'total_price' => $revision->total_price,
                        'total_price_after_discount' => $revision->total_price_after_discount,
                        'gross_margin' => number_format($revision->gross_margin, 2),
                        'is_published' => $revision->is_published,
                        'installation_gross_margin' => number_format($revision->installation_gross_margin, 2),
                        'total_installation_price' => $revision->total_installation_price,
                        'total_installation_price_after_discount' => $revision->total_installation_price_after_discount,
                        'tax' => $revision->tax,
                        'tax_price' => $revision->tax_price,
                        'total_price_after_tax' => $revision->total_price_after_tax,
                        'preliminaries_cost' => $revision->preliminaries_cost,
                        'preliminaries_price_factor' => $revision->preliminaries_price_factor,
                        'preliminaries' => $revision->preliminaries,
                        'discount_preliminaries' => $revision->discount_preliminaries,
                        'preliminaries_gross_margin' => number_format($revision->preliminaries_gross_margin, 2),
                        'supervision_cost' => $revision->supervision_cost,
                        'supervision_price_factor' => $revision->supervision_price_factor,
                        'supervision' => $revision->supervision,
                        'discount_supervision' => $revision->discount_supervision,
                        'supervision_gross_margin' => number_format($revision->supervision_gross_margin, 2),
                        'test_commisioning_cost' => $revision->test_commisioning_cost,
                        'test_commisioning_price_factor' => $revision->test_commisioning_price_factor,
                        'test_commisioning' => $revision->test_commisioning,
                        'discount_test_commisioning' => $revision->discount_test_commisioning,
                        'test_commisioning_gross_margin' => number_format($revision->test_commisioning_gross_margin, 2),
                        'total_installation_addon_price' => $revision->total_installation_addon_price,
                        'total_installation_addon_price_after_discount' => $revision->total_installation_addon_price_after_discount,
                        'total_installation_addon_gross_margin' => number_format($revision->total_installation_addon_gross_margin, 2),
                        'grand_total_cost' => $revision->grand_total_cost,
                        'grand_total_selling_price' => $revision->grand_total_selling_price,
                        'grand_total_gross_margin' => number_format($revision->grand_total_gross_margin, 2),
                        'delivery_duration' => $revision->delivery_duration,
                        'offer_applies' => $revision->offer_applies,
                        'type_of_work' => $revision->type_of_work,
                        'termin_payment' => $revision->termin_payment,
                        'quotation_items' => $revision->quotation_items
                            ? $revision->quotation_items->map(function ($item) {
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
                                        'default_gross_margin' => number_format($default_gross_margin, 2),
                                    ];
                                } else {
                                    $inventoryData = null;
                                }

                                return [
                                    'id' => $item->id,
                                    'quotation_revision_id' => $item->quotation_revision_id,
                                    'inventory' => $inventoryData,
                                    'dn_1' => $item->dn_1,
                                    'dn_2' => $item->dn_2,
                                    'qty' => $item->qty,
                                    'discount' => $item->discount,
                                    'discount_installation' => $item->discount_installation,
                                    'gross_margin' => number_format($item->gross_margin, 2),
                                    'total_price_list_per_product' => $item->total_price_list_per_product,
                                    'total_price_list_per_product_after_discount' => $item->total_price_list_per_product_after_discount,
                                    'total_price_per_product' => $item->total_price_per_product,
                                    'total_price_per_product_after_discount' => $item->total_price_per_product_after_discount,
                                    'unit_installation_price_after_discount' => $item->unit_installation_price_after_discount,
                                    'total_installation_price' => $item->total_installation_price,
                                    'total_installation_price_after_discount' => $item->total_installation_price_after_discount,
                                    'installation_gross_margin' => number_format($item->installation_gross_margin, 2)
                                ];
                            })
                            : null,
                        'total_supplier_product' => SupplierProduct::all()->map(function ($supplierProduct) use ($revision) {
                            $groupedItems = $revision->quotation_items
                                ? $revision->quotation_items->filter(function ($item) use ($supplierProduct) {
                                    return $item->inventory && $item->inventory->supplierProduct->id === $supplierProduct->id;
                                })
                                : collect();

                            $totalPrice = $groupedItems->sum('total_price_per_product_after_discount');
                            $totalPriceList = $groupedItems->sum('total_price_list_per_product_after_discount');
                            $totalInstallationPrice = $groupedItems->sum('total_installation_price_after_discount');

                            $totalCost = $groupedItems->sum(function ($item) {
                                return ($item->inventory->price_list ?? 0) * $item->qty;
                            });
                            $grossMargin = $totalPrice > 0 ? (($totalPrice - $totalCost) / $totalPrice) * 100 : 0;

                            return [
                                'id' => $supplierProduct->id,
                                'name' => $supplierProduct->name,
                                'total_price' => $groupedItems->isEmpty() ? 0 : $totalPrice,
                                'total_price_list' => $groupedItems->isEmpty() ? 0 : $totalPriceList,
                                'total_installation_price' => $groupedItems->isEmpty() ? 0 : $totalInstallationPrice,
                                'gross_margin' => $groupedItems->isEmpty() ? 0 : number_format($grossMargin, 2),
                            ];
                        }),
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
                        'is_used_for_quotation' => $stack->is_used_for_quotation,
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
                                                    'default_gross_margin' => number_format($default_gross_margin, 2),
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

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Quotation detail data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function publishQuotation($id)
    {
        $quotation = Quotation::where('id', $id)->first();
        if ($quotation) {
            $latestRevision = $quotation->latest_quotation_revision;
            $latestRevision->update([
                'is_published' => 1
            ]);

            $createLog = $this->createQuotationRevisionLog($id, $latestRevision->revision, 3, $quotation->quotation_no, '', '', '');

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully publish quotation.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Quotation not found.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }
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
            'customer_cp_ids_new' => 'nullable',
            'issued_date' => 'required|date_format:Y-m-d',
            'quotation_stack_deleted_ids' => 'nullable',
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
            'quotation_items_discount' => 'nullable',
            'quotation_items_discount.*.supplier_product_id' => 'required_with:quotation_items_discount|exists:supplier_product,id',
            'quotation_items_discount.*.discount' => 'required_with:quotation_items_discount|string',
            'quotation_items_discount.*.discount_installation' => 'required_with:quotation_items_discount|string',
            'tax' => 'required|string',
            'preliminaries_cost' => 'required|string',
            'preliminaries_price_factor' => 'required|string',
            'supervision_cost' => 'required|string',
            'supervision_price_factor' => 'required|string',
            'test_commisioning_cost' => 'required|string',
            'test_commisioning_price_factor' => 'required|string',
            'delivery_duration' => 'nullable|string',
            'offer_applies' => 'nullable|string',
            'type_of_work' => 'nullable|string',
            'termin_payment' => 'nullable|string',
            'discount_preliminaries' => 'required|string',
            'discount_supervision' => 'required|string',
            'discount_test_commisioning' => 'required|string'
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
            $quotation = Quotation::where('id', $request->id)->first();
            $quotation->issued_date = $request->issued_date;
            //Check stack for change project
            if ($quotation->project_id != $request->project_id) {
                $quotation_stack = QuotationStack::where('quotation_id', $quotation->id)->first();
                if ($quotation_stack) {
                    Log::error("Failed to update quotation : Stack available. Unable to change project.");
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Failed to revised quotation. Unable to change project.',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                } else {
                    $quotation->project_id = $request->project_id;
                }
            }

            if ($quotation->customer_id != $request->customer_id) {
                QuotationCPAttention::where('quotation_id', $quotation->id)->delete();
                $customer_cp_ids_new = json_decode($request->customer_cp_ids_new, true);
                foreach ($customer_cp_ids_new as $cp_id) {
                    QuotationCPAttention::create([
                        'quotation_id' => $quotation->id,
                        'cp_id' => $cp_id,
                        'is_attention' => 1
                    ]);
                }
                $quotation->customer_id = $request->customer_id;
            } else {
                //Handle Update Quotation Attention
                $customer_cp_ids_new = json_decode($request->customer_cp_ids_new, true);
                if (!empty($customer_cp_ids_new)) {
                    $existingEntries = QuotationCPAttention::where('quotation_id', $request->id)->get();
                    $existingCPIds = $existingEntries->pluck('cp_id')->toArray();

                    // Get the new customer_cp_ids from the request
                    $newCPIds = $customer_cp_ids_new ?? [];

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
                }
            }

            $quotation->save();

            $quotation_stack_deleted_ids = json_decode($request->quotation_stack_deleted_ids, true);
            if (!empty($quotation_stack_deleted_ids)) {
                foreach ($quotation_stack_deleted_ids as $stack_id) {
                    $quotation_stack = QuotationStack::where('id', $stack_id)->first();

                    if ($quotation_stack->is_used_for_quotation == 1) {
                        Log::error("Failed to remove stack " . $quotation_stack->name);
                        $response = [
                            'data' => '',
                            'meta' => [
                                'message' => 'Failed to remove stack. Stack is in used.',
                                'status_code' => Response::HTTP_BAD_REQUEST
                            ]
                        ];
                        return response()->json($response, Response::HTTP_BAD_REQUEST);
                    }

                    $quotation_stack_bom = QuotationStackBOM::where('quotation_stack_id', $quotation_stack->id)->get();
                    foreach ($quotation_stack_bom as $bom) {
                        QuotationStackItems::where('quotation_stack_bom_id', $bom->id)->delete();
                        if ($bom->bom_quotation_path) {
                            Storage::disk('s3')->delete($bom->bom_quotation_path);
                        }
                        if ($bom->bom_contract_rev_path) {
                            Storage::disk('s3')->delete($bom->bom_contract_rev_path);
                        }
                        $bom->delete();
                    }

                    $quotation_stack->delete();
                }
            }

            //Handle Stack
            if (!empty($request->quotation_stack)) {
                $latestStack = QuotationStack::where('quotation_id', $quotation->id)
                    ->orderBy('stack_slug', 'desc')
                    ->first();
                $counter = $latestStack ? intval(substr($latestStack->stack_slug, 1)) + 1 : 1;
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
                        'quotation_id' => $quotation->id,
                        'stack_slug' => 'S' . $counter,
                        'name' => $qs['quotation_stack_name'],
                        'is_active' => $qs['quotation_stack_is_active']
                    ]);

                    if (isset($qs['quotation_stack_bom_quotation_file'])) {
                        $attachment = $qs['quotation_stack_bom_quotation_file'];
                        if ($attachment->isValid()) {
                            $fileName = $attachment->getClientOriginalName();
                            $bom_quotation_document_path = $attachment->storeAs(
                                "quotation/{$check_project->project_pid}/{$quotation->quotation_no}/{$quotation_stack->stack_slug}/bom-quotation/{$revision}",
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
                                "quotation/{$check_project->project_pid}/{$quotation->quotation_no}/{$quotation_stack->stack_slug}/stack-contract-rev/{$revision}",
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

            $employee = Employee::where('user_id', $this->user->id)->first();

            //Check Quotation Items
            $last_q_revision = QuotationRevision::where('quotation_id', $quotation->id)
                ->orderBy('created_at', 'desc')
                ->first();

            $check_quotation_items = QuotationItems::where('quotation_revision_id', $last_q_revision->id)->get();

            if ($check_quotation_items->isNotEmpty()) {
                $grandTotalPriceAfterDiscount = 0;
                $totalPriceList = 0;
                $grandTotalInstallationPriceAfterDiscount = 0;
                $totalInstallationUnitPrice = 0;

                if (!empty($request->quotation_items_discount)) {
                    $quotation_items_discount = json_decode($request->quotation_items_discount, true);
                    foreach ($check_quotation_items as $item) {
                        $inventory = Inventory::find($item->inventory_id);
                        if ($inventory) {
                            $unit_price = floatval($inventory->price_list);
                            // Find the matching discount for this supplier_product_id
                            $matchingDiscount = collect($quotation_items_discount)
                                ->firstWhere('supplier_product_id', $inventory->supplier_product_id);

                            if ($matchingDiscount) {
                                // Apply discount
                                $invent_item = InventoryItemMapping::where(['inventory_id' => $item->inventory_id, 'is_default' => 1])->first();
                                $total_selling_price = floatval($invent_item->selling_price) * floatval($item->qty);
                                $discount = floatval($matchingDiscount['discount']);
                                $discount_installation = floatval($matchingDiscount['discount_installation']);
                                $discountedPrice = $total_selling_price - ($total_selling_price * ($discount / 100));
                                $total_unit_price = $unit_price * floatval($item->qty);
                                $discounted_unit_price = $total_unit_price - ($total_unit_price * ($discount / 100));
                                $totalPriceList += $discounted_unit_price;
                                $gross_margin = Calculation::calculateGrossMargin($discountedPrice, $discounted_unit_price);
                                $grandTotalPriceAfterDiscount += $discountedPrice;
                                $string_discounted_price = strval($discountedPrice);

                                $total_installation_unit_price = floatval($inventory->inventoryInstallation->price_per_unit) * floatval($item->qty);
                                $installation_unit_price_after_discount = $total_installation_unit_price - ($total_installation_unit_price * ($discount_installation / 100));
                                $totalInstallationUnitPrice += $installation_unit_price_after_discount;

                                $total_installation_selling_price = floatval($inventory->inventoryInstallation->selling_price) * floatval($item->qty);
                                $installation_selling_price_after_discount = $total_installation_selling_price - ($total_installation_selling_price * ($discount_installation / 100));
                                $grandTotalInstallationPriceAfterDiscount += $installation_selling_price_after_discount;
                                $installation_gross_margin = Calculation::calculateGrossMargin($installation_selling_price_after_discount, $installation_unit_price_after_discount);
                                // Save the discounted price
                                $item->update([
                                    'total_price_per_product_after_discount' => $string_discounted_price,
                                    'total_price_list_per_product_after_discount' => strval($discounted_unit_price),
                                    'discount' => $matchingDiscount['discount'],
                                    'discount_installation' => $matchingDiscount['discount_installation'],
                                    'gross_margin' => $gross_margin,
                                    'unit_installation_price_after_discount' => strval($installation_unit_price_after_discount),
                                    'total_installation_price_after_discount' => strval($installation_selling_price_after_discount),
                                    'installation_gross_margin' => strval($installation_gross_margin)
                                ]);
                            }
                        }
                    }
                    $installation_rev_gross_margin = Calculation::calculateGrossMargin($grandTotalInstallationPriceAfterDiscount, $totalInstallationUnitPrice);
                    $rev_gross_margin = Calculation::calculateGrossMargin($grandTotalPriceAfterDiscount, $totalPriceList);
                    $grand_total_cost = $totalPriceList + $totalInstallationUnitPrice;
                    $grand_total_selling_price = $grandTotalPriceAfterDiscount + $grandTotalInstallationPriceAfterDiscount;

                    $last_q_revision->total_price_after_discount = strval($grandTotalPriceAfterDiscount);
                    $last_q_revision->total_price_list_after_discount = strval($totalPriceList);
                    $last_q_revision->gross_margin = $rev_gross_margin;
                    $last_q_revision->total_installation_price_after_discount = strval($grandTotalInstallationPriceAfterDiscount);
                    $last_q_revision->installation_gross_margin = $installation_rev_gross_margin;
                    $last_q_revision->save();
                }

                //AddOn
                $preliminaries = floatval($request->preliminaries_cost) * floatval($request->preliminaries_price_factor);
                $preliminaries_price_after_discount = $preliminaries - ($preliminaries * (floatval($request->discount_preliminaries) / 100));
                $preliminaries_cost__after_discount = floatval($request->preliminaries_cost) - (floatval($request->preliminaries_cost) * (floatval($request->discount_preliminaries) / 100));
                if ($preliminaries > 0) {
                    $preliminaries_gm = Calculation::calculateGrossMargin($preliminaries_price_after_discount, floatval($request->preliminaries_cost));
                } else {
                    $preliminaries_gm = '0';
                }

                $supervision = floatval($request->supervision_cost) * floatval($request->supervision_price_factor);
                $supervision_price_after_discount = $supervision - ($supervision * (floatval($request->discount_supervision) / 100));
                $supervision_cost__after_discount = floatval($request->supervision_cost) - (floatval($request->supervision_cost) * (floatval($request->discount_supervision) / 100));
                if ($supervision > 0) {
                    $supervision_gm = Calculation::calculateGrossMargin($supervision_price_after_discount, floatval($request->supervision_cost));
                } else {
                    $supervision_gm = '0';
                }

                $test_commisioning = floatval($request->test_commisioning_cost) * floatval($request->test_commisioning_price_factor);
                $test_commisioning_price_after_discount = $test_commisioning - ($test_commisioning * (floatval($request->discount_test_commisioning) / 100));
                $test_commisioning_cost__after_discount = floatval($request->test_commisioning_cost) - (floatval($request->test_commisioning_cost) * (floatval($request->discount_test_commisioning) / 100));
                if ($test_commisioning > 0) {
                    $test_commisioning_gm = Calculation::calculateGrossMargin($test_commisioning_price_after_discount, floatval($request->test_commisioning_cost));
                } else {
                    $test_commisioning_gm = '0';
                }

                $total_installation_addon_cost = floatval($request->preliminaries_cost) +  floatval($request->supervision_cost) + floatval($request->test_commisioning_cost);
                $total_installation_addon_price = $preliminaries + $supervision + $test_commisioning;
                $total_installation_addon_price_after_discount = $preliminaries_price_after_discount + $supervision_price_after_discount + $test_commisioning_price_after_discount;

                if ($total_installation_addon_cost != 0 || $total_installation_addon_price_after_discount != 0) {
                    $total_installation_addon_gross_margin = Calculation::calculateGrossMargin($total_installation_addon_price_after_discount, $total_installation_addon_cost);
                } else {
                    $total_installation_addon_gross_margin = '0';
                }

                //Grand Total
                $grand_total_cost_new = $grand_total_cost + $total_installation_addon_cost;
                $grand_total_selling_price_new = $grand_total_selling_price + $total_installation_addon_price_after_discount;
                $grand_total_gross_margin_new = Calculation::calculateGrossMargin($grand_total_selling_price_new, $grand_total_cost_new);

                $tax = floatval($request->tax);
                $tax_price = floatval($grand_total_selling_price_new) * ($tax / 100);
                $total_price_after_tax = floatval($grand_total_selling_price_new) + $tax_price;
                $last_q_revision->tax = $request->tax;
                $last_q_revision->tax_price = strval($tax_price);
                $last_q_revision->total_price_after_tax = strval($total_price_after_tax);

                $last_q_revision->preliminaries_cost = $request->preliminaries_cost;
                $last_q_revision->discount_preliminaries = $request->discount_preliminaries;
                $last_q_revision->preliminaries_price_factor = $request->preliminaries_price_factor;
                $last_q_revision->preliminaries_gross_margin = $preliminaries_gm;
                $last_q_revision->preliminaries = strval($preliminaries_price_after_discount);
                $last_q_revision->supervision_cost = $request->supervision_cost;
                $last_q_revision->discount_supervision = $request->discount_supervision;
                $last_q_revision->supervision_price_factor = $request->supervision_price_factor;
                $last_q_revision->supervision_gross_margin = $supervision_gm;
                $last_q_revision->supervision = strval($supervision_price_after_discount);
                $last_q_revision->test_commisioning_cost = $request->test_commisioning_cost;
                $last_q_revision->discount_test_commisioning = $request->discount_test_commisioning;
                $last_q_revision->test_commisioning_price_factor = $request->test_commisioning_price_factor;
                $last_q_revision->test_commisioning_gross_margin = $test_commisioning_gm;
                $last_q_revision->test_commisioning = strval($test_commisioning_price_after_discount);

                $last_q_revision->total_installation_addon_price = strval($total_installation_addon_price);
                $last_q_revision->total_installation_addon_price_after_discount = strval($total_installation_addon_price_after_discount);
                $last_q_revision->total_installation_addon_gross_margin = strval($total_installation_addon_gross_margin);

                $last_q_revision->grand_total_cost = strval($grand_total_cost_new);
                $last_q_revision->grand_total_selling_price = strval($grand_total_selling_price_new);
                $last_q_revision->grand_total_gross_margin = $grand_total_gross_margin_new;

                if ($request->delivery_duration != null || $request->delivery_duration != '') {
                    $last_q_revision->delivery_duration = $request->delivery_duration;
                }
                if ($request->offer_applies != null || $request->offer_applies != '') {
                    $last_q_revision->offer_applies = $request->offer_applies;
                }
                if ($request->type_of_work != null || $request->type_of_work != '') {
                    $last_q_revision->type_of_work = $request->type_of_work;
                }
                if ($request->termin_payment != null || $request->termin_payment != '') {
                    $last_q_revision->termin_payment = $request->termin_payment;
                }

                $last_q_revision->save();
            }

            if ($request->edit_type == 'edit') {
                $createLog = $this->createQuotationRevisionLog($quotation->id, $last_q_revision->revision, 4, $quotation->quotation_no, '', '', '');
            } else {
                $check_project = Project::find($request->project_id);
                $last_quotation_revision = QuotationRevision::where('quotation_id', $quotation->id)
                    ->orderBy('created_at', 'desc')
                    ->first();

                if ($check_project) {
                    if ($check_project->project_category === 'cat_awarded') {
                        $last_quotation = QuotationRevision::where('quotation_id', $quotation->id)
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
                        $last_quotation = QuotationRevision::where('quotation_id', $quotation->id)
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

                    $create_quotation_revision = QuotationRevision::create([
                        'quotation_id' => $quotation->id,
                        'revision' => $revision,
                        'total_price' => '0',
                        'total_price_after_discount' => '0',
                        'total_price_list' => '0',
                        'total_price_list_after_discount' => '0',
                        'gross_margin' => '0',
                        'total_installation_price' => '0',
                        'total_installation_price_after_discount' => '0',
                        'installation_gross_margin' => '0',
                        'is_published' => 0,
                        'tax' => '0',
                        'tax_price' => '0',
                        'total_price_after_tax' => '0',
                        'preliminaries' => '0',
                        'supervision' => '0',
                        'test_commisioning' => '0',
                        'grand_total_cost' => '0',
                        'grand_total_selling_price' => '0',
                        'grand_total_gross_margin' => '0',
                        'preliminaries_cost' => '0',
                        'discount_preliminaries' => '0',
                        'preliminaries_price_factor' => '0',
                        'preliminaries_gross_margin' => '0',
                        'supervision_cost' => '0',
                        'discount_supervision' => '0',
                        'supervision_price_factor' => '0',
                        'supervision_gross_margin' => '0',
                        'test_commisioning_cost' => '0',
                        'discount_test_commisioning' => '0',
                        'test_commisioning_price_factor' => '0',
                        'test_commisioning_gross_margin' => '0',
                        'total_installation_addon_price' => '0',
                        'total_installation_addon_price_after_discount' => '0',
                        'total_installation_addon_gross_margin' => '0',
                        'delivery_duration' => $last_quotation_revision->delivery_duration,
                        'offer_applies' => $last_quotation_revision->offer_applies,
                        'type_of_work' => $last_quotation_revision->type_of_work,
                        'termin_payment' => $last_quotation_revision->termin_payment
                    ]);

                    //Check items
                    $last_revision_items = QuotationItems::where('quotation_revision_id', $last_quotation_revision->id)->get();
                    if ($last_revision_items->isNotEmpty()) {
                        $total_inventory_price = 0;

                        foreach ($last_revision_items as $item) {
                            $price_per_product = floatval($item->total_price_per_product);
                            $total_inventory_price += $price_per_product;

                            QuotationItems::create([
                                'quotation_revision_id' => $create_quotation_revision->id,
                                'inventory_id' => $item->inventory_id,
                                'dn_1' => $item->dn_1,
                                'dn_2' => $item->dn_2,
                                'qty' => $item->qty,
                                'discount' => $item->discount,
                                'discount_installation' => $item->discount_installation,
                                'gross_margin' => $item->gross_margin,
                                'total_price_per_product' => $item->total_price_per_product,
                                'total_price_per_product_after_discount' => $item->total_price_per_product_after_discount,
                                'total_price_list_per_product' => $item->total_price_list_per_product,
                                'total_price_list_per_product_after_discount' => $item->total_price_list_per_product_after_discount,
                                'unit_installation_price_after_discount' => $item->unit_installation_price_after_discount,
                                'total_installation_price' => $item->total_installation_price,
                                'total_installation_price_after_discount' => $item->total_installation_price_after_discount,
                                'installation_gross_margin' => $item->installation_gross_margin
                            ]);
                        }

                        $create_quotation_revision->total_price = strval($total_inventory_price);
                        $create_quotation_revision->total_price_after_discount = $last_quotation_revision->total_price_after_discount;
                        $create_quotation_revision->total_price_list = $last_quotation_revision->total_price_list;
                        $create_quotation_revision->total_price_list_after_discount = $last_quotation_revision->total_price_list_after_discount;
                        $create_quotation_revision->gross_margin = $last_quotation_revision->gross_margin;
                        $create_quotation_revision->installation_gross_margin = $last_quotation_revision->installation_gross_margin;
                        $create_quotation_revision->total_installation_price = $last_quotation_revision->total_installation_price;
                        $create_quotation_revision->total_installation_price_after_discount = $last_quotation_revision->total_installation_price_after_discount;

                        $create_quotation_revision->tax = $last_quotation_revision->tax;
                        $create_quotation_revision->tax_price = $last_quotation_revision->tax_price;
                        $create_quotation_revision->total_price_after_tax = $last_quotation_revision->total_price_after_tax;

                        $create_quotation_revision->preliminaries_cost = $last_quotation_revision->preliminaries_cost;
                        $create_quotation_revision->preliminaries_price_factor = $last_quotation_revision->preliminaries_price_factor;
                        $create_quotation_revision->preliminaries_gross_margin = $last_quotation_revision->preliminaries_gross_margin;
                        $create_quotation_revision->preliminaries = $last_quotation_revision->preliminaries;
                        $create_quotation_revision->discount_preliminaries = $last_quotation_revision->discount_preliminaries;

                        $create_quotation_revision->supervision_cost = $last_quotation_revision->supervision_cost;
                        $create_quotation_revision->supervision_price_factor = $last_quotation_revision->supervision_price_factor;
                        $create_quotation_revision->supervision_gross_margin = $last_quotation_revision->supervision_gross_margin;
                        $create_quotation_revision->supervision = $last_quotation_revision->supervision;
                        $create_quotation_revision->discount_supervision = $last_quotation_revision->discount_supervision;

                        $create_quotation_revision->test_commisioning_cost = $last_quotation_revision->test_commisioning_cost;
                        $create_quotation_revision->test_commisioning_price_factor = $last_quotation_revision->test_commisioning_price_factor;
                        $create_quotation_revision->test_commisioning_gross_margin = $last_quotation_revision->test_commisioning_gross_margin;
                        $create_quotation_revision->test_commisioning = $last_quotation_revision->test_commisioning;
                        $create_quotation_revision->discount_test_commisioning = $last_quotation_revision->discount_test_commisioning;

                        $create_quotation_revision->total_installation_addon_price = $last_quotation_revision->total_installation_addon_price;
                        $create_quotation_revision->total_installation_addon_price_after_discount = $last_quotation_revision->total_installation_addon_price_after_discount;
                        $create_quotation_revision->total_installation_addon_gross_margin = $last_quotation_revision->total_installation_addon_gross_margin;

                        $create_quotation_revision->grand_total_cost = $last_quotation_revision->grand_total_cost;
                        $create_quotation_revision->grand_total_selling_price = $last_quotation_revision->grand_total_selling_price;
                        $create_quotation_revision->grand_total_gross_margin = $last_quotation_revision->grand_total_gross_margin;
                        $create_quotation_revision->save();
                    }
                } else {
                    Log::error('Project not found with ID:', ['project_id' => $request->project_id]);
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'Failed to revised quotation. Project not found.',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                }

                $createLog = $this->createQuotationRevisionLog($quotation->id, $last_q_revision->revision, 5, $quotation->quotation_no, '', $revision, '');
            }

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
            'quotation_revision_id' => 'required|exists:quotation_revision,id',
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

            $latest_quotation_revision = QuotationRevision::where('id', $request->quotation_revision_id)
                ->orderBy('created_at', 'desc')
                ->first();

            $quotation_stack_bom = QuotationStackBOM::where('id', $request->stack_revision_bom_id)->first();
            $quotation = Quotation::where('id', $latest_quotation_revision->quotation_id)->first();

            $project = Project::where('id', $quotation->project_id)->first();
            $total_inventory_price = 0;

            $check_quotation_items = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)->exists();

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
                            $original_qty = floatval($stackItem->qty);
                            $stackItem->qty = $item['qty'];
                            $stackItem->dn_1 = $item['dn_1'];
                            $stackItem->dn_2 = $item['dn_2'];
                            $stackItem->total_price_per_product = strval($total_product_cost);
                            $stackItem->save();

                            if ($check_quotation_items && $quotation_stack->is_used_for_quotation == 1) {
                                // Update QuotationItems qty and recalculate total price
                                $quotation_item = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                                    ->where('inventory_id', $item['inventory_id'])
                                    ->first();

                                $invent = Inventory::where('id', $item['inventory_id'])->first();

                                if ($quotation_item) {
                                    $quotationItemQty = floatval($quotation_item->qty);
                                    $new_qty = ($quotationItemQty - $original_qty) + floatval($item['qty']);
                                    $quotation_item->qty = strval($new_qty);
                                    $total_price_per_product = $product_cost * floatval($quotation_item->qty);
                                    $total_installation_unit_price = floatval($invent->inventoryInstallation->price_per_unit) * $new_qty;
                                    $total_installation_selling_price = floatval($invent->inventoryInstallation->selling_price) * $new_qty;

                                    if ($quotation_item->discount == '0') {
                                        $quotation_item->total_price_per_product_after_discount = strval($total_price_per_product);
                                        $quotation_item->unit_installation_price_after_discount = strval($total_installation_unit_price);
                                        $quotation_item->total_installation_price_after_discount = strval($total_installation_selling_price);
                                    } else {
                                        $discountedPrice = $total_price_per_product - ($total_price_per_product * (floatval($quotation_item->discount / 100)));
                                        $quotation_item->total_price_per_product_after_discount = strval($discountedPrice);
                                        $discounted_installation_unit_price = $total_installation_unit_price - ($total_installation_unit_price * (floatval($quotation_item->discount_installation / 100)));
                                        $discounted_installation_selling_price = $total_installation_selling_price - ($total_installation_selling_price * (floatval($quotation_item->discount_installation / 100)));
                                        $quotation_item->unit_installation_price_after_discount = strval($discounted_installation_unit_price);
                                        $quotation_item->total_installation_price_after_discount = strval($discounted_installation_selling_price);
                                    }

                                    $quotation_item->total_price_per_product = strval($total_price_per_product);
                                    $quotation_item->total_installation_price = strval($total_installation_selling_price);
                                    $quotation_item->save();
                                }
                            }
                        } else {
                            QuotationStackItems::create([
                                'quotation_stack_bom_id' => $request->stack_revision_bom_id,
                                'inventory_id' => $item['inventory_id'],
                                'qty' => $item['qty'],
                                'dn_1' => $item['dn_1'],
                                'dn_2' => $item['dn_2'],
                                'total_price_per_product' => strval($total_product_cost)
                            ]);

                            if ($check_quotation_items && $quotation_stack->is_used_for_quotation == 1) {
                                $quotation_item = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                                    ->where('inventory_id', $item['inventory_id'])
                                    ->first();
                                $invent = Inventory::where('id', $item['inventory_id'])->first();

                                if ($quotation_item) {
                                    $quotationItemQty = floatval($quotation_item->qty);
                                    $new_qty = $quotationItemQty + floatval($item['qty']);
                                    $quotation_item->qty = strval($new_qty);
                                    $total_price_per_product = $product_cost * floatval($quotation_item->qty);
                                    $total_installation_unit_price = floatval($invent->inventoryInstallation->price_per_unit) * $new_qty;
                                    $total_installation_selling_price = floatval($invent->inventoryInstallation->selling_price) * $new_qty;

                                    $total_price_list_per_product = floatval($invent->price_list) * $new_qty;

                                    if ($quotation_item->discount == '0') {
                                        $quotation_item->total_price_per_product_after_discount = strval($total_price_per_product);
                                        $quotation_item->total_price_list_per_product_after_discount = strval($total_price_list_per_product);

                                        $quotation_item->unit_installation_price_after_discount = strval($total_installation_unit_price);
                                        $quotation_item->total_installation_price_after_discount = strval($total_installation_selling_price);
                                    } else {
                                        $discountedPrice = $total_price_per_product - ($total_price_per_product * (floatval($quotation_item->discount / 100)));
                                        $discountedPriceList = $total_price_list_per_product - ($total_price_list_per_product * (floatval($quotation_item->discount / 100)));

                                        $quotation_item->total_price_per_product_after_discount = strval($discountedPrice);
                                        $quotation_item->total_price_list_per_product_after_discount = strval($discountedPriceList);

                                        $discounted_installation_unit_price = $total_installation_unit_price - ($total_installation_unit_price * (floatval($quotation_item->discount_installation / 100)));
                                        $discounted_installation_selling_price = $$total_installation_selling_price - ($total_installation_selling_price * (floatval($quotation_item->discount_installation / 100)));
                                        $quotation_item->unit_installation_price_after_discount = strval($discounted_installation_unit_price);
                                        $quotation_item->total_installation_price_after_discount = strval($discounted_installation_selling_price);
                                    }

                                    $quotation_item->total_price_list_per_product = strval($total_price_list_per_product);
                                    $quotation_item->total_price_per_product = strval($total_price_per_product);
                                    $quotation_item->total_installation_price = strval($total_installation_selling_price);
                                    $quotation_item->save();
                                } else {
                                    //Check supplier_product_id
                                    $inventory = Inventory::find($item['inventory_id']);
                                    $supplier_product_id = $inventory->supplier_product_id;

                                    $existing_quotation_item = QuotationItems::whereHas('inventory', function ($query) use ($supplier_product_id) {
                                        $query->where('supplier_product_id', $supplier_product_id);
                                    })->where('quotation_revision_id', $latest_quotation_revision->id)->first();

                                    $discount = $existing_quotation_item ? $existing_quotation_item->discount : '0';
                                    $discount_installation = $existing_quotation_item ? $existing_quotation_item->discount_installation : '0';

                                    $unit_price = $inventory->price_list;
                                    $total_unit_price = floatval($unit_price) * floatval($item['qty']);
                                    $total_unit_price_after_discount = $total_unit_price - ($total_unit_price * (floatval($discount) / 100));

                                    $total_price_per_product_after_discount = $total_product_cost - ($total_product_cost * (floatval($discount) / 100));

                                    $total_installation_unit_price = floatval($inventory->inventoryInstallation->price_per_unit) * floatval($item['qty']);
                                    $total_installation_selling_price = floatval($inventory->inventoryInstallation->selling_price) * floatval($item['qty']);

                                    $total_installation_unit_after_discount = $total_installation_unit_price - ($total_installation_unit_price * (floatval($discount_installation) / 100));
                                    $total_installation_selling_price_after_discount = $total_installation_selling_price - ($total_installation_selling_price * (floatval($discount_installation) / 100));

                                    $installation_gross_margin = Calculation::calculateGrossMargin($total_installation_selling_price_after_discount, $total_installation_unit_after_discount);
                                    $item_gross_margin = Calculation::calculateGrossMargin($total_price_per_product_after_discount, $total_unit_price_after_discount);

                                    QuotationItems::create([
                                        'quotation_revision_id' => $latest_quotation_revision->id,
                                        'inventory_id' => $item['inventory_id'],
                                        'qty' => $item['qty'],
                                        'discount' => $discount,
                                        'discount_installation' => $discount_installation,
                                        'dn_1' => $item['dn_1'],
                                        'dn_2' => $item['dn_2'],
                                        'total_price_per_product' => strval($total_product_cost),
                                        'total_price_per_product_after_discount' => strval($total_price_per_product_after_discount),
                                        'total_price_list_per_product' => strval($total_unit_price),
                                        'total_price_list_per_product_after_discount' => strval($total_unit_price_after_discount),
                                        'unit_installation_price_after_discount' => strval($total_installation_unit_after_discount),
                                        'total_installation_price' => strval($total_installation_selling_price),
                                        'total_installation_price_after_discount' => strval($total_installation_selling_price_after_discount),
                                        'installation_gross_margin' => $installation_gross_margin,
                                        'gross_margin' => $item_gross_margin
                                    ]);
                                }
                            }
                        }
                    } else {
                        QuotationStackItems::create([
                            'quotation_stack_bom_id' => $request->stack_revision_bom_id,
                            'inventory_id' => $item['inventory_id'],
                            'qty' => $item['qty'],
                            'dn_1' => $item['dn_1'],
                            'dn_2' => $item['dn_2'],
                            'total_price_per_product' => strval($total_product_cost)
                        ]);

                        if ($check_quotation_items && $quotation_stack->is_used_for_quotation == 1) {
                            $quotation_item = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                                ->where('inventory_id', $item['inventory_id'])
                                ->first();
                            $invent = Inventory::where('id', $item['inventory_id'])->first();

                            if ($quotation_item) {
                                $quotationItemQty = floatval($quotation_item->qty);
                                $new_qty = $quotationItemQty + floatval($item['qty']);
                                $quotation_item->qty = strval($new_qty);
                                $total_price_per_product = $product_cost * floatval($quotation_item->qty);
                                $total_installation_unit_price = floatval($invent->inventoryInstallation->price_per_unit) * $new_qty;
                                $total_installation_selling_price = floatval($invent->inventoryInstallation->selling_price) * $new_qty;

                                $total_price_list_per_product = floatval($invent->price_list) * $new_qty;

                                if ($quotation_item->discount == '0') {
                                    $quotation_item->total_price_per_product_after_discount = strval($total_price_per_product);
                                    $quotation_item->total_price_list_per_product_after_discount = strval($total_price_list_per_product);

                                    $quotation_item->unit_installation_price_after_discount = strval($total_installation_unit_price);
                                    $quotation_item->total_installation_price_after_discount = strval($total_installation_selling_price);
                                } else {
                                    $discountedPrice = $total_price_per_product - ($total_price_per_product * (floatval($quotation_item->discount / 100)));
                                    $discountedPriceList = $total_price_list_per_product - ($total_price_list_per_product * (floatval($quotation_item->discount / 100)));

                                    $quotation_item->total_price_per_product_after_discount = strval($discountedPrice);
                                    $quotation_item->total_price_list_per_product_after_discount = strval($discountedPriceList);

                                    $discounted_installation_unit_price = $total_installation_unit_price - ($total_installation_unit_price * (floatval($quotation_item->discount_installation / 100)));
                                    $discounted_installation_selling_price = $$total_installation_selling_price - ($total_installation_selling_price * (floatval($quotation_item->discount_installation / 100)));
                                    $quotation_item->unit_installation_price_after_discount = strval($discounted_installation_unit_price);
                                    $quotation_item->total_installation_price_after_discount = strval($discounted_installation_selling_price);
                                }
                                $quotation_item->total_price_list_per_product = strval($total_price_list_per_product);
                                $quotation_item->total_price_per_product = strval($total_price_per_product);
                                $quotation_item->total_installation_price = strval($total_installation_selling_price);
                                $quotation_item->save();
                            } else {
                                //Check supplier_product_id
                                $inventory = Inventory::find($item['inventory_id']);
                                $supplier_product_id = $inventory->supplier_product_id;

                                $existing_quotation_item = QuotationItems::whereHas('inventory', function ($query) use ($supplier_product_id) {
                                    $query->where('supplier_product_id', $supplier_product_id);
                                })->where('quotation_revision_id', $latest_quotation_revision->id)->first();

                                $discount = $existing_quotation_item ? $existing_quotation_item->discount : '0';
                                $discount_installation = $existing_quotation_item ? $existing_quotation_item->discount_installation : '0';

                                $unit_price = $inventory->price_list;
                                $total_unit_price = floatval($unit_price) * floatval($item['qty']);
                                $total_unit_price_after_discount = $total_unit_price - ($total_unit_price * (floatval($discount) / 100));

                                $total_price_per_product_after_discount = $total_product_cost - ($total_product_cost * (floatval($discount) / 100));

                                $total_installation_unit_price = floatval($inventory->inventoryInstallation->price_per_unit) * floatval($item['qty']);
                                $total_installation_selling_price = floatval($inventory->inventoryInstallation->selling_price) * floatval($item['qty']);

                                $total_installation_unit_after_discount = $total_installation_unit_price - ($total_installation_unit_price * (floatval($discount_installation) / 100));
                                $total_installation_selling_price_after_discount = $total_installation_selling_price - ($total_installation_selling_price * (floatval($discount_installation) / 100));

                                $installation_gross_margin = Calculation::calculateGrossMargin($total_installation_selling_price_after_discount, $total_installation_unit_after_discount);
                                $item_gross_margin = Calculation::calculateGrossMargin($total_price_per_product_after_discount, $total_unit_price_after_discount);

                                QuotationItems::create([
                                    'quotation_revision_id' => $latest_quotation_revision->id,
                                    'inventory_id' => $item['inventory_id'],
                                    'qty' => $item['qty'],
                                    'discount' => $discount,
                                    'discount_installation' => $discount_installation,
                                    'dn_1' => $item['dn_1'],
                                    'dn_2' => $item['dn_2'],
                                    'total_price_per_product' => strval($total_product_cost),
                                    'total_price_per_product_after_discount' => strval($total_price_per_product_after_discount),
                                    'total_price_list_per_product' => strval($total_unit_price),
                                    'total_price_list_per_product_after_discount' => strval($total_unit_price_after_discount),
                                    'unit_installation_price_after_discount' => strval($total_installation_unit_after_discount),
                                    'total_installation_price' => strval($total_installation_selling_price),
                                    'total_installation_price_after_discount' => strval($total_installation_selling_price_after_discount),
                                    'installation_gross_margin' => $installation_gross_margin,
                                    'gross_margin' => $item_gross_margin
                                ]);
                            }
                        }
                    }
                }

                foreach ($existing_stack_items as $existingItem) {
                    if (!in_array($existingItem->inventory_id, $new_stack_items_ids)) {
                        if ($check_quotation_items && $quotation_stack->is_used_for_quotation == 1) {
                            // Fetch the existing record in QuotationItems
                            $quotationItem = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                                ->where('inventory_id', $existingItem->inventory_id)
                                ->first();

                            if ($quotationItem) {
                                // Calculate the new qty by subtracting the qty from the current stack
                                $new_qty = max(0, floatval($quotationItem->qty) - floatval($existingItem->qty)); // Ensure qty doesn't go negative

                                if ($new_qty > 0) {
                                    $inventoryItem = InventoryItemMapping::where('inventory_id', $existingItem->inventory_id)
                                        ->where('is_default', 1)
                                        ->first();
                                    $inventory = Inventory::where('id', $existingItem->inventory_id)->first();

                                    $new_total_price = floatval($inventoryItem->selling_price) * $new_qty;
                                    $new_total_price_list = floatval($inventory->price_list) * $new_qty;

                                    $total_installation_unit_price = floatval($inventory->inventoryInstallation->price_per_unit) * $new_qty;
                                    $total_installation_selling_price = floatval($inventory->inventoryInstallation->selling_price) * $new_qty;

                                    if ($quotationItem->discount == '0') {
                                        $quotationItem->total_price_per_product_after_discount = strval($new_total_price);
                                        $quotationItem->total_price_list_per_product_after_discount = strval($new_total_price_list);

                                        $quotationItem->unit_installation_price_after_discount = strval($total_installation_unit_price);
                                        $quotationItem->total_installation_price_after_discount = strval($total_installation_selling_price);
                                    } else {
                                        $discountedPrice = $new_total_price - ($new_total_price * (floatval($quotationItem->discount / 100)));
                                        $discountedPriceList = $new_total_price_list - ($new_total_price_list * (floatval($quotationItem->discount / 100)));

                                        $quotationItem->total_price_per_product_after_discount = strval($discountedPrice);
                                        $quotationItem->total_price_list_per_product_after_discount = strval($discountedPriceList);

                                        $discounted_installation_unit_price = $total_installation_unit_price - ($total_installation_unit_price * (floatval($quotationItem->discount_installation / 100)));
                                        $discounted_installation_selling_price = $$total_installation_selling_price - ($total_installation_selling_price * (floatval($quotationItem->discount_installation / 100)));
                                        $quotationItem->unit_installation_price_after_discount = strval($discounted_installation_unit_price);
                                        $quotationItem->total_installation_price_after_discount = strval($discounted_installation_selling_price);
                                    }

                                    // Update the qty in QuotationItems
                                    $quotationItem->qty = strval($new_qty);
                                    $quotationItem->total_price_per_product = strval($new_total_price);
                                    $quotationItem->total_price_list_per_product = strval($new_total_price_list);
                                    $quotationItem->total_installation_price = strval($total_installation_selling_price);
                                    $quotationItem->save();
                                } else {
                                    // Delete the QuotationItems entry if the resulting qty is 0
                                    $quotationItem->delete();
                                }
                            }
                        }

                        $existingItem->delete();
                    }
                }

                $quotation_stack_bom->total_price = strval($total_inventory_price);
                $quotation_stack_bom->save();

                // Recalculate the total price for the Quotation
                if ($check_quotation_items && $quotation_stack->is_used_for_quotation == 1) {
                    $total_price = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($item) => (float)$item->total_price_per_product);

                    $total_price_after_discount = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($i) => (float)$i->total_price_per_product_after_discount);

                    $total_price_list = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($item) => (float)$item->total_price_list_per_product);

                    $total_price_list_after_discount = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($i) => (float)$i->total_price_list_per_product_after_discount);

                    $total_installation_price_after_discount = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($i) => (float)$i->total_installation_price_after_discount);

                    $total_installation_price = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($item) => (float)$item->total_installation_price);
                    $total_unit_installation_price_after_discount = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($item) => (float)$item->unit_installation_price_after_discount);

                    $total_addon_cost = floatval($latest_quotation_revision->preliminaries_cost) + floatval($latest_quotation_revision->supervision_cost) + floatval($latest_quotation_revision->test_commisioning_cost);

                    $grand_total_cost = $total_price_list_after_discount + $total_unit_installation_price_after_discount + $total_addon_cost;
                    $grand_total_selling_price = $total_price_after_discount + $total_installation_price_after_discount + floatval($latest_quotation_revision->total_installation_addon_price_after_discount);
                    $grand_total_gross_margin = Calculation::calculateGrossMargin($grand_total_selling_price, $grand_total_cost);

                    // Update the Quotation table
                    if ($latest_quotation_revision->tax != '0') {
                        $tax_price = floatval($grand_total_selling_price) * (floatval($latest_quotation_revision->tax) / 100);
                        $total_price_after_tax = floatval($grand_total_selling_price) + $tax_price;
                        $latest_quotation_revision->tax_price = strval($tax_price);
                        $latest_quotation_revision->total_price_after_tax = strval($total_price_after_tax);
                    } else {
                        $latest_quotation_revision->total_price_after_tax = strval($grand_total_selling_price);
                    }

                    $latest_quotation_revision->total_price = (string)$total_price;
                    $latest_quotation_revision->total_price_after_discount = (string)$total_price_after_discount;
                    $latest_quotation_revision->total_price_list = (string)$total_price_list;
                    $latest_quotation_revision->total_price_list_after_discount = (string)$total_price_list_after_discount;
                    $latest_quotation_revision->total_installation_price_after_discount = (string)$total_installation_price_after_discount;
                    $latest_quotation_revision->total_installation_price = (string)$total_installation_price;
                    $latest_quotation_revision->grand_total_cost = strval($grand_total_cost);
                    $latest_quotation_revision->grand_total_selling_price = strval($grand_total_selling_price);
                    $latest_quotation_revision->grand_total_selling_price = $grand_total_gross_margin;
                    $latest_quotation_revision->save();
                }

                $createLog = $this->createQuotationRevisionLog($quotation->id, $latest_quotation_revision->revision, 6, $quotation->quotation_no, '', '', $quotation_stack->name);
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
                    $previous_qty = QuotationStackItems::where(['inventory_id' => $item['inventory_id'], 'quotation_stack_bom_id' => $request->stack_revision_bom_id])->value('qty');
                    $invent_item = InventoryItemMapping::where(['inventory_id' => $item['inventory_id'], 'is_default' => 1])->first();
                    $inventory = Inventory::where('id', $item['inventory_id'])->first();

                    $product_cost = floatval($invent_item->selling_price);
                    $qty = floatval($item['qty']);
                    $total_product_cost = $product_cost * $qty;
                    $total_price_list_per_product = floatval($inventory->price_list) * $qty;

                    $total_inventory_price += floatval($total_product_cost);

                    QuotationStackItems::create([
                        'quotation_stack_bom_id' => $new_stack_quotation_bom->id,
                        'inventory_id' => $item['inventory_id'],
                        'qty' => $item['qty'],
                        'dn_1' => $item['dn_1'],
                        'dn_2' => $item['dn_2'],
                        'total_price_per_product' => strval($total_product_cost)
                    ]);

                    if ($check_quotation_items && $quotation_stack->is_used_for_quotation == 1) {
                        $quotation_item = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                            ->where('inventory_id', $item['inventory_id'])
                            ->first();
                        $invent = Inventory::where('id', $item['inventory_id'])->first();

                        if ($quotation_item) {
                            $quotationItemQty = floatval($quotation_item->qty);
                            $new_qty = ($quotationItemQty - floatval($previous_qty)) + floatval($item['qty']);
                            $quotation_item->qty = strval($new_qty);
                            $total_price_per_product = $product_cost * floatval($quotation_item->qty);
                            $total_installation_unit_price = floatval($invent->inventoryInstallation->price_per_unit) * $new_qty;
                            $total_installation_selling_price = floatval($invent->inventoryInstallation->selling_price) * $new_qty;

                            $total_price_list_per_product = floatval($invent->price_list) * $new_qty;

                            if ($quotation_item->discount == '0') {
                                $quotation_item->total_price_per_product_after_discount = strval($total_price_per_product);
                                $quotation_item->total_price_list_per_product_after_discount = strval($total_price_list_per_product);

                                $quotation_item->unit_installation_price_after_discount = strval($total_installation_unit_price);
                                $quotation_item->total_installation_price_after_discount = strval($total_installation_selling_price);
                            } else {
                                $discountedPrice = $total_price_per_product - ($total_price_per_product * (floatval($quotation_item->discount / 100)));
                                $discountedPriceList = $total_price_list_per_product - ($total_price_list_per_product * (floatval($quotation_item->discount / 100)));

                                $quotation_item->total_price_per_product_after_discount = strval($discountedPrice);
                                $quotation_item->total_price_list_per_product_after_discount = strval($discountedPriceList);

                                $discounted_installation_unit_price = $total_installation_unit_price - ($total_installation_unit_price * (floatval($quotation_item->discount_installation / 100)));
                                $discounted_installation_selling_price = $$total_installation_selling_price - ($total_installation_selling_price * (floatval($quotation_item->discount_installation / 100)));
                                $quotation_item->unit_installation_price_after_discount = strval($discounted_installation_unit_price);
                                $quotation_item->total_installation_price_after_discount = strval($discounted_installation_selling_price);
                            }
                            $quotation_item->total_price_list_per_product = strval($total_price_list_per_product);
                            $quotation_item->total_price_per_product = strval($total_price_per_product);
                            $quotation_item->total_installation_price = strval($total_installation_selling_price);
                            $quotation_item->save();
                        } else {
                            //Check supplier_product_id
                            $inventory = Inventory::find($item['inventory_id']);
                            $supplier_product_id = $inventory->supplier_product_id;

                            $existing_quotation_item = QuotationItems::whereHas('inventory', function ($query) use ($supplier_product_id) {
                                $query->where('supplier_product_id', $supplier_product_id);
                            })->where('quotation_revision_id', $latest_quotation_revision->id)->first();
                            $discount = $existing_quotation_item ? $existing_quotation_item->discount : '0';
                            $discount_installation = $existing_quotation_item ? $existing_quotation_item->discount_installation : '0';
                            $total_price_per_product_after_discount = $total_product_cost - ($total_product_cost * (floatval($discount) / 100));
                            $total_installation_unit_price = floatval($inventory->inventoryInstallation->price_per_unit) * floatval($item['qty']);
                            $total_installation_selling_price = floatval($inventory->inventoryInstallation->selling_price) * floatval($item['qty']);

                            $total_installation_unit_after_discount = $total_installation_unit_price - ($total_installation_unit_price * (floatval($discount_installation) / 100));
                            $total_installation_selling_price_after_discount = $total_installation_selling_price - ($total_installation_selling_price * (floatval($discount_installation) / 100));
                            $installation_gross_margin = Calculation::calculateGrossMargin($total_installation_selling_price_after_discount, $total_installation_unit_after_discount);

                            $total_price_list_per_product_after_discount = $total_price_list_per_product - ($total_price_list_per_product * (floatval($discount) / 100));

                            QuotationItems::create([
                                'quotation_revision_id' => $latest_quotation_revision->id,
                                'inventory_id' => $item['inventory_id'],
                                'qty' => $item['qty'],
                                'discount' => $discount,
                                'discount_installation' => $discount_installation,
                                'dn_1' => $item['dn_1'],
                                'dn_2' => $item['dn_2'],
                                'total_price_per_product' => strval($total_product_cost),
                                'total_price_per_product_after_discount' => strval($total_price_per_product_after_discount),
                                'total_price_list_per_product' => strval($total_price_list_per_product),
                                'total_price_list_per_product_after_discount' => strval($total_price_list_per_product_after_discount),
                                'unit_installation_price_after_discount' => strval($total_installation_unit_after_discount),
                                'total_installation_price' => strval($total_installation_selling_price),
                                'total_installation_price_after_discount' => strval($total_installation_selling_price_after_discount),
                                'installation_gross_margin' => $installation_gross_margin
                            ]);
                        }
                    }
                }

                $new_stack_quotation_bom->update([
                    'total_price' => strval($total_inventory_price)
                ]);

                // Recalculate the total price for the Quotation
                if ($check_quotation_items && $quotation_stack->is_used_for_quotation == 1) {
                    $total_price = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($item) => (float)$item->total_price_per_product);
                    $total_price_after_discount = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($i) => (float)$i->total_price_per_product_after_discount);
                    $total_price_list = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($item) => (float)$item->total_price_list_per_product);
                    $total_price_list_after_discount = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($i) => (float)$i->total_price_list_per_product_after_discount);
                    $total_installation_price_after_discount = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($i) => (float)$i->total_installation_price_after_discount);
                    $total_installation_price = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($item) => (float)$item->total_installation_price);
                    $total_unit_installation_price_after_discount = QuotationItems::where('quotation_revision_id', $latest_quotation_revision->id)
                        ->get()
                        ->sum(fn($item) => (float)$item->unit_installation_price_after_discount);

                    $total_addon_cost = floatval($latest_quotation_revision->preliminaries_cost) + floatval($latest_quotation_revision->supervision_cost) + floatval($latest_quotation_revision->test_commisioning_cost);

                    $grand_total_cost = $total_price_list_after_discount + $total_unit_installation_price_after_discount + $total_addon_cost;
                    $grand_total_selling_price = $total_price_after_discount + $total_installation_price_after_discount + floatval($latest_quotation_revision->total_installation_addon_price_after_discount);
                    $grand_total_gross_margin = Calculation::calculateGrossMargin($grand_total_selling_price, $grand_total_cost);

                    // Update the Quotation table
                    if ($latest_quotation_revision->tax != '0') {
                        $tax_price = floatval($grand_total_selling_price) * (floatval($latest_quotation_revision->tax) / 100);
                        $total_price_after_tax = floatval($grand_total_selling_price) + $tax_price;
                        $latest_quotation_revision->tax_price = strval($tax_price);
                        $latest_quotation_revision->total_price_after_tax = strval($total_price_after_tax);
                    } else {
                        $latest_quotation_revision->total_price_after_tax = strval($grand_total_selling_price);
                    }

                    $latest_quotation_revision->total_price = (string)$total_price;
                    $latest_quotation_revision->total_price_after_discount = (string)$total_price_after_discount;
                    $latest_quotation_revision->total_price_list = (string)$total_price_list;
                    $latest_quotation_revision->total_price_list_after_discount = (string)$total_price_list_after_discount;
                    $latest_quotation_revision->total_installation_price_after_discount = strval($total_installation_price_after_discount);
                    $latest_quotation_revision->total_installation_price = strval($total_installation_price);
                    $latest_quotation_revision->grand_total_cost = strval($grand_total_cost);
                    $latest_quotation_revision->grand_total_selling_price = strval($grand_total_selling_price);
                    $latest_quotation_revision->grand_total_selling_price = $grand_total_gross_margin;
                    $latest_quotation_revision->save();
                }

                $createLog = $this->createQuotationRevisionLog($quotation->id, $latest_quotation_revision->revision, 7, $quotation->quotation_no, '', '', $quotation_stack->name);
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

    public function createQuotationLog(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'quotation_id' => 'required|exists:quotation,id',
            'type' => 'required|string|in:excel,pdf',
            'document_type' => 'required|string|in:quotation,rab',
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

        $quotation = Quotation::where('id', $request->quotation_id)->first();
        $latestQuotationRevision = QuotationRevision::where('quotation_id', $quotation->id)
            ->orderBy('created_at', 'desc')
            ->first();

        if ($quotation) {
            if ($request->type == 'excel') {
                if ($request->document_type == 'quotation') {
                    $createLog = $this->createQuotationRevisionLog($request->quotation_id, $latestQuotationRevision->revision, 8, $quotation->quotation_no, '', '', '');
                } else {
                    $createLog = $this->createQuotationRevisionLog($request->quotation_id, $latestQuotationRevision->revision, 10, $quotation->quotation_no, '', '', '');
                }
            } else {
                if ($request->document_type == 'quotation') {
                    $createLog = $this->createQuotationRevisionLog($request->quotation_id, $latestQuotationRevision->revision, 9, $quotation->quotation_no, '', '', '');
                } else {
                    $createLog = $this->createQuotationRevisionLog($request->quotation_id, $latestQuotationRevision->revision, 11, $quotation->quotation_no, '', '', '');
                }
            }

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully generate export log.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Cannot find quotation.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }
    }

    public function convertQuotationToPdf(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'file' => 'required|mimes:xls,xlsx',
            'type' => 'required|in:quotation,rab,quotationdetail'
        ]);

        if ($validator->fails()) {
            return response()->json([
                'data' => '',
                'meta' => [
                    'message' => $validator->errors()->all()[0],
                    'status_code' => Response::HTTP_BAD_REQUEST,
                ],
            ], Response::HTTP_BAD_REQUEST);
        }

        $uploadedFile = $request->file('file');
        // Load Excel File
        $filePath = $uploadedFile->getPathname();
        $spreadsheet = IOFactory::load($filePath);
        $sheet = $spreadsheet->getActiveSheet();

        // Scale to 53% using PhpSpreadsheet page setup
        $sheet->getPageSetup()->setScale(53);
        $sheet->getPageSetup()->setPaperSize(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::PAPERSIZE_A4);
        $sheet->getPageSetup()->setFitToWidth(1);
        $sheet->getPageSetup()->setFitToHeight(1);

        // Convert Excel to HTML
        $htmlWriter = IOFactory::createWriter($spreadsheet, 'Html');
        ob_start();
        $htmlWriter->save('php://output');
        $htmlContent = ob_get_clean();

        $dom = new DOMDocument();
        @$dom->loadHTML($htmlContent, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);

        // Get all <img> elements
        $images = $dom->getElementsByTagName('img');

        // Get all <tr> elements
        $rows = $dom->getElementsByTagName('tr');

        $firstPageRows = [];
        $pageCount = 0;
        $row67Found = false;
        $row67 = null;

        foreach ($images as $index => $img) {
            if ($img instanceof DOMElement) { // Ensure it's a valid DOM element
                if ($index === 0) {
                    $img->setAttribute('class', 'logo-small'); // First image
                } elseif ($index === 1) {
                    $img->setAttribute('class', 'logo-large'); // Second image
                }
            }
        }

        if ($request->type == 'quotationdetail') {
            // Find row67 and store first rows to copy
            foreach ($rows as $row) {
                if ($row instanceof DOMElement) {
                    $rowClass = $row->getAttribute('class');
                    // Strictly match row1 to row8 only
                    if (preg_match('/^row[0-8]$/', $rowClass)) {
                        $clonedRow = $row->cloneNode(true);

                        // If it's row8, clear text inside <td> elements
                        if ($rowClass === 'row8') {
                            foreach ($clonedRow->getElementsByTagName('td') as $td) {
                                $td->nodeValue = ''; // Clear text but keep structure
                            }
                        }
                        if ($rowClass === 'row0') {
                            foreach ($clonedRow->getElementsByTagName('td') as $td) {
                                $td->nodeValue = ''; // Clear text but keep structure
                            }
                        }

                        $firstPageRows[] = $clonedRow;
                    }

                    // Detect row67
                    if ($rowClass === 'row67') {
                        $row67Found = true;
                        $row67 = $row;
                        break; // Stop loop since we found row67
                    }
                }
            }

            // Insert copied rows before row67
            if ($row67Found && !empty($firstPageRows)) {
                foreach ($firstPageRows as $newRow) {
                    $row67->parentNode->insertBefore($newRow, $row67);
                }
            }

            foreach ($rows as $row) {
                if ($row instanceof DOMElement) {
                    $rowClass = $row->getAttribute('class');

                    if ($rowClass === 'row66') {
                        $row->parentNode->removeChild($row);
                        break; // Skip further processing for row66
                    }
                }
            }
        } elseif ($request->type == 'rab') {
        }

        // Save modified HTML
        $htmlContent = $dom->saveHTML();
        Log::info($htmlContent);
        // Adjust HTML for better PDF layout
        $fontPath = public_path('fonts/');

        $styledHtml = "
        <html>
        <head>
            <style>
                @font-face {
                font-family: 'Arial';
                src: url('{$fontPath}arial.ttf') format('truetype');
                font-weight: normal;
                font-style: normal;
                }
                @font-face {
                font-family: 'Arial';
                src: url('{$fontPath}G_ari_bd.TTF') format('truetype');
                font-weight: bold;
                }
                @font-face {
                font-family: 'Arial';
                src: url('{$fontPath}G_ari_i.TTF') format('truetype');
                font-style: italic;
                }
                body {
                    font-family: 'Arial', sans-serif;
                    margin: 0;
                    font-size: 50px !important;
                }
                table {
                    width: 100%;
                    border-collapse: collapse;
                    page-break-inside: auto;
                    font-size: 50px !important;
                }
                th, td {
                    padding-top: 3px !important;
                    padding-bottom: 3px !important;
                    padding-left: 5px !important;
                    padding-right: 5px !important;
                    text-align: left;
                    page-break-inside: avoid;
                }
                .logo-small {
                    margin-left: 15px !important;
                    width: 313px !important;
                    height: 196px !important
                }
                .logo-large {
                    margin-left: 80px !important;
                    width: 600px !important;
                    height: 210px !important;
                }
                img {
                    margin-top: -15px !important;
                    margin-bottom: 5px !important;
                    display: block !important;
                }

                tr {
                    page-break-inside: avoid;
                }

                @media print {
                    table {
                        page-break-after: auto;
                    }
                    tr {
                        page-break-inside: avoid;
                    }
                    td {
                        page-break-inside: avoid;
                    }
                }
            </style>
        </head>
        <body>
            <div style='transform: scale(0.5); transform-origin: top left; padding-right: 15px; width: 200%; height: 98vh; font-size: 50px !important;'>
                $htmlContent
            </div>
        </body>
        </html>";

        // Log::info($styledHtml);
        // Generate PDF
        if ($request->type == 'rab') {
            $pdfContent = SnappyPdf::loadHTML($styledHtml)
                ->setPaper('A4', 'portrait')
                ->setOption('disable-smart-shrinking', true)
                ->setOption('enable-local-file-access', true)
                ->setOption('margin-top', 7)
                ->setOption('margin-bottom', 7)
                ->setOption('margin-left', 8)
                ->setOption('margin-right', 0)
                ->setOption('encoding', 'UTF-8')
                ->setOption('no-outline', true)
                ->setOption('minimum-font-size', 21)
                ->setOption('disable-external-links', true)
                ->setOption('disable-internal-links', true);

            $pdfContent = base64_encode($pdfContent->output());

            return response()->json(['pdfBlob' => 'data:application/pdf;base64,' . $pdfContent]);

        } else {
            $pdfContent = SnappyPdf::loadHTML($styledHtml)
                ->setPaper('A4', 'portrait')
                ->setOption('disable-smart-shrinking', true)
                ->setOption('enable-local-file-access', true)
                ->setOption('margin-top', 7)
                ->setOption('margin-bottom', 7)
                ->setOption('margin-left', 5)
                ->setOption('margin-right', 5)
                ->setOption('encoding', 'UTF-8')
                ->setOption('no-outline', true)
                ->setOption('minimum-font-size', 21)
                ->setOption('disable-external-links', true)
                ->setOption('disable-internal-links', true);

            $pdfContent = base64_encode($pdfContent->output());

            return response()->json(['pdfBlob' => 'data:application/pdf;base64,' . $pdfContent]);
        }
    }

    public function createQuotationRevisionLog($quotation_id, $revision, $choose, $quotation_no, $project, $revision_new, $stack)
    {
        switch ($choose) {
            case 1:
                $message = 'Successfully created quotation ' . $quotation_no . ' for project ' . $project . '.';
                break;

            case 2:
                $message = 'Created quotation total document for ' . $quotation_no . '.';
                break;

            case 3:
                $message = 'Published quotation ' . $quotation_no . '.';
                break;

            case 4:
                $message = 'Edit on quotation ' . $quotation_no . '.';
                break;

            case 5:
                $message = 'Revised on quotation ' . $quotation_no . ' from ' . $revision . ' to ' . $revision_new;
                break;

            case 6:
                $message = 'Make stack edit on Quotation ' . $quotation_no . ' in stack ' . $stack . '.';
                break;

            case 7:
                $message = 'Revised stack ' . $stack . ' on quotation ' . $quotation_no . '.';
                break;

            case 8:
                $message = 'Generate Quotation Excel file on quotation ' . $quotation_no . '.';
                break;

            case 9:
                $message = 'Generate Quotation Pdf file on quotation ' . $quotation_no . '.';
                break;

            case 10:
                $message = 'Generate RAB Excel file on quotation ' . $quotation_no . '.';
                break;

            case 11:
                $message = 'Generate RAB Pdf file on quotation ' . $quotation_no . '.';
                break;

            default:
                // Default case if the message doesn't match any predefined value
                break;
        }

        QuotationRevisionLog::create([
            'quotation_id' => $quotation_id,
            'quotation_revision' => $revision,
            'employee_id' => $this->user->id,
            'message' => $message,
            'date' => now()
        ]);
    }
}
