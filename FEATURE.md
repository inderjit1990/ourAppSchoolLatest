# School Management SaaS — Features & End-to-End Workflows

This document describes every implemented module in the platform, how it works under the hood, its RBAC/plan gates, and its step-by-step user workflows.

---

## 1. Multi-Tenant Architecture, Onboarding & Super-Admin
- **Domain Resolution (`ResolveTenantMiddleware`)**:
  - Central domain (`schoolsaas.test` / `localhost`) serves the public landing page, self-serve school registration, email verification, and the Super-Admin console (`/super-admin`).
  - Tenant requests resolve by `{subdomain}.schoolsaas.test` or verified `custom_domain` and bind `currentTenant` for strict `BelongsToTenant` global query scoping.
- **Self-Serve Trial Onboarding (`/register`)**:
  1. School submits registration (`RegistrationController::store`) choosing a subdomain or custom domain.
  2. Creates `Tenant` (`status = pending_verification`) and `school_admin` `User`, provisions default RBAC roles (`TenantRoleProvisioner`), and sends a verification email.
  3. Clicking `/email/verify/{id}/{hash}` activates a 30-day free trial (`status = trial`) and redirects to the school's login page.
- **Super-Admin Console (`/super-admin`)**:
  - Manage subscription plans (`/super-admin/plans` with feature flags and `max_students` limits).
  - Inspect tenants (`/super-admin/tenants`), extend trials, switch plans, verify custom domains, suspend/restore access, soft-delete tenants, and impersonate school admins via single-use signed URLs with `audit_logs` tracking.

---

## 2. Academic Structure & Student Information System (SIS)
- **Academic Sessions (`/academic-years`)**: Manage academic years with a single active session (`is_current = true`) per tenant.
- **Classes & Sections (`/classes`)**:
  - Create, edit, and soft-delete (archive) classes and sections (`SchoolClassController`).
  - Assign section capacities and Class Teachers (`sections.class_teacher_id`).
  - Active-enrollment guard prevents archiving a class or section that still has active enrolled students.
- **Students & Sibling Deduplication (`/students`)**:
  - Enforce `plan.max_students` before admitting students.
  - Guardian phone lookup (`/api/guardians/lookup`) deduplicates guardians by `(tenant_id, phone)` so siblings share one `Guardian` record and one Parent Portal login.
  - Mid-session admission supports optional automatic fee assignment.
  - Same-tenant IDOR protection on `/students/{student}` restricts Parents to their own linked children.

---

## 3. Universal Fee Management & Accounting
- **Finance & Tax Settings (`/finance/settings`)**:
  - Configure localized school currency (`currency_code`, `currency_symbol`, `currency_minor_units` — all amounts stored in integer minor units), tax registration (`GST`/`VAT`), invoice/receipt/credit-note prefixes, Tax Rates, Discount Policies, and tiered/fixed/per-day Late Fine Rules.
- **Fee Heads, Quarters & Schedules (`/finance/structures`)**:
  - Register **Fee Heads** categorized as `fee`, `fine`, or `other` (with dedicated **Late Fees & Fines Catalog**).
  - Manage **Academic Quarters** with start/end/due dates and default fine rules.
  - Create **Fee Structures** with optional **One-Time Fee** (`is_one_time`) toggle: multiple distinct one-time fees (e.g., Admission Fee, Caution Deposit, Exam Fee) can be assigned to a student, while duplicate assignment of the same one-time fee is blocked.
  - Bulk-assign fees by class or by entire quarter (with optional `force_reapply` for unpaid ledgers).
- **Class Student Fees & Collection (`/finance/class-fees`, `/students/{student}/fees`)**:
  - View student-by-student quarterly fee breakdowns, edit actual base fees, apply Credit Notes / Debit Notes / Discounts / Fine Waivers, collect split/partial payments, and separate accrued late fines into linked fine ledgers (`parent_ledger_id`).
  - Overpayments credit `student_advance_wallets`; payments can be voided (reversing ledger balances and restoring wallet funds) or refunded.
  - Generates printable A4/A5 PDF Invoices and Receipts (`barryvdh/laravel-dompdf`).

---

## 4. Dynamic Tenant-Scoped RBAC & Permissions
- **Permissions Catalog (`PermissionCatalogSeeder`)**: Platform-wide permissions grouped by module (`students`, `academics`, `attendance`, `fees`, `classroom`, `notices`, `settings`, `roles`) with optional `required_plan_feature` overrides.
- **System & Custom Roles (`/settings/roles`)**:
  - Every new tenant automatically receives 5 system roles (`School Admin`, `Accountant`, `Teacher`, `Parent`, `Student`).
  - Admins can create custom roles, toggle permissions in a matrix UI, set `data_scope` (`all_school`, `assigned_sections`, `linked_children`, `self`), and assign roles to staff (`/staff`) with automatic permission cache invalidation.

---

## 5. Bulk Excel/CSV Import & Operational Reports
- **Universal Bulk Import (`/data-center/imports`)**:
  - Powered by `openspout/openspout` for low-memory `.xlsx` and `.csv` processing across 4 types: `students_and_parents`, `staff`, `fee_structures`, and `opening_fee_dues`.
  - **Two-Step Workflow**:
    1. **Dry-Run Preview**: Validates every row without writing business records, logs row-level errors in `import_row_errors`, checks `plan.max_students`, and offers a downloadable `.xlsx` error report.
    2. **Atomic Commit**: Inserts valid rows inside a database transaction (auto-creating missing classes/sections and deduplicating sibling guardians).
