<?php

use App\Http\Controllers\AccountCatalogController;
use App\Http\Controllers\AdminApprovalDelegationController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\AnnualBudgetController;
use App\Http\Controllers\ApprovalDelegationController;
use App\Http\Controllers\ApprovalLevelController;
use App\Http\Controllers\AuthorizationInboxController;
use App\Http\Controllers\AuthorizerRoleController;
use App\Http\Controllers\BudgetMonthlyDistributionController;
use App\Http\Controllers\BudgetMovementController;
use App\Http\Controllers\BudgetMovementReportController;
use App\Http\Controllers\BudgetMovementWorkflowController;
use App\Http\Controllers\BudgetProfileController;
use App\Http\Controllers\BudgetVsActualReportController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CatSupplierController;
use App\Http\Controllers\CompanyController;
use App\Http\Controllers\CostCenterController;
use App\Http\Controllers\CostCenterImportController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseBackupController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DirectPurchaseOrderController;
use App\Http\Controllers\DocumentReviewController;
use App\Http\Controllers\EmployeeController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseCedulaCatalogController;
use App\Http\Controllers\FinanceInvoiceController;
use App\Http\Controllers\FinancialProvisionController;
use App\Http\Controllers\IncidentController;
use App\Http\Controllers\LedgerAccountController;
use App\Http\Controllers\LockScreenController;
use App\Http\Controllers\LogViewerController;
use App\Http\Controllers\MonitoringController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ProductServiceController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProfilePasswordController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\QuotationApprovalController;
use App\Http\Controllers\QuotationPlannerController;
use App\Http\Controllers\ReceivingLocationController;
use App\Http\Controllers\ReceptionController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RequestedReportController;
use App\Http\Controllers\RequisitionController;
use App\Http\Controllers\RequisitionWorkflowController;
use App\Http\Controllers\RfqComparisonController;
use App\Http\Controllers\RfqController;
use App\Http\Controllers\RfqInboxController;
use App\Http\Controllers\RolesCatalogController;
use App\Http\Controllers\SatEfos69bController;
use App\Http\Controllers\SatRetencionController;
use App\Http\Controllers\StationController;
use App\Http\Controllers\SupplierBankController;
use App\Http\Controllers\SupplierController;
use App\Http\Controllers\SupplierDeliveryController;
use App\Http\Controllers\SupplierDocumentController;
use App\Http\Controllers\SupplierDocumentFileController;
use App\Http\Controllers\SupplierDocumentTypeController;
use App\Http\Controllers\SupplierInvoiceController;
use App\Http\Controllers\SupplierPortalController;
use App\Http\Controllers\SupplierSirocController;
use App\Http\Controllers\TaxCodeController;
use App\Http\Controllers\TaxController;
use App\Http\Controllers\TaxGroupController;
use App\Http\Controllers\Tools\CfdiGeneratorController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserSessionMonitorController;
use App\Models\Requisition;
use Illuminate\Support\Facades\Route;

// ============================================================================
//  Serve storage files via PHP when symlink to network path won't work (local dev)
// ============================================================================
Route::get('/storage/{path}', function (string $path) {
    if (! \Illuminate\Support\Facades\Storage::disk('public')->exists($path)) {
        abort(404);
    }
    $mime = \Illuminate\Support\Facades\Storage::disk('public')->mimeType($path) ?: 'application/octet-stream';

    return response(\Illuminate\Support\Facades\Storage::disk('public')->get($path), 200)
        ->header('Content-Type', $mime);
})->where('path', '.*');

// ============================================================================
//  Default entry point
// ============================================================================
Route::view('/', 'auth.login')->middleware('guest:web,supplier');

// ============================================================================
//  Lock Screen (solo requiere autenticación, no lock)
// ============================================================================
Route::middleware(['auth:web'])->group(function () {
    Route::post('/lock', [LockScreenController::class, 'lock'])->name('lockscreen.lock');
    Route::get('/lock', [LockScreenController::class, 'show'])->name('lockscreen.show');
    Route::post('/unlock', [LockScreenController::class, 'unlock'])->name('lockscreen.unlock');

});

Route::middleware(['auth:web,supplier'])->group(function () {
    Route::get('/supplier-documents/{document}/file', [SupplierDocumentFileController::class, 'show'])
        ->name('supplier-documents.file');

    Route::prefix('notifications')->name('notifications.')->group(function () {
        Route::get('/', [NotificationController::class, 'index'])->name('index');
        Route::get('/{notification}/open', [NotificationController::class, 'open'])->name('open');
        Route::post('/{notification}/read', [NotificationController::class, 'markAsRead'])->name('read');
        Route::post('/read-all', [NotificationController::class, 'markAllAsRead'])->name('read-all');
    });
});

