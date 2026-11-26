<?php

use App\Http\Controllers\Central\LandingController;
use App\Http\Controllers\Central\RegistrationController;
use App\Http\Controllers\SuperAdmin\SuperAdminAuthController;
use App\Http\Controllers\SuperAdmin\SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\SuperAdminPlanController;
use App\Http\Controllers\SuperAdmin\SuperAdminTenantController;
use App\Http\Controllers\Tenant\AcademicYearController;
use App\Http\Controllers\Tenant\FeeCollectionController;
use App\Http\Controllers\Tenant\FeeStructureController;
use App\Http\Controllers\Tenant\FinanceSettingsController;
use App\Http\Controllers\Tenant\GuardianLookupController;
use App\Http\Controllers\Tenant\RoleController;
use App\Http\Controllers\Tenant\SchoolClassController;
use App\Http\Controllers\Tenant\StaffController;
use App\Http\Controllers\Tenant\StudentController;
use App\Http\Controllers\Tenant\TenantAuthController;
use App\Http\Controllers\Tenant\TenantDashboardController;
use App\Http\Controllers\Tenant\TenantSettingsController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
*/

// ==========================================
// HOME & LOGIN ROUTE (Context-Aware: Central vs Tenant)
// ==========================================
Route::get('/', function (Request $request) {
    if (app()->bound('currentTenant') && app('currentTenant')) {
        return auth()->check()
            ? redirect()->route('tenant.dashboard')
            : redirect()->route('tenant.login');
    }

    return app(LandingController::class)->index();
})->name('central.landing');

Route::get('/login', function (Request $request) {
    if (app()->bound('currentTenant') && app('currentTenant')) {
        return app(TenantAuthController::class)->showLoginForm();
    }

    return redirect()->route('super-admin.login');
})->name('tenant.login');

Route::get('/auth/login', fn () => redirect()->route('super-admin.login'))->name('login');

// ==========================================
// CENTRAL DOMAIN ROUTES (schoolsaas.test)
// ==========================================
Route::middleware(['ensure.central'])->group(function () {
    // Registration & Subdomain live validation
    Route::get('/api/check-subdomain', [RegistrationController::class, 'checkSubdomain'])->name('api.check-subdomain');
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store']);
    Route::get('/register/success', [RegistrationController::class, 'success'])->name('register.success');

    // Email verification
    Route::get('/email/verify/{id}/{hash}', [RegistrationController::class, 'verifyEmail'])->name('verification.verify');
    Route::post('/resend-verification', [RegistrationController::class, 'resendVerification'])->name('verification.resend');

    // Super-Admin Base Route Handler
    Route::get('/super-admin', function () {
        return (auth()->check() && auth()->user()->isSuperAdmin())
            ? redirect()->route('super-admin.dashboard')
            : redirect()->route('super-admin.login');
    })->name('super-admin.index');

    // Super-Admin Guest Auth
    Route::prefix('super-admin')->group(function () {
        Route::get('/login', [SuperAdminAuthController::class, 'showLoginForm'])->name('super-admin.login');
        Route::post('/login', [SuperAdminAuthController::class, 'login']);
    });

    // Super-Admin Protected Workspace
    Route::prefix('super-admin')->middleware(['auth', 'super_admin'])->group(function () {
        Route::match(['get', 'post'], '/logout', [SuperAdminAuthController::class, 'logout'])->name('super-admin.logout');
        Route::get('/dashboard', [SuperAdminDashboardController::class, 'index'])->name('super-admin.dashboard');

        // Tenant Directory & Operations
        Route::get('/tenants', [SuperAdminTenantController::class, 'index'])->name('super-admin.tenants.index');
        Route::get('/tenants/{tenant}', [SuperAdminTenantController::class, 'show'])->name('super-admin.tenants.show');
        Route::post('/tenants/{tenant}/suspend', [SuperAdminTenantController::class, 'suspend'])->name('super-admin.tenants.suspend');
        Route::post('/tenants/{tenant}/restore', [SuperAdminTenantController::class, 'restore'])->name('super-admin.tenants.restore');
        Route::delete('/tenants/{tenant}', [SuperAdminTenantController::class, 'destroy'])->name('super-admin.tenants.destroy');
        Route::post('/tenants/{tenant}/update-subscription', [SuperAdminTenantController::class, 'updateSubscription'])->name('super-admin.tenants.update-subscription');
        Route::post('/tenants/{tenant}/impersonate', [SuperAdminTenantController::class, 'impersonate'])->name('super-admin.tenants.impersonate');

        // Plan Manager
        Route::get('/plans', [SuperAdminPlanController::class, 'index'])->name('super-admin.plans.index');
        Route::post('/plans', [SuperAdminPlanController::class, 'store'])->name('super-admin.plans.store');
        Route::put('/plans/{plan}', [SuperAdminPlanController::class, 'update'])->name('super-admin.plans.update');
    });
});

