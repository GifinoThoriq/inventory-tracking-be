<?php

use App\Http\Controllers\API\V1\AwsCognitoAuthController;
use App\Http\Controllers\API\V1\InventoryController;
use App\Http\Controllers\API\V1\ProfileController;
use App\Http\Controllers\API\V1\RoleController;
use App\Http\Controllers\API\V1\UsersController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider and all of them will
| be assigned to the "api" middleware group. Make something great!
|
*/

Route::group(['prefix' => 'v1', 'middleware' => ['verifytoken']], function () {
    Route::post('create-customer', [UsersController::class, 'addCustomer']);
    Route::get('customers', [UsersController::class, 'getCustomers']);
    Route::post('update-customer', [UsersController::class, 'updateCustomer']);
    Route::delete('delete-customer', [UsersController::class, 'deleteCustomer']);
    Route::post('create/customer-category', [UsersController::class, 'addCustomerCategory']);
    Route::get('customer-category', [UsersController::class, 'getCustomerCategory']);
    Route::get('pic', [UsersController::class, 'getPIC']);
    Route::post('delete/customer-category', [UsersController::class, 'deleteCustomerCategory']);
    Route::post('filter-customer', [UsersController::class, 'filterCustomer']);
    Route::post('search-customer', [UsersController::class, 'searchCustomer']);

    Route::post('create-supplier', [UsersController::class, 'addSuppliers']);
    Route::get('suppliers', [UsersController::class, 'getSuppliers']);
    Route::post('update-supplier', [UsersController::class, 'updateSupplier']);
    Route::delete('delete-supplier', [UsersController::class, 'deleteSupplier']);
    Route::post('filter-supplier', [UsersController::class, 'filterSupplier']);
    Route::post('search-supplier', [UsersController::class, 'searchSupplier']);
    
    Route::get('employee', [UsersController::class, 'getEmployee']);
    Route::post('update-employee', [UsersController::class, 'updateEmployee']);
    Route::post('filter-employee', [UsersController::class, 'filterEmployee']);
    Route::post('search-employee', [UsersController::class, 'searchEmployee']);

    //Profile API
    Route::get('profile', [ProfileController::class, 'getProfile']);
    Route::post('update-profile', [ProfileController::class, 'updateProfile']);

    //Role API
    Route::get('all-roles', [RoleController::class, 'getAllRoles']);
    Route::post('create-role', [RoleController::class, 'createRole']);
    Route::post('assign-rolemapping', [RoleController::class, 'assignRole']);
    Route::get('role', [RoleController::class, 'getRole']);
    Route::get('action-options', [RoleController::class, 'getActionOptions']);
    Route::post('delete-role', [RoleController::class, 'deleteRole']);

    //Inventory API
    Route::post('create-unit', [InventoryController::class, 'createUnit']);
    Route::get('units', [InventoryController::class, 'getUnits']);
    Route::post('create/product-category', [InventoryController::class, 'createProductCategory']);
    Route::get('product-category', [InventoryController::class, 'getProductCategory']);
    Route::get('delete/product-category', [InventoryController::class, 'deleteProductCategory']);
    Route::post('create-inventory', [InventoryController::class, 'createInventory']);
    Route::get('inventory', [InventoryController::class, 'getInventory']);
    Route::post('update-inventory', [InventoryController::class, 'updateInventory']);
    Route::post('create/po-inventory', [InventoryController::class, 'createPOInventory']);
    Route::get('po-inventory', [InventoryController::class, 'getPOInventory']);
    Route::post('logout', [AwsCognitoAuthController::class, 'logout']);
});

Route::group(['prefix' => 'v1/cognito'], function () {
    Route::post('register', [AwsCognitoAuthController::class, 'registerEmployeeUser']);
    Route::post('login', [AwsCognitoAuthController::class, 'login']);
    Route::post('new-password', [AwsCognitoAuthController::class, 'forceChangePassword']);
    Route::post('delete-employee', [AwsCognitoAuthController::class, 'deleteEmployee']);
});
