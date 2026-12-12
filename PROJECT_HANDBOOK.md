# EduSaaS Multi-Tenant School Management System — Project Handbook

**Stack:** Laravel 11 · PHP 8.2+ · MySQL 8+ (local/testing) & PostgreSQL 16+ with `pgvector` (production) · Tailwind CSS + Alpine.js · DomPDF · PHPUnit

---

## 1. System Architecture & Multi-Tenancy Overview

### 1.1 Central vs. Tenant Domain Resolution
Host-based multi-tenancy is enforced globally on every web request by `App\Http\Middleware\ResolveTenantMiddleware` (prepended to the `web` middleware group in `bootstrap/app.php`):

- **Central Domain (`APP_CENTRAL_DOMAIN`, `localhost`, `127.0.0.1`):**
  - Binds `currentTenant = null` in the Laravel service container.
  - Serves the public landing page (`/`), self-service school registration (`/register`), and the **Super-Admin Console** (`/super-admin/*`, protected by `EnsureCentralDomain` + `EnsureSuperAdmin`).
- **Tenant Subdomain (`{subdomain}.{APP_CENTRAL_DOMAIN}`):**
  - Hostname is normalized via `strtolower(trim($host))`, the subdomain prefix is extracted, and `Tenant::where('subdomain', $subdomain)` is resolved (cached for 600s under `tenant:host:{normalizedHost}`).
- **Custom Domain:**
  - Non-central hosts are matched against `Tenant::where('custom_domain', $normalizedHost)->where('custom_domain_verified', true)`.
- **Tenant Status Enforcement:**
  - `pending_verification` tenants receive `403` (`errors.pending_verification`), except `/resend-verification` and `/logout`.
  - `suspended` tenants receive `403` (`errors.suspended`).
  - Valid active/trial tenants are bound to `app('currentTenant')` and shared with all Blade views as `$currentTenant`.
- **Subscription Enforcement:**
  - Protected tenant routes run `CheckTenantSubscriptionMiddleware` (`tenant.subscription`), redirecting expired/cancelled trials to `/subscription-expired`.

### 1.2 Data Isolation & Dual-Database Compatibility
- **Automatic Query Scoping (`BelongsToTenant` + `App\Scopes\TenantScope`):**
  - Every tenant-owned Eloquent model uses `App\Traits\BelongsToTenant`.
  - `TenantScope` automatically appends `WHERE tenant_id = currentTenant->id` to all `SELECT`, `UPDATE`, and `DELETE` queries, and `creating` auto-populates `tenant_id`.
- **Private Tenant Storage:**
  - Uploaded attachments, student exam uploads, bulk import files, and generated assets are stored under tenant-prefixed paths (`tenants/{tenant_id}/...`) on private/local or scoped disks, served only through authorized controller endpoints.
- **Dual-Database Compatibility (MySQL 8+ / SQLite / PostgreSQL 16+):**
  - All migrations use standard Laravel Blueprint types (`$table->string(...)`, `$table->json(...)`, `$table->uuid(...)`).
  - Driver-specific DDL (such as `CREATE EXTENSION IF NOT EXISTS vector`, `embedding vector(1536)` on `note_chunks`, and `WHERE teacher_id IS NOT NULL` partial unique indexes on `timetable_slots`) is strictly guarded by `DB::getDriverName() === 'pgsql'`.
  - Queries avoid DB-specific SQL (`ILIKE`, `IFNULL`, `DATE_FORMAT`) in favor of `LOWER(column) LIKE ?` and `COALESCE`.
  - `User::$email`, `Tenant::$subdomain`, and `Tenant::$custom_domain` are normalized via `strtolower(trim(...))` on write (model mutators) and lookup so authentication and tenant resolution behave identically across case-insensitive MySQL and case-sensitive PostgreSQL.