// ============================================================================
//  Panel protegido (auth + lock)
// ============================================================================
Route::middleware(['auth', 'lock'])->group(function () {

    // Sección temporal: catálogo de reportes solicitados por Contabilidad y Finanzas.
    Route::middleware('module.access:reports')->get('requested-reports', [RequestedReportController::class, 'index'])->name('requested-reports.index');

    Route::middleware('module.access:reports')->prefix('reports')->name('reports.')->group(function () {
        Route::get('/', [ReportController::class, 'index'])->name('index');
        Route::put('/settings/validation-sla', [ReportController::class, 'updateValidationSla'])->name('settings.validation-sla');
        Route::get('/{report}', [ReportController::class, 'show'])->name('show');
        Route::get('/{report}/data', [ReportController::class, 'data'])->name('data');
        Route::get('/{report}/export/{format}', [ReportController::class, 'export'])->name('export');
    });

    // ------------------------------------------------------------------------
    //  Dashboard
    // ------------------------------------------------------------------------
    Route::get('/dashboard', [DashboardController::class, 'index'])
        ->middleware('module.access:dashboard')
        ->name('dashboard');

    // ------------------------------------------------------------------------
    //  Profile & Account
    // ------------------------------------------------------------------------
    Route::prefix('profile')->name('profile.')->group(function () {
        Route::get('/', [ProfileController::class, 'edit'])->name('edit');
        Route::patch('/', [ProfileController::class, 'update'])->name('update');
        Route::delete('/', [ProfileController::class, 'destroy'])->name('destroy');
        Route::post('/change-password', [ProfilePasswordController::class, 'update'])->name('password.update');
    });

    // ------------------------------------------------------------------------
    //  Incidents
    // ------------------------------------------------------------------------
    Route::middleware('module.access:reported_incidents')->prefix('incidents')->name('incidents.')->group(function () {
        Route::get('/', [IncidentController::class, 'index'])->name('index');
        Route::post('/', [IncidentController::class, 'store'])->name('store');
        Route::delete('/{incident}', [IncidentController::class, 'destroy'])->name('destroy');
    });

    // ========================================================================
    //  User Management
    // ========================================================================
    Route::middleware('module.access:staff_users')->prefix('users')->name('users.')->group(function () {
        // Staff
        Route::get('/', [UserController::class, 'index'])->name('staff.index');
        Route::get('/datatable', [UserController::class, 'datatable'])->name('datatable');
        Route::get('/create', [UserController::class, 'create'])->name('create');
        Route::post('/', [UserController::class, 'store'])->name('store');
        // Staff (rutas con parámetros)
        Route::get('/{user}', [UserController::class, 'show'])->name('staff.show');
        Route::get('/{user}/edit', [UserController::class, 'edit'])->name('edit');
        Route::put('/{user}', [UserController::class, 'update'])->name('update');
        Route::patch('/{user}/toggle-active', [UserController::class, 'toggleActive'])->name('toggle');
        Route::delete('/{user}', [UserController::class, 'destroy'])->name('destroy');
        Route::get('/{user}/roles/edit', [UserController::class, 'editRoles'])->name('roles.edit');
        Route::patch('/{user}/roles', [UserController::class, 'updateRoles'])->name('roles.update');
        Route::get('/{user}/permissions/edit', [UserController::class, 'editPermissions'])->name('permissions.edit');
        Route::patch('/{user}/permissions', [UserController::class, 'updatePermissions'])->name('permissions.update');

        // Companies (asignación por usuario)
        Route::get('/{user}/companies/edit', [UserController::class, 'editCompanies'])->name('companies.edit');
        Route::patch('/{user}/companies', [UserController::class, 'updateCompanies'])->name('companies.update');

        // Cost Centers (asignación por usuario)
        Route::get('/{user}/cost-centers/edit', [UserController::class, 'editCostCenters'])->name('cost-centers.edit');
        Route::patch('/{user}/cost-centers', [UserController::class, 'updateCostCenters'])->name('cost-centers.update');

        // Productos/Servicios accesibles (solo lectura)
        Route::get('/{user}/products', [UserController::class, 'productsAccess'])->name('products');

        // Supplier relación directa
    });

    // ========================================================================
    //  Admin: Announcements & Document Review
    // ========================================================================
    Route::prefix('admin')->name('admin.')->group(function () {
        Route::middleware('module.access:communicator')->prefix('announcements')->name('announcements.')->group(function () {
            Route::get('/', [AnnouncementController::class, 'adminIndex'])->name('index');
            Route::get('/datatable', [AnnouncementController::class, 'adminDatatable'])->name('datatable');
            Route::get('/create', [AnnouncementController::class, 'create'])->name('create');
            Route::post('/', [AnnouncementController::class, 'store'])->name('store');
            Route::get('/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('edit');
            Route::put('/{announcement}', [AnnouncementController::class, 'update'])->name('update');
            Route::delete('/{announcement}', [AnnouncementController::class, 'destroy'])->name('destroy');
        });

        Route::middleware('module.access:document_review')->prefix('review')->name('review.')->group(function () {
            Route::get('/', [DocumentReviewController::class, 'index'])->name('index');
            Route::get('/queue', [DocumentReviewController::class, 'queue'])->name('queue');
            Route::get('/suppliers', [DocumentReviewController::class, 'suppliers'])->name('suppliers');
            Route::get('/suppliers/{supplier}', [DocumentReviewController::class, 'showSupplier'])->name('suppliers.show');
            Route::post('/documents/{document}/revalidate', [DocumentReviewController::class, 'revalidate'])->name('documents.revalidate');
            Route::post('/documents/{document}/accept', [DocumentReviewController::class, 'accept'])->name('documents.accept');
            Route::post('/documents/{document}/reject', [DocumentReviewController::class, 'reject'])->name('documents.reject');
        });

        Route::middleware('module.access:document_review')->prefix('suppliers')->name('suppliers.')->group(function () {
            Route::get('/', [\App\Http\Controllers\Admin\SupplierAdminController::class, 'index'])->name('index');
            Route::get('/datatable', [\App\Http\Controllers\Admin\SupplierAdminController::class, 'datatable'])->name('datatable');
            Route::get('/{supplier}/edit', [\App\Http\Controllers\Admin\SupplierAdminController::class, 'edit'])->name('edit');
            Route::put('/{supplier}', [\App\Http\Controllers\Admin\SupplierAdminController::class, 'update'])->name('update');
            Route::patch('/{supplier}/toggle', [\App\Http\Controllers\Admin\SupplierAdminController::class, 'toggle'])->name('toggle');
            Route::delete('/{supplier}', [\App\Http\Controllers\Admin\SupplierAdminController::class, 'destroy'])->name('destroy');
            Route::post('/{supplier}/approve', [\App\Http\Controllers\Admin\SupplierAdminController::class, 'approve'])->name('approve');
            Route::post('/{supplier}/reject', [\App\Http\Controllers\Admin\SupplierAdminController::class, 'reject'])->name('reject');
        });
    });

    // ========================================================================
    //  Supplier Documents (rutas globales)
    // ========================================================================
    Route::middleware('module.access:document_review')->prefix('documents')->name('documents.')->group(function () {
        Route::get('/', [SupplierDocumentController::class, 'index'])->name('suppliers.index');
        Route::post('/{supplier}', [SupplierDocumentController::class, 'store'])->name('suppliers.store');
        Route::delete('/suppliers/{supplier}/documents/{document}', [SupplierDocumentController::class, 'destroy'])->name('suppliers.destroy');
        Route::post('/review/feedback', [SupplierDocumentController::class, 'feedback'])->name('suppliers.feedback');
    });

    Route::middleware('module.access:supplier_document_catalog')->resource('supplier-document-types', SupplierDocumentTypeController::class)
        ->except(['show', 'destroy']);

    // ========================================================================
    //  Supplier Banking, REPSE & SIROC
    // ========================================================================
    Route::middleware('module.access:document_review')->prefix('suppliers/{supplier}')->name('suppliers.')->group(function () {
        Route::patch('/bank', [SupplierBankController::class, 'update'])->name('bank.update');
        Route::delete('/bank', [SupplierBankController::class, 'destroy'])->name('bank.destroy');
        Route::patch('/repse', [SupplierBankController::class, 'updateRepse'])->name('repse.update');

        Route::prefix('sirocs')->name('sirocs.')->group(function () {
            Route::get('/', [SupplierSirocController::class, 'index'])->name('index');
            Route::get('/create', [SupplierSirocController::class, 'create'])->name('create');
            Route::post('/', [SupplierSirocController::class, 'store'])->name('store');
            Route::get('/{siroc}', [SupplierSirocController::class, 'show'])->name('show');
            Route::get('/{siroc}/edit', [SupplierSirocController::class, 'edit'])->name('edit');
            Route::put('/{siroc}', [SupplierSirocController::class, 'update'])->name('update');
            Route::delete('/{siroc}', [SupplierSirocController::class, 'destroy'])->name('destroy');
        });
    });

    Route::middleware('module.access:document_review')->get('/sirocs', [SupplierSirocController::class, 'adminIndex'])->name('sirocs.index');

    // ========================================================================
    //  SAT & Catalog Management
    // ========================================================================
    Route::middleware('module.access:document_review')->prefix('sat-efos-69b')->name('sat_efos_69b.')->group(function () {
        Route::get('/', [SatEfos69bController::class, 'index'])->name('index');
        Route::get('/data', [SatEfos69bController::class, 'data'])->name('data');
        Route::post('/sync', [SatEfos69bController::class, 'sync'])->name('sync');
        Route::get('/sync/{jobId}', [SatEfos69bController::class, 'syncStatus'])->name('sync.status');
    });

    Route::middleware('module.access:document_review')->prefix('cat-suppliers')->name('cat-suppliers.')->group(function () {
        Route::get('/', [CatSupplierController::class, 'index'])->name('index');
        Route::get('/datatable', [CatSupplierController::class, 'datatable'])->name('datatable');
        Route::get('/{catSupplier}/edit', [CatSupplierController::class, 'edit'])->name('edit');
        Route::put('/{catSupplier}', [CatSupplierController::class, 'update'])->name('update');
    });

    // ========================================================================
    //  Catalogs (Route::resource)
    // ========================================================================
    Route::middleware('module.access:catalogs_config')->group(function () {
        Route::middleware('module.access:catalog_companies')->get('companies/datatable', [CompanyController::class, 'datatable'])->name('companies.datatable');
        Route::middleware('module.access:catalog_companies')->resource('companies', CompanyController::class)->except(['show']);
        Route::middleware('module.access:catalog_companies')->patch('companies/{company}/toggle-active', [CompanyController::class, 'toggleActive'])->name('companies.toggle-active');

        Route::middleware('module.access:catalog_stations')->get('stations/datatable', [StationController::class, 'datatable'])->name('stations.datatable');
        Route::middleware('module.access:catalog_stations')->resource('stations', StationController::class);
        Route::middleware('module.access:catalog_stations')->post('stations/{station}/toggle-active', [StationController::class, 'toggleActive'])->name('stations.toggle-active');
        Route::middleware('module.access:catalog_stations')->post('stations/{station}/link-company', [StationController::class, 'linkCompany'])->name('stations.link-company');

        Route::middleware('module.access:catalog_tax_codes')->get('taxes/datatable', [TaxController::class, 'datatable'])->name('taxes.datatable');
        Route::middleware('module.access:catalog_tax_codes')->resource('taxes', TaxController::class)->except(['show']);

        Route::middleware('module.access:catalog_tax_codes')->get('tax-codes', [TaxCodeController::class, 'index'])->name('tax-codes.index');
        Route::middleware('module.access:catalog_tax_codes')->get('tax-codes/datatable', [TaxCodeController::class, 'datatable'])->name('tax-codes.datatable');

        Route::middleware('module.access:catalog_tax_groups')->group(function () {
            Route::get('tax-groups/datatable', [TaxGroupController::class, 'datatable'])->name('tax-groups.datatable');
            Route::get('tax-groups/create', [TaxGroupController::class, 'create'])->name('tax-groups.create');
            Route::post('tax-groups', [TaxGroupController::class, 'store'])->name('tax-groups.store');
            Route::get('tax-groups', [TaxGroupController::class, 'index'])->name('tax-groups.index');
            Route::get('tax-groups/{taxGroup}', [TaxGroupController::class, 'show'])->name('tax-groups.show');
            Route::get('tax-groups/{taxGroup}/edit', [TaxGroupController::class, 'edit'])->name('tax-groups.edit');
            Route::put('tax-groups/{taxGroup}', [TaxGroupController::class, 'update'])->name('tax-groups.update');
            Route::post('tax-groups/{taxGroup}/items', [TaxGroupController::class, 'addItem'])->name('tax-groups.items.store');
            Route::post('tax-groups/{taxGroup}/deactivate', [TaxGroupController::class, 'deactivate'])->name('tax-groups.deactivate');
            Route::post('tax-groups/{taxGroup}/items/{taxGroupItem}/deactivate', [TaxGroupController::class, 'deactivateItem'])->name('tax-groups.items.deactivate');
        });

        Route::middleware('module.access:catalog_ledger_accounts')->group(function () {
            Route::get('ledger-accounts/datatable', [LedgerAccountController::class, 'datatable'])->name('ledger-accounts.datatable');
            Route::get('ledger-accounts/create', [LedgerAccountController::class, 'create'])->name('ledger-accounts.create');
            Route::post('ledger-accounts', [LedgerAccountController::class, 'store'])->name('ledger-accounts.store');
            Route::get('ledger-accounts', [LedgerAccountController::class, 'index'])->name('ledger-accounts.index');
            Route::get('ledger-accounts/{ledgerAccount}/edit', [LedgerAccountController::class, 'edit'])->name('ledger-accounts.edit');
            Route::put('ledger-accounts/{ledgerAccount}', [LedgerAccountController::class, 'update'])->name('ledger-accounts.update');
            Route::post('ledger-accounts/{ledgerAccount}/deactivate', [LedgerAccountController::class, 'deactivate'])->name('ledger-accounts.deactivate');
        });

        Route::middleware('module.access:catalog_departments')->get('departments/datatable', [DepartmentController::class, 'datatable'])->name('departments.datatable');
        Route::middleware('module.access:catalog_departments')->resource('departments', DepartmentController::class)->except(['show']);
    });

    Route::middleware('module.access:budget_control')->group(function () {
        Route::get('categories/datatable', [CategoryController::class, 'datatable'])->name('categories.datatable');
        Route::resource('categories', CategoryController::class)->except(['show']);

        Route::get('cost-centers/datatable', [CostCenterController::class, 'datatable'])->name('cost-centers.datatable');
        Route::get('cost-centers/api/companies/{company}/cost-centers', [CostCenterController::class, 'byCompany'])->name('cost-centers.api.by-company');
        Route::prefix('cost-centers/import')->name('cost-centers.import.')->group(function () {
            Route::get('/template', [CostCenterImportController::class, 'downloadTemplate'])->name('template');
            Route::post('/preview', [CostCenterImportController::class, 'preview'])->name('preview');
            Route::get('/preview', [CostCenterImportController::class, 'showPreview'])->name('preview.show');
            Route::post('/confirm', [CostCenterImportController::class, 'confirm'])->name('confirm');
        });
        Route::resource('cost-centers', CostCenterController::class)->except(['show'])->parameters(['cost-centers' => 'cost_center']);

        Route::prefix('expense-cedulas')->name('expense-cedulas.')->group(function () {
            Route::get('/', [ExpenseCedulaCatalogController::class, 'index'])->name('index');
            Route::get('/categories', [ExpenseCedulaCatalogController::class, 'categoriesData'])->name('categories.data');
            Route::post('/categories', [ExpenseCedulaCatalogController::class, 'storeCategory'])->name('categories.store');
            Route::put('/categories/{expenseCategory}', [ExpenseCedulaCatalogController::class, 'updateCategory'])->name('categories.update');
            Route::delete('/categories/{expenseCategory}', [ExpenseCedulaCatalogController::class, 'destroyCategory'])->name('categories.destroy');
            Route::get('/categories/{expenseCategory}/cedulas', [ExpenseCedulaCatalogController::class, 'cedulasData'])->name('cedulas.data');
            Route::post('/cedulas', [ExpenseCedulaCatalogController::class, 'storeCedula'])->name('cedulas.store');
            Route::put('/cedulas/{budgetCedula}', [ExpenseCedulaCatalogController::class, 'updateCedula'])->name('cedulas.update');
            Route::delete('/cedulas/{budgetCedula}', [ExpenseCedulaCatalogController::class, 'destroyCedula'])->name('cedulas.destroy');
        });

        Route::middleware('can:catalogo_cuentas.ver')
            ->prefix('accounts')
            ->group(function () {
                Route::get('/', [AccountCatalogController::class, 'index'])->middleware('module.access:budget_accounts')->name('accounts.index');
                Route::get('/export', [AccountCatalogController::class, 'export'])->name('accounts.export');
                Route::post('/sync', [AccountCatalogController::class, 'sync'])
                    ->middleware('can:catalogo_cuentas.editar')
                    ->name('accounts.sync');
                Route::put('/{account}', [AccountCatalogController::class, 'updateAccount'])
                    ->middleware('can:catalogo_cuentas.editar')
                    ->name('accounts.update');
            });

        Route::put('/subaccounts/{subaccount}', [AccountCatalogController::class, 'updateSubaccount'])
            ->middleware('can:catalogo_cuentas.editar')
            ->name('subaccounts.update');

    });

    Route::middleware('module.access:budget_profiles')
        ->prefix('budget-profiles')
        ->name('budget-profiles.')
        ->controller(BudgetProfileController::class)
        ->group(function () {
            Route::get('/', 'index')->middleware('module.access:budget_profiles')->name('index');
            Route::post('/departments', 'storeDepartment')->name('departments.store');
            Route::put('/departments/{department}', 'updateDepartment')->name('departments.update');
            Route::patch('/departments/{department}/toggle', 'toggleDepartment')->name('departments.toggle');
            Route::delete('/departments/{department}', 'destroyDepartment')->name('departments.destroy');
            Route::post('/', 'storeProfile')->name('store');
            Route::put('/{budgetProfile}', 'updateProfile')->name('update');
            Route::patch('/{budgetProfile}/toggle', 'toggleProfile')->name('toggle');
            Route::delete('/{budgetProfile}', 'destroyProfile')->name('destroy');
        });

    Route::middleware('module.access:employees')->group(function () {
        Route::get('employees/datatable', [EmployeeController::class, 'datatable'])->name('employees.datatable');
        Route::get('employees', [EmployeeController::class, 'index'])->middleware('module.access:employees')->name('employees.index');
        Route::get('employees/{employee}/promote-form', [EmployeeController::class, 'promoteForm'])->name('employees.promote-form');
        Route::post('employees/{employee}/promote', [EmployeeController::class, 'promote'])->name('employees.promote');
        Route::get('employees/{employee}/photo-form', [EmployeeController::class, 'photoForm'])->name('employees.photo-form');
        Route::post('employees/{employee}/photo', [EmployeeController::class, 'uploadPhoto'])->name('employees.upload-photo');
    });

    // ========================================================================
    //  Annual Budgets
    // ========================================================================
    Route::middleware('module.access:budget_control')->prefix('annual_budgets')->name('annual_budgets.')->group(function () {
        Route::get('/', [AnnualBudgetController::class, 'index'])->middleware('module.access:budget_annual')->name('index');
        Route::get('/datatable', [AnnualBudgetController::class, 'datatable'])->name('datatable');
        Route::get('/create', [AnnualBudgetController::class, 'create'])->name('create');
        Route::post('/', [AnnualBudgetController::class, 'store'])->name('store');
        Route::get('/{annual_budget}', [AnnualBudgetController::class, 'show'])->name('show');
        Route::get('/{annual_budget}/edit', [AnnualBudgetController::class, 'edit'])->name('edit');
        Route::put('/{annual_budget}', [AnnualBudgetController::class, 'update'])->name('update');
        Route::delete('/{annual_budget}', [AnnualBudgetController::class, 'destroy'])->name('destroy');
        Route::get('/{annual_budget}/approve', [AnnualBudgetController::class, 'approve'])->name('approve');
        Route::post('/{annual_budget}/approve', [AnnualBudgetController::class, 'approveStore'])->name('approve.store');

        Route::prefix('budgets')->name('budgets.')->group(function () {
            Route::get('/available-categories-month', [AnnualBudgetController::class, 'getAvailableCategoriesForMonth'])
                ->name('available-categories-month');
            Route::get('/check-availability', [AnnualBudgetController::class, 'checkAvailability'])
                ->name('check-availability');
        });
    });

    // ========================================================================
    //  Monthly Budget Distributions
    // ========================================================================
    Route::middleware('module.access:budget_control')->prefix('budget_monthly_distributions')->name('budget_monthly_distributions.')->group(function () {
        Route::get('/', [BudgetMonthlyDistributionController::class, 'index'])->middleware('module.access:budget_monthly')->name('index');
        Route::get('/datatable', [BudgetMonthlyDistributionController::class, 'datatable'])->name('datatable');
        Route::get('/{annual_budget}/create', [BudgetMonthlyDistributionController::class, 'create'])->name('create');
        Route::post('/', [BudgetMonthlyDistributionController::class, 'store'])->name('store');
        Route::get('/{annual_budget}/matrix', [BudgetMonthlyDistributionController::class, 'matrix'])->name('matrix');
        Route::get('/{budget_monthly_distribution}', [BudgetMonthlyDistributionController::class, 'show'])->name('show');
        Route::get('/{annual_budget}/edit', [BudgetMonthlyDistributionController::class, 'edit'])->name('edit');
        Route::put('/{annual_budget}', [BudgetMonthlyDistributionController::class, 'update'])->name('update');
    });

    // ========================================================================
    //  Budget Movements
    // ========================================================================
    Route::prefix('reportes/presupuesto/ejercido')->name('budget-vs-actual-reports.')->middleware('can:reportes.budget_vs_actual.ver')->group(function () {
        Route::get('/', [BudgetVsActualReportController::class, 'index'])->name('index');
        Route::get('/data', [BudgetVsActualReportController::class, 'data'])->name('data');
        Route::get('/detalle', [BudgetVsActualReportController::class, 'detail'])->name('detail');
        Route::get('/export/{format}', [BudgetVsActualReportController::class, 'export'])->middleware('can:reportes.budget_vs_actual.exportar')->whereIn('format', ['xlsx', 'csv', 'pdf'])->name('export');
    });
    Route::prefix('reportes/presupuesto/movimientos')->name('budget-movement-reports.')->group(function () {
        Route::get('/', [BudgetMovementReportController::class, 'index'])->middleware('can:reportes.budget_movements.ver')->name('index');
        Route::get('/data', [BudgetMovementReportController::class, 'data'])->middleware('can:reportes.budget_movements.ver')->name('data');
        Route::get('/export/{format}', [BudgetMovementReportController::class, 'export'])->middleware('can:reportes.budget_movements.exportar')->whereIn('format', ['xlsx', 'csv'])->name('export');
    });
    Route::prefix('reportes/presupuesto/alertas')->name('budget-alert-reports.')->group(function () {
        Route::get('/', [\App\Http\Controllers\BudgetAlertsReportController::class, 'index'])->middleware('can:reportes.budget_alerts.ver')->name('index');
        Route::get('/data', [\App\Http\Controllers\BudgetAlertsReportController::class, 'data'])->middleware('can:reportes.budget_alerts.ver')->name('data');
        Route::get('/export/{format}', [\App\Http\Controllers\BudgetAlertsReportController::class, 'export'])->middleware('can:reportes.budget_alerts.exportar')->whereIn('format', ['xlsx', 'csv'])->name('export');
        Route::post('/excepciones', [\App\Http\Controllers\BudgetAlertsReportController::class, 'requestException'])->middleware('can:reportes.budget_alerts.excepcion.solicitar')->name('exceptions.request');
        Route::post('/excepciones/{exception}/decision', [\App\Http\Controllers\BudgetAlertsReportController::class, 'decideException'])->middleware('can:reportes.budget_alerts.excepcion.aprobar')->name('exceptions.decide');
    });
    Route::prefix('reportes/compras/pipeline-requisiciones')->name('requisition-pipeline-reports.')->middleware('can:reportes.requisition_pipeline.ver')->group(function () {
        Route::get('/', [\App\Http\Controllers\RequisitionPipelineReportController::class, 'index'])->name('index');
        Route::get('/data', [\App\Http\Controllers\RequisitionPipelineReportController::class, 'data'])->name('data');
        Route::get('/export/{format}', [\App\Http\Controllers\RequisitionPipelineReportController::class, 'export'])->middleware('can:reportes.requisition_pipeline.exportar')->whereIn('format', ['xlsx', 'csv'])->name('export');
        Route::get('/{requisition}/pasos', [\App\Http\Controllers\RequisitionPipelineReportController::class, 'steps'])->whereNumber('requisition')->name('steps');
    });
    Route::prefix('reportes/compras/oc-abiertas')->name('open-po-backlog-reports.')->middleware('can:reportes.open_po_backlog.ver')->group(function () {
        Route::get('/', [\App\Http\Controllers\OpenPurchaseOrderBacklogReportController::class, 'index'])->name('index');
        Route::get('/data', [\App\Http\Controllers\OpenPurchaseOrderBacklogReportController::class, 'data'])->name('data');
        Route::get('/export/{format}', [\App\Http\Controllers\OpenPurchaseOrderBacklogReportController::class, 'export'])->middleware('can:reportes.open_po_backlog.exportar')->whereIn('format', ['xlsx', 'csv'])->name('export');
    });
    Route::prefix('reportes/compras/oc-emitidas')->name('issued-purchase-orders-reports.')->middleware('can:reportes.purchase_orders_issued.ver')->group(function () {
        Route::get('/', [\App\Http\Controllers\IssuedPurchaseOrdersReportController::class, 'index'])->name('index');
        Route::get('/data', [\App\Http\Controllers\IssuedPurchaseOrdersReportController::class, 'data'])->name('data');
        Route::get('/export/{format}', [\App\Http\Controllers\IssuedPurchaseOrdersReportController::class, 'export'])->middleware('can:reportes.purchase_orders_issued.exportar')->whereIn('format', ['xlsx', 'csv'])->name('export');
    });
    Route::get('reportes/compras/no-inventariables', [\App\Http\Controllers\NonInventoryOrdersReportController::class, 'index'])
        ->middleware('module.access:reports')->name('non-inventory-orders-report.index');
    Route::prefix('reportes/compras/modificaciones-oc')->name('purchase-order-amendments-reports.')->middleware('can:reportes.po_amendments.ver')->group(function () {
        Route::get('/', [\App\Http\Controllers\PurchaseOrderAmendmentsReportController::class, 'index'])->name('index');
        Route::get('/data', [\App\Http\Controllers\PurchaseOrderAmendmentsReportController::class, 'data'])->name('data');
        Route::get('/export/{format}', [\App\Http\Controllers\PurchaseOrderAmendmentsReportController::class, 'export'])->middleware('can:reportes.po_amendments.exportar')->whereIn('format', ['xlsx', 'csv'])->name('export');
    });
    Route::prefix('reportes/recepciones/evidencia')->name('receptions-evidence-reports.')->middleware('can:reportes.receptions_evidence.ver')->group(function () {
        Route::get('/', [\App\Http\Controllers\ReceptionsEvidenceReportController::class, 'index'])->name('index');
        Route::get('/data', [\App\Http\Controllers\ReceptionsEvidenceReportController::class, 'data'])->name('data');
        Route::get('/export/{format}', [\App\Http\Controllers\ReceptionsEvidenceReportController::class, 'export'])->middleware('can:reportes.receptions_evidence.exportar')->whereIn('format', ['xlsx', 'csv'])->name('export');
        Route::post('/adjuntos/{attachment}/verificar-hash', [\App\Http\Controllers\ReceptionsEvidenceReportController::class, 'verifyHash'])->name('verify-hash');
    });
    Route::prefix('reportes/fiscal/bitacora-cfdi')->name('cfdi-validation-log-reports.')->middleware('can:reportes.cfdi_validation_log.ver')->group(function () {
        Route::get('/', [\App\Http\Controllers\CfdiValidationLogReportController::class, 'index'])->name('index');
        Route::get('/data', [\App\Http\Controllers\CfdiValidationLogReportController::class, 'data'])->name('data');
        Route::get('/export/{format}', [\App\Http\Controllers\CfdiValidationLogReportController::class, 'export'])->middleware('can:reportes.cfdi_validation_log.exportar')->whereIn('format', ['xlsx', 'csv'])->name('export');
    });
    Route::group([], function () {
        Route::get('budget_movements/dashboard/critical', [BudgetMovementWorkflowController::class, 'dashboard'])->name('budget_movements.dashboard');
        Route::get('budget_movements/check-budget/availability', [BudgetMovementController::class, 'checkBudgetAvailability'])->name('budget_movements.check_budget');
        Route::get('budget_movements/budget-snapshot', [BudgetMovementWorkflowController::class, 'budgetSnapshot'])->name('budget_movements.budget-snapshot');
        Route::get('budget_movements/cedula-balances', [BudgetMovementWorkflowController::class, 'cedulaBalances'])->name('budget_movements.cedula-balances');
        Route::get('budget_movements/settings', [BudgetMovementWorkflowController::class, 'settings'])->name('budget_movements.settings');
        Route::put('budget_movements/settings', [BudgetMovementWorkflowController::class, 'saveSettings'])->name('budget_movements.settings.update');
        Route::post('budget_movements/{budgetMovement}/origin-approve', [BudgetMovementWorkflowController::class, 'approveOrigin'])->name('budget_movements.origin-approve');
        Route::post('budget_movements/{budgetMovement}/return', [BudgetMovementWorkflowController::class, 'returnToRequester'])->name('budget_movements.return');
        Route::post('budget_movements/{budgetMovement}/approve', [BudgetMovementWorkflowController::class, 'approveExecutive'])->name('budget_movements.approve');
        Route::post('budget_movements/{budgetMovement}/reject', [BudgetMovementWorkflowController::class, 'rejectExecutive'])->name('budget_movements.reject');
        Route::post('budget_movements/{budgetMovement}/reverse', [BudgetMovementWorkflowController::class, 'reverse'])->name('budget_movements.reverse');
        Route::get('budget-movement-attachments/{attachment}/download', [BudgetMovementWorkflowController::class, 'downloadAttachment'])->name('budget_movements.attachments.download');
        Route::resource('budget_movements', BudgetMovementWorkflowController::class)->except(['destroy'])->parameters(['budget_movements' => 'budgetMovement']);
    });

    // ========================================================================
    //  Requisitions CRUD
    // ========================================================================
    Route::middleware('module.access:requisitions')->controller(RequisitionController::class)->prefix('requisitions')->name('requisitions.')->group(function () {
        // DataTables (AJAX) - deben ir antes de rutas con parámetros
        Route::get('/datatable', 'datatable')->name('datatable');
        Route::get('/approval_datatable', 'approvalDatatable')->name('approval_datatable');

        // Flujo de Compras (AJAX para Modales)
        Route::get('/{requisition}/review-data', 'reviewData')->name('review-data');
        Route::post('/{requisition}/validate-technical', 'validateTechnical')->name('validate-technical');
        Route::post('/{requisition}/reject', 'reject')->name('reject');
        Route::get('/{requisition}/items/{item}/attachment', 'showItemAttachment')->name('items.attachment.show');

        // CRUD
        Route::get('/', 'index')->middleware('module.access:requisitions_main')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::get('/create-livewire', 'createLivewire')->name('create-livewire');
        Route::get('/{requisition}/edit-livewire', 'editLivewire')->name('edit-livewire');
        Route::post('/', 'store')->name('store');
        Route::get('/{requisition}', 'show')->name('show');
        Route::get('/{requisition}/edit', 'edit')->name('edit');
        Route::put('/{requisition}', 'update')->name('update');
        Route::delete('/{requisition}', 'destroy')->name('destroy');
        Route::put('/{requisition}/cancel', 'cancel')->name('cancel');
    });

    // ========================================================================
    //  Requisitions Workflow
    // ========================================================================
    Route::middleware('module.access:requisitions')->prefix('requisitions')->name('requisitions.')->group(function () {
        // Bandejas de workflow
        Route::get('/inbox/validation', [RequisitionWorkflowController::class, 'validationInbox'])->name('inbox.validation');

        // Vista de revisión/validación
        Route::get('/{requisition}/validate', [RequisitionWorkflowController::class, 'showValidationPage'])->name('validate.show');

        // Transiciones de workflow
        Route::post('/{requisition}/submit', [RequisitionWorkflowController::class, 'submit'])->name('submit');
        Route::post('/{requisition}/hold', [RequisitionWorkflowController::class, 'hold'])->name('hold');
        Route::post('/{requisition}/feedback', [RequisitionWorkflowController::class, 'feedback'])->name('feedback');
        Route::post('/{requisition}/validate', [RequisitionWorkflowController::class, 'approveForQuotation'])->name('validate');
        Route::post('/{requisition}/cancel', [RequisitionWorkflowController::class, 'cancel'])->name('workflow.cancel');
        Route::post('/{requisition}/reject', [RequisitionWorkflowController::class, 'reject'])->name('workflow.reject');
        Route::post('/{requisition}/consume', [RequisitionWorkflowController::class, 'consume'])->name('consume');
    });

    // ========================================================================
    //  Quotation Planner
    // ========================================================================
    Route::middleware('module.access:quotations')->prefix('requisitions/{requisition}/quotation-planner')
        ->name('requisitions.quotation-planner.')
        ->group(function () {
            Route::get('/', [QuotationPlannerController::class, 'show'])->middleware('module.access:quotations_planner')->name('show');
            Route::post('/save', [QuotationPlannerController::class, 'saveStrategy'])->name('save');
            Route::post('/groups', [QuotationPlannerController::class, 'createGroup'])->name('groups.create');
            Route::delete('/groups/{group}', [QuotationPlannerController::class, 'deleteGroup'])->name('groups.delete');
            Route::post('/groups/{group}/items', [QuotationPlannerController::class, 'addItemsToGroup'])->name('groups.items.add');
            Route::delete('/groups/{group}/items', [QuotationPlannerController::class, 'removeItemsFromGroup'])->name('groups.items.remove');
            Route::get('/groups/{group}/suggestions', [QuotationPlannerController::class, 'getSupplierSuggestions'])->name('groups.suggestions');
        });

    // ========================================================================
    //  RFQ (Request for Quotation)
    // ========================================================================
    Route::middleware('module.access:quotations')->prefix('rfq')->name('rfq.')->controller(RfqController::class)->group(function () {
        Route::get('/', 'index')->middleware('module.access:quotations_list')->name('index');
        Route::get('/datatable', 'datatable')->name('datatable');
        Route::get('/wizard/{requisition}/summary', 'wizardSummary')->name('wizard.summary');
        Route::get('/wizard/{requisition}/datatable', 'wizardDatatable')->name('wizard.datatable');
        Route::get('/summary', 'summary')->name('summary');
        Route::get('/inbox/received', 'receivedInbox')->name('inbox.received');

        Route::get('/select-suppliers/{requisition}', 'selectSuppliers')->name('select-suppliers');
        Route::post('/create/{requisition}', 'createRFQs')->name('create');
        Route::get('/compare/{requisition}', 'compare')->name('compare');
        Route::post('/approve/{requisition}', 'approve')->name('approve');

        Route::post('/{rfq}/send-single', 'sendSingle')->name('send.single');
        Route::post('/{rfq}/send', 'send')->name('send');
        Route::get('/{rfq}/requisition-modal', 'requisitionModal')->name('requisition-modal');
        Route::get('/{rfq}', 'show')->name('show')->where('rfq', '[0-9]+');
        Route::post('/{rfq}/cancel', 'cancelRFQ')->name('cancel');
    });

    // RFQ Inbox & Analysis
    Route::middleware('module.access:quotations')->prefix('rfq')->name('rfq.')->group(function () {
        Route::get('/wizard/{requisition}/analysis-data', [RfqInboxController::class, 'analysisData'])->name('wizard.analysis.data');

        Route::prefix('inbox')->name('inbox.')->group(function () {
            Route::get('/pending', [RfqInboxController::class, 'pending'])->middleware('module.access:quotations_inbox')->name('pending');
            Route::get('/pending/data', [RfqInboxController::class, 'pendingData'])->name('pending.data');
            Route::get('/modal-rfq/{rfq}', [RfqInboxController::class, 'rfqModalContent'])->name('modal.rfq');
            Route::get('/modal-req/{requisition}', [RfqInboxController::class, 'reqModalContent'])->name('modal.req');
        });
    });

    // RFQ Comparison
    Route::middleware('module.access:quotations')->get('rfq/{rfq}/comparison', [RfqComparisonController::class, 'index'])->name('rfq.comparison.index');

    // RFQ Manage & Wizard
    Route::middleware('module.access:quotations')->get('/rfq/manage', fn () => view('rfq.manage'))->name('quotes.index');
    Route::middleware('module.access:quotations')->get('/rfq/wizard/{requisition}', function (Requisition $requisition) {
        return view('rfq.wizard', compact('requisition'));
    })->name('rfq.wizard.steps');

    // ========================================================================
    //  Products & Services Catalog
    // ========================================================================
    Route::middleware('module.access:products_services')->prefix('products-services')->name('products-services.')->group(function () {
        Route::get('/', [ProductServiceController::class, 'index'])->middleware('module.access:products_services')->name('index');
        Route::get('/datatable', [ProductServiceController::class, 'datatable'])->name('datatable');
        Route::get('/create', [ProductServiceController::class, 'create'])->name('create');
        Route::post('/', [ProductServiceController::class, 'store'])->name('store');
        Route::get('/{productService}', [ProductServiceController::class, 'show'])->name('show');
        Route::get('/{productService}/edit', [ProductServiceController::class, 'edit'])->name('edit');
        Route::put('/{productService}', [ProductServiceController::class, 'update'])->name('update');
        Route::delete('/{productService}', [ProductServiceController::class, 'destroy'])->name('destroy');

        Route::post('/{productService}/approve', [ProductServiceController::class, 'approve'])->name('approve');
        Route::post('/{productService}/reject', [ProductServiceController::class, 'reject'])->name('reject');
        Route::post('/{productService}/deactivate', [ProductServiceController::class, 'deactivate'])->name('deactivate');
        Route::post('/{productService}/reactivate', [ProductServiceController::class, 'reactivate'])->name('reactivate');

        Route::get('/api/active', [ProductServiceController::class, 'apiActive'])->name('api.active');
    });

    // ========================================================================
    //  API Routes (internal)
    // ========================================================================
    Route::prefix('api')->name('api.')->group(function () {
        Route::get('/suppliers/search', [SupplierController::class, 'search'])->name('suppliers.search');

        Route::middleware('module.access:budget_control')->get('/annual_budgets/{annual_budget}/distributions', [BudgetMonthlyDistributionController::class, 'getByBudget'])
            ->name('annual_budgets.distributions');
        Route::middleware('module.access:budget_control')->get('/annual_budgets/{annual_budget}/check-availability/{month}/{categoryId}', [BudgetMonthlyDistributionController::class, 'checkAvailability'])
            ->name('annual_budgets.check-availability');

        Route::middleware('module.access:budget_control')->get('/budget/check-availability', [ExpenseCategoryController::class, 'checkBudget'])->name('budget.check-availability');
    });

    // Expense Categories
    Route::get('/products-services/api/active-for-requisitions', [ProductServiceController::class, 'apiActiveForRequisitions'])
        ->name('products-services.api.active-for-requisitions');

    Route::middleware('module.access:requisitions')->prefix('expense-categories')->name('expense-categories.')->group(function () {
        Route::post('/', [ExpenseCategoryController::class, 'store'])->name('store');
        Route::get('/select', [ExpenseCategoryController::class, 'getForSelect'])->name('select');
        Route::get('/by-budget', [ExpenseCategoryController::class, 'byBudget'])->name('by-budget');
        Route::get('/by-cost-center', [ExpenseCategoryController::class, 'getByCostCenter'])->name('by-cost-center');
        Route::get('/cedulas-by-cost-center', [ExpenseCategoryController::class, 'getCedulasByCostCenter'])->name('cedulas-by-cost-center');
    });

    Route::middleware('module.access:requisitions')
        ->get('requisitions/api/companies/{company}/cost-centers', [CostCenterController::class, 'byCompany'])
        ->name('requisitions.cost-centers.by-company');

    Route::get('requisitions/api/companies/{company}/receiving-locations', [RequisitionController::class, 'receivingLocationsByCompany'])
        ->name('requisitions.receiving-locations.by-company');
}); // Fin del grupo auth + lock

// ============================================================================
//  Supplier Portal (auth:supplier) - UNIFICADO
// ============================================================================
Route::middleware(['auth:supplier'])->prefix('supplier')->name('supplier.')->group(function () {
    // Dashboard
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->get('/dashboard', [SupplierPortalController::class, 'dashboard'])->name('dashboard');

    // Announcements
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->prefix('announcements')->name('announcements.')->group(function () {
        Route::get('/', [AnnouncementController::class, 'inbox'])->name('inbox');
        Route::get('/datatable', [AnnouncementController::class, 'supplierDatatable'])->name('datatable');
        Route::get('/{announcement}/pdf', [AnnouncementController::class, 'pdf'])->name('pdf');
        Route::get('/{announcement}', [AnnouncementController::class, 'show'])->name('show');
        Route::post('/{announcement}/view', [AnnouncementController::class, 'markViewed'])->name('view');
        Route::post('/{announcement}/dismiss', [AnnouncementController::class, 'dismiss'])->name('dismiss');
    });

    // Documents
    Route::prefix('documents')->name('documents.')->group(function () {
        Route::get('/', [SupplierDocumentController::class, 'index'])->name('index');
        Route::post('/{supplier}', [SupplierDocumentController::class, 'store'])->name('store');
        Route::delete('/{supplier}/{document}', [SupplierDocumentController::class, 'destroy'])->name('destroy');
    });

    Route::patch('/{supplier}/bank', [SupplierBankController::class, 'update'])->name('bank.update');
    Route::delete('/{supplier}/bank', [SupplierBankController::class, 'destroy'])->name('bank.destroy');
    Route::patch('/{supplier}/repse', [SupplierBankController::class, 'updateRepse'])->name('repse.update');
    Route::prefix('{supplier}/sirocs')->name('sirocs.')->group(function () {
        Route::get('/', [SupplierSirocController::class, 'index'])->name('index');
        Route::get('/create', [SupplierSirocController::class, 'create'])->name('create');
        Route::post('/', [SupplierSirocController::class, 'store'])->name('store');
        Route::get('/{siroc}', [SupplierSirocController::class, 'show'])->name('show');
        Route::get('/{siroc}/edit', [SupplierSirocController::class, 'edit'])->name('edit');
        Route::put('/{siroc}', [SupplierSirocController::class, 'update'])->name('update');
        Route::delete('/{siroc}', [SupplierSirocController::class, 'destroy'])->name('destroy');
    });

    // RFQ
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->get('/rfqs', [SupplierPortalController::class, 'rfqsIndex'])->name('rfqs.index');
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->get('/rfq/{rfq}', [SupplierPortalController::class, 'showRfq'])->name('rfq.show');
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->post('/rfq/{rfq}/quotation', [SupplierPortalController::class, 'saveQuotation'])->name('rfq.quotation.save');

    // Quotation History
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->get('/quotations/history', [SupplierPortalController::class, 'quotationHistory'])->name('quotations.history');

    // Download attachment
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->get('/quotation/{response}/download', [SupplierPortalController::class, 'downloadAttachment'])->name('quotation.download');

    // Delete draft
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->delete('/quotation/{response}/draft', [SupplierPortalController::class, 'deleteDraft'])->name('quotation.draft.delete');

    // Deliveries (registro de entrega física con remisión)
    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->prefix('deliveries')->name('deliveries.')->group(function () {
        Route::get('/', [SupplierDeliveryController::class, 'index'])->name('index');   // supplier.deliveries.index
        Route::get('/create', [SupplierDeliveryController::class, 'create'])->name('create'); // supplier.deliveries.create
        Route::post('/', [SupplierDeliveryController::class, 'store'])->name('store');  // supplier.deliveries.store
    });

    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)->prefix('invoices')->name('invoices.')->group(function () {
        Route::get('/', [SupplierInvoiceController::class, 'index'])->name('index');
        Route::get('/create', [SupplierInvoiceController::class, 'create'])->name('create');
        Route::post('/', [SupplierInvoiceController::class, 'store'])->name('store');
    });

    Route::middleware(\App\Http\Middleware\EnsureSupplierIsApproved::class)
        ->get('/mis-cargas', [\App\Http\Controllers\SupplierCfdiValidationLogController::class, 'index'])
        ->name('cfdi-log.index');
});