// ==========================================
// TENANT DOMAIN ROUTES ({subdomain}.schoolsaas.test or verified custom domain)
// ==========================================
Route::middleware(['ensure.tenant'])->group(function () {
    // Tenant Guest Auth
    Route::post('/login', [TenantAuthController::class, 'login']);
    Route::match(['get', 'post'], '/logout', [TenantAuthController::class, 'logout'])->name('tenant.logout');

    // Signed single-use Impersonation URL
    Route::get('/impersonate/{user}', [TenantAuthController::class, 'impersonate'])->name('tenant.impersonate');

    // Subscription Expired Notice
    Route::get('/subscription-expired', [TenantDashboardController::class, 'subscriptionExpired'])->name('tenant.subscription-expired');

    // Resend verification on tenant domain
    Route::post('/resend-verification', [RegistrationController::class, 'resendVerification'])->name('tenant.resend-verification');

    // Guardian Phone Lookup API
    Route::get('/api/guardians/lookup', [GuardianLookupController::class, 'lookup'])->name('tenant.api.guardians.lookup');

    // Protected School Workspace
    Route::middleware(['auth', 'tenant.subscription'])->group(function () {
        Route::get('/dashboard', [TenantDashboardController::class, 'index'])->name('tenant.dashboard');

        // Staff / Administrator Restricted Routes
        Route::middleware(['staff'])->group(function () {
            // Academic Years
            Route::get('/academic-years', [AcademicYearController::class, 'index'])->name('tenant.academic-years.index');
            Route::post('/academic-years', [AcademicYearController::class, 'store'])->name('tenant.academic-years.store');
            Route::put('/academic-years/{academicYear}', [AcademicYearController::class, 'update'])->name('tenant.academic-years.update');
            Route::post('/academic-years/{academicYear}/set-current', [AcademicYearController::class, 'setCurrent'])->name('tenant.academic-years.set-current');

            // Classes & Sections
            Route::get('/classes', [SchoolClassController::class, 'index'])->name('tenant.classes.index');
            Route::post('/classes', [SchoolClassController::class, 'store'])->name('tenant.classes.store');
            Route::put('/classes/{schoolClass}', [SchoolClassController::class, 'update'])->name('tenant.classes.update');
            Route::post('/classes/{schoolClass}/sections', [SchoolClassController::class, 'storeSection'])->name('tenant.classes.sections.store');
            Route::put('/sections/{section}', [SchoolClassController::class, 'updateSection'])->name('tenant.sections.update');

            // Staff Directory
            Route::get('/staff', [StaffController::class, 'index'])->name('tenant.staff.index');
            Route::post('/staff', [StaffController::class, 'store'])->name('tenant.staff.store');
            Route::put('/staff/{user}', [StaffController::class, 'update'])->name('tenant.staff.update');

            // Roles & Permissions (RBAC)
            Route::get('/settings/roles', [RoleController::class, 'index'])->name('tenant.roles.index');
            Route::post('/settings/roles', [RoleController::class, 'store'])->name('tenant.roles.store');
            Route::put('/settings/roles/{role}', [RoleController::class, 'update'])->name('tenant.roles.update');
            Route::delete('/settings/roles/{role}', [RoleController::class, 'destroy'])->name('tenant.roles.destroy');

            // Students & Admissions
            Route::get('/students', [StudentController::class, 'index'])->name('tenant.students.index');
            Route::get('/students/create', [StudentController::class, 'create'])->name('tenant.students.create');
            Route::post('/students', [StudentController::class, 'store'])->name('tenant.students.store');

            // School Settings
            Route::get('/settings/school', [TenantSettingsController::class, 'edit'])->name('tenant.settings.edit');
            Route::post('/settings/school', [TenantSettingsController::class, 'update'])->name('tenant.settings.update');

            // Bulk actions & Features
            Route::get('/bulk-import', [TenantDashboardController::class, 'bulkImport'])->middleware('feature:bulk_import')->name('tenant.bulk-import');
            Route::get('/attendance', [TenantDashboardController::class, 'attendance'])->middleware('feature:attendance')->name('tenant.attendance');
            Route::get('/sms-alerts', [TenantDashboardController::class, 'smsAlerts'])->middleware('feature:sms_alerts')->name('tenant.sms-alerts');
        });

        Route::get('/students/{student}', [StudentController::class, 'show'])->name('tenant.students.show');

        // Universal Fee Management & Student Accounting (Gated by 'fees' feature flag)
        Route::middleware(['feature:fees'])->group(function () {
            // Staff-only Fee Management
            Route::middleware(['staff'])->group(function () {
                Route::get('/fees', [FeeStructureController::class, 'index'])->name('tenant.fees');
                Route::get('/finance/settings', [FinanceSettingsController::class, 'index'])->name('tenant.finance.settings');
                Route::post('/finance/settings', [FinanceSettingsController::class, 'updateSettings'])->name('tenant.finance.settings.update');
                Route::post('/finance/tax-rates', [FinanceSettingsController::class, 'storeTaxRate'])->name('tenant.finance.tax-rates.store');
                Route::post('/finance/fine-rules', [FinanceSettingsController::class, 'storeFineRule'])->name('tenant.finance.fine-rules.store');
                Route::put('/finance/fine-rules/{fineRule}', [FinanceSettingsController::class, 'updateFineRule'])->name('tenant.finance.fine-rules.update');
                Route::delete('/finance/fine-rules/{fineRule}', [FinanceSettingsController::class, 'destroyFineRule'])->name('tenant.finance.fine-rules.destroy');
                Route::post('/finance/discount-policies', [FinanceSettingsController::class, 'storeDiscountPolicy'])->name('tenant.finance.discount-policies.store');

                Route::get('/finance/structures', [FeeStructureController::class, 'index'])->name('tenant.finance.structures');
                Route::post('/finance/fee-heads', [FeeStructureController::class, 'storeFeeHead'])->name('tenant.finance.fee-heads.store');
                Route::put('/finance/fee-heads/{feeHead}', [FeeStructureController::class, 'updateFeeHead'])->name('tenant.finance.fee-heads.update');
                Route::post('/finance/fee-structures', [FeeStructureController::class, 'storeFeeStructure'])->name('tenant.finance.fee-structures.store');
                Route::put('/finance/fee-structures/{feeStructure}', [FeeStructureController::class, 'updateFeeStructure'])->name('tenant.finance.fee-structures.update');
                Route::post('/finance/bulk-invoices', [FeeStructureController::class, 'generateBulkInvoices'])->name('tenant.finance.bulk-invoices');
                Route::post('/finance/apply-quarter-fees', [FeeStructureController::class, 'applyQuarterFees'])->name('tenant.finance.apply-quarter-fees');
                Route::get('/finance/class-fees', [FeeStructureController::class, 'classFees'])->name('tenant.finance.class-fees');
                Route::post('/finance/ledgers/{ledger}/update-actual', [FeeCollectionController::class, 'updateActualFee'])->name('tenant.finance.ledgers.update-actual');

                // Academic Quarters Management
                Route::post('/finance/quarters', [FeeStructureController::class, 'storeQuarter'])->name('tenant.finance.quarters.store');
                Route::put('/finance/quarters/{quarter}', [FeeStructureController::class, 'updateQuarter'])->name('tenant.finance.quarters.update');
                Route::delete('/finance/quarters/{quarter}', [FeeStructureController::class, 'destroyQuarter'])->name('tenant.finance.quarters.destroy');
                Route::post('/finance/quarters/generate-defaults', [FeeStructureController::class, 'generateDefaultQuarters'])->name('tenant.finance.quarters.generate-defaults');

                // Student Single Fee Assignment
                Route::post('/students/{student}/fees/assign-structure', [FeeCollectionController::class, 'assignStructure'])->name('tenant.students.fees.assign-structure');
                Route::post('/finance/assign-student-fee', [FeeCollectionController::class, 'assignStudentFee'])->name('tenant.finance.assign-student-fee');

                Route::get('/students/{student}/fees', [FeeCollectionController::class, 'index'])->name('tenant.students.fees.index');
                Route::post('/students/{student}/fees/collect', [FeeCollectionController::class, 'collect'])->name('tenant.students.fees.collect');
                Route::post('/students/{student}/fees/{ledger}/adjust', [FeeCollectionController::class, 'adjust'])->name('tenant.students.fees.adjust');
                Route::post('/students/{student}/fees/{ledger}/update-actual', [FeeCollectionController::class, 'updateActualFee'])->name('tenant.students.fees.update-actual');
                Route::post('/students/{student}/fees/payments/{payment}/void', [FeeCollectionController::class, 'voidPayment'])->name('tenant.students.fees.payments.void');
            });

            // Documents accessible to parents (for their own child) and staff
            Route::get('/students/{student}/fees/payments/{payment}/receipt', [FeeCollectionController::class, 'printReceipt'])->name('tenant.students.fees.payments.receipt');
            Route::get('/students/{student}/fees/ledgers/{ledger}/invoice', [FeeCollectionController::class, 'printInvoice'])->name('tenant.students.fees.ledgers.invoice');
        });
    });
});
