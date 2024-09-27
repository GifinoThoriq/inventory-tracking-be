<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Helpers\Calculation;
use App\Models\InventoryPhotos;
use App\Models\InventoryPIC;
use App\Models\POInventory;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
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

        if ($check) {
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
            'name' => 'required|string',
            'code' => 'required|string|unique:inventory,code',
            'description' => 'required|string',
            'unit_id' => 'required|exists:unit_of_measurement,id',
            'supplier_product_id' => 'required|exists:supplier_product,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'product_cost' => 'required',
            'selling_price' => 'required',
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
            //Add inventory
            $createInventory = Inventory::create([
                'name' => $request->name,
                'code' => $request->code,
                'description' => $request->description,
                'unit_id' => $request->unit_id,
                'supplier_product_id' => $request->supplier_product_id,
                'supplier_id' => $request->supplier_id,
                'product_cost' => $request->product_cost,
                'selling_price' => $request->selling_price,
                'status' => $request->status,
                'qty' => 0
            ]);

            if ($createInventory) {
                //Create Inventory PIC
                foreach ($request->pic as $p) {
                    $createPic = InventoryPIC::create([
                        'pic_id' => $p['pic_id'],
                        'inventory_id' => $createInventory->id,
                        'is_pic_internal' => $p['is_pic_internal']
                    ]);
                }

                DB::commit();
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Inventory added successfully.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            }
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

        $inventory = Inventory::with(['pic.employee', 'unit', 'supplierProduct', 'supplier'])
            ->orderBy('code', 'asc')
            ->paginate($perPage, ['*'], 'page', $page);

        $data = $inventory->map(function ($inventory) {
            // Map the PIC information
            $pic = $inventory->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $inventory->id,
                'name' => $inventory->name,
                'code' => $inventory->code,
                'description' => $inventory->description,
                'unit_id' => $inventory->unit_id,
                'supplier_product_id' => $inventory->supplier_product_id,
                'supplier_id' => $inventory->supplier_id,
                'product_cost' => $inventory->product_cost,
                'selling_price' => $inventory->selling_price,
                'status' => $inventory->status,
                'qty' => $inventory->qty,
                'pic' => $pic,
                'unit' => $inventory->unit,
                'supplier_product' => $inventory->supplierProduct,
                'supplier' => $inventory->supplier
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

    public function updateInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'id' => 'required|string',
            'name' => 'required|string',
            'code' => [
                'required',
                'string',
                Rule::unique('inventory', 'code')->ignore($request->id),
            ],
            'description' => 'required|string',
            'unit_id' => 'required|exists:unit_of_measurement,id',
            'supplier_product_id' => 'required|exists:supplier_product,id',
            'supplier_id' => 'required|exists:suppliers,id',
            'product_cost' => 'required',
            'selling_price' => 'required',
            'status' => 'required|boolean',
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
            'pic_new.*.is_pic_internal' => 'required_with:pic_new'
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
            $inventory = Inventory::where('id', $request->id)->first();
            $inventory->name = $request->name;
            $inventory->code = $request->code;
            $inventory->description = $request->description;
            $inventory->unit_id = $request->unit_id;
            $inventory->supplier_product_id = $request->supplier_product_id;
            $inventory->supplier_id = $request->supplier_id;
            $inventory->product_cost = $request->product_cost;
            $inventory->selling_price = $request->selling_price;
            $inventory->status = $request->status;
            $inventory->save();

            // Get existing PICs for the inventory
            $existingPics = InventoryPIC::where('inventory_id', $request->id)->get()->keyBy('pic_id');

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
                    InventoryPIC::create([
                        'pic_id' => $pic['pic_id'],
                        'inventory_id' => $request->id,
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
            InventoryPIC::whereIn('id', $picsToDelete)->delete();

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
            'pic.employee',
            'unit',
            'supplierProduct',
            'supplier'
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
            // Map the PIC information
            $pic = $inventory->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $inventory->id,
                'name' => $inventory->name,
                'code' => $inventory->code,
                'description' => $inventory->description,
                'unit_id' => $inventory->unit_id,
                'supplier_product_id' => $inventory->supplier_product_id,
                'supplier_id' => $inventory->supplier_id,
                'product_cost' => $inventory->product_cost,
                'selling_price' => $inventory->selling_price,
                'status' => $inventory->status,
                'qty' => $inventory->qty,
                'pic' => $pic,
                'unit' => $inventory->unit,
                'supplier_product' => $inventory->supplierProduct,
                'supplier' => $inventory->supplier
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
            $inventory = Inventory::with(['pic.employee', 'unit', 'supplierProduct', 'supplier'])
                ->where('name', 'LIKE', "%{$searchTerm}%")
                ->orderBy('code', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        } else {
            $inventory = Inventory::with(['pic.employee', 'unit', 'supplierProduct', 'supplier'])
                ->orderBy('code', 'asc')
                ->paginate($perPage, ['*'], 'page', $page);
        }

        $data = $inventory->map(function ($inventory) {
            // Map the PIC information
            $pic = $inventory->pic->map(function ($pic) {
                return [
                    'pic_id' => $pic->pic_id,
                    'is_pic_internal' => $pic->is_pic_internal,
                    'name' => $pic->employee->name,
                ];
            });

            return [
                'id' => $inventory->id,
                'name' => $inventory->name,
                'code' => $inventory->code,
                'description' => $inventory->description,
                'unit_id' => $inventory->unit_id,
                'supplier_product_id' => $inventory->supplier_product_id,
                'supplier_id' => $inventory->supplier_id,
                'product_cost' => $inventory->product_cost,
                'selling_price' => $inventory->selling_price,
                'status' => $inventory->status,
                'qty' => $inventory->qty,
                'pic' => $pic,
                'unit' => $inventory->unit,
                'supplier_product' => $inventory->supplierProduct,
                'supplier' => $inventory->supplier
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

    public function createPOInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'inventory_id' => 'required|string',
            'po_number' => 'required|string|unique:inventory_purchase_order,po_number',
            'po_description' => 'nullable|string',
            'quantity' => 'required|integer|min:1'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $purchaseOrder = POInventory::create([
            'inventory_id' => $request->inventory_id,
            'po_number' => $request->po_number,
            'po_description' => $request->po_description,
            'quantity' => $request->quantity,
            'pic' => $this->user->id,
        ]);

        if ($purchaseOrder) {
            $inventory = Inventory::find($request->inventory_id);

            if ($inventory) {
                $inventory->total_quantity += $request->quantity;
                $inventory->save();

                $response = [
                    'data' => $inventory,
                    'meta' => [
                        'message' => 'Successfully add inventory purchase order.',
                        'status_code' => Response::HTTP_OK
                    ]
                ];
                return response()->json($response, Response::HTTP_OK);
            } else {
                $response = [
                    'data' => '',
                    'meta' => [
                        'message' => 'Inventory not found.',
                        'status_code' => Response::HTTP_BAD_REQUEST
                    ]
                ];
                return response()->json($response, Response::HTTP_BAD_REQUEST);
            }
        } else {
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

    public function getPOInventory(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'inventory_id' => 'required|string',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $poInventory = POInventory::where('inventory_id', $request->inventory_id)->get();

        $response = [
            'data' => $poInventory,
            'meta' => [
                'message' => 'Inventory purchase order found.',
                'status_code' => Response::HTTP_OK
            ]
        ];
        return response()->json($response, Response::HTTP_OK);
    }
}
