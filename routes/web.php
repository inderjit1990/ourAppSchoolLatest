<?php

use App\Http\Controllers\Central\LandingController;
use App\Http\Controllers\Central\RegistrationController;
use App\Http\Controllers\ProductGuideController;
use App\Http\Controllers\SuperAdmin\SuperAdminAuthController;
use App\Http\Controllers\SuperAdmin\SuperAdminDashboardController;
use App\Http\Controllers\SuperAdmin\SuperAdminPlanController;
use App\Http\Controllers\SuperAdmin\SuperAdminTenantController;
use App\Http\Controllers\Webhooks\PaymentWebhookController;
use App\Http\Controllers\Tenant\AcademicYearController;
use App\Http\Controllers\Tenant\AiTutorController;
use App\Http\Controllers\Tenant\AttendanceController;
use App\Http\Controllers\Tenant\BulkImportController;
use App\Http\Controllers\Tenant\CatchupPortalController;
use App\Http\Controllers\Tenant\ExamController;
use App\Http\Controllers\Tenant\FeeCollectionController;
use App\Http\Controllers\Tenant\FeeStructureController;
use App\Http\Controllers\Tenant\FinanceSettingsController;
use App\Http\Controllers\Tenant\GuardianLookupController;
use App\Http\Controllers\Tenant\LectureNoteController;
use App\Http\Controllers\Tenant\NoticeController;
use App\Http\Controllers\Tenant\NotificationSettingsController;
use App\Http\Controllers\Tenant\OnlineTestController;
use App\Http\Controllers\Tenant\ParentCheckoutController;
use App\Http\Controllers\Tenant\ParentPortalController;
use App\Http\Controllers\Tenant\PaymentGatewaySettingsController;
use App\Http\Controllers\Tenant\PortalResultController;
use App\Http\Controllers\Tenant\ReportController;
use App\Http\Controllers\Tenant\RoleController;
use App\Http\Controllers\Tenant\SchoolClassController;
use App\Http\Controllers\Tenant\SmsHubController;
use App\Http\Controllers\Tenant\StaffController;
use App\Http\Controllers\Tenant\StudentTestController;
use App\Http\Controllers\Tenant\TimetableController;
use App\Http\Controllers\Tenant\StudentController;
use App\Http\Controllers\Tenant\StudentPortalController;
use App\Http\Controllers\Tenant\SubjectController;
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