// ============================================================================
//  Tools (superadmin)
// ============================================================================
Route::middleware(['auth', 'lock', 'role:superadmin'])->prefix('tools')->name('tools.')->group(function () {
    Route::get('cfdi-generator', [CfdiGeneratorController::class, 'form'])->name('cfdi.form');
    Route::post('cfdi-generator/xml', [CfdiGeneratorController::class, 'downloadXml'])->name('cfdi.xml');
    Route::post('cfdi-generator/pdf', [CfdiGeneratorController::class, 'downloadPdf'])->name('cfdi.pdf');
});

// ============================================================================
//  Approval Levels & Quotation Approvals (superadmin)
// ============================================================================
Route::middleware(['auth', 'lock', 'module.access:catalogs_config'])->group(function () {
    Route::middleware('module.access:catalog_approval_levels')->resource('approval-levels', ApprovalLevelController::class)
        ->only(['index', 'edit', 'update'])
        ->names('approval-levels');

    Route::middleware('module.access:catalog_authorizer_roles')->resource('authorizer-roles', AuthorizerRoleController::class)
        ->only(['index', 'create', 'store', 'edit', 'update', 'destroy'])
        ->names('authorizer-roles');

    // SAT Retenciones
    Route::middleware('module.access:catalog_sat_withholdings')->get('sat-retenciones/datatable', [SatRetencionController::class, 'datatable'])
        ->name('sat-retenciones.datatable');
    Route::middleware('module.access:catalog_sat_withholdings')->resource('sat-retenciones', SatRetencionController::class)
        ->except(['show'])
        ->parameters(['sat-retenciones' => 'sat_retencion']);
});

