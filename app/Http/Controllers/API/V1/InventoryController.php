<?php

namespace App\Http\Controllers\API\V1;

use App\Http\Controllers\Controller;
use App\Models\Inventory;
use App\Models\ProductCategory;
use App\Models\Unit;
use App\Models\User;
use App\Helpers\Calculation;
use App\Models\InventoryPhotos;
use App\Models\POInventory;
use Illuminate\Http\Request;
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
            'product_code' => 'required|string|unique:inventory,product_code',
            'unit_id' => 'required|integer',
            'product_category_id' => 'required|integer',
            'unit_cost' => 'required|string|min:1',
            'supplier_id' => 'required|string',
            'photos' => 'nullable|array',
            'photos.*.photo_url' => 'nullable|string|max:255',
            'photos.*.position' => 'nullable|integer|min:1|max:3',
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $sellingPrice = Calculation::calculateSellingPrice($request->unit_cost);

        $createInventory = Inventory::create([
            'name' => $request->name,
            'product_code' => $request->product_code,
            'unit_id' => $request->unit_id,
            'total_quantity' => 0,
            'product_category_id' => $request->product_category_id,
            'unit_cost' => $request->unit_cost,
            'selling_price' => strval($sellingPrice),
            'supplier_id' => $request->supplier_id,
            'pic' => $this->user->id
        ]);

        if ($createInventory) {

            $response = [
                'data' => '',
                'meta' => [
                    'message' => 'Inventory added successfully.',
                    'status_code' => Response::HTTP_OK
                ]
            ];
            return response()->json($response, Response::HTTP_OK);
        } else {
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
        $inventory = Inventory::with(['employee', 'unit', 'product_category', 'poInventory'])->orderBy('product_code', 'asc')->get();

        $response = [
            'data' => $inventory,
            'meta' => [
                'message' => 'Successfully get inventory.',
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
            'unit_id' => 'required|integer',
            'product_category_id' => 'required|integer',
            'unit_cost' => 'required|string|min:1',
            'supplier_id' => 'required|string'
        ]);

        if ($validator->fails()) {
            $response = [
                'message' => $validator->errors()->all()[0],
                'data' => ''
            ];
            return response()->json($response, Response::HTTP_BAD_REQUEST);
        }

        $inventory = Inventory::where('id', $request->id)->first();
        $sellingPrice = Calculation::calculateSellingPrice($request->unit_cost);

        $inventory->name = $request->name;
        $inventory->unit_id = $request->unit_id;
        $inventory->product_category_id = $request->product_category_id;
        $inventory->unit_cost = $request->unit_cost;
        $inventory->selling_price = strval($sellingPrice);
        $inventory->supplier_id = $request->supplier_id;
        $inventory->save();

        $response = [
            'data' => '',
            'meta' => [
                'message' => 'Inventory updated successfully.',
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