### 1.3 User Roles, Dynamic RBAC & Plan Feature Gates
- **System Roles (provisioned per tenant by `TenantRoleProvisioner`):**
  1. `super_admin` (`tenant_id = null`) — Platform owner managing plans, schools, SMS top-ups, and impersonation.
  2. `school_admin` — Full tenant access across all RBAC permissions.
  3. `accountant` — `students.view`, `fees.*`, `reports.view`.
  4. `teacher` — `students.view`, `attendance.mark`, `attendance.view_reports`, `classroom.manage_notes`, `classroom.view_notes`, `tests.manage`, `tests.grade`, `exams.enter_marks`, `notices.manage`.
  5. `parent` — `students.view`, `fees.view`, `attendance.view_reports`, `classroom.view_notes` (scoped via `guardian_student` pivot).
  6. `student` — `attendance.view_reports`, `classroom.view_notes`, `tests.take` (scoped to self).
- **Dynamic RBAC Permissions (`PermissionCatalogSeeder`):**
  - `students.view`, `students.create`, `students.edit`, `students.delete`, `students.bulk_import`
  - `academics.manage`, `academics.manage_subjects`, `timetable.manage`, `timetable.edit_own`, `exams.manage`, `exams.enter_marks`, `exams.publish_results`
  - `attendance.mark`, `attendance.view_reports`
  - `fees.view`, `fees.collect`, `fees.adjust`, `fees.void_payment`, `fees.refund`, `fees.manage_structures`, `fees.view_reports`
  - `classroom.manage_notes`, `classroom.view_notes`, `tests.manage`, `tests.grade`, `tests.take`
  - `notices.manage`, `sms.manage`, `sms.send`, `reports.view`, `settings.manage`, `roles.manage`
- **Subscription `Plan` Feature Gates (`CheckPlanFeatureMiddleware` / `feature:<name>`):**
  - `attendance`, `fees`, `bulk_import`, `notices`, `sms_alerts`, `custom_domain`, `digital_classroom`, `ai_tutor`.

---

## 2. End-to-End Step-by-Step Operational Workflows (By Role)

### Workflow A: Platform Owner (Super-Admin) Flow
1. Log in at `http://{central_domain}/super-admin/login` (`super-admin.login`).
2. **Manage Plans:** Left Sidebar → **Schools & Tenants → Subscription Plans** (`/super-admin/plans`) to create/update `Plan` pricing, `max_students`, and feature flags (`fees`, `digital_classroom`, `ai_tutor`, etc.).
3. **Inspect & Manage Schools:** Left Sidebar → **Schools & Tenants → All Registered Schools** (`/super-admin/tenants`), click a school (`/super-admin/tenants/{tenant}`) to:
   - Update subscription status/plan/trial end date (`/super-admin/tenants/{tenant}/update-subscription`).
   - Top up SMS & WhatsApp wallet credits (`/super-admin/tenants/{tenant}/sms-topup`).
   - Suspend (`POST .../suspend`), soft-delete (`DELETE .../tenants/{tenant}`), or restore (`POST .../restore`) a school.
   - **Impersonate School Admin:** Click impersonate (`POST .../impersonate`) to enter the school's tenant portal for support.
4. **Audit Logs:** Left Sidebar → **System & Security → Platform Audit Logs** (`/super-admin/dashboard`) to review platform-wide `audit_logs`.

### Workflow B: New School Onboarding & Setup Flow
1. Visit central landing page (`/`) and click **Start Free Trial** (`/register`).
2. Enter school name, check subdomain availability (`GET /api/check-subdomain`), select a plan, and submit (`POST /register`).
   - Behind the scenes: `RegistrationController` creates the `Tenant` (`status = pending_verification`, 30-day trial), `TenantFinanceSetting`, `TenantRoleProvisioner::provisionDefaultRoles()`, and the `School Admin` user, then sends an email verification link.
