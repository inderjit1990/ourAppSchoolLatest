# Multi-Tenant School Management SaaS — Master Build Specification

## Global Engineering & Architecture Rules (Enforce Across All Steps)
- **Tech Stack:** PHP 8.3+, Laravel 11+, mySql, Redis (Cache, Queues, Sessions), Blade + Tailwind CSS + Alpine.js, Pest PHP (`php artisan test`).
- **Multi-Tenancy Architecture:**
  - Central domain (`config('app.central_domain')`, e.g., `schoolsaas.test`) serves the public marketing site, self-serve school registration, email verification, and the Super-Admin panel (`/super-admin`).
  - Tenant domains resolve dynamically via Host header: either `{subdomain}.schoolsaas.test` OR a verified `custom_domain` (e.g., `portal.stxavier.edu.in`).
  - Strict tenant isolation using `tenant_id` (UUID) + Global Eloquent `TenantScope` + `BelongsToTenant` trait + tenant-prefixed Redis cache/session keys.
- **Plan & Feature Gating:**
  - Every `Tenant` is linked to a `Plan` (with JSON `features` flags and `max_students` limit) and a `trial_ends_at` / `subscription_ends_at` timestamp.
  - Middleware `CheckTenantSubscription` blocks access (or redirects to billing/renewal notice) if `status === 'suspended'` or if trial/subscription has expired.
- **Audit & Financial Integrity:**
  - All money stored in integer minor units (paise/cents). Never use floats.
  - Immutable `audit_logs` table records all tenant provisioning, domain changes, plan updates, suspensions, impersonations, and financial actions.
- **Agent Execution Rule:**
  - Build ONLY the requested step/sub-step. Run `php artisan migrate` and `php artisan test`. Fix all failures until 100% of Pest tests pass before moving to the next step.

---

## STEP 1: Public SaaS Website, Self-Serve Trial Onboarding, Tenant Login & Super-Admin Panel

### Step 1A: Public Marketing Website, Self-Serve Registration, Email Verification & 1-Month Free Trial Provisioning
**Goal:** Allow schools to visit the main website, explore features/plans, register with either a subdomain or custom domain, verify their email, and automatically receive an active 1-month free trial workspace.

1. **Central Database Migrations:**
   - `plans`:
     - `id` (UUID PK), `name` (string, e.g., `"Starter Trial"`, `"Growth"`, `"Enterprise"`), `slug` (string, unique), `price_monthly` (bigInteger, minor units), `price_yearly` (bigInteger, minor units), `trial_days` (int, default `30`), `max_students` (int, default `200`), `features` (jsonb: `{"attendance": true, "fees": true, "bulk_import": true, "notices": true, "sms_alerts": false, "custom_domain": true}`), `is_active` (boolean, default `true`), `timestamps`.
   - `tenants`:
     - `id` (UUID PK), `plan_id` (UUID, FK `plans.id`), `school_name` (string), `subdomain` (string, unique, indexed — lowercase alphanumeric + hyphens only; reserve `www`, `admin`, `super-admin`, `api`, `mail`, `app`), `custom_domain` (string, nullable, unique, indexed), `custom_domain_verified` (boolean, default `false`), `logo_path` (string, nullable), `primary_color` (string, default `#1E40AF`), `status` (enum: `pending_verification`, `trial`, `active`, `suspended`), `trial_ends_at` (timestamp, nullable), `subscription_ends_at` (timestamp, nullable), `settings` (jsonb: `currency`, `timezone`, `receipt_prefix`), `timestamps`.
   - `users`:
     - `id` (UUID PK), `tenant_id` (UUID, nullable, FK `tenants.id` — `null` = platform Super-Admin), `name` (string), `email` (string), `phone` (string, nullable), `password` (string), `role` (enum: `super_admin`, `school_admin`, `accountant`, `teacher`, `parent`), `email_verified_at` (timestamp, nullable), `is_active` (boolean, default `true`), `last_login_at` (timestamp, nullable), `timestamps`.
     - Unique indexes: `(tenant_id, email)` and `(tenant_id, phone)` where not null.
   - `audit_logs`:
     - `id` (UUID PK), `tenant_id` (UUID, nullable, indexed), `user_id` (UUID, nullable), `event` (string), `auditable_type` (string), `auditable_id` (UUID), `old_values` (jsonb, nullable), `new_values` (jsonb, nullable), `ip_address` (string), `created_at` (timestamp).