Route::post('/webhooks/payments/{provider}/{tenant}', [PaymentWebhookController::class, 'handle'])->name('webhooks.payments.handle');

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
    Route::get('/how-it-works', [ProductGuideController::class, 'publicIndex'])->name('public.workflows');
    Route::get('/how-it-works/{slug}', [ProductGuideController::class, 'publicShow'])->name('public.workflows.show');
    // Registration & Subdomain live validation
    Route::get('/api/check-subdomain', [RegistrationController::class, 'checkSubdomain'])->middleware('throttle:subdomain-check')->name('api.check-subdomain');
    Route::get('/register', [RegistrationController::class, 'create'])->name('register');
    Route::post('/register', [RegistrationController::class, 'store'])->middleware('throttle:register');
    Route::get('/register/success', [RegistrationController::class, 'success'])->name('register.success');

    // Email verification
    Route::get('/email/verify/{id}/{hash}', [RegistrationController::class, 'verifyEmail'])->name('verification.verify');
    Route::post('/resend-verification', [RegistrationController::class, 'resendVerification'])->middleware('throttle:verification-resend')->name('verification.resend');

    // Super-Admin Base Route Handler
    Route::get('/super-admin', function () {
        return (auth()->check() && auth()->user()->isSuperAdmin())
            ? redirect()->route('super-admin.dashboard')
            : redirect()->route('super-admin.login');
    })->name('super-admin.index');

    // Super-Admin Guest Auth
    Route::prefix('super-admin')->group(function () {
        Route::get('/login', [SuperAdminAuthController::class, 'showLoginForm'])->name('super-admin.login');
        Route::post('/login', [SuperAdminAuthController::class, 'login'])->middleware('throttle:login');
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
        Route::post('/tenants/{tenant}/sms-topup', [SuperAdminTenantController::class, 'topUpSmsCredits'])->name('super-admin.tenants.sms-topup');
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
    Route::post('/login', [TenantAuthController::class, 'login'])->middleware('throttle:login');
    Route::match(['get', 'post'], '/logout', [TenantAuthController::class, 'logout'])->name('tenant.logout');

    // Signed single-use Impersonation URL
    Route::get('/impersonate/{user}', [TenantAuthController::class, 'impersonate'])->name('tenant.impersonate');

    // Subscription Expired Notice
    Route::get('/subscription-expired', [TenantDashboardController::class, 'subscriptionExpired'])->name('tenant.subscription-expired');

    // Resend verification on tenant domain
    Route::post('/resend-verification', [RegistrationController::class, 'resendVerification'])->middleware('throttle:verification-resend')->name('tenant.resend-verification');

    // Guardian Phone Lookup API
    Route::get('/api/guardians/lookup', [GuardianLookupController::class, 'lookup'])->name('tenant.api.guardians.lookup');

    // Protected School Workspace
    Route::middleware(['auth', 'tenant.subscription'])->group(function () {
        Route::get('/dashboard', [TenantDashboardController::class, 'index'])->name('tenant.dashboard');
        Route::get('/platform-guide', [ProductGuideController::class, 'index'])->name('guide.index');
        Route::get('/platform-guide/{slug}', [ProductGuideController::class, 'show'])->name('guide.show');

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
            Route::delete('/classes/{schoolClass}', [SchoolClassController::class, 'destroy'])->name('tenant.classes.destroy');
            Route::post('/classes/{schoolClass}/sections', [SchoolClassController::class, 'storeSection'])->name('tenant.classes.sections.store');
            Route::put('/sections/{section}', [SchoolClassController::class, 'updateSection'])->name('tenant.sections.update');
            Route::delete('/sections/{section}', [SchoolClassController::class, 'destroySection'])->name('tenant.sections.destroy');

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

            // School Settings & Notifications
            Route::get('/settings/school', [TenantSettingsController::class, 'edit'])->name('tenant.settings.edit');
            Route::post('/settings/school', [TenantSettingsController::class, 'update'])->name('tenant.settings.update');
            Route::get('/settings/notifications', [NotificationSettingsController::class, 'edit'])->name('tenant.settings.notifications');
            Route::post('/settings/notifications', [NotificationSettingsController::class, 'update'])->name('tenant.settings.notifications.update');

            // Bulk actions & Features
            Route::get('/bulk-import', fn () => redirect()->route('tenant.data-center.imports'))->middleware('feature:bulk_import')->name('tenant.bulk-import');
            Route::get('/sms-alerts', [TenantDashboardController::class, 'smsAlerts'])->middleware('feature:sms_alerts')->name('tenant.sms-alerts');

            // SMS & WhatsApp Communications Hub (Gated by 'sms_alerts' feature)
            Route::middleware(['feature:sms_alerts'])->prefix('communications/sms')->group(function () {
                Route::get('/', [SmsHubController::class, 'index'])->name('tenant.communications.sms.index');
                Route::post('/campaigns', [SmsHubController::class, 'sendCampaign'])->name('tenant.communications.sms.campaigns.store');
                Route::get('/settings', [SmsHubController::class, 'settings'])->name('tenant.communications.sms.settings');
                Route::post('/settings', [SmsHubController::class, 'updateSettings'])->name('tenant.communications.sms.settings.update');
                Route::post('/templates', [SmsHubController::class, 'storeTemplate'])->name('tenant.communications.sms.templates.store');
                Route::delete('/templates/{template}', [SmsHubController::class, 'destroyTemplate'])->name('tenant.communications.sms.templates.destroy');
                Route::get('/logs', [SmsHubController::class, 'logs'])->name('tenant.communications.sms.logs');
            });

            // Daily Attendance & Parent Alerts (Gated by 'attendance' feature)
            Route::middleware(['feature:attendance'])->group(function () {
                Route::get('/attendance', [AttendanceController::class, 'mark'])->name('tenant.attendance');
                Route::get('/attendance/mark', [AttendanceController::class, 'mark'])->name('tenant.attendance.mark');
                Route::post('/attendance/mark', [AttendanceController::class, 'store'])->name('tenant.attendance.store');
                Route::get('/attendance/reports', [AttendanceController::class, 'reports'])->name('tenant.attendance.reports');
                Route::get('/attendance/reports/export', [AttendanceController::class, 'exportMonthly'])->name('tenant.attendance.reports.export');
            });

            // Data Center: Universal Bulk Excel/CSV Import Engine
            Route::prefix('data-center')->group(function () {
                Route::get('/imports', [BulkImportController::class, 'index'])->name('tenant.data-center.imports');
                Route::get('/imports/templates/{importType}', [BulkImportController::class, 'downloadTemplate'])->name('tenant.data-center.imports.template');
                Route::post('/imports/preview', [BulkImportController::class, 'preview'])->middleware('throttle:bulk-upload')->name('tenant.data-center.imports.preview');
                Route::post('/imports/{batch}/commit', [BulkImportController::class, 'commit'])->name('tenant.data-center.imports.commit');
                Route::get('/imports/{batch}/errors', [BulkImportController::class, 'downloadErrors'])->name('tenant.data-center.imports.errors');
            });

            // Reports & Operational Exports Hub
            Route::get('/reports', [ReportController::class, 'index'])->name('tenant.reports.index');
            Route::prefix('exports')->group(function () {
                Route::get('/students', [ReportController::class, 'exportStudents'])->name('tenant.exports.students');
                Route::get('/staff', [ReportController::class, 'exportStaff'])->name('tenant.exports.staff');
                Route::get('/fee-defaulters', [ReportController::class, 'exportFeeDefaulters'])->name('tenant.exports.fee-defaulters');
                Route::get('/fee-collections', [ReportController::class, 'exportFeeCollections'])->name('tenant.exports.fee-collections');
                Route::get('/fee-adjustments', [ReportController::class, 'exportFeeAdjustments'])->name('tenant.exports.fee-adjustments');
                Route::get('/student-fee-summary', [ReportController::class, 'exportStudentFeeSummary'])->name('tenant.exports.student-fee-summary');
            });
        });

        Route::get('/students/{student}', [StudentController::class, 'show'])->name('tenant.students.show');

        // Notice Board (Accessible to staff and parents when 'notices' feature is enabled)
        Route::middleware(['feature:notices'])->group(function () {
            Route::get('/notices', [NoticeController::class, 'index'])->name('tenant.notices.index');
            Route::post('/notices', [NoticeController::class, 'store'])->name('tenant.notices.store');
            Route::delete('/notices/{notice}', [NoticeController::class, 'destroy'])->name('tenant.notices.destroy');
        });

        // Parent Portal (Strict IDOR protection)
        Route::get('/portal/parent', [ParentPortalController::class, 'index'])->name('tenant.portal.parent');
        Route::get('/portal/parent/fees', [ParentCheckoutController::class, 'index'])->name('tenant.portal.parent.fees');
        Route::post('/portal/parent/fees/checkout', [ParentCheckoutController::class, 'checkout'])->name('tenant.portal.parent.fees.checkout');
        Route::get('/portal/parent/fees/mock-checkout/{order}', [ParentCheckoutController::class, 'mockCheckout'])->name('tenant.portal.parent.fees.mock-checkout');
        Route::post('/portal/parent/fees/mock-checkout/{order}', [ParentCheckoutController::class, 'mockComplete'])->name('tenant.portal.parent.fees.mock-complete');
        Route::get('/portal/parent/fees/success/{order}', [ParentCheckoutController::class, 'success'])->name('tenant.portal.parent.fees.success');
        Route::get('/portal/parent/results', [PortalResultController::class, 'parentIndex'])->name('tenant.portal.parent.results');
        Route::get('/portal/student/results', [PortalResultController::class, 'studentIndex'])->name('tenant.portal.student.results');
        Route::get('/portal/results/{result}/pdf', [PortalResultController::class, 'downloadPdf'])->name('tenant.portal.results.pdf');

        // Academics: Smart Timetable & 1-Click Substitution Desk
        Route::middleware(['staff'])->prefix('academics')->group(function () {
            Route::get('/subjects', [SubjectController::class, 'index'])->name('tenant.academics.subjects');
            Route::post('/subjects', [SubjectController::class, 'store'])->name('tenant.academics.subjects.store');
            Route::put('/subjects/{subject}', [SubjectController::class, 'update'])->name('tenant.academics.subjects.update');
            Route::delete('/subjects/{subject}', [SubjectController::class, 'destroy'])->name('tenant.academics.subjects.destroy');
            Route::post('/subjects/curriculum', [SubjectController::class, 'saveCurriculumMatrix'])->name('tenant.academics.subjects.curriculum');

            Route::get('/timetable', [TimetableController::class, 'index'])->name('tenant.academics.timetable');
            Route::get('/timetable/classes', [TimetableController::class, 'index'])->name('tenant.academics.timetable.classes');
            Route::post('/timetable/generate', [TimetableController::class, 'autoGenerate'])->name('tenant.academics.timetable.generate');
            Route::post('/timetable/periods', [TimetableController::class, 'storePeriod'])->name('tenant.academics.timetable.periods.store');
            Route::post('/timetable/slots', [TimetableController::class, 'storeSlot'])->name('tenant.academics.timetable.slots.store');
            Route::put('/timetable/slots/{slot}', [TimetableController::class, 'updateSlot'])->name('tenant.academics.timetable.slots.update');
            Route::delete('/timetable/slots/{slot}', [TimetableController::class, 'destroySlot'])->name('tenant.academics.timetable.slots.destroy');
            Route::get('/timetable/print', [TimetableController::class, 'print'])->name('tenant.academics.timetable.print');
            Route::get('/timetable/workloads', [TimetableController::class, 'workloads'])->name('tenant.academics.timetable.workloads');
            Route::post('/timetable/workloads', [TimetableController::class, 'saveWorkloads'])->name('tenant.academics.timetable.workloads.save');
            Route::get('/timetable/teachers-matrix', [TimetableController::class, 'teachersMatrix'])->name('tenant.academics.timetable.matrix');

            Route::get('/substitutions', [TimetableController::class, 'substitutions'])->name('tenant.academics.substitutions');
            Route::post('/substitutions/leave', [TimetableController::class, 'storeLeave'])->name('tenant.academics.substitutions.leave');
            Route::delete('/substitutions/leave/{leave}', [TimetableController::class, 'cancelLeave'])->name('tenant.academics.substitutions.leave.cancel');
            Route::post('/substitutions/publish', [TimetableController::class, 'publishSubstitutions'])->name('tenant.academics.substitutions.publish');

            Route::get('/exams', [ExamController::class, 'index'])->name('tenant.academics.exams.index');
            Route::post('/exams/scales', [ExamController::class, 'storeScale'])->name('tenant.academics.exams.scales.store');
            Route::post('/exams/terms', [ExamController::class, 'storeTerm'])->name('tenant.academics.exams.terms.store');
            Route::post('/exams', [ExamController::class, 'storeExam'])->name('tenant.academics.exams.store');
            Route::post('/exams/configs', [ExamController::class, 'storeSubjectConfig'])->name('tenant.academics.exams.configs.store');
            Route::get('/exams/{exam}/marks', [ExamController::class, 'marksIndex'])->name('tenant.academics.exams.marks');
            Route::post('/exams/{exam}/marks', [ExamController::class, 'saveMarks'])->name('tenant.academics.exams.marks.save');
            Route::get('/exams/terms/{term}/compile', [ExamController::class, 'compileIndex'])->name('tenant.academics.exams.compile');
            Route::post('/exams/terms/{term}/compile', [ExamController::class, 'compile'])->name('tenant.academics.exams.compile.run');
            Route::post('/exams/results/{result}/remarks', [ExamController::class, 'updateRemarks'])->name('tenant.academics.exams.results.remarks');
            Route::post('/exams/terms/{term}/publish', [ExamController::class, 'publishTerm'])->name('tenant.academics.exams.terms.publish');
            Route::get('/exams/results/{result}/pdf', [ExamController::class, 'downloadPdf'])->name('tenant.academics.exams.results.pdf');
        });

        // Digital Classroom, Lecture Notes Vault & Student Portal (Gated by 'digital_classroom' feature)
        Route::middleware(['feature:digital_classroom'])->group(function () {
            Route::prefix('classroom')->group(function () {
                Route::get('/subjects', [SubjectController::class, 'index'])->name('tenant.classroom.subjects');
                Route::post('/subjects', [SubjectController::class, 'store'])->name('tenant.classroom.subjects.store');
                Route::post('/subjects/assign', [SubjectController::class, 'assignTeacher'])->name('tenant.classroom.subjects.assign');
                Route::get('/my-timetable', [TimetableController::class, 'myTimetable'])->name('tenant.classroom.my-timetable');

                Route::get('/notes', [LectureNoteController::class, 'index'])->name('tenant.classroom.notes.index');
                Route::get('/notes/create', [LectureNoteController::class, 'create'])->name('tenant.classroom.notes.create');
                Route::post('/notes', [LectureNoteController::class, 'store'])->name('tenant.classroom.notes.store');
                Route::post('/notes/{note}/reindex', [LectureNoteController::class, 'reindex'])->name('tenant.classroom.notes.reindex');
                Route::get('/attachments/{attachment}/download', [LectureNoteController::class, 'downloadAttachment'])->name('tenant.classroom.attachments.download');
                Route::get('/catchup-doubts', [CatchupPortalController::class, 'teacherDoubts'])->name('tenant.classroom.catchup-doubts');
                Route::post('/catchup-doubts/{doubt}/reply', [CatchupPortalController::class, 'replyDoubt'])->name('tenant.classroom.catchup-doubts.reply');

                Route::get('/tests', [OnlineTestController::class, 'index'])->name('tenant.classroom.tests.index');
                Route::post('/tests/questions', [OnlineTestController::class, 'storeQuestion'])->name('tenant.classroom.tests.questions.store');
                Route::post('/tests', [OnlineTestController::class, 'storeTest'])->name('tenant.classroom.tests.store');
                Route::post('/tests/{test}/publish', [OnlineTestController::class, 'publish'])->name('tenant.classroom.tests.publish');
                Route::delete('/tests/{test}', [OnlineTestController::class, 'destroy'])->name('tenant.classroom.tests.destroy');
                Route::get('/tests/{test}/grade', [OnlineTestController::class, 'gradingIndex'])->name('tenant.classroom.tests.grade');
                Route::post('/tests/{test}/attempts/{attempt}/grade', [OnlineTestController::class, 'gradeAttempt'])->name('tenant.classroom.tests.attempts.grade');
            });

            Route::get('/portal/student', [StudentPortalController::class, 'index'])->name('tenant.portal.student');
            Route::get('/portal/student/tests', [StudentTestController::class, 'index'])->name('tenant.portal.student.tests.index');
            Route::post('/portal/student/tests/{test}/start', [StudentTestController::class, 'startOrResume'])->name('tenant.portal.student.tests.start');
            Route::get('/portal/student/tests/{test}/runner/{attempt}', [StudentTestController::class, 'runner'])->name('tenant.portal.student.tests.runner');
            Route::post('/portal/student/tests/attempts/{attempt}/save', [StudentTestController::class, 'saveAnswer'])->name('tenant.portal.student.tests.save');
            Route::post('/portal/student/tests/attempts/{attempt}/violation', [StudentTestController::class, 'recordViolation'])->name('tenant.portal.student.tests.violation');
            Route::post('/portal/student/tests/attempts/{attempt}/submit', [StudentTestController::class, 'submit'])->name('tenant.portal.student.tests.submit');
            Route::get('/portal/student/tests/attempts/{attempt}/result', [StudentTestController::class, 'result'])->name('tenant.portal.student.tests.result');

            Route::middleware(['feature:ai_tutor'])->group(function () {
                Route::get('/portal/student/ai-tutor', [AiTutorController::class, 'index'])->name('tenant.portal.student.ai-tutor');
                Route::post('/portal/student/ai-tutor/ask', [AiTutorController::class, 'ask'])->name('tenant.portal.student.ai-tutor.ask');
            });
            Route::get('/portal/student/notes', [StudentPortalController::class, 'notes'])->name('tenant.portal.student.notes');
            Route::get('/portal/student/catchup', [CatchupPortalController::class, 'studentIndex'])->name('tenant.portal.student.catchup');
            Route::get('/portal/parent/catchup', [CatchupPortalController::class, 'parentIndex'])->name('tenant.portal.parent.catchup');
            Route::post('/portal/catchup/items/{item}/acknowledge', [CatchupPortalController::class, 'acknowledgeItem'])->name('tenant.portal.catchup.item.acknowledge');
            Route::post('/portal/catchup/items/{item}/doubts', [CatchupPortalController::class, 'storeDoubt'])->name('tenant.portal.catchup.item.doubt');
            Route::post('/portal/student/catchup/{pack}/complete', [StudentPortalController::class, 'completeCatchup'])->name('tenant.portal.student.catchup.complete');
        });

        // Universal Fee Management & Student Accounting (Gated by 'fees' feature flag)
        Route::middleware(['feature:fees'])->group(function () {
            // Staff-only Fee Management
            Route::middleware(['staff'])->group(function () {
                Route::get('/fees', [FeeStructureController::class, 'index'])->name('tenant.fees');
                Route::get('/finance/settings', [FinanceSettingsController::class, 'index'])->name('tenant.finance.settings');
                Route::post('/finance/settings', [FinanceSettingsController::class, 'updateSettings'])->name('tenant.finance.settings.update');
                Route::get('/finance/settings/gateways', [PaymentGatewaySettingsController::class, 'index'])->name('tenant.finance.settings.gateways');
                Route::post('/finance/settings/gateways', [PaymentGatewaySettingsController::class, 'update'])->name('tenant.finance.settings.gateways.update');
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