// ============================================================================
//  Tools (superadmin)
// ============================================================================
Route::middleware(['auth', 'lock', 'role:superadmin'])->prefix('tools')->name('tools.')->group(function () {
    Route::get('cfdi-generator', [CfdiGeneratorController::class, 'form'])->name('cfdi.form');
    Route::post('cfdi-generator/xml', [CfdiGeneratorController::class, 'downloadXml'])->name('cfdi.xml');
    Route::post('cfdi-generator/pdf', [CfdiGeneratorController::class, 'downloadPdf'])->name('cfdi.pdf');
});

Route::middleware(['auth', 'lock', 'module.access:quotations'])->group(function () {
    Route::get('/approvals/quotations', [QuotationApprovalController::class, 'index'])->name('approvals.quotations.index');
    Route::post('/approvals/quotations/{summary}/handle', [QuotationApprovalController::class, 'handle'])->name('approvals.quotations.handle');
});

Route::middleware(['auth', 'lock'])->group(function () {
    Route::get('/authorizations', [AuthorizationInboxController::class, 'index'])
        ->name('authorizations.index');

    Route::get('/my-delegation', [ApprovalDelegationController::class, 'index'])
        ->name('approval-delegations.index');
    Route::post('/my-delegation/activate', [ApprovalDelegationController::class, 'activate'])
        ->name('approval-delegations.activate');
    Route::put('/my-delegation', [ApprovalDelegationController::class, 'update'])
        ->name('approval-delegations.update');
    Route::post('/my-delegation/deactivate', [ApprovalDelegationController::class, 'deactivate'])
        ->name('approval-delegations.deactivate');
});