2. **Public Website Pages (`schoolsaas.test`):**
   - `GET /` — **Landing Page:** Hero section ("Start Your 1-Month Free Trial"), full feature showcase grid (SIS, Attendance, Fee Management & Receipts, Parent Portal, Bulk Excel Import, Notices), Pricing & Plan comparison table pulled dynamically from `plans` table, FAQ section, and CTA buttons.
   - `GET /register` — **Self-Serve School Registration Form:**
     - Fields: School Name, Admin Full Name, Admin Email, Admin Phone, Password & Confirm Password.
     - Domain Choice Toggle:
       - **Option 1 (Subdomain):** Input `{subdomain}` + `.schoolsaas.test` with live Alpine.js availability check (`GET /api/check-subdomain?subdomain=...`).
       - **Option 2 (Custom Domain):** Input `portal.yourschool.com` + auto-assign a fallback `{subdomain}.schoolsaas.test` so they can log in immediately while DNS propagates, displaying CNAME instructions (`Point CNAME to cname.schoolsaas.test`).
   - `POST /register` — **Atomic Provisioning Transaction:**
     - Creates `Tenant` with `status = 'pending_verification'`, linked to the default `trial_days = 30` plan.
     - Creates the initial `User` with `role = 'school_admin'` and `tenant_id = $tenant->id`.
     - Dispatches Laravel signed verification email (`MustVerifyEmail`).
   - `GET /email/verify/{id}/{hash}` — **Activation Handler:**
     - Marks `user.email_verified_at = now()`.
     - Updates `tenant.status = 'trial'` and `tenant.trial_ends_at = now()->addDays(30)`.
     - Logs `tenant.trial_activated` in `audit_logs`.
     - Redirects user directly to `https://{tenant_domain}/login?verified=1`.

---

### Step 1B: Tenant Resolution, School Login & Plan-Gated Workspace
**Goal:** Resolve incoming subdomain or custom domain requests, authenticate the school admin, and enforce plan features and trial expiration.

1. **Middleware Stack:**
   - `ResolveTenantMiddleware`:
     - Inspects `$request->getHost()`.
     - If host matches `config('app.central_domain')`, skips tenant binding.
     - Otherwise looks up `Tenant` by `subdomain` OR (`custom_domain` where `custom_domain_verified = true`), cached in Redis for 10 minutes (`tenant:host:{host}`).
     - If not found -> `abort(404, 'School portal not found.')`.
     - If `status === 'pending_verification'` -> show "Please verify your email to activate your 1-month free trial" page with a "Resend Verification Email" button.
     - If `status === 'suspended'` -> show "Account Suspended — Contact Support" page (`403`).
     - Binds `app()->instance('currentTenant', $tenant)` and shares `$currentTenant` (name, logo, primary_color, trial days remaining) with all Blade views.
   - `CheckTenantSubscriptionMiddleware`:
     - Checks if `status === 'trial'` and `trial_ends_at->isPast()` (or `active` and `subscription_ends_at->isPast()`). If expired, redirects to `/subscription-expired` renewal screen.
   - `CheckPlanFeatureMiddleware` (`feature:fees`, `feature:bulk_import`, etc.):
     - Reads `$tenant->plan->features[$feature]`. If `false`, returns `403` with an "Upgrade your plan to unlock this feature" prompt.

2. **Tenant Authentication & Workspace (`{subdomain}.schoolsaas.test` or `{custom_domain}`):**
   - `GET /login` & `POST /login`: Branded with the school's logo and `primary_color`. Authenticates strictly where `tenant_id = currentTenant->id` and `is_active = true`.
   - `GET /dashboard`:
     - Displays a **Trial Banner** ("Free Trial: 29 days remaining — Plan: Growth") and **Quick Onboarding Checklist** (1. Configure School Profile & Logo, 2. Set Current Academic Year, 3. Create Classes & Sections, 4. Import Students).
     - Sidebar navigation renders menu items dynamically based on `$tenant->plan->features` and user `role`.
   - `GET /settings/school`: Allows `school_admin` to upload school logo, customize `primary_color`, set receipt prefix, or request/verify their `custom_domain`.

---

### Step 1C: Super-Admin Control Panel (Client Directory, Access Control & School Details)
**Goal:** Give the SaaS owner complete visibility and control over all registered schools, plans, domains, trial dates, and access revocation.

1. **Super-Admin Auth & Guard (`schoolsaas.test/super-admin`):**
   - Separate login route `/super-admin/login` restricted strictly to `users` where `tenant_id IS NULL` and `role === 'super_admin'`.
   - Seed a default Super-Admin account via `SuperAdminSeeder`.