- **Reports & Exports Hub (`/reports` & `/exports/*`)**:
  - Interactive filterable tables + `.xlsx` and `.csv` exports for Student & Parent Directory, Staff Roster, Fee Defaulters, Fee Collection Register, Fee Adjustments & Credit/Debit Notes, and Student Fee Summary Statement.

---

## 6. Daily Attendance & Automated Parent Alerts
*(Gated by plan feature `attendance` and permissions `attendance.mark` / `attendance.view_reports`)*

- **How It Works & Workflow (`/attendance/mark`)**:
  1. **Role-Scoped Section Filtering**: If a Teacher's role has `data_scope = assigned_sections`, the section dropdown and submission authorization are restricted strictly to sections where `sections.class_teacher_id` equals that teacher's ID (`403` otherwise). School Admins (`all_school`) can mark any section.
  2. **Mobile-Friendly Roll Call**: Select Class/Section and Date (future dates blocked). Active enrolled students are listed by roll number, defaulting to `Present`, with one-tap toggles (`Present`, `Absent`, `Late`, `Half-Day`, `Excused`), a **Mark All Present** button, and inline remarks.
  3. **Atomic Session Upsert**: Submitting saves one `AttendanceSession` per `(tenant_id, section_id, attendance_date)` and one `AttendanceRecord` per student. Re-submitting updates statuses/remarks without creating duplicate rows.
  4. **Queued Parent Absence Alerts (`AbsenceNotificationDispatcher`)**:
     - For every student marked `absent` whose `notified_at` is `null`, the dispatcher sends a queued email (`StudentAbsentNotification`) to linked guardians (if `enable_absence_email` is enabled) and/or a signed JSON POST (`X-Webhook-Signature` HMAC-SHA256) to the configured SMS/WhatsApp webhook (`/settings/notifications`).
     - Stamps `notified_at` and `notification_status = sent` so editing remarks later never sends duplicate alerts.
  5. **Auto-Sync with Catch-Up Packs**: Automatically generates `AbsenteeCatchupPack` entries for `absent` / `half_day` students if lecture notes exist for that date, and cleans up `unread` packs if attendance is corrected to `present`.
- **Monthly Attendance Register (`/attendance/reports`)**:
  - Displays a daily status matrix (`P`, `A`, `L`, `H`, `E`), working days, days present, and attendance `%` (highlighting `< 75%` in red), with `.xlsx` and `.csv` export.
- **SMS & Alert Delivery Log (`/sms-alerts`)**:
  - Shows email/webhook channel status and recent absence notification deliveries.

---

## 7. Notice Board
*(Gated by plan feature `notices` and permission `notices.manage` for publishing/deleting)*

- **How It Works & Workflow (`/notices`)**:
  1. **Publishing**: Staff with `notices.manage` (School Admin, Accountant, Teacher) fill in the **Title**, **Announcement Content**, and target **Audience** (`all`, `teachers`, `parents_and_students`, or `specific_class` with a class selector) and submit.
  2. **Audit & Storage**: Creates a `Notice` record (`published_by`, `published_at`) and logs `notice.published` in `audit_logs`.
  3. **Targeted Visibility**:
     - `/notices` lists all school notices for staff and parents, with delete confirmation prompts (soft-delete) for authorized managers.
     - On the **Parent Portal** (`/portal/parent`) and **Student Portal** (`/portal/student`), notices are automatically filtered to show only notices targeted at `all`, `parents_and_students`, or the child/student's enrolled `school_class_id`.

---

## 8. Digital Classroom, Time-Travel Notebook & Absentee Catch-Up
*(Gated by plan feature `digital_classroom`)*

- **Subjects & Teacher Mapping (`/classroom/subjects`)**: Register subjects (`core`, `elective`, `activity`) and map subject teachers per academic year and section.
- **Lecture Notes Vault (`/classroom/notes`, `/classroom/notes/create`)**:
  - Teachers publish daily topic summaries, optional syllabus chapters (with inline creation), homework + due dates, and multi-file attachments stored privately under `tenants/{tenant_id}/notes/{note_id}/...`.
  - Publishing a note automatically creates or appends `AbsenteeCatchupItem` rows to any `absent`/`half_day` student's `AbsenteeCatchupPack` for that section and date.
- **Parent Portal (`/portal/parent` & `/portal/parent/catchup`)**:
  - Multi-child switcher with strict `403` IDOR protection, attendance summary, fee ledger & PDF receipts, filtered notices, and "What You Missed" catch-up cards.
- **Student Portal & Time-Travel Notebook (`/portal/student`, `/portal/student/notes`, `/portal/student/catchup`)**:
  - Students log in directly (`students.user_id`) to browse and search lecture notes across **all** current and historical academic years they were enrolled in, review missed-class items ("Mark Reviewed" auto-completes the pack when all items are acknowledged), and ask teachers inline doubts (`/classroom/catchup-doubts`).

---

## 9. Security & Data Integrity Controls
- **Multi-Tenant Isolation**: `BelongsToTenant` global scope, tenant-scoped `Rule::exists()` validation, and cross-tenant session blocking in `CheckTenantSubscriptionMiddleware`.
- **Soft Deletes & Confirmations**: 19 core tables use `SoftDeletes` (`deleted_at`) with confirmation prompts before archiving important records.
- **Rate Limiting & Headers**: Throttling on login, registration, subdomain checks, verification resends, and bulk uploads; `SecurityHeadersMiddleware` sets `X-Frame-Options`, `X-Content-Type-Options`, `Referrer-Policy`, and `Permissions-Policy`.