3. Click the verification link (`/email/verify/{id}/{hash}`) → activates the tenant (`status = trial`) and redirects to `https://{subdomain}.{domain}/login`.
4. Log in as `School Admin` and configure:
   - **Branding & Custom Domain:** **Administration → School Branding & Custom Domain** (`/settings/school`).
   - **Currency, Invoice/Receipt Prefixes & Tax:** **Fees & Finance → Finance & Currency Settings** (`/finance/settings`).
   - **Academic Year:** **Academics & Timetable → Academic Years** (`/academic-years`) → create & mark `is_current = true`.
   - **Classes & Sections:** **Academics & Timetable → Classes & Sections** (`/classes`).
   - **Subjects & Bell Schedule:** **Academics & Timetable → Subjects & Teacher Mapping** (`/academics/subjects`) and **Bell Schedule (Periods)** (`/academics/timetable/classes`).

### Workflow C: Bulk Data Migration & SIS Flow
1. Navigate to **Students & SIS → Bulk Excel/CSV Import** (`/data-center/imports`).
2. Download `.xlsx`/`.csv` templates (`GET /data-center/imports/templates/{importType}` for `staff` or `students`).
3. Upload file (`POST /data-center/imports/preview`) → `BulkImportService` runs dry-run validation and creates an `ImportBatch` with row-level error diagnostics.
4. Click **Commit Import** (`POST /data-center/imports/{batch}/commit`) → atomically inserts `User` + `Staff`, `Student` + `Enrollment`, and `Guardian` records (automatically deduplicating siblings sharing the same guardian phone number).
5. For single admissions or lookups, use **Students & SIS → Admit New Student** (`/students/create`) and **Student Directory** (`/students`).

### Workflow D: Smart Timetable, Workload & Morning Proxy Substitution Flow
1. **Set Quotas & Qualifications:** **Academics & Timetable → Teacher Workload Quotas** (`/academics/timetable/workloads`) → set `employee_code`, `designation`, `max_periods_per_day`, `max_periods_per_week`, and qualified subjects (`teacher_workloads`).
2. **Map Curriculum & Teachers:** **Academics & Timetable → Subjects & Teacher Mapping** (`/academics/subjects`) → set `periods_per_week`, `requires_double_period` (`class_subject_allocations`), and assign teachers per section (`section_subject_teachers`).
3. **1-Click Auto-Generate Timetable:** **Academics & Timetable → Class Timetable & Auto-Generator** (`/academics/timetable/classes`) → click **Auto-Generate Timetable** (`POST /academics/timetable/generate`).
   - `AutoTimetableGeneratorService` schedules within `DB::transaction()`, skips `is_break` periods, prevents teacher double-booking, honors daily/weekly quotas, spreads subjects across days, places double periods together, and flags any quota overflow as `teacher_id = null` with a conflict summary.
4. **Live Teacher Matrix & Morning Proxy Desk:**
   - View period-by-period statuses (`Assigned`, `Free`, `Proxy`, `On Leave`) at **Academics & Timetable → Teacher Live Status Matrix** (`/academics/timetable/teachers-matrix`).
   - On morning absence, open **Academics & Timetable → Daily Proxy Substitutions** (`/academics/substitutions`) → mark teacher absent (`full_day`, `first_half`, or `second_half` via `POST .../leave`), review `TimetableSubstitutionService::autoSuggestSubstitutions()` rankings, and click **Confirm & Publish Daily Proxy Board** (`POST .../publish`), which notifies substitute teachers and updates Teacher/Student/Parent **My Today's Schedule** widgets without altering master weekly slots.

### Workflow E: Daily Attendance & Automated Absentee Catch-Up Flow
1. Teacher navigates to **Attendance → Mark Daily Attendance** (`/attendance/mark`), selects Section & Date, marks `Present / Absent / Late`, and submits (`POST /attendance/mark`).
2. Behind the scenes:
   - `AttendanceSession` and `AttendanceRecord`s are saved.
   - `AbsenceNotificationDispatcher` sends queued parent email/SMS alerts.
   - `CatchupSyncService::syncForAttendanceSession()` automatically creates `AbsenteeCatchupPack` + `AbsenteeCatchupItem` records for every absent student linking that day's published `LectureNote`s and homework.