Route::middleware(['auth', 'lock', 'role:superadmin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('/user-sessions', [UserSessionMonitorController::class, 'index'])
            ->name('user-sessions.index');

        Route::get('/approval-delegations', [AdminApprovalDelegationController::class, 'index'])
            ->name('approval-delegations.index');
        Route::post('/approval-delegations/{delegation}/deactivate', [AdminApprovalDelegationController::class, 'deactivate'])
            ->name('approval-delegations.deactivate');
    });

// ============================================================================
// Control y monitoreo (solo lectura; el alcance se valida en el servicio)
// ============================================================================
Route::middleware(['auth', 'lock'])->prefix('monitoring')->name('monitoring.')->group(function () {
    Route::middleware('module.access:monitoring_alerts')->get('/alerts', [MonitoringController::class, 'alerts'])->name('alerts');
    Route::middleware('module.access:monitoring_operations')->get('/operations', [MonitoringController::class, 'operations'])->name('operations');
    Route::middleware('module.access:monitoring_budget')->get('/budget', [MonitoringController::class, 'budget'])->name('budget');
    Route::middleware('module.access:monitoring_suppliers')->get('/suppliers', [MonitoringController::class, 'suppliers'])->name('suppliers');
    Route::middleware('module.access:monitoring_security')->get('/security', [MonitoringController::class, 'security'])->name('security');
});

