<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\StaffController;
use App\Http\Controllers\Api\ContractController;
use App\Http\Controllers\Api\InvoiceController;
use App\Http\Controllers\Api\CollectionController;
use App\Http\Controllers\Api\SettlementController;
use App\Http\Controllers\Api\DocumentController;
use App\Http\Controllers\Api\ExpenseController;
use App\Http\Controllers\Api\ExpenseCategoryController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ContractPaymentController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\CollectorController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RoleController;
use App\Http\Controllers\Api\GeneralDocumentController;
use App\Http\Controllers\Api\VehicleController;
use App\Http\Controllers\Api\VisaApplicationController;
use App\Http\Controllers\Api\BankDetailController;
use App\Http\Controllers\Api\OfficialFormatController;
use App\Http\Controllers\Api\EmployeeListMoiController;
use App\Http\Controllers\Api\SalarySheetController;

// Public Auth routes
Route::post('/auth/login', [AuthController::class, 'login']);

// Protected routes
Route::middleware(['auth:sanctum', 'check_login_time'])->group(function () {
    // Auth Base
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/auth/me', [AuthController::class, 'me']);
    Route::post('/auth/change-password', [AuthController::class, 'changePassword']);

    // Core Entities
    Route::get('/dashboard', [\App\Http\Controllers\Api\DashboardController::class, 'index']);
    Route::get('/companies/export', [CompanyController::class, 'export']);
    Route::apiResource('companies', CompanyController::class);
    Route::match(['PUT', 'POST'], '/companies/{id}', [CompanyController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/companies/{id}/delete', [CompanyController::class, 'destroy']);
    Route::get('/companies/{id}/pending-collections', [CompanyController::class, 'getPendingCollections']);
    Route::apiResource('staff', StaffController::class);
    Route::match(['PUT', 'POST'], '/staff/{id}', [StaffController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/staff/{id}/delete', [StaffController::class, 'destroy']);
    Route::apiResource('collectors', CollectorController::class);
    Route::match(['PUT', 'POST'], '/collectors/{id}', [CollectorController::class, 'update']);
    
    // Vehicles
    Route::apiResource('vehicles', VehicleController::class);
    Route::match(['PUT', 'POST'], '/vehicles/{id}', [VehicleController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/vehicles/{id}/delete', [VehicleController::class, 'destroy']);
    
    // Visa Applications
    Route::get('/visa-applications/pending-handovers', [\App\Http\Controllers\Api\VisaApplicationController::class, 'pendingHandovers']);
    Route::post('/visa-applications/{visaApplication}/payments', function(\Illuminate\Http\Request $request, \App\Models\VisaApplication $visaApplication) {
        if (!\Illuminate\Support\Facades\Schema::hasTable('visa_payments') || !\Illuminate\Support\Facades\Schema::hasColumn('visa_applications', 'next_due_date') || !\Illuminate\Support\Facades\Schema::hasColumn('visa_payments', 'method')) {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }
        return app(\App\Http\Controllers\Api\VisaApplicationController::class)->addPayment($request, $visaApplication);
    });
    Route::match(['PUT', 'POST'], '/visa-applications/{visaApplication}/payments/{payment}/handover-status', [\App\Http\Controllers\Api\VisaApplicationController::class, 'updateHandoverStatus']);
    Route::match(['PUT', 'POST'], '/visa-applications/{visaApplication}/payments/{payment}', [\App\Http\Controllers\Api\VisaApplicationController::class, 'updatePayment']);
    Route::match(['GET', 'POST', 'DELETE'], '/visa-applications/{visaApplication}/payments/{payment}/delete', [\App\Http\Controllers\Api\VisaApplicationController::class, 'deletePayment']);
    Route::delete('/visa-applications/{visaApplication}/payments/{payment}', [\App\Http\Controllers\Api\VisaApplicationController::class, 'deletePayment']);
    Route::apiResource('visa-applications', VisaApplicationController::class);
    Route::match(['GET', 'POST', 'DELETE'], '/visa-applications/{id}/delete', [VisaApplicationController::class, 'destroy']);
    Route::apiResource('company-visas', \App\Http\Controllers\Api\CompanyVisaController::class);
    Route::match(['PUT', 'POST'], '/company-visas/{id}', [\App\Http\Controllers\Api\CompanyVisaController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/company-visas/{id}/delete', [\App\Http\Controllers\Api\CompanyVisaController::class, 'destroy']);
    
    Route::get('/sponsorship-changes', function(\Illuminate\Http\Request $request) {
        if (!\Illuminate\Support\Facades\Schema::hasTable('sponsorship_changes')) {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }
        return app(\App\Http\Controllers\Api\SponsorshipChangeController::class)->index($request);
    });
    Route::get('/sponsorship-changes/pending-handovers', [\App\Http\Controllers\Api\SponsorshipChangeController::class, 'pendingHandovers']);
    Route::apiResource('sponsorship-changes', \App\Http\Controllers\Api\SponsorshipChangeController::class)->except(['index']);
    Route::match(['GET', 'POST', 'DELETE'], '/sponsorship-changes/{id}/delete', [\App\Http\Controllers\Api\SponsorshipChangeController::class, 'destroy']);
    Route::post('/sponsorship-changes/{sponsorshipChange}/payments', [\App\Http\Controllers\Api\SponsorshipChangeController::class, 'addPayment']);
    Route::match(['PUT', 'POST'], '/sponsorship-changes/{sponsorshipChange}/payments/{payment}/handover-status', [\App\Http\Controllers\Api\SponsorshipChangeController::class, 'updateHandoverStatus']);
    Route::match(['PUT', 'POST'], '/sponsorship-changes/{sponsorshipChange}/payments/{payment}', [\App\Http\Controllers\Api\SponsorshipChangeController::class, 'updatePayment']);
    Route::match(['GET', 'POST', 'DELETE'], '/sponsorship-changes/{sponsorshipChange}/payments/{payment}/delete', [\App\Http\Controllers\Api\SponsorshipChangeController::class, 'deletePayment']);
    Route::match(['GET', 'POST', 'DELETE'], '/sponsorship-changes/{sponsorshipChange}/payments/{payment}', [\App\Http\Controllers\Api\SponsorshipChangeController::class, 'deletePayment']);
    
    // Bank Details
    Route::apiResource('bank-details', BankDetailController::class);
    Route::match(['PUT', 'POST'], '/bank-details/{id}', [BankDetailController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/bank-details/{id}/delete', [BankDetailController::class, 'destroy']);

    Route::get('/contracts/summary', [ContractController::class, 'summary']);
    Route::apiResource('contracts', ContractController::class);
    Route::match(['PUT', 'POST'], '/contracts/{id}', [ContractController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/contracts/{id}/delete', [ContractController::class, 'destroy']);
    Route::post('/contracts/{id}/adjustments', [ContractController::class, 'addAdjustment']);
    Route::match(['PUT', 'POST'], '/contracts/{id}/adjustments/{adjustment_id}', [ContractController::class, 'updateAdjustment']);
    Route::match(['PUT', 'POST'], '/contracts/{id}/next-due-date', [ContractController::class, 'updateNextDueDate']);
    Route::get('/contracts/{contract}/payments', [ContractPaymentController::class, 'index']);
    Route::post('/contracts/{contract}/payments', [ContractPaymentController::class, 'store']);
    Route::match(['PUT', 'POST'], '/contracts/{contract}/payments/{payment}', [ContractPaymentController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/contracts/{contract}/payments/{payment}/delete', [ContractPaymentController::class, 'destroy']);
    Route::match(['GET', 'POST', 'DELETE'], '/contracts/{contract}/payments/{payment}', [ContractPaymentController::class, 'destroy']);
    Route::apiResource('invoices', InvoiceController::class)->only(['index', 'show', 'update']);

    // Staff Docs
    Route::get('/staff/{id}/documents', [DocumentController::class, 'index']);
    Route::post('/staff/{id}/documents', [DocumentController::class, 'store']);

    // General Documents
    Route::middleware('can:view_documentation')->group(function () {
        Route::get('/general-documents', [GeneralDocumentController::class, 'index']);
        Route::post('/general-documents', [GeneralDocumentController::class, 'store'])->middleware('can:documentation_create');
        Route::match(['PUT', 'POST'], '/general-documents/{id}', [GeneralDocumentController::class, 'update'])->middleware('can:documentation_edit');
        Route::delete('/general-documents/{id}', [GeneralDocumentController::class, 'destroy'])->middleware('can:documentation_delete');
        Route::match(['GET', 'POST', 'DELETE'], '/general-documents/{id}/delete', [GeneralDocumentController::class, 'destroy'])->middleware('can:documentation_delete');
        Route::get('/general-documents/{id}/download', [GeneralDocumentController::class, 'download'])->middleware('can:documentation_download');
        
        // Official Formats
        Route::get('/official-formats', [OfficialFormatController::class, 'index']);
        Route::post('/official-formats', [OfficialFormatController::class, 'store'])->middleware('can:documentation_create');
        Route::match(['PUT', 'POST'], '/official-formats/{id}', [OfficialFormatController::class, 'update'])->middleware('can:documentation_edit');
        Route::delete('/official-formats/{id}', [OfficialFormatController::class, 'destroy'])->middleware('can:documentation_delete');
        Route::match(['GET', 'POST', 'DELETE'], '/official-formats/{id}/delete', [OfficialFormatController::class, 'destroy'])->middleware('can:documentation_delete');
        Route::get('/official-formats/{id}/download', [OfficialFormatController::class, 'download'])->middleware('can:documentation_download');
    });

    // Employee List MOI
    Route::get('/employee-list-moi', function(\Illuminate\Http\Request $request) {
        if (!\Illuminate\Support\Facades\Schema::hasTable('employee_list_mois')) {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }
        return app(\App\Http\Controllers\Api\EmployeeListMoiController::class)->index($request);
    });
    Route::apiResource('employee-list-moi', EmployeeListMoiController::class)->except(['index']);
    Route::match(['PUT', 'POST'], '/employee-list-moi/{id}', [EmployeeListMoiController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/employee-list-moi/{id}/delete', [EmployeeListMoiController::class, 'destroy']);
    Route::get('/employee-list-moi/{id}/download', [EmployeeListMoiController::class, 'download']);

    // Salary Sheet
    Route::get('/salary-sheets', function(\Illuminate\Http\Request $request) {
        if (!\Illuminate\Support\Facades\Schema::hasTable('salary_sheets')) {
            \Illuminate\Support\Facades\Artisan::call('migrate', ['--force' => true]);
        }
        return app(\App\Http\Controllers\Api\SalarySheetController::class)->index($request);
    });
    Route::apiResource('salary-sheets', SalarySheetController::class)->except(['index']);
    Route::match(['PUT', 'POST'], '/salary-sheets/{id}', [SalarySheetController::class, 'update']);
    Route::match(['GET', 'POST', 'DELETE'], '/salary-sheets/{id}/delete', [SalarySheetController::class, 'destroy']);
    Route::get('/salary-sheets/{id}/download', [SalarySheetController::class, 'download']);

    // Financials
    Route::get('/collections/pending', [CollectionController::class, 'pendingCollections']);
    Route::get('/collections/unsettled', [CollectionController::class, 'unsettled']);
    Route::apiResource('collections', CollectionController::class);
    Route::match(['PUT', 'POST'], '/collections/{id}', [CollectionController::class, 'update']);
    Route::match(['PUT', 'POST'], '/collections/{id}/update', [CollectionController::class, 'update']);
    Route::match(['PUT', 'POST'], '/collections/{id}/status', [CollectionController::class, 'updateStatus']);
    Route::match(['GET', 'POST', 'DELETE'], '/collections/{id}/delete', [CollectionController::class, 'destroy']);

    Route::get('/settlements/summary', [SettlementController::class, 'todaySummary']);
    Route::get('/settlements', [SettlementController::class, 'index']);
    Route::post('/settlements', [SettlementController::class, 'store']);
    Route::post('/settlements/{id}/confirm', [SettlementController::class, 'confirm']);

    Route::get('/expenses/export', [ExpenseController::class, 'export']);
    Route::post('/expenses/{id}/finalize', [ExpenseController::class, 'finalizeRenewal']);
    Route::match(['GET', 'POST', 'DELETE'], '/expenses/{id}/delete', [ExpenseController::class, 'destroy']);
    Route::match(['GET', 'POST', 'DELETE'], '/expenses/{id}', [ExpenseController::class, 'destroy']);
    Route::apiResource('expenses', ExpenseController::class);
    Route::match(['GET', 'POST', 'DELETE'], '/expense-categories/{id}/delete', [ExpenseCategoryController::class, 'destroy']);
    Route::apiResource('expense-categories', ExpenseCategoryController::class);

    // Dashboard
    Route::get('/dashboard/summary', [DashboardController::class, 'summary']);
    Route::get('/dashboard/income-expense', [DashboardController::class, 'incomeExpense']);

    // Reports
    Route::get('/reports/collections', [ReportController::class, 'collectionsReport']);
    Route::get('/reports/collections/export', [ReportController::class, 'exportCollections']);
    Route::get('/reports/income-expenditure', [ReportController::class, 'incomeExpenditureReport']);
    Route::get('/reports/income-expenditure/export', [ReportController::class, 'exportIncomeExpenditure']);
    Route::get('/reports/documentation-status', [ReportController::class, 'documentationStatusReport']);

    // Company Branches
    Route::get('companies/{company}/branches', [App\Http\Controllers\Api\CompanyBranchController::class, 'index']);
    Route::post('companies/{company}/branches', [App\Http\Controllers\Api\CompanyBranchController::class, 'store']);
    Route::put('branches/{branch}', [App\Http\Controllers\Api\CompanyBranchController::class, 'update']);
    Route::delete('branches/{branch}', [App\Http\Controllers\Api\CompanyBranchController::class, 'destroy']);

    // Role & Permission Management
    Route::prefix('roles')->middleware('permission:view_role_access')->group(function () {
        Route::get('/', [RoleController::class, 'index']);
        Route::get('/permissions', [RoleController::class, 'permissions']);
        Route::post('/', [RoleController::class, 'store']);
        Route::match(['PUT', 'POST'], '/{id}', [RoleController::class, 'update']);
        Route::match(['PUT', 'POST'], '/{id}/update', [RoleController::class, 'update']);
        Route::match(['DELETE', 'POST'], '/{id}/delete', [RoleController::class, 'destroy']);
        Route::delete('/{id}', [RoleController::class, 'destroy']);
    });

    // Admin User Management
    Route::middleware('super_admin')->group(function () {
        Route::get('/admin-users', [RoleController::class, 'adminUsers']);
        Route::post('/admin-users', [RoleController::class, 'createAdminUser']);
        Route::match(['PUT', 'POST'], '/admin-users/{id}', [RoleController::class, 'updateAdminUser']);
        Route::match(['PUT', 'POST'], '/admin-users/{id}/update', [RoleController::class, 'updateAdminUser']);
        Route::match(['DELETE', 'POST', 'GET'], '/admin-users/{id}/delete', [RoleController::class, 'deleteAdminUser']);
        Route::delete('/admin-users/{id}', [RoleController::class, 'deleteAdminUser']);
    });
});