3. Student/Parent opens **Missed-Class Catch-Up** (`/portal/student/catchup` or `/portal/parent/catchup`), reviews missed items, acknowledges completion (`POST /portal/catchup/items/{item}/acknowledge`), and asks inline questions (`POST /portal/catchup/items/{item}/doubts`) answered by teachers in **Digital Classroom → Missed-Class Doubts Queue** (`/classroom/catchup-doubts`).

### Workflow F: Digital Classroom, Online Tests & AI Notes Tutor Flow
1. **Lecture Notes & Indexing:** Teacher opens **Digital Classroom → Lecture Notes Vault** (`/classroom/notes/create`), publishes notes with attachments (`POST /classroom/notes`) → dispatches `IndexLectureNoteJob` (`TextChunkerService` chunks ~500 words with 50-word overlap and stores embeddings in `note_chunks`) and runs `CatchupSyncService::syncForLectureNote()`.
2. **Time-Travel Notes Vault:** Student searches all current and historical class notes across academic years at **Lecture Notes Vault** (`/portal/student/notes`).
3. **"Ask My Class Notes" AI Tutor:** Student opens **Ask AI Tutor** (`/portal/student/ai-tutor`), selects a subject, and submits a question (`POST /portal/student/ai-tutor/ask`). `ClassNotesRagService` verifies enrollment, runs driver-aware similarity search (`pgvector` `<=>` on PostgreSQL, PHP cosine similarity on MySQL/SQLite), and returns a strictly grounded answer with clickable `LectureNote` citation badges.
4. **Online Tests & Proctoring:**
   - Teacher builds Question Bank & tests at **Digital Classroom → Online Tests & Question Bank** (`/classroom/tests`) and grades subjective items at `/classroom/tests/{test}/grade` (with Question Accuracy Heatmap).
   - Student takes timed tests at **Online Tests** (`/portal/student/tests`) with live countdown, AJAX auto-save (`POST .../save`), `visibilitychange` tab-switch violation tracking (`POST .../violation`), and `TestEvaluationService` auto-grading + negative marking.

### Workflow G: Offline Examinations & Branded PDF Report Card Flow
1. Admin opens **Academics & Timetable → Exams & Report Cards** (`/academics/exams`) to create `GradingScale`s + bands, `ExamTerm`s, weighted `Exam` components (e.g., `20%` Unit Test + `80%` Final), and `ExamSubjectConfig`s (`max_theory_marks`, `max_practical_marks`, `passing_marks`).
2. Teacher opens **Enter Bulk Marks** (`/academics/exams/{exam}/marks`), enters Theory/Practical marks or selects `Absent` / `Medical Exempt` (`POST .../marks`). `ReportCardService::saveBulkMarks()` rejects marks exceeding max limits with `422`.
3. Admin opens **Compile & Publish Results** (`/academics/exams/terms/{term}/compile`), clicks **Compile Ranks & Grades** (`POST .../compile`) → `ReportCardService::compileTermResults()` aggregates weighted percentages, assigns grades, pulls `attendance_records`, and computes dense `class_rank` (`1, 2, 2, 3...`).
4. Admin clicks **Publish Results** (`POST .../publish`) → Parents & Students view and download branded A4 PDF Report Cards (`GET /portal/results/{result}/pdf`).