Route::middleware(['auth', 'lock', 'module.access:payments_billing'])->group(function () {
    Route::get('/invoices', [FinanceInvoiceController::class, 'index'])->middleware('module.access:billing_invoices')->name('invoices.index');
    Route::get('/invoices/create', [FinanceInvoiceController::class, 'create'])->name('invoices.create');
    Route::post('/invoices', [FinanceInvoiceController::class, 'store'])->name('invoices.store');
    Route::get('/invoices/{invoice}', [FinanceInvoiceController::class, 'show'])->name('invoices.show');
    Route::post('/invoices/{invoice}/reject', [FinanceInvoiceController::class, 'reject'])->name('invoices.reject');

    Route::get('/financial-provisions', [FinancialProvisionController::class, 'index'])->middleware('module.access:billing_provisions')->name('financial-provisions.index');
    Route::get('/financial-provisions/{financialProvision}', [FinancialProvisionController::class, 'show'])->name('financial-provisions.show');
    Route::post('/financial-provisions/{financialProvision}/link-invoice', [FinancialProvisionController::class, 'linkInvoice'])
        ->name('financial-provisions.link-invoice');
});

// ============================================================================
//  Purchase Orders & RFQ Selection (superadmin | buyer)
// ============================================================================
Route::middleware(['auth', 'lock'])->group(function () {
    // RFQ Selection
    Route::middleware('module.access:quotations')->post('/rfq/{rfq}/select', [RfqComparisonController::class, 'select'])->name('rfq.comparison.select');
    Route::middleware('module.access:quotations')->post('/rfq/{rfq}/budget-blocked-notice', [RfqComparisonController::class, 'sendBudgetBlockedNotice'])->name('rfq.comparison.budget-blocked-notice');
    Route::middleware('module.access:quotations')->post('/rfq/{rfq}/reaward', [RfqComparisonController::class, 'reaward'])->name('rfq.comparison.reaward');
    Route::middleware('module.access:quotations')->post('/rfq/{rfq}/cancel-rejected', [RfqComparisonController::class, 'cancelRejected'])->name('rfq.comparison.cancel-rejected');
    Route::middleware('module.access:quotations')->post('/rfq/{rfq}/generate-complementary', [RfqComparisonController::class, 'generateComplementaryRfq'])->name('rfq.comparison.generate-complementary');

    // Direct Purchase Orders
    Route::middleware('module.access:purchase_orders')->get('/direct-purchase-orders/create', [DirectPurchaseOrderController::class, 'create'])->name('direct-purchase-orders.create');
    Route::middleware('module.access:purchase_orders')->post('/direct-purchase-orders', [DirectPurchaseOrderController::class, 'store'])->name('direct-purchase-orders.store');
    Route::middleware('module.access:purchase_orders')->get('/direct-purchase-orders/{directPurchaseOrder}/edit', [DirectPurchaseOrderController::class, 'edit'])->name('direct-purchase-orders.edit');
    Route::middleware('module.access:purchase_orders')->put('/direct-purchase-orders/{directPurchaseOrder}', [DirectPurchaseOrderController::class, 'update'])->name('direct-purchase-orders.update');
    Route::middleware('module.access:purchase_orders')->get('/direct-purchase-orders/categories', [DirectPurchaseOrderController::class, 'getAvailableCategories'])->name('direct-purchase-orders.categories');
    Route::middleware('module.access:purchase_orders')->get('/direct-purchase-orders/budget-preview', [DirectPurchaseOrderController::class, 'budgetPreview'])->name('direct-purchase-orders.budget-preview');
    Route::middleware('module.access:purchase_orders')->get('/direct-purchase-orders/{directPurchaseOrder}/documents/{document}', [DirectPurchaseOrderController::class, 'showDocument'])->name('direct-purchase-orders.documents.show');
    Route::middleware('module.access:purchase_orders')->get('/direct-purchase-orders/{directPurchaseOrder}', [PurchaseOrderController::class, 'showDirect'])->name('direct-purchase-orders.show');
    Route::middleware('module.access:purchase_orders')->get('/direct-purchase-orders/{directPurchaseOrder}/pdf', [PurchaseOrderController::class, 'downloadDirectPdf'])->name('direct-purchase-orders.pdf');
    Route::middleware('module.access:purchase_orders')->get('/direct-purchase-orders/{directPurchaseOrder}/pdf/view', [PurchaseOrderController::class, 'viewDirectPdf'])->name('direct-purchase-orders.pdf.view');
    Route::middleware('module.access:purchase_orders')->post('/direct-purchase-orders/{directPurchaseOrder}/submit', [DirectPurchaseOrderController::class, 'submit'])->name('direct-purchase-orders.submit');
    Route::middleware('module.access:purchase_orders')->post('/direct-purchase-orders/{directPurchaseOrder}/approve', [DirectPurchaseOrderController::class, 'approve'])->name('direct-purchase-orders.approve');
    Route::middleware('module.access:purchase_orders')->post('/direct-purchase-orders/{directPurchaseOrder}/reject', [DirectPurchaseOrderController::class, 'reject'])->name('direct-purchase-orders.reject');
    Route::middleware('module.access:purchase_orders')->post('/direct-purchase-orders/{directPurchaseOrder}/return', [DirectPurchaseOrderController::class, 'return'])->name('direct-purchase-orders.return');
    Route::middleware('module.access:purchase_orders')->post('/direct-purchase-orders/{directPurchaseOrder}/reactivate', [PurchaseOrderController::class, 'reactivateDirect'])->name('direct-purchase-orders.reactivate');
    Route::middleware('module.access:purchase_orders')->post('/direct-purchase-orders/{directPurchaseOrder}/cancel', [PurchaseOrderController::class, 'cancelDirect'])->name('direct-purchase-orders.cancel');

    // Purchase Orders
    Route::middleware('module.access:purchase_orders')->get('/purchase-orders', [PurchaseOrderController::class, 'index'])->name('purchase-orders.index');
    Route::middleware('module.access:purchase_orders')->get('/purchase-orders/datatable/regular', [PurchaseOrderController::class, 'datatableRegular'])->name('purchase-orders.datatable.regular');
    Route::middleware('module.access:purchase_orders')->get('/purchase-orders/datatable/direct', [PurchaseOrderController::class, 'datatableDirect'])->name('purchase-orders.datatable.direct');
    Route::middleware('module.access:purchase_orders')->get('/purchase-orders/{purchaseOrder}/pdf', [PurchaseOrderController::class, 'downloadPdf'])->name('purchase-orders.pdf');
    Route::middleware('module.access:purchase_orders')->get('/purchase-orders/{purchaseOrder}/pdf/view', [PurchaseOrderController::class, 'viewPdf'])->name('purchase-orders.pdf.view');
    Route::middleware('module.access:purchase_orders')->get('/purchase-orders/{purchaseOrder}', [PurchaseOrderController::class, 'show'])->name('purchase-orders.show');
    Route::middleware('module.access:purchase_orders')->post('/purchase-orders/{purchaseOrder}/items/{purchaseOrderItem}/supplier-note', [PurchaseOrderController::class, 'appendSupplierNote'])->name('purchase-orders.items.supplier-note');
    Route::middleware('module.access:purchase_orders')->post('/purchase-orders/{purchaseOrder}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
    Route::middleware('module.access:purchase_orders')->post('/purchase-orders/{purchaseOrder}/reject', [PurchaseOrderController::class, 'reject'])->name('purchase-orders.reject');
    Route::middleware('module.access:purchase_orders')->post('/purchase-orders/{purchaseOrder}/reactivate', [PurchaseOrderController::class, 'reactivate'])->name('purchase-orders.reactivate');
    Route::middleware('module.access:purchase_orders')->post('/purchase-orders/{purchaseOrder}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');

    // Recepciones — rutas estáticas ANTES de {reception} para evitar conflictos de parámetro
    Route::middleware('module.access:receptions')->get('/receptions/overview', [ReceptionController::class, 'overview'])->name('receptions.overview');
    Route::middleware('module.access:receptions')->get('/receptions/datatable/regular-pending', [ReceptionController::class, 'datatableRegularPending'])->name('receptions.datatable.regular-pending');
    Route::middleware('module.access:receptions')->get('/receptions/datatable/direct-pending', [ReceptionController::class, 'datatableDirectPending'])->name('receptions.datatable.direct-pending');
    Route::middleware('module.access:receptions')->get('/receptions/pending', [ReceptionController::class, 'pending'])->name('receptions.pending');
    Route::middleware('module.access:receptions')->get('/purchase-orders/{purchaseOrder}/receive', [ReceptionController::class, 'create'])->name('receptions.create');
    Route::middleware('module.access:receptions')->post('/purchase-orders/{purchaseOrder}/receive', [ReceptionController::class, 'store'])->name('receptions.store');
    Route::middleware('module.access:receptions')->get('/direct-purchase-orders/{directPurchaseOrder}/receive', [ReceptionController::class, 'createDirect'])->name('receptions.create-direct');
    Route::middleware('module.access:receptions')->post('/direct-purchase-orders/{directPurchaseOrder}/receive', [ReceptionController::class, 'storeDirect'])->name('receptions.store-direct');
    Route::middleware('module.access:receptions')->get('/receptions/{reception}', [ReceptionController::class, 'show'])->name('receptions.show');
    Route::middleware('module.access:receptions')->get('/receptions/{reception}/remission', [ReceptionController::class, 'downloadRemission'])->name('receptions.remission.download');

    // Receiving Locations (rutas específicas ANTES del resource para evitar conflictos con {id})
    Route::middleware('module.access:catalog_receiving_locations')->get('receiving-locations/data', [ReceivingLocationController::class, 'getData'])->name('receiving-locations.data');
    Route::middleware('module.access:catalog_receiving_locations')->post('receiving-locations/{receiving_location}/block-portal', [ReceivingLocationController::class, 'blockPortal'])->name('receiving-locations.block-portal');
    Route::middleware('module.access:catalog_receiving_locations')->post('receiving-locations/{receiving_location}/unblock-portal', [ReceivingLocationController::class, 'unblockPortal'])->name('receiving-locations.unblock-portal');
    Route::middleware('module.access:catalog_receiving_locations')->resource('receiving-locations', ReceivingLocationController::class);
});

// ============================================================================
//  Dev Tools (ids en config('logging.viewer_user_ids') y superadmin)
// ============================================================================
Route::middleware(['auth', 'lock', 'can:view-system-log'])->get('/dev/logs', [LogViewerController::class, 'index'])->name('dev.log.index');
Route::middleware(['auth', 'lock', 'can:view-system-log'])->post('/dev/logs/clear', [LogViewerController::class, 'clear'])->name('dev.log.clear');

// ============================================================================
//  Respaldos de base de datos (solo correos en config('db_backups.allowed_emails'))
// ============================================================================
Route::middleware(['auth', 'lock', 'can:manage-db-backups'])
    ->prefix('admin/db-backups')
    ->name('db-backups.')
    ->group(function () {
        Route::get('/', [DatabaseBackupController::class, 'index'])->name('index');
        Route::post('/', [DatabaseBackupController::class, 'store'])->name('store');
        Route::get('/{databaseBackup}/download', [DatabaseBackupController::class, 'download'])->name('download');
    });

// ============================================================================
//  Rutas comentadas (sin uso actual, conservadas por decisión)
// ============================================================================

// ============================================================================
//  Catálogo de Roles y Permisos (solo superadmin, solo lectura)
// ============================================================================
Route::middleware(['auth', 'lock', 'role:superadmin'])
    ->get('/roles/catalog', [RolesCatalogController::class, 'index'])
    ->name('roles.catalog');

Route::middleware(['auth', 'lock', 'role:superadmin'])
    ->patch('/roles/catalog/{role}/view-permissions', [RolesCatalogController::class, 'updateViewPermissions'])
    ->name('roles.catalog.view-permissions.update');

// ============================================================================
//  CSRF Token Refresh (previene error 419 en formularios multi-paso)
//  El JS llama a este endpoint justo antes de enviar para obtener un token fresco.
// ============================================================================
Route::get('/csrf-refresh', function () {
    return response()->json(['token' => csrf_token()]);
})->name('csrf.refresh');

// ============================================================================
//  Contratos Comerciales
// ============================================================================
Route::middleware(['auth', 'lock', 'role:buyer|superadmin'])
    ->controller(\App\Http\Controllers\ContractController::class)
    ->prefix('contracts')
    ->name('contracts.')
    ->group(function () {
        Route::get('/datatable', 'datatable')->name('datatable');
        Route::get('/', 'index')->name('index');
        Route::get('/create', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/import', 'importForm')->name('import');
        Route::get('/template', 'downloadTemplate')->name('template');
        Route::post('/import/preview', 'importPreview')->name('import.preview');
        Route::post('/import/confirm', 'importConfirm')->name('import.confirm');
        Route::get('/requisition/create', 'requisitionCreate')->name('requisition.create');
        Route::get('/{contract}', 'show')->name('show');
        Route::get('/{contract}/edit', 'edit')->name('edit');
        Route::put('/{contract}', 'update')->name('update');
        Route::post('/{contract}/cancel', 'cancel')->name('cancel');
    });

// ============================================================================
//  Autenticación
// ============================================================================
require __DIR__.'/auth.php';