2. **Super-Admin Features:**
   - **Platform Overview (`/super-admin/dashboard`):**
     - KPI cards: Total Registered Schools, Active Trials, Paid Subscriptions, Suspended Schools, Expiring Trials (next 7 days), and Total Students across all tenants.
   - **Client / School Directory (`/super-admin/tenants`):**
     - Searchable, filterable table (by School Name, Subdomain, Custom Domain, Status: `trial`/`active`/`suspended`/`pending_verification`, Plan).
     - Columns: School Name & Logo, Domain(s), Admin Name/Email/Phone, Current Plan, Student Count vs. Plan Limit, Trial/Subscription Expiry Date, Status badge.
   - **School Detail & Management View (`/super-admin/tenants/{tenant}`):**
     - **Full School Profile:** Admin contact info, registration date, last login timestamp, storage used, student/teacher counts, and full `audit_logs` history for that tenant.
     - **Access Control Actions:**
       - **Suspend / Remove Access:** One-click modal with reason input -> sets `tenant.status = 'suspended'`, invalidates Redis cache (`tenant:host:{host}`), revokes active sessions, and logs `tenant.suspended` in `audit_logs`.
       - **Restore Access:** Reactivates `trial` or `active` status.
       - **Delete Tenant (Soft/Hard Purge):** Requires typing the school's subdomain to confirm permanent removal of access and tenant records.
     - **Plan, Trial & Domain Controls:**
       - Extend trial days or set manual `subscription_ends_at` date.
       - Switch assigned `Plan` (immediately updating feature flags and student limits).
       - Toggle `custom_domain_verified = true/false` after confirming CNAME DNS setup.
     - **Support Impersonation ("Login as School Admin"):**
       - Generates a single-use signed URL to log into the school's portal as its `school_admin` for troubleshooting, recording `super_admin.impersonated` in `audit_logs`.
   - **Plan Manager (`/super-admin/plans`):**
     - CRUD interface to create/edit subscription tiers, pricing, trial duration, `max_students`, and feature toggle checkboxes.

3. **Step 1 Verification Gate (Required Pest Tests):**
   - Public registration creates tenant + school admin + sends verification email.
   - Email verification activates 30-day free trial and allows tenant subdomain login.
   - Subdomain and custom domain resolve to the right tenant; unknown domain returns 404.
   - Tenant A cannot access Tenant B's data.
   - Plan feature flags block disabled modules (`403`).
   - Super-Admin can view full school details, extend trial, switch plans, suspend/remove access (immediately blocking tenant login), and impersonate with audit logging.

---

## STEP 2: Academic Structure & Student Information System (SIS)
- **Tables (all `tenant_id` scoped):** `academic_years` (single `is_current` per tenant), `school_classes`, `sections` (with `class_teacher_id`), `guardians` (linked to optional parent `users` account), `students` (unique `admission_number` per tenant), `guardian_student` pivot (supports multiple siblings under one parent), `enrollments`.
- **Workflows:** Academic year setup, class/section builder, student admission form with automatic sibling lookup by guardian phone number, and searchable Student Directory.
- **Verification Gate:** Pest tests for sibling linking, unique admission numbers per tenant, and active academic year enrollment scoping.

## STEP 3: Bulk CSV/Excel Data Onboarding Engine
- **Workflows:** Downloadable CSV/XLSX template -> Upload & Dry-Run Validation preview (highlighting row-level errors) -> Atomic transactional import creating classes/sections, deduplicating guardians by phone, linking siblings, and enrolling students (enforcing `plan.max_students` limit).
- **Verification Gate:** Pest test verifying dry-run validation errors and clean transactional import with sibling deduplication and plan limit enforcement.

## STEP 4: Daily Attendance & Automated Parent Alerts
- **Tables:** `attendance_sessions` (unique per `tenant_id, section_id, date`), `attendance_records` (`present`, `absent`, `late`, `half_day`, `excused`, `notified_at`).
- **Workflows:** Mobile-friendly one-tap teacher attendance grid, queued `SendAbsenceNotificationsJob` (email + pluggable SMS/WhatsApp driver) firing only once per absent student (`notified_at`), and monthly attendance percentage reports.
- **Verification Gate:** Pest tests for duplicate session prevention, queued job dispatch only for absences, and idempotent notifications on edit.

## STEP 5: Fee Management, Discounts, Online Payment & PDF Receipts
- **Tables:** `fee_heads`, `fee_structures` (minor units), `discounts`, `student_fee_ledgers`, `payments` (sequential `receipt_number` per tenant, never hard-deleted), `payment_allocations`.
- **Workflows:** Bulk class fee assignment, discount application, pessimistic-locked (`lockForUpdate()`) payment allocation engine, payment voiding with audit trail, online gateway checkout + webhook verification, and dual-copy printable PDF receipts (`dompdf`).
- **Verification Gate:** Pest tests for partial payments, discount calculation, payment void reversal, PDF generation, and webhook signature security.

## STEP 6: Parent Portal, Notices & Homework
- **Tables:** `notices`, `homeworks`.
- **Workflows:** Role-restricted `/parent` portal with multi-child switcher, monthly attendance view, homework/circular feed, online fee payment, and PDF receipt downloads.
- **Verification Gate:** Pest tests preventing IDOR access so parents can only access their linked children.

## STEP 7: Operational Dashboards, Reports & Production Hardening
- **Workflows:** School Admin daily collection & attendance KPI dashboard, Fee Defaulters report with CSV export & batch reminders, Daily Collection Register by payment mode, dynamic per-tenant PWA `manifest.json`, rate limiting, and full demo school seeder.
- **Verification Gate:** Full `php artisan test` suite passing with zero N+1 queries on primary dashboards.