### Workflow H: Universal Fee Management & Parent Online Payment Flow
1. Admin/Accountant configures Fee Heads, Tax Rates (`GST`/`VAT`), Fine Rules, Discounts, and Fee Structures under **Fees & Finance** (`/fees`, `/finance/structures`, `/finance/settings`).
2. Generate bulk invoices (`POST /finance/bulk-invoices` or `/finance/apply-quarter-fees`).
3. **Counter Collection:** Open **Fees & Finance → Student Fee Ledgers & Collection** (`/finance/class-fees` or `/students/{student}/fees`), collect payment (`POST .../collect`). Overpayments automatically credit `StudentAdvanceWallet`; adjustments support Credit/Debit notes, fine waivers, cheque bounce voiding (`POST .../void`), and refunds.
4. **Online Parent Checkout & Webhooks:**
   - Admin configures Razorpay, Stripe, or Mock credentials at **Fees & Finance → Online Payment Gateways** (`/finance/settings/gateways`).
   - Parent opens **Pay Fees Online** (`/portal/parent/fees`), selects unpaid ledgers (and optional Advance Wallet offset), and clicks **Pay Now** (`POST /portal/parent/fees/checkout`), creating an `OnlinePaymentOrder`.
   - Gateway calls `POST /webhooks/payments/{provider}/{tenant}` (CSRF-exempt). `OnlinePaymentSettlementService` verifies raw-body HMAC signature (`401` on tamper), locks the order with `lockForUpdate()`, settles idempotently via `UniversalFeeService::recordPayment('online_gateway')`, generates `RCPT-...`, and logs `payment.online_settled`.

### Workflow I: School SMS & WhatsApp Campaign Flow
1. Admin configures gateway provider (`log`, `twilio`, `msg91`, `custom_webhook`), sender ID, DLT entity ID, and templates at **Communications → Message Templates** (`/communications/sms/settings`).
2. Staff opens **Communications → SMS & WhatsApp Campaigns** (`/communications/sms`), selects audience (`all_parents`, `specific_class`, `specific_section`, `fee_defaulters`, `all_staff`, `custom_numbers`), previews dynamic merge tags, and sends (`POST /communications/sms/campaigns`).
3. `MessagingService` checks `TenantSmsWallet` balance, creates `SmsCampaign` + `SmsMessageLog` rows, and dispatches `SendSmsMessageJob`s. Logs and wallet balance are tracked at **Delivery Logs & Credits** (`/communications/sms/logs`).

---

## 3. Complete Feature-by-Feature Technical Reference Matrix

