<?php

use App\Http\Controllers\API\V1\AwsCognitoAuthController;
use App\Http\Controllers\API\V1\InventoryController;
use App\Http\Controllers\API\V1\ProfileController;
use App\Http\Controllers\API\V1\ProjectController;
use App\Http\Controllers\API\V1\QuotationController;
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
    //Customer API
    Route::post('create-customer', [UsersController::class, 'addCustomer']);
    Route::get('customers', [UsersController::class, 'getCustomers']);
    Route::post('update-customer', [UsersController::class, 'updateCustomer']);
    Route::delete('delete-customer', [UsersController::class, 'deleteCustomer']);
    Route::post('create/customer-category', [UsersController::class, 'addCustomerCategory']);
    Route::post('edit/customer-category', [UsersController::class, 'editCustomerCategory']);
    Route::delete('delete/customer-category', [UsersController::class, 'deleteCustomerCategory']);
    Route::get('customer-category', [UsersController::class, 'getCustomerCategory']);
    Route::post('create/loyal-customer', [UsersController::class, 'addLoyalCustomerProgram']);
    Route::post('edit/loyal-customer', [UsersController::class, 'editLoyalCustomerProgram']);
    Route::get('loyal-customer', [UsersController::class, 'getLoyalCustomerProgram']);
    Route::delete('delete/loyal-customer', [UsersController::class, 'deleteLoyalCustomer']);
    Route::post('create/customer-sector', [UsersController::class, 'addCustomerSector']);
    Route::post('edit/customer-sector', [UsersController::class, 'editCustomerSector']);
    Route::get('customer-sector', [UsersController::class, 'getCustomerSector']);
    Route::delete('delete/customer-sector', [UsersController::class, 'deleteCustomerSector']);
    Route::post('create/customer-firm', [UsersController::class, 'addCustomerFirm']);
    Route::post('edit/customer-firm', [UsersController::class, 'editCustomerFirm']);
    Route::get('customer-firm', [UsersController::class, 'getCustomerFirm']);
    Route::delete('delete/customer-firm', [UsersController::class, 'deleteCustomerFirm']);
    Route::get('pic', [UsersController::class, 'getPIC']);
    Route::post('filter-customer', [UsersController::class, 'filterCustomer']);
    Route::post('search-customer', [UsersController::class, 'searchCustomer']);

    Route::post('create-supplier', [UsersController::class, 'addSuppliers']);
    Route::get('suppliers', [UsersController::class, 'getSuppliers']);
    Route::post('update-supplier', [UsersController::class, 'updateSupplier']);
    Route::delete('delete-supplier', [UsersController::class, 'deleteSupplier']);
    Route::post('filter-supplier', [UsersController::class, 'filterSupplier']);
    Route::post('search-supplier', [UsersController::class, 'searchSupplier']);
    Route::post('create/supplier-product', [UsersController::class, 'addSupplierProduct']);
    Route::post('edit/supplier-product', [UsersController::class, 'editSupplierProduct']);
    Route::get('supplier-product', [UsersController::class, 'getSupplierProduct']);
    Route::delete('delete/supplier-product', [UsersController::class, 'deleteSupplierProduct']);
    Route::post('create/supplier-source', [UsersController::class, 'addSupplierSource']);
    Route::post('edit/supplier-source', [UsersController::class, 'editSupplierSource']);
    Route::get('supplier-source', [UsersController::class, 'getSupplierSource']);
    Route::delete('delete/supplier-source', [UsersController::class, 'deleteSupplierSource']);

    Route::get('employee', [UsersController::class, 'getEmployee']);
    Route::post('update-employee', [UsersController::class, 'updateEmployee']);
    Route::post('filter-employee', [UsersController::class, 'filterEmployee']);
    Route::post('search-employee', [UsersController::class, 'searchEmployee']);
    Route::get('employee-contract', [UsersController::class, 'getEmployeeContract']);
    Route::post('create/employee-contract', [UsersController::class, 'createEmployeeContract']);
    Route::post('edit/employee-contract', [UsersController::class, 'editEmployeeContract']);
    Route::delete('delete/employee-contract', [UsersController::class, 'deleteEmployeeContract']);

    //Profile API
    Route::get('profile', [ProfileController::class, 'getProfile']);
    Route::post('update-profile', [ProfileController::class, 'updateProfile']);

    //Role API
    Route::get('all-roles', [RoleController::class, 'getAllRoles']);
    Route::post('search-roles', [RoleController::class, 'searchAllRoles']);
    Route::post('create-role', [RoleController::class, 'createRole']);
    Route::post('edit-role', [RoleController::class, 'editRole']);
    Route::post('assign-role', [RoleController::class, 'assignRole']);
    Route::get('user-byrole', [RoleController::class, 'getUserByRole']);
    Route::post('search/user-byrole', [RoleController::class, 'searchUserByRole']);
    Route::get('action-options', [RoleController::class, 'getActionOptions']);
    Route::post('delete-role', [RoleController::class, 'deleteRole']);
    Route::post('create-division', [RoleController::class, 'createRoleDivision']);
    Route::post('edit-division', [RoleController::class, 'editRoleDivision']);
    Route::delete('delete-division', [RoleController::class, 'deleteRoleDivision']);
    Route::get('role-division', [RoleController::class, 'getRoleDivision']);
    Route::get('division-list', [RoleController::class, 'getDivisionList']);
    Route::get('division/{id}', [RoleController::class, 'getRoleDivisionById']);

    //Inventory API
    Route::post('create-unit', [InventoryController::class, 'createUnit']);
    Route::post('update-unit', [InventoryController::class, 'updateUnit']);
    Route::get('units', [InventoryController::class, 'getUnits']);
    Route::delete('delete-unit', [InventoryController::class, 'deleteUnit']);
    Route::post('create/unit-report', [InventoryController::class, 'createUnitOfReport']);
    Route::post('update/unit-report', [InventoryController::class, 'updateUnitOfReport']);
    Route::get('unit-report', [InventoryController::class, 'getUnitOfReport']);
    Route::get('unit-report/{id}', [InventoryController::class, 'getUnitOfReportByMeasurement']);
    Route::delete('delete/unit-report', [InventoryController::class, 'deleteUnitOfReport']);
    Route::post('create/product-category', [InventoryController::class, 'createProductCategory']);
    Route::get('product-category', [InventoryController::class, 'getProductCategory']);
    Route::get('delete/product-category', [InventoryController::class, 'deleteProductCategory']);
    Route::post('create-inventory', [InventoryController::class, 'createInventory']);
    Route::get('inventory', [InventoryController::class, 'getInventory']);
    Route::delete('delete-inventory', [InventoryController::class, 'deleteInventory']);
    Route::get('supplier-byproduct/{id}', [UsersController::class, 'getSupplierByProduct']);
    Route::get('supplier-bysource/{id}', [UsersController::class, 'getSupplierBySource']);
    Route::get('supplier-list', [UsersController::class, 'getSupplierList']);
    Route::get('customer-list', [UsersController::class, 'getCustomerList']);
    Route::get('customer-detail/{id}', [UsersController::class, 'getCustomerDetailById']);
    Route::post('update-inventory', [InventoryController::class, 'updateInventory']);
    Route::post('filter-inventory', [InventoryController::class, 'filterInventory']);
    Route::post('search-inventory', [InventoryController::class, 'searchInventory']);
    Route::get('inventory-bysupplier/{id}', [InventoryController::class, 'getInventoryBySupplier']);
    Route::get('inventory-list', [InventoryController::class, 'getSimpleInventoryList']);
    Route::post('create/manufacture', [InventoryController::class, 'addManufacture']);
    Route::post('edit/manufacture', [InventoryController::class, 'editManufacture']);
    Route::get('manufacture', [InventoryController::class, 'getManufacture']);
    Route::delete('delete/manufacture', [InventoryController::class, 'deleteManufacture']);
    Route::post('create/sub-category', [InventoryController::class, 'addSubCategory']);
    Route::post('edit/sub-category', [InventoryController::class, 'editSubCategory']);
    Route::get('sub-category', [InventoryController::class, 'getSubCategory']);
    Route::delete('delete/sub-category', [InventoryController::class, 'deleteSubCategory']);

    //PurchaseOrder API
    Route::post('create/po-inventory', [InventoryController::class, 'createPOInventory']);
    Route::post('update/po-inventory', [InventoryController::class, 'updatePOInventory']);
    Route::post('search/po-inventory', [InventoryController::class, 'searchPurchaseOrder']);
    Route::post('filter/po-inventory', [InventoryController::class, 'filterPurchaseOrder']);
    Route::post('change-postatus', [InventoryController::class, 'changePOStatus']);
    Route::get('po-inventory', [InventoryController::class, 'getPOInventory']);

    //Assembly API
    Route::post('create/assembly-inventory', [InventoryController::class, 'createAssemblyInventory']);
    Route::post('update/assembly-inventory', [InventoryController::class, 'updateAssemblyInventory']);
    Route::get('assembly-inventory', [InventoryController::class, 'getAssemblyInventory']);
    Route::get('simple-assembly', [InventoryController::class, 'getSimpleAssemblyInventory']);
    Route::get('assembly-list', [InventoryController::class, 'getSimpleAssemblyList']);
    Route::get('inventory-assembly', [InventoryController::class, 'getInventoryAndAssembly']);
    Route::post('filter/inventory-assembly', [InventoryController::class, 'filterInventoryAndAssembly']);
    Route::post('search/inventory-assembly', [InventoryController::class, 'searchInventoryAndAssembly']);

    //Project API
    Route::post('create-project', [ProjectController::class, 'createProject']);
    Route::get('project', [ProjectController::class, 'getProject']);
    Route::post('update-project', [ProjectController::class, 'updateProject']);
    Route::get('all-project', [ProjectController::class, 'getAllProject']);
    Route::post('update/project-category', [ProjectController::class, 'updateProjectCategory']);

    //Quotation API
    Route::post('create-quotation', [QuotationController::class, 'createQuotation']);
    Route::post('create/quotation-total', [QuotationController::class, 'createQuotationTotal']);
    Route::get('all-quotation', [QuotationController::class, 'getAllQuotation']);
    Route::get('quotation/{id}', [QuotationController::class, 'getQuotationByID']);
    Route::get('publish-quotation/{id}', [QuotationController::class, 'publishQuotation']);
    Route::post('update-quotation', [QuotationController::class, 'updateQuotation']);
    Route::post('update/stack-item', [QuotationController::class, 'updateStackItem']);
    Route::post('create/quotation-log', [QuotationController::class, 'createQuotationLog']);
    Route::post('convert/quotation-pdf', [QuotationController::class, 'convertQuotationToPdf']);

    //Project Settings API
    Route::post('create-segmentation', [ProjectController::class, 'createSegmentation']);
    Route::post('update-segmentation', [ProjectController::class, 'updateSegmentation']);
    Route::get('segmentation', [ProjectController::class, 'getSegmentation']);
    Route::post('create-material', [ProjectController::class, 'createMaterial']);
    Route::post('update-material', [ProjectController::class, 'updateMaterial']);
    Route::get('material', [ProjectController::class, 'getMaterial']);

    Route::post('create-warehouse', [InventoryController::class, 'createWarehouse']);
    Route::get('warehouse', [InventoryController::class, 'getWarehouse']);
    Route::post('update-warehouse', [InventoryController::class, 'updateWarehouse']);
    Route::delete('delete/warehouse', [InventoryController::class, 'deleteWarehouse']);
    Route::post('create/billing-address', [InventoryController::class, 'createBillingAddress']);
    Route::post('update/billing-address', [InventoryController::class, 'updateBillingAddress']);
    Route::get('billing-address', [InventoryController::class, 'getBillingAddress']);
    Route::delete('delete/billing-address', [InventoryController::class, 'deleteBillingAddress']);
    Route::post('logout', [AwsCognitoAuthController::class, 'logout']);
});

Route::group(['prefix' => 'v1/cognito', 'middleware' => ['verifytoken']], function () {
    Route::post('register', [AwsCognitoAuthController::class, 'registerEmployeeUser']);
    Route::post('delete-employee', [AwsCognitoAuthController::class, 'deleteEmployee']);
});

Route::group(['prefix' => 'v1/cognito'], function () {
    Route::post('login', [AwsCognitoAuthController::class, 'login']);
    Route::post('new-password', [AwsCognitoAuthController::class, 'forceChangePassword']);
});
