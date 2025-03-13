<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Helpers\Calculation;
use App\Models\AssemblyAdditionalItems;
use App\Models\AssemblyInventory;
use App\Models\AssemblyItems;
use App\Models\AssemblyPIC;
use App\Models\BillingAddress;
use App\Models\InventoryInstallation;
use App\Models\InventoryItemMapping;
use App\Models\InventoryPhotos;
use App\Models\InventoryPIC;
use App\Models\InventorySubCategory;
use App\Models\Manufacture;
use App\Models\POAdditionalItems;
use App\Models\POBillingPIC;
use App\Models\POInventory;
use App\Models\POInventoryPIC;
use App\Models\POItems;
use App\Models\POLogs;
use App\Models\POShippingPIC;
use App\Models\QuotationItems;
use App\Models\QuotationStackItems;
use App\Models\SupplierProductMapping;
use App\Models\UnitOfReport;
use App\Models\Warehouse;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

class InventoryController extends Controller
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

    public function createUnit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:unit_of_measurement,name',
            'measurement' => 'required|string',
            'unit' => 'nullable|string',
            'description' => 'nullable|string'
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

        $createUnit = Unit::create([
            'name' => $request->name,
            'measurement' => $request->measurement,
            'unit' => $request->unit,
            'description' => $request->description
        ]);

        if ($createUnit) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create unit.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create unit.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updateUnit(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:unit_of_measurement,id',
            'measurement' => [
                'required',
                'string'
            ],
            'name' => [
                'required',
                'string',
                Rule::unique('unit_of_measurement', 'name')->ignore($request->id)
            ],
            'unit' => 'nullable|string',
            'description' => 'nullable|string'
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

        $unit = Unit::where('id', $request->id)->first();
        $unit->measurement = $request->measurement;
        $unit->name = $request->name;
        $unit->unit = $request->unit;
        $unit->description = $request->description;
        $unit->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update unit.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteUnit(Request $request)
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

        $check = Inventory::where('unit_id', $request->id)->first();
        $check_assembly = AssemblyAdditionalItems::where('unit_id', $request->id)->first();
        $check_po = POAdditionalItems::where('unit_id', $request->id)->first();

        if ($check || $check_assembly || $check_po) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete unit of measurement. Unit is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = Unit::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete unit of measurement.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function getUnits()
    {
        $units = Unit::orderBy('name', 'asc')->get();

        $response = [
            'data' => $units,
            'meta' => [
                'message' => 'Successfully get units.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createUnitOfReport(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string',
            'description' => 'required|string',
            'code' => 'required|string|unique:unit_of_report,code',
            'value' => 'required|string',
            'unit_of_measurement_id' => 'required|exists:unit_of_measurement,id',
            'dimension' => 'required|in:default,multiple,divide'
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
            $createUnit = UnitOfReport::create([
                'name' => $request->name,
                'code' => $request->code,
                'value' => $request->value,
                'description' => $request->description,
                'unit_of_measurement_id' => $request->unit_of_measurement_id,
                'dimension' => $request->dimension
            ]);

            if ($createUnit) {
                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully create unit of report.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create create unit of report.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updateUnitOfReport(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:unit_of_report,id',
            'code' => [
                'required',
                'string',
                Rule::unique('unit_of_report', 'code')->ignore($request->id)
            ],
            'name' => 'required|string',
            'description' => 'required|string',
            'value' => 'required|string',
            'unit_of_measurement_id' => 'required|exists:unit_of_measurement,id',
            'dimension' => 'required|in:default,multiple,divide'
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

        $unit = UnitOfReport::where('id', $request->id)->first();
        $unit->code = $request->code;
        $unit->name = $request->name;
        $unit->value = $request->value;
        $unit->description = $request->description;
        $unit->unit_of_measurement_id = $request->unit_of_measurement_id;
        $unit->dimension = $request->dimension;
        $unit->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update unit of report.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteUnitOfReport(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:unit_of_report,id'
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

        $check = Inventory::where('unit_report_id', $request->id)->first();

        if ($check) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete unit of report. Unit is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = UnitOfReport::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete unit of report.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function getUnitOfReport()
    {
        $units = UnitOfReport::with(['unit'])->orderBy('code', 'asc')->get();

        $response = [
            'data' => $units,
            'meta' => [
                'message' => 'Successfully get unit of report.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getUnitOfReportByMeasurement($id)
    {
        $units = UnitOfReport::where('unit_of_measurement_id', $id)
            ->with(['unit'])->orderBy('code', 'asc')->get();

        $response = [
            'data' => $units,
            'meta' => [
                'message' => 'Successfully get unit of report by measurement.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createProductCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:product_category,name',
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

        $category = ProductCategory::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($category) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create product category.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create product category.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getProductCategory()
    {
        $categories = ProductCategory::orderBy('name', 'asc')->get();

        $response = [
            'data' => $categories,
            'meta' => [
                'message' => 'Successfully get product categories.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteProductCategory(Request $request)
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

        $productCategory = ProductCategory::where('id', $request->id)->first();

        if ($productCategory) {
            //Check inventory using this product category
            $checkInventory = Inventory::where('product_category_id', $productCategory->id)->first();

            if ($checkInventory) {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Failed to remove product category. This category is in use.',
                        'status_code' => Response::HTTP_BAD_REQUEST
                    ]
                ];
                return response()->json($response, Response::HTTP_BAD_REQUEST);
            } else {
                $productCategory->delete();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully remove product category.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Product category not found.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function createInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'code' => 'required|string|unique:inventory,code',
            'description' => 'required|string',
            'alias' => 'required|string',
            'unit_id' => 'required|exists:unit_of_measurement,id',
            'unit_report_id' => 'nullable',
            'supplier_product_id' => 'required|exists:supplier_product,id',
            'sub_category_id' => 'required|exists:sub_category,id',
            'manufacture_id' => 'required|exists:manufacturer,id',
            'price_list' => 'required',
            'tax' => 'nullable|string',
            'inventory_source' => 'required|in:local,import',
            'hs_code' => 'nullable|string',
            'status' => 'required|boolean',
            'attachment' => 'required|file|max:10240',
            'inventory_items' => 'required',
            'inventory_items.*.supplier_id' => [
                'required_with:inventory_items',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $supplier_ids = array_column($request->inventory_items, 'supplier_id');
                    if (count(array_filter($supplier_ids)) !== count(array_unique(array_filter($supplier_ids)))) {
                        $fail('The ' . $attribute . ' has select duplicate supplier.');
                    }
                }
            ],
            'inventory_items.*.discount_1' => 'required_with:inventory_items|string',
            'inventory_items.*.discount_type_1' => 'required_with:inventory_items|in:percent,price',
            'inventory_items.*.discount_2' => 'required_with:inventory_items|string',
            'inventory_items.*.discount_type_2' => 'required_with:inventory_items|in:percent,price',
            'inventory_items.*.price_factor' => 'required_with:inventory_items|string',
            'inventory_items.*.is_default' => 'required_with:inventory_items|boolean',
            'i_unit_inch_qty' => 'nullable|string',
            'i_price' => 'required|string',
            'i_price_type' => 'required|in:percent,price',
            'i_price_factor' => 'required|string',
            'is_assembly' => 'required|boolean'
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

        $validate_inventory_items_new = json_decode($request->input('inventory_items'), true);

        $invalidItems = collect($validate_inventory_items_new)
            ->filter(fn($item) => floatval($item['price_factor']) < 2)
            ->all();

        if (!empty($invalidItems)) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Item price factor must be at least 2',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $v_i_price_factor = floatval($request->i_price_factor);
        if ($v_i_price_factor < 2) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Installation price factor must be at least 2',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $code = $request->code;
        $duplicate_inventory = Inventory::where('code', $code)->first();
        if ($duplicate_inventory) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Duplicate Part Number Found.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $alias = $request->alias;
        $duplicate_inventory_alias = Inventory::where('alias', $alias)->first();
        if ($duplicate_inventory_alias) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Duplicate Alias Found.',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        DB::beginTransaction();

        try {
            $assembly_id = null;
            if ($request->is_assembly) {
                $assembly = AssemblyInventory::where('no_ref', $request->code)->first();
                if (!$assembly) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'No assembly inventory matched with the Inventory part number',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                } else {
                    $assembly_id = $assembly->id;
                }
            }

            //Store attachment to S3
            if ($request->hasFile('attachment')) {
                $attachment = $request->file('attachment');
                if ($attachment->isValid()) {
                    $fileName = $attachment->getClientOriginalName();
                    $path = $attachment->storeAs(
                        "inventories/{$request->code}/attachment",
                        $fileName,
                        's3'
                    );
                } else {
                    Log::error('Invalid supplier attachment:', ['file' => $attachment]);
                }
            }

            //Add inventory
            $createInventory = new Inventory();
            $createInventory->code = $request->code;
            $createInventory->description = $request->description;
            $createInventory->alias = $request->alias;
            $createInventory->sub_category_id = $request->sub_category_id;
            $createInventory->manufacture_id = $request->manufacture_id;
            $createInventory->unit_id = $request->unit_id;
            if ($request->unit_report_id == null || $request->unit_report_id == '' || $request->unit_report_id == 'null') {
                $createInventory->unit_report_id = null;
            } else {
                $createInventory->unit_report_id = $request->unit_report_id;
            }
            $createInventory->supplier_product_id = $request->supplier_product_id;
            $createInventory->tax = $request->tax;
            $createInventory->inventory_source = $request->inventory_source;
            $createInventory->price_list = $request->price_list;
            $createInventory->hs_code = $request->hs_code;
            $createInventory->attachment_path = $path;
            $createInventory->status = $request->status;
            $createInventory->is_assembly = $request->is_assembly;
            $createInventory->assembly_id = $assembly_id;
            $createInventory->save();

            $inventory_items = json_decode($request->input('inventory_items'), true);

            foreach ($inventory_items as $item) {
                $selling_price = 0;
                $discount_1 = $item['discount_1'];
                $discount_2 = $item['discount_2'];

                if ($discount_1 != '0' && $item['discount_type_1'] == 'percent') {
                    $product_cost_1 = Calculation::calculateProductCostAfterDiscount(floatval($request->price_list), floatval($discount_1));
                } elseif ($discount_1 != '0' && $item['discount_type_1'] == 'price') {
                    $product_cost_1 = Calculation::calculateProductCostAfterDiscountPrice(floatval($request->price_list), floatval($discount_1));
                } else {
                    $product_cost_1 = $request->price_list;
                }

                if ($discount_2 != '0' && $item['discount_type_2'] == 'percent') {
                    $product_cost_2 = Calculation::calculateProductCostAfterDiscount(floatval($product_cost_1), floatval($discount_2));
                } elseif ($discount_2 != '0' && $item['discount_type_2'] == 'price') {
                    $product_cost_2 = Calculation::calculateProductCostAfterDiscountPrice(floatval($product_cost_1), floatval($discount_2));
                } else {
                    $product_cost_2 = $product_cost_1;
                }

                if ($item['price_factor'] == '0') {
                    $selling_price = floatval($product_cost_2);
                } else {
                    $selling_price = floatval($product_cost_2) * floatval($item['price_factor']);
                }

                $gross_margin = Calculation::calculateGrossMargin($selling_price, floatval($product_cost_2));

                $create_item = InventoryItemMapping::create([
                    'inventory_id' => $createInventory->id,
                    'supplier_id' => $item['supplier_id'],
                    'discount_1' => $item['discount_1'],
                    'discount_type_1' => $item['discount_type_1'],
                    'product_cost_1' => $product_cost_1,
                    'discount_2' => $item['discount_2'],
                    'discount_type_2' => $item['discount_type_2'],
                    'product_cost_2' => $product_cost_2,
                    'price_factor' => $item['price_factor'],
                    'qty' => 0,
                    'selling_price' => strval($selling_price),
                    'gross_margin' => $gross_margin,
                    'is_default' => $item['is_default']
                ]);
            }

            //Installation Calculation
            $i_price_per_unit = 0;
            $i_selling_price = 0;
            $i_gross_margin = 0;

            if ($request->i_price_type == 'price') {
                $i_price_per_unit = floatval($request->i_unit_inch_qty) * floatval($request->i_price);

                if ($request->i_price_factor == '0') {
                    $i_selling_price = $i_price_per_unit;
                } else {
                    $i_selling_price = $i_price_per_unit * floatval($request->i_price_factor);
                }

                $i_gross_margin = Calculation::calculateGrossMargin($i_selling_price, $i_price_per_unit);
            } else {
                $inventory_item_price = InventoryItemMapping::where(['inventory_id' => $createInventory->id, 'is_default' => 1])->value('selling_price');
                $i_percent = floatval($request->i_price) / 100;
                $i_price_per_unit = $i_percent * floatval($inventory_item_price);

                if ($request->i_price_factor == '0') {
                    $i_selling_price = $i_price_per_unit;
                } else {
                    $i_selling_price = $i_price_per_unit * floatval($request->i_price_factor);
                }

                $i_gross_margin = Calculation::calculateGrossMargin($i_selling_price, $i_price_per_unit);
            }

            $installation = InventoryInstallation::create([
                'inventory_id' => $createInventory->id,
                'unit_inch_qty' => $request->input('i_unit_inch_qty') ?? null,
                'price' => $request->i_price,
                'price_type' => $request->i_price_type,
                'price_per_unit' => strval($i_price_per_unit),
                'price_factor' => $request->i_price_factor,
                'selling_price' => strval($i_selling_price),
                'gross_margin' => strval($i_gross_margin)
            ]);

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Inventory added successfully.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to add inventory : " . $e);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to add inventory.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getInventory(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $inventory = Inventory::with([
            'unit',
            'inventory_items',
            'unit_report',
            'supplierProduct',
            'manufacture',
            'sub_category',
            'inventoryInstallation',
            'assembly.pic.employee',
            'assembly.assembly_items.inventory',
            'assembly.assembly_items.assemblyInventory',
            'assembly.assembly_additional_items'
        ])
            ->orderBy('updated_at', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $inventory->map(function ($inventory) {

            $inventory_items = $inventory->inventory_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'inventory_id' => $item->inventory_id,
                    'supplier' =>  $item->supplier,
                    'discount_1' =>  $item->discount_1,
                    'discount_type_1' =>  $item->discount_type_1,
                    'product_cost_1' =>  $item->product_cost_1,
                    'discount_2' =>  $item->discount_2,
                    'discount_type_2' =>  $item->discount_type_2,
                    'product_cost_2' =>  $item->product_cost_2,
                    'price_factor' =>  $item->price_factor,
                    'qty' =>  $item->qty,
                    'selling_price' =>  $item->selling_price,
                    'gross_margin' =>  number_format($item->gross_margin, 2),
                    'is_default' =>  $item->is_default,
                ];
            });

            $total_qty = $inventory->inventory_items->sum('qty');

            $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
            $default_selling_price = $default_item ? $default_item->selling_price : null;
            $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
            $default_gross_margin = $default_item ? $default_item->gross_margin : null;

            $attachment = [
                'id' => null,
                'attachment_path' => $inventory->attachment_path,
                'type' => null,
                'file_name' => basename($inventory->attachment_path),
                'file_url' => Storage::disk('s3')->url($inventory->attachment_path),
            ];

            $assemblyDetails = null;

            if ($inventory->assembly) {
                $assemblyDetails = [
                    'id' => $inventory->assembly->id,
                    'no_ref' => $inventory->assembly->no_ref,
                    'date' => $inventory->assembly->date,
                    'description' => $inventory->assembly->description,
                    'qty' => $inventory->assembly->qty,
                    'total_price' => $inventory->assembly->total_price,
                    'total_price_per_assembly' => $inventory->assembly->total_price_per_assembly,
                    'total_inventory_price_per_assembly' => $inventory->assembly->total_inventory_price_per_assembly,
                    'total_inventory_price' => $inventory->assembly->total_inventory_price,
                    'total_additional_items_price' => $inventory->assembly->total_additional_items_price,
                    'status' => $inventory->assembly->status,
                    'pic' => $inventory->assembly->pic->map(function ($pic) {
                        return [
                            'pic_id' => $pic->pic_id,
                            'is_pic_internal' => $pic->is_pic_internal,
                            'name' => $pic->employee->name ?? '-',
                        ];
                    }),
                    'assembly_inventory_items' => $inventory->assembly->assembly_items->map(function ($item) {
                        $raw_material_inventory = $item->type === 'inventory' ? [
                            'id' => $item->inventory->id,
                            'inventory' => [
                                'id' => $item->inventory->inventory->id,
                                'code' => $item->inventory->inventory->code,
                                'alias' => $item->inventory->inventory->alias,
                                'description' => $item->inventory->inventory->description,
                                'unit' => $item->inventory->inventory->unit,
                                'unit_report' => $item->inventory->inventory->unit_report,
                                'supplier_product' => $item->inventory->inventory->supplierProduct,
                                'sub_category' => $item->inventory->inventory->sub_category,
                                'manufacturer' => $item->inventory->inventory->manufacturer,
                                'price_list' => $item->inventory->inventory->price_list,
                                'tax' => $item->inventory->inventory->tax,
                                'inventory_source' => $item->inventory->inventory->inventory_source,
                                'hs_code' => $item->inventory->inventory->hs_code,
                                'status' => $item->inventory->inventory->status,
                            ],
                            'supplier' => $item->inventory->supplier,
                            'discount_1' => $item->inventory->discount_1,
                            'discount_type_1' => $item->inventory->discount_type_1,
                            'product_cost_1' => $item->inventory->product_cost_1,
                            'discount_2' => $item->inventory->discount_2,
                            'discount_type_2' => $item->inventory->discount_type_2,
                            'product_cost_2' => $item->inventory->product_cost_2,
                            'price_factor' => $item->inventory->price_factor,
                            'qty' => $item->inventory->qty,
                            'selling_price' => $item->inventory->selling_price,
                        ] : null;

                        return [
                            'raw_material_inventory' => $raw_material_inventory,
                            'raw_material_assembly' => $item->assemblyInventory ?? null,
                            'qty' => $item->qty,
                            'total_qty' => $item->total_qty,
                            'type' => $item->type,
                            'each_product_cost' => $item->each_product_cost,
                            'total_product_cost' => $item->total_product_cost,
                        ];
                    }),
                    'assembly_additional_items' => $inventory->assembly->assembly_additional_items->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'product_description' => $item->product_description,
                            'qty' => $item->qty,
                            'unit' => $item->unit,
                            'price_list' => $item->price_list,
                            'discount_type' => $item->discount_type,
                            'discount' => $item->discount,
                            'total_product_cost' => $item->total_product_cost,
                        ];
                    }),
                ];
            }

            return [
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
                'attachment' => $attachment,
                'status' => $inventory->status,
                'is_assembly' => $inventory->is_assembly,
                'assembly' =>  $assemblyDetails,
                'total_qty' => $total_qty,
                'default_selling_price' => $default_selling_price,
                'default_product_cost_2' => $default_product_cost_2,
                'default_gross_margin' => number_format($default_gross_margin, 2),
                'inventory_installation' => $inventory->inventoryInstallation,
                'inventory_items' => $inventory_items
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $inventory->currentPage(),
                'per_page' => $inventory->perPage(),
                'total' => $inventory->total(),
                'last_page' => $inventory->lastPage(),
            ],
            'meta' => [
                'message' => 'Inventories data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:inventory,id'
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

        $inventoryId = $request->id;

        // Check if this inventory is used in a PO and Assembly through InventoryItemMapping
        $existsInPO = POItems::whereHas('inventory', function ($query) use ($inventoryId) {
            $query->where('inventory_id', $inventoryId);
        })->exists();

        $existsInAssembly = AssemblyItems::whereHas('inventory', function ($query) use ($inventoryId) {
            $query->where('inventory_id', $inventoryId);
        })->exists();

        $existsInQuotationItems = QuotationItems::whereHas('inventory', function ($query) use ($inventoryId) {
            $query->where('inventory_id', $inventoryId);
        })->exists();

        $existsInStackItems = QuotationStackItems::whereHas('inventory', function ($query) use ($inventoryId) {
            $query->where('inventory_id', $inventoryId);
        })->exists();

        if ($existsInPO || $existsInAssembly || $existsInQuotationItems || $existsInStackItems) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete inventory. Inventory is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $invent = Inventory::where('id', $request->id)->first();
            $delete_invent_mapping = InventoryItemMapping::where('inventory_id', $request->id)->delete();
            $delete_invent_installation = InventoryInstallation::where('inventory_id', $request->id)->delete();
            $invent->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete inventory.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function updateInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'description' => 'required|string',
            'alias' => 'required|string',
            'unit_id' => 'required|exists:unit_of_measurement,id',
            'unit_report_id' => 'nullable',
            'supplier_product_id' => 'required|exists:supplier_product,id',
            'sub_category_id' => 'required|exists:sub_category,id',
            'manufacture_id' => 'required|exists:manufacturer,id',
            'price_list' => 'required',
            'tax' => 'nullable|string',
            'inventory_source' => 'required|in:local,import',
            'hs_code' => 'nullable|string',
            'status' => 'required|boolean',
            'attachment_new' => 'nullable|file|max:10240',
            'inventory_items_new' => 'required',
            'inventory_items_new.*.id' => 'nullable',
            'inventory_items_new.*.supplier_id' => [
                'required_with:inventory_items_new',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $supplier_ids = array_column($request->inventory_items_new, 'supplier_id');
                    if (count(array_filter($supplier_ids)) !== count(array_unique(array_filter($supplier_ids)))) {
                        $fail('The ' . $attribute . ' has select duplicate supplier.');
                    }
                }
            ],
            'inventory_items_new.*.discount_1' => 'required_with:inventory_items_new|string',
            'inventory_items_new.*.discount_type_1' => 'required_with:inventory_items_new|in:percent,price',
            'inventory_items_new.*.discount_2' => 'required_with:inventory_items_new|string',
            'inventory_items_new.*.discount_type_2' => 'required_with:inventory_items_new|in:percent,price',
            'inventory_items_new.*.price_factor' => 'required_with:inventory_items_new|string',
            'inventory_items_new.*.is_default' => 'required_with:inventory_items_new|boolean',
            'inventory_items_new.*.qty' => 'required_with:inventory_items_new|string',
            'inventory_items_delete_ids' => 'nullable',
            'i_unit_inch_qty' => 'nullable|string',
            'i_price' => 'required|string',
            'i_price_type' => 'required|in:percent,price',
            'i_price_factor' => 'required|string',
            'is_assembly' => 'required|boolean'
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

        $validate_inventory_items_new = json_decode($request->input('inventory_items_new'), true);

        $invalidItems = collect($validate_inventory_items_new)
            ->filter(fn($item) => floatval($item['price_factor']) < 2)
            ->all();

        if (!empty($invalidItems)) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Item price factor must be at least 2',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $v_i_price_factor = floatval($request->i_price_factor);
        if ($v_i_price_factor < 2) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Installation price factor must be at least 2',
                    'status_code' => Response::HTTP_BAD_REQUEST
                ]
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        DB::beginTransaction();

        try {
            $inventory = Inventory::where('id', $request->id)->first();

            $assembly_id = null;

            if ($request->is_assembly) {
                $assembly = AssemblyInventory::where('no_ref', $request->code)->first();
                if (!$assembly) {
                    $response = [
                        'data' => '',
                        'meta' => [
                            'message' => 'No assembly inventory matched with the Inventory part number',
                            'status_code' => Response::HTTP_BAD_REQUEST
                        ]
                    ];
                    return response()->json($response, Response::HTTP_BAD_REQUEST);
                } else {
                    $assembly_id = $assembly->id;
                }
            }

            $new_attachment = false;
            if ($request->hasFile('attachment_new')) {
                $remove_current_file = Storage::disk('s3')->delete($inventory->attachment_path);
                if ($remove_current_file) {
                    $attachment = $request->file('attachment_new');
                    if ($attachment->isValid()) {
                        $fileName = $attachment->getClientOriginalName();
                        $path = $attachment->storeAs(
                            "inventories/{$inventory->code}/attachment",
                            $fileName,
                            's3'
                        );
                        $new_attachment = true;
                    } else {
                        Log::error('Invalid supplier attachment:', ['file' => $attachment]);
                    }
                } else {
                    Log::error('Failed to delete attachment in update inventory');
                }
            }

            $inventory->alias = $request->alias;
            $inventory->description = $request->description;
            $inventory->unit_id = $request->unit_id;
            if ($request->unit_report_id == null || $request->unit_report_id == '' || $request->unit_report_id == 'null') {
                $inventory->unit_report_id = null;
            } else {
                $inventory->unit_report_id = $request->unit_report_id;
            }
            $inventory->supplier_product_id = $request->supplier_product_id;
            $inventory->sub_category_id = $request->sub_category_id;
            $inventory->manufacture_id = $request->manufacture_id;
            $inventory->price_list = $request->price_list;
            $inventory->tax = $request->tax;
            $inventory->inventory_source = $request->inventory_source;
            $inventory->hs_code = $request->hs_code;
            if ($new_attachment) {
                $inventory->attachment_path = $path;
            }
            $inventory->status = $request->status;
            $inventory->is_assembly = $request->is_assembly;
            $inventory->assembly_id = $assembly_id;
            $inventory->save();

            if (isset($request->inventory_items_delete_ids) && !empty($request->inventory_items_delete_ids)) {
                foreach ($request->inventory_items_delete_ids as $id) {
                    $check = POItems::where('inventory_item_id', $id)->first();
                    if ($check) {
                        $response = [
                            'data' => '',
                            'meta' => [
                                'message' => 'Failed to edit inventory. Some removed items still in used in PO.',
                                'status_code' => Response::HTTP_BAD_REQUEST
                            ]
                        ];
                        return response()->json($response, Response::HTTP_BAD_REQUEST);
                    }
                }

                //If items cleared, remove it
                InventoryItemMapping::whereIn('id', $request->inventory_items_delete_ids)->delete();
            }

            $inventory_items_new = json_decode($request->input('inventory_items_new'), true);

            foreach ($inventory_items_new as $item) {
                $selling_price = 0;
                $discount_1 = $item['discount_1'];
                $discount_2 = $item['discount_2'];

                if ($discount_1 != '0' && $item['discount_type_1'] == 'percent') {
                    $product_cost_1 = Calculation::calculateProductCostAfterDiscount(floatval($request->price_list), floatval($discount_1));
                } elseif ($discount_1 != '0' && $item['discount_type_1'] == 'price') {
                    $product_cost_1 = Calculation::calculateProductCostAfterDiscountPrice(floatval($request->price_list), floatval($discount_1));
                } else {
                    $product_cost_1 = $request->price_list;
                }

                if ($discount_2 != '0' && $item['discount_type_2'] == 'percent') {
                    $product_cost_2 = Calculation::calculateProductCostAfterDiscount(floatval($product_cost_1), floatval($discount_2));
                } elseif ($discount_2 != '0' && $item['discount_type_2'] == 'price') {
                    $product_cost_2 = Calculation::calculateProductCostAfterDiscountPrice(floatval($product_cost_1), floatval($discount_2));
                } else {
                    $product_cost_2 = $product_cost_1;
                }

                if ($item['price_factor'] == '0') {
                    $selling_price = floatval($product_cost_2);
                } else {
                    $selling_price = floatval($product_cost_2) * floatval($item['price_factor']);
                }

                $gross_margin = Calculation::calculateGrossMargin($selling_price, floatval($product_cost_2));

                if ($item['id'] != null) {
                    $inventory_item = InventoryItemMapping::where('id', $item['id'])->first();
                    $inventory_item->supplier_id = $item['supplier_id'];
                    $inventory_item->discount_1 = $item['discount_1'];
                    $inventory_item->discount_type_1 = $item['discount_type_1'];
                    $inventory_item->product_cost_1 = $product_cost_1;
                    $inventory_item->discount_2 = $item['discount_2'];
                    $inventory_item->discount_type_2 = $item['discount_type_2'];
                    $inventory_item->product_cost_2 = $product_cost_2;
                    $inventory_item->price_factor = $item['price_factor'];
                    $inventory_item->qty = $item['qty'];
                    $inventory_item->selling_price = strval($selling_price);
                    $inventory_item->gross_margin = $gross_margin;
                    $inventory_item->is_default = $item['is_default'];
                    $inventory_item->save();
                } else {
                    $create_item = InventoryItemMapping::create([
                        'inventory_id' => $request->id,
                        'supplier_id' => $item['supplier_id'],
                        'discount_1' => $item['discount_1'],
                        'discount_type_1' => $item['discount_type_1'],
                        'product_cost_1' => $product_cost_1,
                        'discount_2' => $item['discount_2'],
                        'discount_type_2' => $item['discount_type_2'],
                        'product_cost_2' => $product_cost_2,
                        'price_factor' => $item['price_factor'],
                        'qty' => 0,
                        'selling_price' => strval($selling_price),
                        'gross_margin' => $gross_margin,
                        'is_default' => $item['is_default']
                    ]);
                }
            }

            //Installation Calculation
            $i_price_per_unit = 0;
            $i_selling_price = 0;
            $i_gross_margin = 0;

            if ($request->i_price_type == 'price') {
                $i_price_per_unit = floatval($request->i_unit_inch_qty) * floatval($request->i_price);

                if ($request->i_price_factor == '0') {
                    $i_selling_price = $i_price_per_unit;
                } else {
                    $i_selling_price = $i_price_per_unit * floatval($request->i_price_factor);
                }

                $i_gross_margin = Calculation::calculateGrossMargin($i_selling_price, $i_price_per_unit);
            } else {
                $inventory_item_price = InventoryItemMapping::where(['inventory_id' => $request->id, 'is_default' => 1])->value('selling_price');
                $i_percent = floatval($request->i_price) / 100;
                $i_price_per_unit = $i_percent * floatval($inventory_item_price);

                if ($request->i_price_factor == '0') {
                    $i_selling_price = $i_price_per_unit;
                } else {
                    $i_selling_price = $i_price_per_unit * floatval($request->i_price_factor);
                }

                $i_gross_margin = Calculation::calculateGrossMargin($i_selling_price, $i_price_per_unit);
            }

            $inventory_installation = InventoryInstallation::where('inventory_id', $request->id)->first();
            $inventory_installation->unit_inch_qty = $request->input('i_unit_inch_qty') ?? null;
            $inventory_installation->price = $request->i_price;
            $inventory_installation->price_type = $request->i_price_type;
            $inventory_installation->price_factor = $request->i_price_factor;
            $inventory_installation->price_per_unit = strval($i_price_per_unit);
            $inventory_installation->selling_price = strval($i_selling_price);
            $inventory_installation->gross_margin = strval($i_gross_margin);
            $inventory_installation->save();

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Inventory updated successfully.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to edit inventory : " . $e);
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to edit inventory.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function filterInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'nullable|boolean',
            'sort_by' => 'nullable|string|in:asc,desc',
            'supplier_product' => 'nullable|exists:supplier_product,id',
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
        $sortBy = $request->input('sort_by');
        $supplierProduct = $request->input('supplier_product');

        $query = Inventory::with([
            'unit',
            'inventory_items',
            'unit_report',
            'supplierProduct',
            'manufacture',
            'sub_category',
            'inventoryInstallation',
            'assembly.pic.employee',
            'assembly.assembly_items.inventory',
            'assembly.assembly_items.assemblyInventory',
            'assembly.assembly_additional_items'
        ]);

        if ($status != null) {
            $query->where('status', $status);
        }

        if ($supplierProduct != null) {
            $query->whereHas('supplierProduct', function ($query) use ($supplierProduct) {
                $query->where('id', $supplierProduct);
            });
        }

        if ($sortBy != null) {
            $query->orderBy('created_at', $sortBy);
        } else {
            $query->orderBy('created_at', 'asc');
        }

        $inventory = $query->paginate($perPage, ['*'], 'page', $page);

        $data = $inventory->map(function ($inventory) {

            $inventory_items = $inventory->inventory_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'inventory_id' => $item->inventory_id,
                    'supplier' =>  $item->supplier,
                    'discount_1' =>  $item->discount_1,
                    'discount_type_1' =>  $item->discount_type_1,
                    'product_cost_1' =>  $item->product_cost_1,
                    'discount_2' =>  $item->discount_2,
                    'discount_type_2' =>  $item->discount_type_2,
                    'product_cost_2' =>  $item->product_cost_2,
                    'price_factor' =>  $item->price_factor,
                    'qty' =>  $item->qty,
                    'selling_price' =>  $item->selling_price,
                    'gross_margin' =>  number_format($item->gross_margin, 2),
                    'is_default' =>  $item->is_default,
                ];
            });

            $total_qty = $inventory->inventory_items->sum('qty');

            $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
            $default_selling_price = $default_item ? $default_item->selling_price : null;
            $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
            $default_gross_margin = $default_item ? $default_item->gross_margin : null;

            $attachment = [
                'id' => null,
                'attachment_path' => $inventory->attachment_path,
                'type' => null,
                'file_name' => basename($inventory->attachment_path),
                'file_url' => Storage::disk('s3')->url($inventory->attachment_path),
            ];

            $assemblyDetails = null;

            if ($inventory->assembly) {
                $assemblyDetails = [
                    'id' => $inventory->assembly->id,
                    'no_ref' => $inventory->assembly->no_ref,
                    'date' => $inventory->assembly->date,
                    'description' => $inventory->assembly->description,
                    'qty' => $inventory->assembly->qty,
                    'total_price' => $inventory->assembly->total_price,
                    'total_price_per_assembly' => $inventory->assembly->total_price_per_assembly,
                    'total_inventory_price_per_assembly' => $inventory->assembly->total_inventory_price_per_assembly,
                    'total_inventory_price' => $inventory->assembly->total_inventory_price,
                    'total_additional_items_price' => $inventory->assembly->total_additional_items_price,
                    'status' => $inventory->assembly->status,
                    'pic' => $inventory->assembly->pic->map(function ($pic) {
                        return [
                            'pic_id' => $pic->pic_id,
                            'is_pic_internal' => $pic->is_pic_internal,
                            'name' => $pic->employee->name ?? '-',
                        ];
                    }),
                    'assembly_inventory_items' => $inventory->assembly->assembly_items->map(function ($item) {
                        $raw_material_inventory = $item->type === 'inventory' ? [
                            'id' => $item->inventory->id,
                            'inventory' => [
                                'id' => $item->inventory->inventory->id,
                                'code' => $item->inventory->inventory->code,
                                'alias' => $item->inventory->inventory->alias,
                                'description' => $item->inventory->inventory->description,
                                'unit' => $item->inventory->inventory->unit,
                                'unit_report' => $item->inventory->inventory->unit_report,
                                'supplier_product' => $item->inventory->inventory->supplierProduct,
                                'sub_category' => $item->inventory->inventory->sub_category,
                                'manufacturer' => $item->inventory->inventory->manufacturer,
                                'price_list' => $item->inventory->inventory->price_list,
                                'tax' => $item->inventory->inventory->tax,
                                'inventory_source' => $item->inventory->inventory->inventory_source,
                                'hs_code' => $item->inventory->inventory->hs_code,
                                'status' => $item->inventory->inventory->status,
                            ],
                            'supplier' => $item->inventory->supplier,
                            'discount_1' => $item->inventory->discount_1,
                            'discount_type_1' => $item->inventory->discount_type_1,
                            'product_cost_1' => $item->inventory->product_cost_1,
                            'discount_2' => $item->inventory->discount_2,
                            'discount_type_2' => $item->inventory->discount_type_2,
                            'product_cost_2' => $item->inventory->product_cost_2,
                            'price_factor' => $item->inventory->price_factor,
                            'qty' => $item->inventory->qty,
                            'selling_price' => $item->inventory->selling_price,
                        ] : null;

                        return [
                            'raw_material_inventory' => $raw_material_inventory,
                            'raw_material_assembly' => $item->assemblyInventory ?? null,
                            'qty' => $item->qty,
                            'total_qty' => $item->total_qty,
                            'type' => $item->type,
                            'each_product_cost' => $item->each_product_cost,
                            'total_product_cost' => $item->total_product_cost,
                        ];
                    }),
                    'assembly_additional_items' => $inventory->assembly->assembly_additional_items->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'product_description' => $item->product_description,
                            'qty' => $item->qty,
                            'unit' => $item->unit,
                            'price_list' => $item->price_list,
                            'discount_type' => $item->discount_type,
                            'discount' => $item->discount,
                            'total_product_cost' => $item->total_product_cost,
                        ];
                    }),
                ];
            }

            return [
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
                'attachment' => $attachment,
                'status' => $inventory->status,
                'is_assembly' => $inventory->is_assembly,
                'assembly' =>  $assemblyDetails,
                'total_qty' => $total_qty,
                'default_selling_price' => $default_selling_price,
                'default_product_cost_2' => $default_product_cost_2,
                'default_gross_margin' => number_format($default_gross_margin, 2),
                'inventory_installation' => $inventory->inventoryInstallation,
                'inventory_items' => $inventory_items
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $inventory->currentPage(),
                'per_page' => $inventory->perPage(),
                'total' => $inventory->total(),
                'last_page' => $inventory->lastPage(),
            ],
            'meta' => [
                'message' => 'Inventory data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function searchInventory(Request $request)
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
            $inventory = Inventory::with([
                'unit',
                'inventory_items',
                'unit_report',
                'supplierProduct',
                'manufacture',
                'sub_category',
                'inventoryInstallation',
                'assembly.pic.employee',
                'assembly.assembly_items.inventory',
                'assembly.assembly_items.assemblyInventory',
                'assembly.assembly_additional_items'
            ])
                ->where(function ($query) use ($searchTerm) {
                    $query->where('code', 'LIKE', "%{$searchTerm}%")
                        ->orWhere('alias', 'LIKE', "%{$searchTerm}%")
                        ->orWhere('description', 'LIKE', "%{$searchTerm}%")
                        ->orWhere('price_list', 'LIKE', "%{$searchTerm}%");
                })
                ->orWhereHas('supplierProduct', function ($query) use ($searchTerm) {
                    $query->where('name', 'LIKE', "%{$searchTerm}%");
                })
                ->orWhereHas('sub_category', function ($query) use ($searchTerm) {
                    $query->where('name', 'LIKE', "%{$searchTerm}%");
                })
                ->orWhereHas('manufacture', function ($query) use ($searchTerm) {
                    $query->where('name', 'LIKE', "%{$searchTerm}%");
                })
                ->orWhereHas('inventory_items.supplier', function ($query) use ($searchTerm) {
                    $query->where('name', 'LIKE', "%{$searchTerm}%");
                })
                ->orderBy('code', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $inventory = Inventory::with([
                'unit',
                'inventory_items',
                'unit_report',
                'supplierProduct',
                'manufacture',
                'sub_category',
                'inventoryInstallation',
                'assembly.pic.employee',
                'assembly.assembly_items.inventory',
                'assembly.assembly_items.assemblyInventory',
                'assembly.assembly_additional_items'
            ])
                ->orderBy('code', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $inventory->map(function ($inventory) {

            $inventory_items = $inventory->inventory_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'inventory_id' => $item->inventory_id,
                    'supplier' =>  $item->supplier,
                    'discount_1' =>  $item->discount_1,
                    'discount_type_1' =>  $item->discount_type_1,
                    'product_cost_1' =>  $item->product_cost_1,
                    'discount_2' =>  $item->discount_2,
                    'discount_type_2' =>  $item->discount_type_2,
                    'product_cost_2' =>  $item->product_cost_2,
                    'price_factor' =>  $item->price_factor,
                    'qty' =>  $item->qty,
                    'selling_price' =>  $item->selling_price,
                    'gross_margin' =>  number_format($item->gross_margin, 2),
                    'is_default' =>  $item->is_default,
                ];
            });

            $total_qty = $inventory->inventory_items->sum('qty');

            $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
            $default_selling_price = $default_item ? $default_item->selling_price : null;
            $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
            $default_gross_margin = $default_item ? $default_item->gross_margin : null;

            $attachment = [
                'id' => null,
                'attachment_path' => $inventory->attachment_path,
                'type' => null,
                'file_name' => basename($inventory->attachment_path),
                'file_url' => Storage::disk('s3')->url($inventory->attachment_path),
            ];

            $assemblyDetails = null;

            if ($inventory->assembly) {
                $assemblyDetails = [
                    'id' => $inventory->assembly->id,
                    'no_ref' => $inventory->assembly->no_ref,
                    'date' => $inventory->assembly->date,
                    'description' => $inventory->assembly->description,
                    'qty' => $inventory->assembly->qty,
                    'total_price' => $inventory->assembly->total_price,
                    'total_price_per_assembly' => $inventory->assembly->total_price_per_assembly,
                    'total_inventory_price_per_assembly' => $inventory->assembly->total_inventory_price_per_assembly,
                    'total_inventory_price' => $inventory->assembly->total_inventory_price,
                    'total_additional_items_price' => $inventory->assembly->total_additional_items_price,
                    'status' => $inventory->assembly->status,
                    'pic' => $inventory->assembly->pic->map(function ($pic) {
                        return [
                            'pic_id' => $pic->pic_id,
                            'is_pic_internal' => $pic->is_pic_internal,
                            'name' => $pic->employee->name ?? '-',
                        ];
                    }),
                    'assembly_inventory_items' => $inventory->assembly->assembly_items->map(function ($item) {
                        $raw_material_inventory = $item->type === 'inventory' ? [
                            'id' => $item->inventory->id,
                            'inventory' => [
                                'id' => $item->inventory->inventory->id,
                                'code' => $item->inventory->inventory->code,
                                'alias' => $item->inventory->inventory->alias,
                                'description' => $item->inventory->inventory->description,
                                'unit' => $item->inventory->inventory->unit,
                                'unit_report' => $item->inventory->inventory->unit_report,
                                'supplier_product' => $item->inventory->inventory->supplierProduct,
                                'sub_category' => $item->inventory->inventory->sub_category,
                                'manufacturer' => $item->inventory->inventory->manufacturer,
                                'price_list' => $item->inventory->inventory->price_list,
                                'tax' => $item->inventory->inventory->tax,
                                'inventory_source' => $item->inventory->inventory->inventory_source,
                                'hs_code' => $item->inventory->inventory->hs_code,
                                'status' => $item->inventory->inventory->status,
                            ],
                            'supplier' => $item->inventory->supplier,
                            'discount_1' => $item->inventory->discount_1,
                            'discount_type_1' => $item->inventory->discount_type_1,
                            'product_cost_1' => $item->inventory->product_cost_1,
                            'discount_2' => $item->inventory->discount_2,
                            'discount_type_2' => $item->inventory->discount_type_2,
                            'product_cost_2' => $item->inventory->product_cost_2,
                            'price_factor' => $item->inventory->price_factor,
                            'qty' => $item->inventory->qty,
                            'selling_price' => $item->inventory->selling_price,
                        ] : null;

                        return [
                            'raw_material_inventory' => $raw_material_inventory,
                            'raw_material_assembly' => $item->assemblyInventory ?? null,
                            'qty' => $item->qty,
                            'total_qty' => $item->total_qty,
                            'type' => $item->type,
                            'each_product_cost' => $item->each_product_cost,
                            'total_product_cost' => $item->total_product_cost,
                        ];
                    }),
                    'assembly_additional_items' => $inventory->assembly->assembly_additional_items->map(function ($item) {
                        return [
                            'id' => $item->id,
                            'product_description' => $item->product_description,
                            'qty' => $item->qty,
                            'unit' => $item->unit,
                            'price_list' => $item->price_list,
                            'discount_type' => $item->discount_type,
                            'discount' => $item->discount,
                            'total_product_cost' => $item->total_product_cost,
                        ];
                    }),
                ];
            }

            return [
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
                'attachment' => $attachment,
                'status' => $inventory->status,
                'is_assembly' => $inventory->is_assembly,
                'assembly' =>  $assemblyDetails,
                'total_qty' => $total_qty,
                'default_selling_price' => $default_selling_price,
                'default_product_cost_2' => $default_product_cost_2,
                'default_gross_margin' => number_format($default_gross_margin, 2),
                'inventory_installation' => $inventory->inventoryInstallation,
                'inventory_items' => $inventory_items
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $inventory->currentPage(),
                'per_page' => $inventory->perPage(),
                'total' => $inventory->total(),
                'last_page' => $inventory->lastPage(),
            ],
            'meta' => [
                'message' => 'Inventory data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getInventoryBySupplier($id)
    {
        $inventory = Inventory::with('unit')
            ->where('supplier_id', $id)
            ->orderBy('name', 'asc')
            ->get(['id', 'name', 'code', 'price_list', 'discount', 'discount_type', 'discount_price', 'tax', 'product_cost', 'description', 'unit_id']);

        $data = $inventory->map(function ($item) {
            return [
                'id' => $item->id,
                'name' => $item->name,
                'code' => $item->code,
                'price_list' => $item->price_list,
                'discount' => $item->discount,
                'discount_price' => $item->discount_price,
                'discount_type' => $item->discount_type,
                'tax' => $item->tax,
                'product_cost' => $item->product_cost,
                'description' => $item->description,
                'unit' => $item->unit ? [
                    'id' => $item->unit->id,
                    'name' => $item->unit->name,
                    'measurement' => $item->unit->measurement,
                    'unit' => $item->unit->unit,
                ] : null,
            ];
        });

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get inventory by supplier.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSimpleInventoryList()
    {
        $inventory = Inventory::with(['unit', 'inventory_items', 'unit_report', 'inventoryInstallation'])
            ->orderBy('code', 'asc')
            ->get();

        $data = $inventory->map(function ($inventory) {

            $inventory_items = $inventory->inventory_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'inventory_id' => $item->inventory_id,
                    'supplier' =>  $item->supplier,
                    'discount_1' =>  $item->discount_1,
                    'discount_type_1' =>  $item->discount_type_1,
                    'product_cost_1' =>  $item->product_cost_1,
                    'discount_2' =>  $item->discount_2,
                    'discount_type_2' =>  $item->discount_type_2,
                    'product_cost_2' =>  $item->product_cost_2,
                    'price_factor' =>  $item->price_factor,
                    'qty' =>  $item->qty,
                    'selling_price' =>  $item->selling_price,
                    'is_default' => $item->is_default,
                    'gross_margin' => number_format($item->gross_margin, 2)
                ];
            });

            $default_item = $inventory->inventory_items->firstWhere('is_default', 1);
            $default_selling_price = $default_item ? $default_item->selling_price : null;
            $default_product_cost_2 = $default_item ? $default_item->product_cost_2 : null;
            $default_gross_margin = $default_item ? $default_item->gross_margin : null;

            return [
                'id' => $inventory->id,
                'code' => $inventory->code,
                'alias' => $inventory->alias,
                'description' => $inventory->description,
                'price_list' => $inventory->price_list,
                'unit' => $inventory->unit,
                'unit_report' => $inventory->unit_report,
                'inventory_items' => $inventory_items,
                'tax' => $inventory->tax,
                'product_category' => $inventory->supplierProduct,
                'default_selling_price' => $default_selling_price,
                'default_product_cost_2' => $default_product_cost_2,
                'default_gross_margin' => number_format($default_gross_margin, 2),
                'inventory_installation' => $inventory->inventoryInstallation
            ];
        });

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get inventory list.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createPOInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'description' => 'required|string',
            'date' => 'required|date_format:Y-m-d',
            'tax' => 'nullable',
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
            'inventories' => 'nullable',
            'inventories.*.inventory_item_id' => [
                'required_with:inventories',
                'string',
                'exists:inventory_items_mapping,id',
                function ($attribute, $value, $fail) use ($request) {
                    $inventories = array_column($request->inventories, 'inventory_item_id');
                    if (count(array_filter($inventories)) !== count(array_unique(array_filter($inventories)))) {
                        $fail('The ' . $attribute . ' has selected duplicate Inventory.');
                    }
                }
            ],
            'inventories.*.qty' => 'required_with:inventories|string',
            'inventories.*.discount_type' => 'required_with:inventories|in:percent,price',
            'inventories.*.discount' => 'nullable|string',
            'inventories.*.include_inventory_tax' => 'required_with:inventories|boolean',
            'additional_items' => 'nullable',
            'additional_items.*.product_description' => 'required_with:additional_items|string',
            'additional_items.*.qty' => 'required_with:additional_items|string',
            'additional_items.*.unit_id' => 'required_with:additional_items|exists:unit_of_measurement,id',
            'additional_items.*.price_list' => 'required_with:additional_items|string',
            'additional_items.*.discount_type' => 'required_with:additional_items|in:percent,price',
            'additional_items.*.discount' => 'required_with:additional_items|string',
            'type' => 'required|in:stock,project',
            'telephone_billing' => 'required|regex:/^\d+$/',
            'telephone_shipping' => 'required|regex:/^\d+$/',
            'billing_id' => 'nullable',
            'shipping_id' => 'nullable',
            'address_shipping' => 'nullable',
            'city_shipping' => 'nullable',
            'province_shipping' => 'nullable',
            'country_shipping' => 'nullable',
            'postal_code_shipping' => 'nullable',
            'address_billing' => 'nullable',
            'city_billing' => 'nullable',
            'province_billing' => 'nullable',
            'country_billing' => 'nullable',
            'postal_code_billing' => 'nullable',
            'payment_term' => 'required|in:down_payment,termin,cash_on_delivery',
            'payment_due_date' => 'nullable|string',
            'manufacture' => 'required|exists:manufacturer,id',
            'project_id' => 'nullable',
            'shipping_term' => 'required',
            'remarks' => 'required',
            'discount_type' => 'required|in:percent,price',
            'discount' => 'required|string',
            'po_billing_pic' => 'required',
            'po_billing_pic.*.pic_id' => [
                'required_with:po_billing_pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'po_billing_pic.*.is_pic_internal' => 'required_with:po_billing_pic|boolean',
            'po_shipping_pic' => 'required',
            'po_shipping_pic.*.pic_id' => [
                'required_with:po_shipping_pic',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->pic, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'po_shipping_pic.*.is_pic_internal' => 'required_with:po_shipping_pic|boolean',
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
            $tax = $request->input('tax');
            $grand_total_price = 0;
            $total_inventory_price = 0;
            $total_additional_price = 0;
            $poItemsData = [];
            $poAdditionalItemsData = [];
            $additional_product_cost = 0;

            //Calculate PO Items
            if ($request->inventories != null && !empty($request->inventories)) {
                foreach ($request->inventories as $item) {
                    $discount = $item['discount'];
                    $discount_type = $item['discount_type'];
                    $invent_item = InventoryItemMapping::where('id', $item['inventory_item_id'])->first();
                    $inventory = Inventory::where('id', $invent_item->inventory_id)->first();
                    $product_cost = floatval($invent_item->product_cost_2);
                    $qty = floatval($item['qty']);
                    $total_product_cost = $product_cost * $qty;

                    if ($discount != '0' && $discount_type == 'percent') {
                        $discount = floatval($discount);
                        $total_product_cost = floatval(Calculation::calculateProductCostAfterDiscount($total_product_cost, $discount));
                    } elseif ($discount != '0' && $discount_type == 'price') {
                        $discount = floatval($discount);
                        $total_product_cost = floatval(Calculation::calculateProductCostAfterDiscountPrice($total_product_cost, $discount));
                    }

                    if ($item['include_inventory_tax'] == true) {
                        $total_product_cost = Calculation::calculateProductCostAfterTax($total_product_cost, floatval($inventory->tax));
                    } else {
                        $total_product_cost = strval($total_product_cost);
                    }

                    $total_inventory_price += floatval($total_product_cost);

                    //Create PO Items
                    $poItemsData[] = [
                        'inventory_item_id' => $item['inventory_item_id'],
                        'qty' => $item['qty'],
                        'discount_type' => $item['discount_type'],
                        'discount' => $item['discount'],
                        'total_cost_per_product' => $total_product_cost,
                        'include_inventory_tax' => $item['include_inventory_tax']
                    ];
                }
            }

            //Calculate PO Additional Items
            if ($request->additional_items != null && !empty($request->additional_items)) {
                foreach ($request->additional_items as $i) {
                    $additional_price_list = floatval($i['price_list']);
                    $discount = $i['discount'];
                    $discount_type = $i['discount_type'];
                    $qty = floatval($i['qty']);
                    $additional_product_cost = $additional_price_list * $qty;

                    if ($discount != '0' && $discount_type == 'percent') {
                        $discount = floatval($discount);
                        $additional_product_cost = floatval(Calculation::calculateProductCostAfterDiscount($additional_product_cost, $discount));
                    } elseif ($discount != '0' && $discount_type == 'price') {
                        $discount = floatval($discount);
                        $additional_product_cost = floatval(Calculation::calculateProductCostAfterDiscountPrice($additional_product_cost, $discount));
                    }

                    $total_additional_price += $additional_product_cost;

                    //Create PO Items
                    $poAdditionalItemsData[] = [
                        'product_description' => $i['product_description'],
                        'qty' => $i['qty'],
                        'unit_id' => $i['unit_id'],
                        'price_list' => $i['price_list'],
                        'discount' => $i['discount'],
                        'discount_type' => $i['discount_type'],
                        'total_cost_per_product' => strval($additional_product_cost)
                    ];
                }
            }

            $grand_total_price = $total_inventory_price + $total_additional_price;

            if ($request->discount != '0' && $request->discount_type == 'percent') {
                $discount = floatval($request->discount);
                $grand_total_price = floatval(Calculation::calculateProductCostAfterDiscount($grand_total_price, $discount));
            } elseif ($request->discount != '0' && $request->discount_type == 'price') {
                $discount = floatval($request->discount);
                $grand_total_price = floatval(Calculation::calculateProductCostAfterDiscountPrice($grand_total_price, $discount));
            }

            if ($tax != '0') {
                $total_price_after_tax = $grand_total_price + ($grand_total_price * (floatval($tax) / 100));
                $taxes = $tax;
            } else {
                $total_price_after_tax = $grand_total_price;
                $taxes = 0;
            }

            //Create PO
            $purchaseOrder = new POInventory;
            $purchaseOrder->description = $request->description;
            $purchaseOrder->total_inventory_price = strval($total_inventory_price);
            $purchaseOrder->total_additional_price = strval($total_additional_price);
            $purchaseOrder->total_price = strval($total_price_after_tax);
            $purchaseOrder->tax = $taxes;
            $purchaseOrder->date = $request->date;
            $purchaseOrder->status = 'Open';
            $purchaseOrder->telephone_billing = $request->telephone_billing;
            $purchaseOrder->telephone_shipping = $request->telephone_shipping;
            $purchaseOrder->billing_id = $request->billing_id;
            $purchaseOrder->shipping_id = $request->shipping_id;
            $purchaseOrder->type = $request->type;
            if ($request->type == 'project') {
                $purchaseOrder->address_shipping = $request->address_shipping;
                $purchaseOrder->city_shipping = $request->city_shipping;
                $purchaseOrder->province_shipping = $request->province_shipping;
                $purchaseOrder->country_shipping = $request->country_shipping;
                $purchaseOrder->postal_code_shipping = $request->postal_code_shipping;
                $purchaseOrder->address_billing = $request->address_billing;
                $purchaseOrder->city_billing = $request->city_billing;
                $purchaseOrder->province_billing = $request->province_billing;
                $purchaseOrder->country_billing = $request->country_billing;
                $purchaseOrder->postal_code_billing = $request->postal_code_billing;
            } else {
                $billing = BillingAddress::where('id', $request->billing_id)->first();
                $warehouse = Warehouse::where('id', $request->shipping_id)->first();
                $purchaseOrder->address_shipping = $warehouse->address;
                $purchaseOrder->city_shipping = $warehouse->city;
                $purchaseOrder->province_shipping = $warehouse->province;
                $purchaseOrder->country_shipping = $warehouse->country;
                $purchaseOrder->postal_code_shipping = $warehouse->postal_code;
                $purchaseOrder->address_billing = $billing->address;
                $purchaseOrder->city_billing = $billing->city;
                $purchaseOrder->province_billing = $billing->province;
                $purchaseOrder->country_billing = $billing->country;
                $purchaseOrder->postal_code_billing = $billing->postal_code;
            }
            $purchaseOrder->manufacture = $request->manufacture;
            $purchaseOrder->payment_term = $request->payment_term;
            $purchaseOrder->shipping_term = $request->shipping_term;
            $purchaseOrder->payment_due_date = $request->payment_due_date;
            $purchaseOrder->remarks = $request->remarks;
            $purchaseOrder->project_id = $request->project_id;
            $purchaseOrder->discount_type = $request->discount_type;
            $purchaseOrder->discount = $request->discount;
            $purchaseOrder->save();

            if ($purchaseOrder) {

                //Create PO Items
                if (isset($poItemsData) && !empty($poItemsData)) {
                    foreach ($poItemsData as $poItem) {
                        POItems::create([
                            'po_id' => $purchaseOrder->id,
                            'inventory_item_id' => $poItem['inventory_item_id'],
                            'qty' => $poItem['qty'],
                            'discount_type' => $poItem['discount_type'],
                            'discount' => $poItem['discount'],
                            'total_cost_per_product' => $poItem['total_cost_per_product'],
                            'include_inventory_tax' => $poItem['include_inventory_tax']
                        ]);
                    }
                }

                //Create PO Additional Items
                if (isset($poAdditionalItemsData) && !empty($poAdditionalItemsData)) {
                    foreach ($poAdditionalItemsData as $poAdditionalItem) {
                        POAdditionalItems::create([
                            'po_id' => $purchaseOrder->id,
                            'product_description' => $poAdditionalItem['product_description'],
                            'qty' => $poAdditionalItem['qty'],
                            'unit_id' => $poAdditionalItem['unit_id'],
                            'price_list' => $poAdditionalItem['price_list'],
                            'discount_type' => $poAdditionalItem['discount_type'],
                            'discount' => $poAdditionalItem['discount'],
                            'total_cost_per_product' => $poAdditionalItem['total_cost_per_product']
                        ]);
                    }
                }

                //Create PO PIC
                foreach ($request->pic as $p) {
                    POInventoryPIC::create([
                        'pic_id' => $p['pic_id'],
                        'po_id' => $purchaseOrder->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }

                //Create Billing PIC
                foreach ($request->po_billing_pic as $p) {
                    POBillingPIC::create([
                        'pic_id' => $p['pic_id'],
                        'po_id' => $purchaseOrder->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }

                //Create Shipping PIC
                foreach ($request->po_shipping_pic as $p) {
                    POShippingPIC::create([
                        'pic_id' => $p['pic_id'],
                        'po_id' => $purchaseOrder->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }

                $this->createPOLogs('createPO', $purchaseOrder->id, $purchaseOrder->po_number, $this->user->name);

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully raise new purchase order.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to add new purchase order : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to add purchase order.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updatePOInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'description' => 'required|string',
            'date' => 'required|date_format:Y-m-d',
            'tax' => 'nullable',
            'type' => 'required|in:stock,project',
            'telephone_billing' => 'required|regex:/^\d+$/',
            'telephone_shipping' => 'required|regex:/^\d+$/',
            'billing_id' => 'nullable',
            'shipping_id' => 'nullable',
            'address_shipping' => 'nullable',
            'city_shipping' => 'nullable',
            'province_shipping' => 'nullable',
            'country_shipping' => 'nullable',
            'postal_code_shipping' => 'nullable',
            'address_billing' => 'nullable',
            'city_billing' => 'nullable',
            'province_billing' => 'nullable',
            'country_billing' => 'nullable',
            'postal_code_billing' => 'nullable',
            'payment_term' => 'required|in:down_payment,termin,cash_on_delivery',
            'payment_due_date' => 'nullable|string',
            'manufacture' => 'required|exists:manufacturer,id',
            'project_id' => 'nullable',
            'shipping_term' => 'required',
            'remarks' => 'required',
            'discount_type' => 'required|in:percent,price',
            'discount' => 'required|string',
            'pic_new' => 'required',
            'pic_new.*.pic_id' => [
                'required_with:pic_new',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $picsNew = array_column($request->pic_new, 'pic_id');
                    if (count(array_filter($picsNew)) !== count(array_unique(array_filter($picsNew)))) {
                        $fail('The ' . $attribute . ' has choosen duplicate PIC.');
                    }
                }
            ],
            'pic_new.*.is_pic_internal' => 'required_with:pic_new',
            'inventories_new' => 'nullable',
            'inventories_new.*.inventory_item_id' => [
                'required_with:inventories_new',
                'string',
                'exists:inventory_items_mapping,id',
                function ($attribute, $value, $fail) use ($request) {
                    $inventories = array_column($request->inventories_new, 'inventory_id');
                    if (count(array_filter($inventories)) !== count(array_unique(array_filter($inventories)))) {
                        $fail('The ' . $attribute . ' has selected duplicate Inventory.');
                    }
                }
            ],
            'inventories_new.*.qty' => 'required_with:inventories_new|string',
            'inventories_new.*.discount_type' => 'required_with:inventories_new|in:percent,price',
            'inventories_new.*.discount' => 'nullable|string',
            'inventories_new.*.include_inventory_tax' => 'required_with:inventories_new|boolean',
            'additional_items_new' => 'nullable',
            'additional_items_new.*.id' => 'nullable',
            'additional_items_new.*.product_description' => 'required_with:additional_items_new|string',
            'additional_items_new.*.qty' => 'required_with:additional_items_new|string',
            'additional_items_new.*.unit_id' => 'required_with:additional_items_new|exists:unit_of_measurement,id',
            'additional_items_new.*.price_list' => 'required_with:additional_items_new|string',
            'additional_items_new.*.discount_type' => 'required_with:additional_items_new|in:percent,price',
            'additional_items_new.*.discount' => 'required_with:additional_items_new|string',
            'deleted_additional_item_ids' => 'nullable',
            'po_billing_pic_new' => 'required',
            'po_billing_pic_new.*.pic_id' => [
                'required_with:po_billing_pic_new',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->po_billing_pic_new, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'po_billing_pic_new.*.is_pic_internal' => 'required_with:po_billing_pic_new|boolean',
            'po_shipping_pic_new' => 'required',
            'po_shipping_pic_new.*.pic_id' => [
                'required_with:po_shipping_pic_new',
                'string',
                'exists:employee,user_id',
                function ($attribute, $value, $fail) use ($request) {
                    $pics = array_column($request->po_shipping_pic_new, 'pic_id');
                    if (count(array_filter($pics)) !== count(array_unique(array_filter($pics)))) {
                        $fail('The ' . $attribute . ' has selected duplicate PIC.');
                    }
                }
            ],
            'po_shipping_pic_new.*.is_pic_internal' => 'required_with:po_shipping_pic_new|boolean',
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
            $tax = $request->input('tax');
            $grand_total_price = 0;
            $total_inventory_price = 0;
            $total_additional_price = 0;
            $additional_product_cost = 0;
            $existingItems = POItems::where('po_id', $request->id)->get()->keyBy('inventory_item_id');
            //Recalculate PO Items
            if ($request->inventories_new != null && !empty($request->inventories_new)) {
                $newInventoryIds = array_column($request->inventories_new, 'inventory_item_id');
                foreach ($request->inventories_new as $item) {
                    $discount = $item['discount'];
                    $discount_type = $item['discount_type'];
                    $invent_item = InventoryItemMapping::where('id', $item['inventory_item_id'])->first();
                    $inventory = Inventory::where('id', $invent_item->inventory_id)->first();
                    $product_cost = floatval($invent_item->product_cost_2);
                    $qty = floatval($item['qty']);
                    $total_product_cost = $product_cost * $qty;

                    if ($discount != '0' && $discount_type == 'percent') {
                        $discount = floatval($discount);
                        $total_product_cost = floatval(Calculation::calculateProductCostAfterDiscount($total_product_cost, $discount));
                    } elseif ($discount != '0' && $discount_type == 'price') {
                        $discount = floatval($discount);
                        $total_product_cost = floatval(Calculation::calculateProductCostAfterDiscountPrice($total_product_cost, $discount));
                    }

                    if ($item['include_inventory_tax'] == true) {
                        $total_product_cost = Calculation::calculateProductCostAfterTax($total_product_cost, floatval($inventory->tax));
                    } else {
                        $total_product_cost = strval($total_product_cost);
                    }

                    $total_inventory_price += floatval($total_product_cost);

                    // Check if inventory exists in existing PO Items
                    if ($existingItems->isNotEmpty()) {
                        if ($existingItems->has($item['inventory_item_id'])) {
                            // Update the existing PO Item
                            $poItem = $existingItems->get($item['inventory_item_id']);
                            $poItem->qty = $item['qty'];
                            $poItem->discount_type = $item['discount_type'];
                            $poItem->discount = $item['discount'];
                            $poItem->total_cost_per_product = $total_product_cost;
                            $poItem->include_inventory_tax = $item['include_inventory_tax'];
                            $poItem->save();
                        } else {
                            // Add new PO Item
                            POItems::create([
                                'po_id' => $request->id,
                                'inventory_item_id' => $item['inventory_item_id'],
                                'qty' => $item['qty'],
                                'discount_type' => $item['discount_type'],
                                'discount' => $item['discount'],
                                'total_cost_per_product' => $total_product_cost,
                                'include_inventory_tax' => $item['include_inventory_tax']
                            ]);
                        }
                    } else {
                        // Add new PO Item
                        POItems::create([
                            'po_id' => $request->id,
                            'inventory_item_id' => $item['inventory_item_id'],
                            'qty' => $item['qty'],
                            'discount_type' => $item['discount_type'],
                            'discount' => $item['discount'],
                            'total_cost_per_product' => $total_product_cost,
                            'include_inventory_tax' => $item['include_inventory_tax']
                        ]);
                    }
                }

                // Handle deletion of removed PO Items
                foreach ($existingItems as $existingItem) {
                    if (!in_array($existingItem->inventory_item_id, $newInventoryIds)) {
                        // Delete the PO Item if it's not in the new inventories
                        $existingItem->delete();
                    }
                }
            }

            if (isset($request->deleted_additional_item_ids) && !empty($request->deleted_additional_item_ids)) {
                POAdditionalItems::whereIn('id', $request->deleted_additional_item_ids)->delete();
            }

            if (isset($request->additional_items_new) && !empty($request->additional_items_new)) {
                foreach ($request->additional_items_new as $i) {
                    $additional_price_list = floatval($i['price_list']);
                    $discount = $i['discount'];
                    $discount_type = $i['discount_type'];
                    $qty = floatval($i['qty']);
                    $additional_product_cost = $additional_price_list * $qty;

                    if ($discount != '0' && $discount_type == 'percent') {
                        $discount = floatval($discount);
                        $additional_product_cost = floatval(Calculation::calculateProductCostAfterDiscount($additional_product_cost, $discount));
                    } elseif ($discount != '0' && $discount_type == 'price') {
                        $discount = floatval($discount);
                        $additional_product_cost = floatval(Calculation::calculateProductCostAfterDiscountPrice($additional_product_cost, $discount));
                    }

                    $total_additional_price += $additional_product_cost;

                    if ($i['id'] != null || $i['id'] != '') {
                        $additional_item_po = POAdditionalItems::where('id', $i['id'])->first();
                        $additional_item_po->product_description = $i['product_description'];
                        $additional_item_po->qty = $i['qty'];
                        $additional_item_po->unit_id = $i['unit_id'];
                        $additional_item_po->price_list = $i['price_list'];
                        $additional_item_po->discount_type = $i['discount_type'];
                        $additional_item_po->discount = $i['discount'];
                        $additional_item_po->total_cost_per_product = strval($additional_product_cost);
                        $additional_item_po->save();
                    } else {
                        //Create PO Items
                        POAdditionalItems::create([
                            'po_id' => $request->id,
                            'product_description' => $i['product_description'],
                            'qty' => $i['qty'],
                            'unit_id' => $i['unit_id'],
                            'price_list' => $i['price_list'],
                            'discount' => $i['discount'],
                            'discount_type' => $i['discount_type'],
                            'total_cost_per_product' => strval($additional_product_cost)
                        ]);
                    }
                }
            }

            $grand_total_price = $total_inventory_price + $total_additional_price;

            if ($request->discount != '0' && $request->discount_type == 'percent') {
                $discount = floatval($request->discount);
                $grand_total_price = floatval(Calculation::calculateProductCostAfterDiscount($grand_total_price, $discount));
            } elseif ($request->discount != '0' && $request->discount_type == 'price') {
                $discount = floatval($request->discount);
                $grand_total_price = floatval(Calculation::calculateProductCostAfterDiscountPrice($grand_total_price, $discount));
            }

            if (!is_null($tax) && $tax !== '') {
                $total_price_after_tax = $grand_total_price + ($grand_total_price * (floatval($tax) / 100));
                $taxes = $tax;
            } else {
                $total_price_after_tax = $grand_total_price;
                $taxes = 0;
            }

            // Update Purchase Order total_price and additional cost
            $purchaseOrder = POInventory::where('id', $request->id)->first();

            if ($purchaseOrder) {
                $purchaseOrder->description = $request->description;
                $purchaseOrder->total_price = strval($total_price_after_tax);
                $purchaseOrder->total_inventory_price = strval($total_inventory_price);
                $purchaseOrder->total_additional_price = strval($total_additional_price);
                $purchaseOrder->tax = $taxes;
                $purchaseOrder->date = $request->date;
                $purchaseOrder->telephone_billing = $request->telephone_billing;
                $purchaseOrder->telephone_shipping = $request->telephone_shipping;
                $purchaseOrder->billing_id = $request->billing_id;
                $purchaseOrder->shipping_id = $request->shipping_id;
                $purchaseOrder->type = $request->type;
                if ($request->type == 'project') {
                    $purchaseOrder->address_shipping = $request->address_shipping;
                    $purchaseOrder->city_shipping = $request->city_shipping;
                    $purchaseOrder->province_shipping = $request->province_shipping;
                    $purchaseOrder->country_shipping = $request->country_shipping;
                    $purchaseOrder->postal_code_shipping = $request->postal_code_shipping;
                    $purchaseOrder->address_billing = $request->address_billing;
                    $purchaseOrder->city_billing = $request->city_billing;
                    $purchaseOrder->province_billing = $request->province_billing;
                    $purchaseOrder->country_billing = $request->country_billing;
                    $purchaseOrder->postal_code_billing = $request->postal_code_billing;
                } else {
                    $billing = BillingAddress::where('id', $request->billing_id)->first();
                    $warehouse = Warehouse::where('id', $request->shipping_id)->first();
                    $purchaseOrder->address_shipping = $warehouse->address;
                    $purchaseOrder->city_shipping = $warehouse->city;
                    $purchaseOrder->province_shipping = $warehouse->province;
                    $purchaseOrder->country_shipping = $warehouse->country;
                    $purchaseOrder->postal_code_shipping = $warehouse->postal_code;
                    $purchaseOrder->address_billing = $billing->address;
                    $purchaseOrder->city_billing = $billing->city;
                    $purchaseOrder->province_billing = $billing->province;
                    $purchaseOrder->country_billing = $billing->country;
                    $purchaseOrder->postal_code_billing = $billing->postal_code;
                }
                $purchaseOrder->project_id = $request->project_id;
                $purchaseOrder->payment_term = $request->payment_term;
                $purchaseOrder->payment_due_date = $request->payment_due_date;
                $purchaseOrder->manufacture = $request->manufacture;
                $purchaseOrder->shipping_term = $request->shipping_term;
                $purchaseOrder->remarks = $request->remarks;
                $purchaseOrder->discount_type = $request->discount_type;
                $purchaseOrder->discount = $request->discount;
                $purchaseOrder->save();

                // Get existing PICs for the inventory
                $existingPics = POInventoryPIC::where('po_id', $request->id)->get()->keyBy('pic_id');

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
                        POInventoryPIC::create([
                            'pic_id' => $pic['pic_id'],
                            'po_id' => $request->id,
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
                POInventoryPIC::whereIn('id', $picsToDelete)->delete();

                // Get existing PICs for the PO Billing
                $existingBillingPics = POBillingPIC::where('po_id', $request->id)->get()->keyBy('pic_id');

                // Process PIC updates and creations
                foreach ($request->po_billing_pic_new as $pic) {
                    if ($existingBillingPics->has($pic['pic_id'])) {
                        // Update existing PIC
                        $existingBillingPic = $existingBillingPics->get($pic['pic_id']);
                        $existingBillingPic->update([
                            'is_pic_internal' => $pic['is_pic_internal']
                        ]);
                    } else {
                        // Create new PIC
                        POBillingPIC::create([
                            'pic_id' => $pic['pic_id'],
                            'po_id' => $request->id,
                            'is_pic_internal' => $pic['is_pic_internal']
                        ]);
                    }
                }

                // Determine PICs to delete (those not in the `pic_new` array)
                $picBillingNewIds = array_column($request->po_billing_pic_new, 'pic_id');
                $picsBillingToDelete = $existingBillingPics->filter(function ($pic) use ($picBillingNewIds) {
                    return !in_array($pic->pic_id, $picBillingNewIds);
                })->pluck('id');

                // Delete obsolete PICs
                POBillingPIC::whereIn('id', $picsBillingToDelete)->delete();

                //Existing PIC For Shipping PIC
                $existingShippingPics = POShippingPIC::where('po_id', $request->id)->get()->keyBy('pic_id');

                // Process PIC updates and creations
                foreach ($request->po_shipping_pic_new as $pic) {
                    if ($existingShippingPics->has($pic['pic_id'])) {
                        // Update existing PIC
                        $existingShippingPic = $existingShippingPics->get($pic['pic_id']);
                        $existingShippingPic->update([
                            'is_pic_internal' => $pic['is_pic_internal']
                        ]);
                    } else {
                        // Create new PIC
                        POShippingPIC::create([
                            'pic_id' => $pic['pic_id'],
                            'po_id' => $request->id,
                            'is_pic_internal' => $pic['is_pic_internal']
                        ]);
                    }
                }

                // Determine PICs to delete (those not in the `pic_new` array)
                $picShippingNewIds = array_column($request->po_shipping_pic_new, 'pic_id');
                $picsShippingToDelete = $existingShippingPics->filter(function ($pic) use ($picShippingNewIds) {
                    return !in_array($pic->pic_id, $picShippingNewIds);
                })->pluck('id');

                // Delete obsolete PICs
                POShippingPIC::whereIn('id', $picsShippingToDelete)->delete();

                $this->createPOLogs('updatePO', $purchaseOrder->id, $purchaseOrder->po_number, $this->user->name);

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully update purchase order.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to update purchase order : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to update purchase order.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function searchPurchaseOrder(Request $request)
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
            $purchase_order = POInventory::with(['pic.employee', 'po_items.inventory.inventory', 'po_additional_items.unit', 'logs', 'billing_pic', 'shipping_pic', 'manufacture_relation'])
                ->when($request->type === 'stock', function ($query) {
                    $query->with(['shipping', 'billing']);
                })
                ->when($request->type === 'project', function ($query) {})
                ->where(function ($query) use ($searchTerm) {
                    $query->where('description', 'LIKE', "%{$searchTerm}%")
                        ->orWhere('po_number', 'LIKE', "%{$searchTerm}%");
                })
                ->orWhereHas('supplier', function ($query) use ($searchTerm) {
                    $query->where('name', 'LIKE', "%{$searchTerm}%");
                })
                ->orderBy('date', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $purchase_order = POInventory::with(['pic.employee', 'po_items.inventory.inventory', 'po_additional_items.unit', 'logs', 'billing_pic', 'shipping_pic', 'billing'])
                ->when($request->type === 'stock', function ($query) {
                    $query->with('shipping');
                })
                ->when($request->type === 'project', function ($query) {
                    $query->with('shipping');
                })
                ->orderBy('date', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $purchase_order->map(function ($purchase_order) {
            // Map the PIC information
            $pic = $purchase_order->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $billing_pic = $purchase_order->billing_pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $shipping_pic = $purchase_order->shipping_pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $poItems = $purchase_order->po_items->map(function ($poItem) {
                $inventory = $poItem->inventory;
                $inventory_main = $inventory->inventory;
                $supplier = $inventory->supplier;

                return [
                    'inventory_items' => [
                        'id' => $inventory->id,
                        'inventory' => [
                            'id' => $inventory_main->id,
                            'code' => $inventory_main->code,
                            'alias' => $inventory_main->alias,
                            'description' => $inventory_main->description,
                            'unit' => $inventory_main->unit,
                            'unit_report' => $inventory_main->unit_report,
                            'supplier_product' => $inventory_main->supplierProduct,
                            'sub_category' => $inventory_main->sub_category,
                            'manufacturer' => $inventory_main->manufacture,
                            'price_list' => $inventory_main->price_list,
                            'tax' => $inventory_main->tax,
                            'inventory_source' => $inventory_main->inventory_source,
                            'hs_code' => $inventory_main->hs_code,
                            'attachment_path' => $inventory_main->attachment_path,
                            'status' => $inventory_main->status,
                        ],
                        'supplier' => [
                            'supplier_id' => $supplier->id,
                            'name' => $supplier->name
                        ],
                        'discount_1' => $inventory->discount_1,
                        'discount_type_1' => $inventory->discount_type_1,
                        'product_cost_1' => $inventory->product_cost_1,
                        'discount_2' => $inventory->discount_2,
                        'discount_type_2' => $inventory->discount_type_2,
                        'product_cost_2' => $inventory->product_cost_2,
                        'price_factor' => $inventory->price_factor,
                        'qty' => $inventory->qty,
                        'selling_price' => $inventory->selling_price,
                        'gross_margin' => number_format($inventory->gross_margin, 2),
                        'is_default' => $inventory->is_default
                    ],
                    'qty' => $poItem->qty,
                    'discount_type' => $poItem->discount_type,
                    'discount' => $poItem->discount,
                    'total_cost_per_product' => $poItem->total_cost_per_product,
                    'include_inventory_tax' => $poItem->include_inventory_tax
                ];
            });

            $poAdditionalItems = $purchase_order->po_additional_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_description' => $item->product_description,
                    'qty' => $item->qty,
                    'unit' => $item->unit,
                    'price_list' => $item->price_list,
                    'discount_type' => $item->discount_type,
                    'discount' => $item->discount,
                    'total_cost_per_product' => $item->total_cost_per_product
                ];
            });

            $shippingDetails = [
                'id' => $purchase_order->type === 'stock' ? $purchase_order->shipping_id : null,
                'address' => $purchase_order->type === 'stock' ? $purchase_order->shipping->address ?? null : $purchase_order->address_shipping ?? null,
                'city' => $purchase_order->type === 'stock' ? $purchase_order->shipping->city ?? null : $purchase_order->city_shipping ?? null,
                'province' => $purchase_order->type === 'stock' ? $purchase_order->shipping->province ?? null : $purchase_order->province_shipping ?? null,
                'country' => $purchase_order->type === 'stock' ? $purchase_order->shipping->country ?? null : $purchase_order->country_shipping ?? null,
                'postal_code' => $purchase_order->type === 'stock' ? $purchase_order->shipping->postal_code ?? null : $purchase_order->postal_code_shipping ?? null,
            ];

            $billingDetails = [
                'id' => $purchase_order->type === 'stock' ? $purchase_order->billing_id : null,
                'address' => $purchase_order->type === 'stock' ? $purchase_order->billing->address ?? null : $purchase_order->address_billing ?? null,
                'city' => $purchase_order->type === 'stock' ? $purchase_order->billing->city ?? null : $purchase_order->city_billing ?? null,
                'province' => $purchase_order->type === 'stock' ? $purchase_order->billing->province ?? null : $purchase_order->province_billing ?? null,
                'country' => $purchase_order->type === 'stock' ? $purchase_order->billing->country ?? null : $purchase_order->country_billing ?? null,
                'postal_code' => $purchase_order->type === 'stock' ? $purchase_order->billing->postal_code ?? null : $purchase_order->postal_code_billing ?? null,
            ];

            return [
                'id' => $purchase_order->id,
                'po_number' => $purchase_order->po_number,
                'description' => $purchase_order->description,
                'tax' => $purchase_order->tax,
                'total_price' => $purchase_order->total_price,
                'total_inventory_price' => $purchase_order->total_inventory_price,
                'total_additional_price' => $purchase_order->total_additional_price,
                'date' => $purchase_order->date,
                'status' => $purchase_order->status,
                'pic' => $pic,
                'po_items' => $poItems,
                'po_additonal_items' => $poAdditionalItems,
                'logs' => $purchase_order->logs,
                'telephone_billing' => $purchase_order->telephone_billing,
                'telephone_shipping' => $purchase_order->telephone_shipping,
                'type' => $purchase_order->type,
                'billing_pic' => $billing_pic,
                'shipping_pic' => $shipping_pic,
                'shipping' => $shippingDetails,
                'billing' => $billingDetails,
                'payment_term' => $purchase_order->payment_term,
                'payment_due_date' => $purchase_order->payment_due_date,
                'manufacture' => $purchase_order->manufacture_relation,
                'project_id' => $purchase_order->project_id,
                'shipping_term' => $purchase_order->shipping_term,
                'remarks' => $purchase_order->remarks,
                'discount_type' => $purchase_order->discount_type,
                'discount' => $purchase_order->discount
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $purchase_order->currentPage(),
                'per_page' => $purchase_order->perPage(),
                'total' => $purchase_order->total(),
                'last_page' => $purchase_order->lastPage(),
            ],
            'meta' => [
                'message' => 'Purchase Order data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function filterPurchaseOrder(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'nullable|in:Open,Hold,Revised,Approved,Rejected,Finished',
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
        $sortBy = $request->input('sort_by');

        $query = POInventory::with(['pic.employee', 'po_items.inventory.inventory', 'po_additional_items.unit', 'logs', 'billing_pic', 'shipping_pic', 'manufacture_relation'])
            ->when($request->type === 'stock', function ($query) {
                $query->with(['shipping', 'billing']);
            })
            ->when($request->type === 'project', function ($query) {});

        if ($status != null) {
            $query->where('status', $status);
        }

        if ($sortBy != null) {
            $query->orderBy('created_at', $sortBy);
        } else {
            $query->orderBy('created_at', 'asc');
        }

        $purchase_order = $query->paginate($perPage, ['*'], 'page', $page);

        $data = $purchase_order->map(function ($purchase_order) {
            // Map the PIC information
            $pic = $purchase_order->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $billing_pic = $purchase_order->billing_pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $shipping_pic = $purchase_order->shipping_pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $poItems = $purchase_order->po_items->map(function ($poItem) {
                $inventory = $poItem->inventory;
                $inventory_main = $inventory->inventory;
                $supplier = $inventory->supplier;

                return [
                    'inventory_items' => [
                        'id' => $inventory->id,
                        'inventory' => [
                            'id' => $inventory_main->id,
                            'code' => $inventory_main->code,
                            'alias' => $inventory_main->alias,
                            'description' => $inventory_main->description,
                            'unit' => $inventory_main->unit,
                            'unit_report' => $inventory_main->unit_report,
                            'supplier_product' => $inventory_main->supplierProduct,
                            'sub_category' => $inventory_main->sub_category,
                            'manufacturer' => $inventory_main->manufacture,
                            'price_list' => $inventory_main->price_list,
                            'tax' => $inventory_main->tax,
                            'inventory_source' => $inventory_main->inventory_source,
                            'hs_code' => $inventory_main->hs_code,
                            'attachment_path' => $inventory_main->attachment_path,
                            'status' => $inventory_main->status,
                        ],
                        'supplier' => [
                            'supplier_id' => $supplier->id,
                            'name' => $supplier->name
                        ],
                        'discount_1' => $inventory->discount_1,
                        'discount_type_1' => $inventory->discount_type_1,
                        'product_cost_1' => $inventory->product_cost_1,
                        'discount_2' => $inventory->discount_2,
                        'discount_type_2' => $inventory->discount_type_2,
                        'product_cost_2' => $inventory->product_cost_2,
                        'price_factor' => $inventory->price_factor,
                        'qty' => $inventory->qty,
                        'selling_price' => $inventory->selling_price,
                        'gross_margin' => $inventory->gross_margin,
                        'is_default' => $inventory->is_default
                    ],
                    'qty' => $poItem->qty,
                    'discount_type' => $poItem->discount_type,
                    'discount' => $poItem->discount,
                    'total_cost_per_product' => $poItem->total_cost_per_product,
                    'include_inventory_tax' => $poItem->include_inventory_tax
                ];
            });

            $poAdditionalItems = $purchase_order->po_additional_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_description' => $item->product_description,
                    'qty' => $item->qty,
                    'unit' => $item->unit,
                    'price_list' => $item->price_list,
                    'discount_type' => $item->discount_type,
                    'discount' => $item->discount,
                    'total_cost_per_product' => $item->total_cost_per_product
                ];
            });

            $shippingDetails = [
                'id' => $purchase_order->type === 'stock' ? $purchase_order->shipping_id : null,
                'address' => $purchase_order->type === 'stock' ? $purchase_order->shipping->address ?? null : $purchase_order->address_shipping ?? null,
                'city' => $purchase_order->type === 'stock' ? $purchase_order->shipping->city ?? null : $purchase_order->city_shipping ?? null,
                'province' => $purchase_order->type === 'stock' ? $purchase_order->shipping->province ?? null : $purchase_order->province_shipping ?? null,
                'country' => $purchase_order->type === 'stock' ? $purchase_order->shipping->country ?? null : $purchase_order->country_shipping ?? null,
                'postal_code' => $purchase_order->type === 'stock' ? $purchase_order->shipping->postal_code ?? null : $purchase_order->postal_code_shipping ?? null,
            ];

            $billingDetails = [
                'id' => $purchase_order->type === 'stock' ? $purchase_order->billing_id : null,
                'address' => $purchase_order->type === 'stock' ? $purchase_order->billing->address ?? null : $purchase_order->address_billing ?? null,
                'city' => $purchase_order->type === 'stock' ? $purchase_order->billing->city ?? null : $purchase_order->city_billing ?? null,
                'province' => $purchase_order->type === 'stock' ? $purchase_order->billing->province ?? null : $purchase_order->province_billing ?? null,
                'country' => $purchase_order->type === 'stock' ? $purchase_order->billing->country ?? null : $purchase_order->country_billing ?? null,
                'postal_code' => $purchase_order->type === 'stock' ? $purchase_order->billing->postal_code ?? null : $purchase_order->postal_code_billing ?? null,
            ];

            return [
                'id' => $purchase_order->id,
                'po_number' => $purchase_order->po_number,
                'description' => $purchase_order->description,
                'tax' => $purchase_order->tax,
                'total_price' => $purchase_order->total_price,
                'total_inventory_price' => $purchase_order->total_inventory_price,
                'total_additional_price' => $purchase_order->total_additional_price,
                'date' => $purchase_order->date,
                'status' => $purchase_order->status,
                'pic' => $pic,
                'po_items' => $poItems,
                'po_additonal_items' => $poAdditionalItems,
                'logs' => $purchase_order->logs,
                'telephone_billing' => $purchase_order->telephone_billing,
                'telephone_shipping' => $purchase_order->telephone_shipping,
                'type' => $purchase_order->type,
                'billing_pic' => $billing_pic,
                'shipping_pic' => $shipping_pic,
                'shipping' => $shippingDetails,
                'billing' => $billingDetails,
                'payment_term' => $purchase_order->payment_term,
                'payment_due_date' => $purchase_order->payment_due_date,
                'manufacture' => $purchase_order->manufacture_relation,
                'project_id' => $purchase_order->project_id,
                'shipping_term' => $purchase_order->shipping_term,
                'remarks' => $purchase_order->remarks,
                'discount_type' => $purchase_order->discount_type,
                'discount' => $purchase_order->discount
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $purchase_order->currentPage(),
                'per_page' => $purchase_order->perPage(),
                'total' => $purchase_order->total(),
                'last_page' => $purchase_order->lastPage(),
            ],
            'meta' => [
                'message' => 'Purchase order data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function changePOStatus(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required',
            'status' => 'nullable|in:Open,Hold,Revised,Approved,Rejected,Finished',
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
            $purchase_order = POInventory::where('id', $request->id)->first();

            if ($purchase_order) {

                if ($request->status == 'Finished') {
                    $po_items = POItems::where('po_id', $purchase_order->id)->get();

                    foreach ($po_items as $item) {
                        $inventory_items = InventoryItemMapping::where('id', $item->inventory_item_id)->first();
                        $qty = floatval($item->qty);
                        $invent_qty = floatval($inventory_items->qty);
                        $new_qty = $invent_qty + $qty;
                        $inventory_items->qty = strval($new_qty);
                        $inventory_items->save();
                    }
                }

                $purchase_order->status = $request->status;
                $purchase_order->save();
            }

            DB::commit();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Purchase order status successfully updated.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } catch (Exception $e) {
            DB::rollBack();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Purchase order status failed to update.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getPOInventory(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);
        $purchase_order = POInventory::with([
            'pic.employee',
            'po_items.inventory.inventory',
            'po_additional_items.unit',
            'logs',
            'billing_pic',
            'shipping_pic',
            'manufacture_relation'
        ])
            ->when($request->type === 'stock', function ($query) {
                $query->with(['shipping', 'billing']);
            })
            ->when($request->type === 'project', function ($query) {})
            ->orderBy('date', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $purchase_order->map(function ($purchase_order) {
            // Map the PIC information
            $pic = $purchase_order->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $billing_pic = $purchase_order->billing_pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $shipping_pic = $purchase_order->shipping_pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $poItems = $purchase_order->po_items->map(function ($poItem) {
                $inventory = $poItem->inventory;
                $inventory_main = $inventory->inventory;
                $supplier = $inventory->supplier;

                return [
                    'inventory_items' => [
                        'id' => $inventory->id,
                        'inventory' => [
                            'id' => $inventory_main->id,
                            'code' => $inventory_main->code,
                            'alias' => $inventory_main->alias,
                            'description' => $inventory_main->description,
                            'unit' => $inventory_main->unit,
                            'unit_report' => $inventory_main->unit_report,
                            'supplier_product' => $inventory_main->supplierProduct,
                            'sub_category' => $inventory_main->sub_category,
                            'manufacturer' => $inventory_main->manufacture,
                            'price_list' => $inventory_main->price_list,
                            'tax' => $inventory_main->tax,
                            'inventory_source' => $inventory_main->inventory_source,
                            'hs_code' => $inventory_main->hs_code,
                            'attachment_path' => $inventory_main->attachment_path,
                            'status' => $inventory_main->status,
                        ],
                        'supplier' => [
                            'supplier_id' => $supplier->id,
                            'name' => $supplier->name
                        ],
                        'discount_1' => $inventory->discount_1,
                        'discount_type_1' => $inventory->discount_type_1,
                        'product_cost_1' => $inventory->product_cost_1,
                        'discount_2' => $inventory->discount_2,
                        'discount_type_2' => $inventory->discount_type_2,
                        'product_cost_2' => $inventory->product_cost_2,
                        'price_factor' => $inventory->price_factor,
                        'qty' => $inventory->qty,
                        'selling_price' => $inventory->selling_price,
                        'gross_margin' => number_format($inventory->gross_margin, 2),
                        'is_default' => $inventory->is_default
                    ],
                    'qty' => $poItem->qty,
                    'discount_type' => $poItem->discount_type,
                    'discount' => $poItem->discount,
                    'total_cost_per_product' => $poItem->total_cost_per_product,
                    'include_inventory_tax' => $poItem->include_inventory_tax
                ];
            });

            $poAdditionalItems = $purchase_order->po_additional_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_description' => $item->product_description,
                    'qty' => $item->qty,
                    'unit' => $item->unit,
                    'price_list' => $item->price_list,
                    'discount_type' => $item->discount_type,
                    'discount' => $item->discount,
                    'total_cost_per_product' => $item->total_cost_per_product
                ];
            });

            $shippingDetails = [
                'id' => $purchase_order->type === 'stock' ? $purchase_order->shipping_id : null,
                'address' => $purchase_order->type === 'stock' ? $purchase_order->shipping->address ?? null : $purchase_order->address_shipping ?? null,
                'city' => $purchase_order->type === 'stock' ? $purchase_order->shipping->city ?? null : $purchase_order->city_shipping ?? null,
                'province' => $purchase_order->type === 'stock' ? $purchase_order->shipping->province ?? null : $purchase_order->province_shipping ?? null,
                'country' => $purchase_order->type === 'stock' ? $purchase_order->shipping->country ?? null : $purchase_order->country_shipping ?? null,
                'postal_code' => $purchase_order->type === 'stock' ? $purchase_order->shipping->postal_code ?? null : $purchase_order->postal_code_shipping ?? null,
            ];

            $billingDetails = [
                'id' => $purchase_order->type === 'stock' ? $purchase_order->billing_id : null,
                'address' => $purchase_order->type === 'stock' ? $purchase_order->billing->address ?? null : $purchase_order->address_billing ?? null,
                'city' => $purchase_order->type === 'stock' ? $purchase_order->billing->city ?? null : $purchase_order->city_billing ?? null,
                'province' => $purchase_order->type === 'stock' ? $purchase_order->billing->province ?? null : $purchase_order->province_billing ?? null,
                'country' => $purchase_order->type === 'stock' ? $purchase_order->billing->country ?? null : $purchase_order->country_billing ?? null,
                'postal_code' => $purchase_order->type === 'stock' ? $purchase_order->billing->postal_code ?? null : $purchase_order->postal_code_billing ?? null,
            ];

            return [
                'id' => $purchase_order->id,
                'po_number' => $purchase_order->po_number,
                'description' => $purchase_order->description,
                'tax' => $purchase_order->tax,
                'total_price' => $purchase_order->total_price,
                'total_inventory_price' => $purchase_order->total_inventory_price,
                'total_additional_price' => $purchase_order->total_additional_price,
                'date' => $purchase_order->date,
                'status' => $purchase_order->status,
                'pic' => $pic,
                'po_items' => $poItems,
                'po_additonal_items' => $poAdditionalItems,
                'logs' => $purchase_order->logs,
                'telephone_billing' => $purchase_order->telephone_billing,
                'telephone_shipping' => $purchase_order->telephone_shipping,
                'type' => $purchase_order->type,
                'billing_pic' => $billing_pic,
                'shipping_pic' => $shipping_pic,
                'shipping' => $shippingDetails,
                'billing' => $billingDetails,
                'payment_term' => $purchase_order->payment_term,
                'payment_due_date' => $purchase_order->payment_due_date,
                'manufacture' => $purchase_order->manufacture_relation,
                'project_id' => $purchase_order->project_id,
                'shipping_term' => $purchase_order->shipping_term,
                'remarks' => $purchase_order->remarks,
                'discount_type' => $purchase_order->discount_type,
                'discount' => $purchase_order->discount
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $purchase_order->currentPage(),
                'per_page' => $purchase_order->perPage(),
                'total' => $purchase_order->total(),
                'last_page' => $purchase_order->lastPage(),
            ],
            'meta' => [
                'message' => 'Purchase Order data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createPOLogs($action, $po_id, $po_number, $user_name)
    {
        switch ($action) {
            case 'createPO':
                $message = 'User ' . $user_name . ' just created purchase order with PO Number : ' . $po_number . ' with status OPEN.';
                break;
            case 'updatePO':
                $message = 'User ' . $user_name . ' just updated the purchase order with PO Number : ' . $po_number;
                break;
        }

        POLogs::create([
            'po_id' => $po_id,
            'message' => $message
        ]);
    }

    public function createAssemblyInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'no_ref' => 'required|string|unique:assembly_inventory,no_ref',
            'description' => 'required|string',
            'date' => 'required|date_format:Y-m-d',
            'qty' => 'required|string',
            'status' => 'required|boolean',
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
            'inventories' => 'required',
            'inventories.*.inventory_id' => [
                'required_with:inventories',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $inventories = array_column($request->inventories, 'inventory_id');
                    if (count(array_filter($inventories)) !== count(array_unique(array_filter($inventories)))) {
                        $fail('The ' . $attribute . ' has selected duplicate Inventory.');
                    }
                }
            ],
            'inventories.*.qty' => 'required_with:inventories|string',
            'inventories.*.type' => 'required_with:inventories|in:inventory,assembly',
            'additional_items' => 'nullable',
            'additional_items.*.product_description' => 'required_with:additional_items|string',
            'additional_items.*.qty' => 'required_with:additional_items|string',
            'additional_items.*.unit_id' => 'required_with:additional_items|exists:unit_of_measurement,id',
            'additional_items.*.price_list' => 'required_with:additional_items|string',
            'additional_items.*.discount_type' => 'required_with:additional_items|in:percent,price',
            'additional_items.*.discount' => 'required_with:additional_items|string'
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
            $assembly_qty = $request->qty;
            $total_inventory_price = 0;
            $total_inventory_price_per_assembly = 0;
            $total_price_per_assembly = 0;
            $total_additional_price = 0;
            $grand_total_price = 0;
            $assemblyItemsData = [];
            $assemblyAdditionalItemsData = [];
            //Calculate Assembly Items
            foreach ($request->inventories as $item) {
                $qty = floatval($item['qty']);
                $total_qty = $qty * floatval($assembly_qty);

                if ($item['type'] == 'inventory') {
                    $invent = InventoryItemMapping::where('id', $item['inventory_id'])->first();

                    // if ($total_qty > floatval($invent->qty)) {
                    //     $response = [
                    //         'data' => '',
                    //         'meta' => [
                    //             'message' => 'Failed to create assembly inventory. Inventory qty is not enough.',
                    //             'status_code' => Response::HTTP_FORBIDDEN
                    //         ]
                    //     ];
                    //     return response()->json($response, Response::HTTP_FORBIDDEN);
                    // }

                    $product_cost = floatval($invent->product_cost_2);
                    $each_product_cost = $product_cost * $qty;
                } else {
                    $assembly = AssemblyInventory::where('id', $item['inventory_id'])->first();

                    if ($total_qty > floatval($assembly->qty)) {
                        $response = [
                            'data' => '',
                            'meta' => [
                                'message' => 'Failed to create assembly inventory. Assembly qty is not enough.',
                                'status_code' => Response::HTTP_FORBIDDEN
                            ]
                        ];
                        return response()->json($response, Response::HTTP_FORBIDDEN);
                    }

                    $product_cost = floatval($assembly->total_price);
                    $each_product_cost = $product_cost * $qty;
                }

                $total_product_cost = $each_product_cost * floatval($assembly_qty);

                $total_inventory_price_per_assembly += $each_product_cost;
                $total_inventory_price += $total_product_cost;

                //Create PO Items
                $assemblyItemsData[] = [
                    'inventory_id' => $item['inventory_id'],
                    'qty' => $item['qty'],
                    'total_qty' => strval($total_qty),
                    'type' => $item['type'],
                    'each_product_cost' => strval($each_product_cost),
                    'total_product_cost' => strval($total_product_cost)
                ];
            }

            //Calculate Assembly Additional Items
            if (isset($request->additional_items) && !empty($request->additional_items)) {
                foreach ($request->additional_items as $i) {
                    $additional_price_list = floatval($i['price_list']);
                    $discount = $i['discount'];
                    $discount_type = $i['discount_type'];
                    $qty = floatval($i['qty']);
                    $additional_product_cost = $additional_price_list * $qty;

                    if ($discount != '0' && $discount_type == 'percent') {
                        $discount = floatval($discount);
                        $additional_product_cost = floatval(Calculation::calculateProductCostAfterDiscount($additional_product_cost, $discount));
                    } elseif ($discount != '0' && $discount_type == 'price') {
                        $discount = floatval($discount);
                        $additional_product_cost = floatval(Calculation::calculateProductCostAfterDiscountPrice($additional_product_cost, $discount));
                    }

                    $total_additional_price += $additional_product_cost;

                    //Create PO Items
                    $assemblyAdditionalItemsData[] = [
                        'product_description' => $i['product_description'],
                        'qty' => $i['qty'],
                        'unit_id' => $i['unit_id'],
                        'price_list' => $i['price_list'],
                        'discount' => $i['discount'],
                        'discount_type' => $i['discount_type'],
                        'total_product_cost' => strval($additional_product_cost)
                    ];
                }
            }

            $grand_total_price = $total_inventory_price + $total_additional_price;
            $total_price_per_assembly = $total_inventory_price_per_assembly + $total_additional_price;

            //Create PO
            $assemblyInventory = AssemblyInventory::create([
                'no_ref' => $request->no_ref,
                'description' => $request->description,
                'qty' => $request->qty,
                'total_inventory_price' => strval($total_inventory_price),
                'total_inventory_price_per_assembly' => strval($total_inventory_price_per_assembly),
                'total_additional_items_price' => strval($total_additional_price),
                'total_price' => strval($grand_total_price),
                'total_price_per_assembly' => strval($total_price_per_assembly),
                'date' => $request->date,
                'status' => $request->status
            ]);

            if ($assemblyInventory) {

                //Create Assembly Items
                foreach ($assemblyItemsData as $item) {
                    AssemblyItems::create([
                        'assembly_id' => $assemblyInventory->id,
                        'inventory_id' => $item['inventory_id'],
                        'qty' => $item['qty'],
                        'total_qty' => $item['total_qty'],
                        'type' => $item['type'],
                        'each_product_cost' => $item['each_product_cost'],
                        'total_product_cost' => $item['total_product_cost']
                    ]);
                }

                //Create Assembly Additional Items
                if (isset($assemblyAdditionalItemsData) && !empty($assemblyAdditionalItemsData)) {
                    foreach ($assemblyAdditionalItemsData as $additional_item) {
                        AssemblyAdditionalItems::create([
                            'assembly_id' => $assemblyInventory->id,
                            'product_description' => $additional_item['product_description'],
                            'qty' => $additional_item['qty'],
                            'unit_id' => $additional_item['unit_id'],
                            'price_list' => $additional_item['price_list'],
                            'discount_type' => $additional_item['discount_type'],
                            'discount' => $additional_item['discount'],
                            'total_product_cost' => $additional_item['total_product_cost']
                        ]);
                    }
                }

                //Create Assembly PIC
                foreach ($request->pic as $p) {
                    AssemblyPIC::create([
                        'pic_id' => $p['pic_id'],
                        'assembly_id' => $assemblyInventory->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully create new assembly inventory.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to create assembly inventory : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create assembly inventory.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updateAssemblyInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'no_ref' => [
                'required',
                'string',
                Rule::unique('assembly_inventory', 'no_ref')->ignore($request->id)
            ],
            'description' => 'required|string',
            'date' => 'required|date_format:Y-m-d',
            'qty' => 'required|string',
            'status' => 'required|boolean',
            'pic_new' => 'required',
            'pic_new.*.pic_id' => [
                'required_with:pic_new',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $picsNew = array_column($request->pic_new, 'pic_id');
                    if (count(array_filter($picsNew)) !== count(array_unique(array_filter($picsNew)))) {
                        $fail('The ' . $attribute . ' has choosen duplicate PIC.');
                    }
                }
            ],
            'pic_new.*.is_pic_internal' => 'required_with:pic_new',
            'inventories_new' => 'required',
            'inventories_new.*.inventory_id' => [
                'required_with:inventories_new',
                'string',
                function ($attribute, $value, $fail) use ($request) {
                    $inventories = array_column($request->inventories_new, 'inventory_id');
                    if (count(array_filter($inventories)) !== count(array_unique(array_filter($inventories)))) {
                        $fail('The ' . $attribute . ' has selected duplicate Inventory.');
                    }
                }
            ],
            'inventories_new.*.qty' => 'required_with:inventories_new|string',
            'inventories_new.*.type' => 'required_with:inventories_new|in:inventory,assembly',
            'additional_items_new' => 'nullable',
            'additional_items_new.*.id' => 'nullable|exists:assembly_additional_items,id',
            'additional_items_new.*.product_description' => 'required_with:additional_items_new|string',
            'additional_items_new.*.qty' => 'required_with:additional_items_new|string',
            'additional_items_new.*.unit_id' => 'required_with:additional_items_new|exists:unit_of_measurement,id',
            'additional_items_new.*.price_list' => 'required_with:additional_items_new|string',
            'additional_items_new.*.discount_type' => 'required_with:additional_items_new|in:percent,price',
            'additional_items_new.*.discount' => 'required_with:additional_items_new|string',
            'deleted_additional_item_ids' => 'nullable'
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
            $assembly_qty = $request->qty;
            $grand_total_price = 0;
            $total_inventory_price = 0;
            $total_additional_price = 0;
            $total_inventory_price_per_assembly = 0;
            $total_price_per_assembly = 0;
            $existingItems = AssemblyItems::where('assembly_id', $request->id)->get()->keyBy('inventory_id');
            $newInventoryIds = array_column($request->inventories_new, 'inventory_id');

            //Recalculate Assembly Items
            foreach ($request->inventories_new as $item) {
                $qty = floatval($item['qty']);
                $total_qty = $qty * floatval($assembly_qty);

                if ($item['type'] == 'inventory') {
                    $invent = InventoryItemMapping::where('id', $item['inventory_id'])->first();

                    // if ($total_qty > floatval($invent->qty)) {
                    //     $response = [
                    //         'data' => '',
                    //         'meta' => [
                    //             'message' => 'Failed to create assembly inventory. Inventory qty is not enough.',
                    //             'status_code' => Response::HTTP_FORBIDDEN
                    //         ]
                    //     ];
                    //     return response()->json($response, Response::HTTP_FORBIDDEN);
                    // }

                    $product_cost = floatval($invent->product_cost_2);
                    $each_product_cost = $product_cost * $qty;
                } else {
                    $assembly = AssemblyInventory::where('id', $item['inventory_id'])->first();

                    // if ($total_qty > floatval($assembly->qty)) {
                    //     $response = [
                    //         'data' => '',
                    //         'meta' => [
                    //             'message' => 'Failed to create assembly inventory. Assembly qty is not enough.',
                    //             'status_code' => Response::HTTP_FORBIDDEN
                    //         ]
                    //     ];
                    //     return response()->json($response, Response::HTTP_FORBIDDEN);
                    // }

                    $product_cost = floatval($assembly->total_price);
                    $each_product_cost = $product_cost * $qty;
                }

                $total_product_cost = $each_product_cost * floatval($assembly_qty);

                $total_inventory_price_per_assembly += $each_product_cost;
                $total_inventory_price += $total_product_cost;

                if ($existingItems->has($item['inventory_id'])) {
                    $assemblyItem = $existingItems->get($item['inventory_id']);
                    $assemblyItem->qty = $item['qty'];
                    $assemblyItem->total_qty = strval($total_qty);
                    $assemblyItem->type = $item['type'];
                    $assemblyItem->each_product_cost = strval($each_product_cost);
                    $assemblyItem->total_product_cost = strval($total_product_cost);
                    $assemblyItem->save();
                } else {
                    AssemblyItems::create([
                        'assembly_id' => $request->id,
                        'inventory_id' => $item['inventory_id'],
                        'qty' => $item['qty'],
                        'total_qty' => strval($total_qty),
                        'type' => $item['type'],
                        'each_product_cost' => strval($each_product_cost),
                        'total_product_cost' => strval($total_product_cost)
                    ]);
                }
            }

            foreach ($existingItems as $existingItem) {
                if (!in_array($existingItem->inventory_id, $newInventoryIds)) {
                    $existingItem->delete();
                }
            }

            if (isset($request->deleted_additional_item_ids) && !empty($request->deleted_additional_item_ids)) {
                AssemblyAdditionalItems::whereIn('id', $request->deleted_additional_item_ids)->delete();
            }

            if (isset($request->additional_items_new) && !empty($request->additional_items_new)) {
                foreach ($request->additional_items_new as $i) {
                    $additional_price_list = floatval($i['price_list']);
                    $discount = $i['discount'];
                    $discount_type = $i['discount_type'];
                    $qty = floatval($i['qty']);
                    $additional_product_cost = $additional_price_list * $qty;

                    if ($discount != '0' && $discount_type == 'percent') {
                        $discount = floatval($discount);
                        $additional_product_cost = floatval(Calculation::calculateProductCostAfterDiscount($additional_product_cost, $discount));
                    } elseif ($discount != '0' && $discount_type == 'price') {
                        $discount = floatval($discount);
                        $additional_product_cost = floatval(Calculation::calculateProductCostAfterDiscountPrice($additional_product_cost, $discount));
                    }

                    $total_additional_price += $additional_product_cost;

                    if ($i['id'] != null) {
                        $additional_item_assembly = AssemblyAdditionalItems::where('id', $i['id'])->first();
                        $additional_item_assembly->product_description = $i['product_description'];
                        $additional_item_assembly->qty = $i['qty'];
                        $additional_item_assembly->unit_id = $i['unit_id'];
                        $additional_item_assembly->price_list = $i['price_list'];
                        $additional_item_assembly->discount_type = $i['discount_type'];
                        $additional_item_assembly->discount = $i['discount'];
                        $additional_item_assembly->total_product_cost = strval($additional_product_cost);
                        $additional_item_assembly->save();
                    } else {
                        //Create Additional Items
                        AssemblyAdditionalItems::create([
                            'assembly_id' => $request->id,
                            'product_description' => $i['product_description'],
                            'qty' => $i['qty'],
                            'unit_id' => $i['unit_id'],
                            'price_list' => $i['price_list'],
                            'discount' => $i['discount'],
                            'discount_type' => $i['discount_type'],
                            'total_product_cost' => strval($additional_product_cost)
                        ]);
                    }
                }
            }

            $grand_total_price = $total_inventory_price + $total_additional_price;
            $total_price_per_assembly = $total_inventory_price_per_assembly + $total_additional_price;

            $assemblyInventory = AssemblyInventory::where('id', $request->id)->first();

            if ($assemblyInventory) {
                $assemblyInventory->no_ref = $request->no_ref;
                $assemblyInventory->description = $request->description;
                $assemblyInventory->qty = $request->qty;
                $assemblyInventory->total_price = strval($grand_total_price);
                $assemblyInventory->total_price_per_assembly = strval($total_price_per_assembly);
                $assemblyInventory->total_inventory_price = strval($total_inventory_price);
                $assemblyInventory->total_inventory_price_per_assembly = strval($total_inventory_price_per_assembly);
                $assemblyInventory->total_additional_items_price = strval($total_additional_price);
                $assemblyInventory->date = $request->date;
                $assemblyInventory->status = $request->status;
                $assemblyInventory->save();

                // Get existing PICs for the inventory
                $existingPics = AssemblyPIC::where('assembly_id', $request->id)->get()->keyBy('pic_id');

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
                        AssemblyPIC::create([
                            'pic_id' => $pic['pic_id'],
                            'assembly_id' => $request->id,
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
                AssemblyPIC::whereIn('id', $picsToDelete)->delete();

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Successfully update assembly inventory.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
        } catch (Exception $e) {
            DB::rollBack();
            Log::error("Failed to update assembly inventory : " . $e->getMessage());
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to update assembly inventory.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getAssemblyInventory(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);
        $assembly_inventory = AssemblyInventory::with([
            'pic.employee',
            'assembly_items.inventory',
            'assembly_items.assemblyInventory',
            'assembly_additional_items'
        ])
            ->orderBy('date', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $assembly_inventory->map(function ($assembly_inventory) {
            // Map the PIC information
            $pic = $assembly_inventory->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $assemblyItems = $assembly_inventory->assembly_items->map(function ($assembly_item) {

                if ($assembly_item->type == 'inventory') {
                    $raw_material_inventory = [
                        'id' => $assembly_item->inventory->id,
                        'inventory' => [
                            'id' => $assembly_item->inventory->inventory->id,
                            'code' => $assembly_item->inventory->inventory->code,
                            'alias' => $assembly_item->inventory->inventory->alias,
                            'description' => $assembly_item->inventory->inventory->description,
                            'unit' => $assembly_item->inventory->inventory->unit,
                            'unit_report' => $assembly_item->inventory->inventory->unit_report,
                            'supplier_product' => $assembly_item->inventory->inventory->supplierProduct,
                            'sub_category' => $assembly_item->inventory->inventory->sub_category,
                            'manufacturer' => $assembly_item->inventory->inventory->manufacturer,
                            'price_list' => $assembly_item->inventory->inventory->price_list,
                            'tax' => $assembly_item->inventory->inventory->tax,
                            'inventory_source' => $assembly_item->inventory->inventory->inventory_source,
                            'hs_code' => $assembly_item->inventory->inventory->hs_code,
                            'status' => $assembly_item->inventory->inventory->status
                        ],
                        'supplier' => $assembly_item->inventory->supplier,
                        'discount_1' => $assembly_item->inventory->discount_1,
                        'discount_type_1' => $assembly_item->inventory->discount_type_1,
                        'product_cost_1' => $assembly_item->inventory->product_cost_1,
                        'discount_2' => $assembly_item->inventory->discount_2,
                        'discount_type_2' => $assembly_item->inventory->discount_type_2,
                        'product_cost_2' => $assembly_item->inventory->product_cost_2,
                        'price_factor' => $assembly_item->inventory->price_factor,
                        'qty' => $assembly_item->inventory->qty,
                        'selling_price' => $assembly_item->inventory->selling_price,
                    ];
                }

                return [
                    'raw_material_inventory' => $raw_material_inventory ?? null,
                    'raw_material_assembly' => $assembly_item->assemblyInventory ?? null,
                    'qty' => $assembly_item->qty,
                    'total_qty' => $assembly_item->total_qty,
                    'type' => $assembly_item->type,
                    'each_product_cost' => $assembly_item->each_product_cost,
                    'total_product_cost' => $assembly_item->total_product_cost
                ];
            });

            $assemblyAdditionalItems = $assembly_inventory->assembly_additional_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_description' => $item->product_description,
                    'qty' => $item->qty,
                    'unit' => $item->unit,
                    'price_list' => $item->price_list,
                    'discount_type' => $item->discount_type,
                    'discount' => $item->discount,
                    'total_product_cost' => $item->total_product_cost
                ];
            });

            return [
                'id' => $assembly_inventory->id,
                'no_ref' => $assembly_inventory->no_ref,
                'date' => $assembly_inventory->date,
                'description' => $assembly_inventory->description,
                'qty' => $assembly_inventory->qty,
                'total_price' => $assembly_inventory->total_price,
                'total_price_per_assembly' => $assembly_inventory->total_price_per_assembly,
                'total_inventory_price_per_assembly' => $assembly_inventory->total_inventory_price_per_assembly,
                'total_inventory_price' => $assembly_inventory->total_inventory_price,
                'total_additional_items_price' => $assembly_inventory->total_additional_items_price,
                'status' => $assembly_inventory->status,
                'pic' => $pic,
                'assembly_inventory_items' => $assemblyItems,
                'assembly_additional_items' => $assemblyAdditionalItems
            ];
        });

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $assembly_inventory->currentPage(),
                'per_page' => $assembly_inventory->perPage(),
                'total' => $assembly_inventory->total(),
                'last_page' => $assembly_inventory->lastPage(),
            ],
            'meta' => [
                'message' => 'Assembly Inventory data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSimpleAssemblyInventory()
    {
        $assembly = AssemblyInventory::select('id', 'no_ref', 'description')->get();

        $response = [
            'data' => $assembly,
            'meta' => [
                'message' => 'Simple Assembly Inventory data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSimpleAssemblyList()
    {
        $assembly_inventory = AssemblyInventory::with([
            'pic.employee',
            'assembly_items.inventory',
            'assembly_items.assemblyInventory',
            'assembly_additional_items'
        ])
            ->orderBy('date', 'desc')
            ->get();

        $data = $assembly_inventory->map(function ($assembly_inventory) {
            // Map the PIC information
            $pic = $assembly_inventory->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            $assemblyItems = $assembly_inventory->assembly_items->map(function ($assembly_item) {

                if ($assembly_item->type == 'inventory') {
                    $raw_material_inventory = [
                        'id' => $assembly_item->inventory->id,
                        'inventory' => [
                            'id' => $assembly_item->inventory->inventory->id,
                            'code' => $assembly_item->inventory->inventory->code,
                            'alias' => $assembly_item->inventory->inventory->alias,
                            'description' => $assembly_item->inventory->inventory->description,
                            'unit' => $assembly_item->inventory->inventory->unit,
                            'unit_report' => $assembly_item->inventory->inventory->unit_report,
                            'supplier_product' => $assembly_item->inventory->inventory->supplierProduct,
                            'sub_category' => $assembly_item->inventory->inventory->sub_category,
                            'manufacturer' => $assembly_item->inventory->inventory->manufacturer,
                            'price_list' => $assembly_item->inventory->inventory->price_list,
                            'tax' => $assembly_item->inventory->inventory->tax,
                            'inventory_source' => $assembly_item->inventory->inventory->inventory_source,
                            'hs_code' => $assembly_item->inventory->inventory->hs_code,
                            'status' => $assembly_item->inventory->inventory->status
                        ],
                        'supplier' => $assembly_item->inventory->supplier,
                        'discount_1' => $assembly_item->inventory->discount_1,
                        'discount_type_1' => $assembly_item->inventory->discount_type_1,
                        'product_cost_1' => $assembly_item->inventory->product_cost_1,
                        'discount_2' => $assembly_item->inventory->discount_2,
                        'discount_type_2' => $assembly_item->inventory->discount_type_2,
                        'product_cost_2' => $assembly_item->inventory->product_cost_2,
                        'price_factor' => $assembly_item->inventory->price_factor,
                        'qty' => $assembly_item->inventory->qty,
                        'selling_price' => $assembly_item->inventory->selling_price,
                    ];
                }

                return [
                    'raw_material_inventory' => $raw_material_inventory ?? null,
                    'raw_material_assembly' => $assembly_item->assemblyInventory ?? null,
                    'qty' => $assembly_item->qty,
                    'total_qty' => $assembly_item->total_qty,
                    'type' => $assembly_item->type,
                    'each_product_cost' => $assembly_item->each_product_cost,
                    'total_product_cost' => $assembly_item->total_product_cost
                ];
            });

            $assemblyAdditionalItems = $assembly_inventory->assembly_additional_items->map(function ($item) {
                return [
                    'id' => $item->id,
                    'product_description' => $item->product_description,
                    'qty' => $item->qty,
                    'unit' => $item->unit,
                    'price_list' => $item->price_list,
                    'discount_type' => $item->discount_type,
                    'discount' => $item->discount,
                    'total_product_cost' => $item->total_product_cost
                ];
            });

            return [
                'id' => $assembly_inventory->id,
                'no_ref' => $assembly_inventory->no_ref,
                'date' => $assembly_inventory->date,
                'description' => $assembly_inventory->description,
                'qty' => $assembly_inventory->qty,
                'total_price' => $assembly_inventory->total_price,
                'total_price_per_assembly' => $assembly_inventory->total_price_per_assembly,
                'total_inventory_price_per_assembly' => $assembly_inventory->total_inventory_price_per_assembly,
                'total_inventory_price' => $assembly_inventory->total_inventory_price,
                'total_additional_items_price' => $assembly_inventory->total_additional_items_price,
                'status' => $assembly_inventory->status,
                'pic' => $pic,
                'assembly_inventory_items' => $assemblyItems,
                'assembly_additional_items' => $assemblyAdditionalItems
            ];
        });

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Assembly Inventory data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getInventoryAndAssembly(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $inventory = Inventory::with(['unit', 'inventory_items', 'unit_report', 'supplierProduct'])
            ->orderBy('code', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        $assembly_inventory = AssemblyInventory::with([
            'pic.employee',
            'assembly_items.inventory',
            'assembly_items.assemblyInventory',
            'assembly_additional_items'
        ])
            ->orderBy('date', 'desc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = collect()
            ->merge(
                $inventory->map(function ($inventory) {
                    $total_qty = $inventory->inventory_items->sum('qty');
                    $highest_selling_price = $inventory->inventory_items->max('selling_price');

                    return [
                        'id' => $inventory->id,
                        'code' => $inventory->code,
                        'description' => $inventory->description,
                        'qty' => $total_qty,
                        'price_list' => $inventory->price_list,
                        'selling_price' => $highest_selling_price,
                        'type' => 'inventory'
                    ];
                })
            )
            ->merge(
                $assembly_inventory->map(function ($assembly) {
                    return [
                        'id' => $assembly->id,
                        'code' => $assembly->no_ref,
                        'description' => $assembly->description,
                        'qty' => $assembly->qty,
                        'price_list' => $assembly->total_price_per_assembly,
                        'selling_price' => null,
                        'type' => 'assembly'
                    ];
                })
            );

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => max($inventory->currentPage(), $assembly_inventory->currentPage()),
                'per_page' => $perPage,
                'total' => $inventory->total() + $assembly_inventory->total(),
            ],
            'meta' => [
                'message' => 'Inventories and Assembly data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function filterInventoryAndAssembly(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

        $validator = Validator::make($request->all(), [
            'type' => 'required|in:assembly,inventory',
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

        $type = $request->input('type');
        $data = collect();
        $totalItems = 0;

        if ($type === 'inventory') {
            $inventory = Inventory::with(['unit', 'inventory_items', 'unit_report', 'supplierProduct'])
                ->orderBy('code', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);

            $data = $inventory->map(function ($inventory) {
                $total_qty = $inventory->inventory_items->sum('qty');
                $highest_selling_price = $inventory->inventory_items->max('selling_price');

                return [
                    'id' => $inventory->id,
                    'code' => $inventory->code,
                    'description' => $inventory->description,
                    'qty' => $total_qty,
                    'price_list' => $inventory->price_list,
                    'selling_price' => $highest_selling_price,
                    'type' => 'inventory'
                ];
            });

            $totalItems = $inventory->total();
        } elseif ($type === 'assembly') {
            $assembly_inventory = AssemblyInventory::with([
                'pic.employee',
                'assembly_items.inventory',
                'assembly_items.assemblyInventory',
                'assembly_additional_items'
            ])
                ->orderBy('date', 'desc')
                ->paginate($perPage, ['*'], 'page', $page);

            $data = $assembly_inventory->map(function ($assembly) {
                return [
                    'id' => $assembly->id,
                    'code' => $assembly->no_ref,
                    'description' => $assembly->description,
                    'qty' => $assembly->qty,
                    'price_list' => $assembly->total_price_per_assembly,
                    'selling_price' => null,
                    'type' => 'assembly'
                ];
            });

            $totalItems = $assembly_inventory->total();
        }

        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $totalItems,
            ],
            'meta' => [
                'message' => 'Inventories and Assembly data retrieved.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function searchInventoryAndAssembly(Request $request)
    {
        $perPage = $request->query('per_page', 10);
        $page = $request->query('page', 1);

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

        $search = $request->input('search');

        $inventoryQuery = Inventory::with(['unit', 'inventory_items', 'unit_report', 'supplierProduct'])
            ->orderBy('code', 'asc');

        // Apply search filter if "search" parameter is provided
        if ($search) {
            $inventoryQuery->where(function ($query) use ($search) {
                $query->where('code', 'like', "%$search%")
                    ->orWhere('description', 'like', "%$search%");
            });
        }

        $inventory = $inventoryQuery->paginate($perPage, ['*'], 'page', $page);

        // Map inventory data
        $inventoryData = $inventory->map(function ($inventory) {
            $total_qty = $inventory->inventory_items->sum('qty');
            $highest_selling_price = $inventory->inventory_items->max('selling_price');

            return [
                'id' => $inventory->id,
                'code' => $inventory->code,
                'description' => $inventory->description,
                'qty' => $total_qty,
                'price_list' => $inventory->price_list,
                'selling_price' => $highest_selling_price,
                'type' => 'inventory'
            ];
        });

        // Assembly Inventory query
        $assemblyQuery = AssemblyInventory::with([
            'pic.employee',
            'assembly_items.inventory',
            'assembly_items.assemblyInventory',
            'assembly_additional_items'
        ])
            ->orderBy('date', 'desc');

        // Apply search filter if "search" parameter is provided
        if ($search) {
            $assemblyQuery->where(function ($query) use ($search) {
                $query->where('no_ref', 'like', "%$search%")
                    ->orWhere('description', 'like', "%$search%");
            });
        }

        $assemblyInventory = $assemblyQuery->paginate($perPage, ['*'], 'page', $page);

        // Map assembly inventory data
        $assemblyData = $assemblyInventory->map(function ($assembly) {
            return [
                'id' => $assembly->id,
                'code' => $assembly->no_ref,
                'description' => $assembly->description,
                'qty' => $assembly->qty,
                'price_list' => $assembly->total_price_per_assembly,
                'selling_price' => null,
                'type' => 'assembly'
            ];
        });

        // Combine data
        $data = $inventoryData->merge($assemblyData);

        // Prepare response
        $response = [
            'data' => $data,
            'pagination' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $inventory->total() + $assemblyInventory->total(),
            ],
            'meta' => [
                'message' => 'Search results for inventories and assembly items retrieved successfully.',
                'status_code' => Response::HTTP_OK
            ]
        ];

        return response()->json($response, Response::HTTP_OK);
    }

    public function createWarehouse(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:warehouse,name',
            'description' => 'string|nullable',
            'address' => 'required|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'maps_url' => 'required|string'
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

        $warehouse = Warehouse::create([
            'name' => $request->name,
            'description' => $request->description,
            'address' => $request->address,
            'city' => $request->city,
            'province' => $request->province,
            'country' => $request->country,
            'postal_code' => $request->postal_code,
            'maps_url' => $request->maps_url
        ]);

        if ($warehouse) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create warehouse.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create warehouse.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function getWarehouse()
    {
        $warehouse = Warehouse::orderBy('name', 'asc')->get();

        $response = [
            'data' => $warehouse,
            'meta' => [
                'message' => 'Successfully get warehouse.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function updateWarehouse(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:warehouse,id',
            'name' => [
                'required',
                'string',
                Rule::unique('warehouse', 'name')->ignore($request->id)
            ],
            'description' => 'nullable|string',
            'address' => 'required|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'maps_url' => 'required|string',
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

        $warehouse = Warehouse::where('id', $request->id)->first();
        $warehouse->name = $request->name;
        $warehouse->description = $request->description;
        $warehouse->address = $request->address;
        $warehouse->city = $request->city;
        $warehouse->province = $request->province;
        $warehouse->country = $request->country;
        $warehouse->postal_code = $request->postal_code;
        $warehouse->maps_url = $request->maps_url;
        $warehouse->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update warehouse.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function createBillingAddress(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:billing_address,name',
            'description' => 'string|nullable',
            'address' => 'required|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'maps_url' => 'required|string'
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

        $billing = BillingAddress::create([
            'name' => $request->name,
            'description' => $request->description,
            'address' => $request->address,
            'city' => $request->city,
            'province' => $request->province,
            'country' => $request->country,
            'postal_code' => $request->postal_code,
            'maps_url' => $request->maps_url
        ]);

        if ($billing) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create billing address.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create billing address.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function updateBillingAddress(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:billing_address,id',
            'name' => [
                'required',
                'string',
                Rule::unique('billing_address', 'name')->ignore($request->id)
            ],
            'description' => 'nullable|string',
            'address' => 'required|string',
            'city' => 'required|string',
            'province' => 'required|string',
            'country' => 'required|string',
            'postal_code' => 'required|string|regex:/^\d+$/',
            'maps_url' => 'required|string',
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

        $billing = BillingAddress::where('id', $request->id)->first();
        $billing->name = $request->name;
        $billing->description = $request->description;
        $billing->address = $request->address;
        $billing->city = $request->city;
        $billing->province = $request->province;
        $billing->country = $request->country;
        $billing->postal_code = $request->postal_code;
        $billing->maps_url = $request->maps_url;
        $billing->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Successfully update billing address.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getBillingAddress()
    {
        $billing = BillingAddress::orderBy('name', 'asc')->get();

        $response = [
            'data' => $billing,
            'meta' => [
                'message' => 'Successfully get billing address.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function addManufacture(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:manufacturer,name',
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

        $result = Manufacture::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($result) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create Manufacture.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create Manufacture.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editManufacture(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:manufacturer,id',
            'name' => [
                'required',
                'string',
                Rule::unique('manufacturer', 'name')->ignore($request->id),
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

        $data = Manufacture::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Manufacture not found.',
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
                'message' => 'Successfully update Manufacture.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getManufacture()
    {
        $data = Manufacture::orderBy('name', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get Manufacture.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function addSubCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|unique:sub_category,name',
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

        $result = InventorySubCategory::create([
            'name' => $request->name,
            'description' => $request->description
        ]);

        if ($result) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully create sub category.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to create sub category.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        }
    }

    public function editSubCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:sub_category,id',
            'name' => [
                'required',
                'string',
                Rule::unique('sub_category', 'name')->ignore($request->id),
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

        $data = InventorySubCategory::find($request->id);

        if (!$data) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Sub category not found.',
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
                'message' => 'Successfully update sub category.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function getSubCategory()
    {
        $data = InventorySubCategory::orderBy('name', 'asc')->get();

        $response = [
            'data' => $data,
            'meta' => [
                'message' => 'Successfully get sub category.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }

    public function deleteSubCategory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:sub_category,id'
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

        $check = SupplierProductMapping::where('sub_category', $request->id)->first();
        $check_invent = Inventory::where('sub_category_id', $request->id)->first();

        if ($check || $check_invent) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete sub category. Sub category is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = InventorySubCategory::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete sub category.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function deleteManufacture(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:manufacturer,id'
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

        $check = SupplierProductMapping::where('manufacture', $request->id)->first();
        $check_invent = Inventory::where('manufacture_id', $request->id)->first();
        $check_po = POInventory::where('manufacture', $request->id)->first();

        if ($check || $check_invent || $check_po) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete manufacture. Manufacture is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = Manufacture::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete manufacture.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function deleteWarehouse(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:warehouse,id'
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

        $check_po = POInventory::where('shipping_id', $request->id)->first();

        if ($check_po) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete warehouse. Warehouse is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = Warehouse::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete warehouse.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }

    public function deleteBillingAddress(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|exists:billing_address,id'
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

        $check_po = POInventory::where('billing_id', $request->id)->first();

        if ($check_po) {
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Failed to delete billing address. Billing address is in used.',
                    'status_code' => Response::HTTP_FORBIDDEN
                ]
            ];
            return response()->json($response, Response::HTTP_FORBIDDEN);
        } else {
            $delete = BillingAddress::where('id', $request->id)->delete();
            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Successfully delete billing address.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        }
    }
}