| Module & Sidebar Path | Key Routes / URLs | Required Permissions & Plan Features | Core Services & Jobs | Database Tables | Key Protections & Edge Cases |
| :--- | :--- | :--- | :--- | :--- | :--- |
| **Platform Super-Admin**<br>*(Super-Admin Sidebar)* | `/super-admin/dashboard`<br>`/super-admin/tenants/*`<br>`/super-admin/plans/*` | `EnsureCentralDomain`<br>`EnsureSuperAdmin` | `TenantRoleProvisioner` | `plans`, `tenants`, `audit_logs`, `tenant_sms_wallets` | Central domain lock; tenant soft-delete + restore; impersonation audit logging |
| **Students & SIS**<br>*Students & SIS* | `/students`, `/students/create`, `/students/{student}`<br>`/data-center/imports*` | `students.view`, `students.create`, `students.bulk_import`<br>Feature: `bulk_import` | `BulkImportService` | `students`, `guardians`, `guardian_student`, `enrollments`, `import_batches`, `import_rows` | Phone-based sibling deduplication; atomic batch commit; dry-run preview before DB write |
| **Academics, Subjects & Timetable**<br>*Academics & Timetable* | `/academic-years`, `/classes`<br>`/academics/subjects`<br>`/academics/timetable/classes`<br>`/academics/timetable/teachers-matrix`<br>`/academics/timetable/workloads`<br>`/academics/substitutions` | `academics.manage_subjects`<br>`timetable.manage`<br>`timetable.edit_own` | `AutoTimetableGeneratorService`<br>`TimetableSubstitutionService` | `academic_years`, `school_classes`, `sections`, `subjects`, `class_subject_allocations`, `section_subject_teachers`, `timetable_periods`, `timetable_slots`, `teacher_workloads`, `teacher_leaves`, `teacher_substitutions` | Partial unique index `WHERE teacher_id IS NOT NULL` on PostgreSQL; `422` double-booking block; half-day leave period filtering; quota overflow creates `teacher_id = null` + conflict report |
| **Attendance & Catch-Up**<br>*Attendance* | `/attendance/mark`<br>`/attendance/reports`<br>`/settings/notifications`<br>`/portal/*/catchup` | `attendance.mark`, `attendance.view_reports`, `settings.manage`<br>Feature: `attendance`, `digital_classroom` | `AbsenceNotificationDispatcher`<br>`CatchupSyncService` | `attendance_sessions`, `attendance_records`, `absentee_catchup_packs`, `absentee_catchup_items`, `catchup_doubts` | Unique `(tenant_id, section_id, attendance_date)`; automatic catch-up sync on absence or note publish |
| **Digital Classroom & AI Tutor**<br>*Digital Classroom* | `/classroom/notes*`<br>`/classroom/catchup-doubts`<br>`/portal/student/notes`<br>`/portal/student/ai-tutor*` | `classroom.manage_notes`, `classroom.view_notes`<br>Features: `digital_classroom`, `ai_tutor` | `TextChunkerService`<br>`ClassNotesRagService`<br>`IndexLectureNoteJob` | `syllabus_chapters`, `lecture_notes`, `lecture_attachments`, `note_chunks`, `ai_tutor_conversations`, `ai_tutor_messages` | Driver-aware `pgvector` `<=>` vs PHP cosine similarity; strict `tenant_id` + enrolled `school_class_id` scoping; `403` when `ai_tutor = false` |
| **Online Tests & Proctoring**<br>*Digital Classroom → Online Tests* | `/classroom/tests*`<br>`/portal/student/tests*` | `tests.manage`, `tests.grade`, `tests.take`<br>Feature: `digital_classroom` | `TestEvaluationService` | `question_bank`, `online_tests`, `online_test_questions`, `test_attempts`, `test_attempt_answers` | Server-side `expires_at + 15s` auto-submit; `visibilitychange` violation auto-submit; negative marking; IDOR `403` on other student's attempt |
| **Examinations & Report Cards**<br>*Academics → Exams & Report Cards* | `/academics/exams*`<br>`/portal/parent/results`<br>`/portal/student/results`<br>`/portal/results/{result}/pdf` | `exams.manage`, `exams.enter_marks`, `exams.publish_results` | `ReportCardService`<br>(DomPDF `report_card.blade.php`) | `grading_scales`, `grading_scale_bands`, `exam_terms`, `exams`, `exam_subject_configs`, `exam_marks`, `student_term_results` | `422` on marks > max theory/practical; dense `class_rank`; `403` on unpublished results & Parent IDOR |
| **Fees, Checkout & Webhooks**<br>*Fees & Finance* | `/fees`, `/finance/*`<br>`/students/{student}/fees*`<br>`/portal/parent/fees*`<br>`POST /webhooks/payments/{provider}/{tenant}` | `fees.view`, `fees.collect`, `fees.adjust`, `fees.void_payment`, `fees.refund`, `fees.manage_structures`, `settings.manage`<br>Feature: `fees` | `UniversalFeeService`<br>`OnlinePaymentSettlementService`<br>`RazorpayGatewayDriver`, `StripeGatewayDriver`, `MockGatewayDriver` | `fee_heads`, `fee_structures`, `student_fee_ledgers`, `payments`, `payment_allocations`, `student_advance_wallets`, `fee_adjustments`, `tenant_payment_gateways`, `online_payment_orders` | Pessimistic `lockForUpdate()` on ledgers, wallets, and orders; raw-body HMAC verification (`401` on tamper); strict replay idempotency; encrypted gateway secrets |
| **SMS & WhatsApp Hub**<br>*Communications* | `/communications/sms*`<br>`/sms-alerts` | `sms.manage`, `sms.send`<br>Feature: `sms_alerts` | `MessagingService`<br>`SendSmsMessageJob`<br>Twilio/MSG91/Webhook/Log drivers | `tenant_sms_wallets`, `sms_templates`, `sms_campaigns`, `sms_message_logs` | Atomic wallet balance deduction; encrypted provider credentials; async queued dispatch |
| **Administration & Exports**<br>*Administration & Reports* | `/staff`, `/settings/roles`, `/settings/school`, `/reports`, `/exports/*` | `roles.manage`, `settings.manage`, `reports.view` | `ReportExportService` | `users`, `roles`, `permissions`, `role_user`, `permission_role`, `audit_logs` | Role-level permission matrix; tenant-scoped CSV/Excel exports |

---

## 4. Quick-Start Testing & Demo Credentials Guide

### 4.1 Reset, Migrate & Seed Demo Environment
```sh
php artisan migrate:fresh --seed
```

### 4.2 Run Automated PHPUnit Verification Suite
```sh
php artisan test
```
*(Runs the full feature & security test suite on an isolated in-memory database, covering multi-tenant isolation, RBAC, fees, webhooks, timetable generation, report cards, online tests, and AI Tutor RAG.)*

### 4.3 Seeded Demo Accounts (Password for all: `Password@123`)

| Portal / School | Role | Name | Email | Login URL |
| :--- | :--- | :--- | :--- | :--- |
| **Central Platform** | Super-Admin | Super Administrator | `superadmin@schoolsaas.test` | `http://localhost/super-admin/login` |
| **Greenfield Public School (`INR`)** | School Admin | Rajesh Sharma | `admin@greenfield.test` | `http://greenfield.localhost/login` |
| **Greenfield Public School (`INR`)** | Accountant | Priya Verma | `accounts@greenfield.test` | `http://greenfield.localhost/login` |
| **Greenfield Public School (`INR`)** | Teacher | Anita Kaur | `anita@greenfield.test` | `http://greenfield.localhost/login` |
| **Greenfield Public School (`INR`)** | Teacher | Vikram Gill | `vikram@greenfield.test` | `http://greenfield.localhost/login` |
| **Greenfield Public School (`INR`)** | Parent | Gurpreet Singh | `gurpreet.parent@greenfield.test` | `http://greenfield.localhost/login` |
| **Greenfield Public School (`INR`)** | Parent | Meena Kapoor | `meena.parent@greenfield.test` | `http://greenfield.localhost/login` |
| **Greenfield Public School (`INR`)** | Parent | Suresh Nair | `suresh.parent@greenfield.test` | `http://greenfield.localhost/login` |
| **Greenfield Public School (`INR`)** | Parent | Harpreet Kaur | `harpreet.parent@greenfield.test` | `http://greenfield.localhost/login` |
| **Al Noor International Academy (`AED`)** | School Admin | Tariq Al-Mansoori | `admin@alnoor.test` | `http://alnoor.localhost/login` |
| **Al Noor International Academy (`AED`)** | School Admin (Custom Domain) | Tariq Al-Mansoori | `admin@alnoor.test` | `http://portal.alnooracademy.test/login` |
| **Al Noor International Academy (`AED`)** | Accountant | Sarah Jenkins | `bursar@alnoor.test` | `http://alnoor.localhost/login` |
| **Al Noor International Academy (`AED`)** | Teacher | David Miller | `david@alnoor.test` | `http://alnoor.localhost/login` |
| **Al Noor International Academy (`AED`)** | Teacher | Fatima Hassan | `fatima@alnoor.test` | `http://alnoor.localhost/login` |
| **Al Noor International Academy (`AED`)** | Parent | Omar Al-Farsi | `omar.parent@alnoor.test` | `http://alnoor.localhost/login` |
| **Al Noor International Academy (`AED`)** | Parent | Claire Dubois | `claire.parent@alnoor.test` | `http://alnoor.localhost/login` |
| **Al Noor International Academy (`AED`)** | Parent | Ahmed Khalid | `ahmed.parent@alnoor.test` | `http://alnoor.localhost/login` |
