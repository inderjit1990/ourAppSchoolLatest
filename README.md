# EduSaaS — Multi-Tenant School Management Platform

A modern, production-ready, cloud-native **Multi-Tenant School Management SaaS** built with **Laravel 11**, **PHP 8.3+**, **MySQL**, **Blade**, **Tailwind CSS**, and **Alpine.js**.

The platform is designed to power hundreds of educational institutions simultaneously with strict data isolation, dynamic host-based multi-tenancy (subdomains & custom domains), automated 30-day self-serve trial onboarding, plan feature gating, full student lifecycle governance, and a centralized Super-Admin control console.

---

## 📑 Table of Contents
1. [Platform Architecture & Core Principles](#-platform-architecture--core-principles)
2. [Completed Modules & Features](#-completed-modules--features)
   - [Step 1A: Public Marketing, Registration & Trial Provisioning](#step-1a-public-marketing-registration--trial-provisioning)
   - [Step 1B: Tenant Resolution, Branded Login & Plan-Gated Workspace](#step-1b-tenant-resolution-branded-login--plan-gated-workspace)
   - [Step 1C: Platform Super-Admin Control Panel](#step-1c-platform-super-admin-control-panel)
   - [Step 2: Academic Structure & Student Information System (SIS)](#step-2-academic-structure--student-information-system-sis)
   - [Step 3: Universal Fee Management Module & Student Accounting](#step-3-universal-fee-management-module--student-accounting)
3. [Full Roadmap & Master Build Specification](#-full-roadmap--master-build-specification)
4. [Installation & Local Setup Guide](#-installation--local-setup-guide)
5. [Default Credentials](#-default-credentials)
6. [Automated Verification & Testing](#-automated-verification--testing)
7. [Database Schema Reference](#-database-schema-reference)

---

## 🏛 Platform Architecture & Core Principles

```
                                  [Incoming Request]
                                          │
                            ResolveTenantMiddleware
                                          │
                  ┌───────────────────────┴───────────────────────┐
                  ▼                                               ▼
         [Central Domain]                                 [Tenant Host]
        (schoolsaas.test)                    ({subdomain}.schoolsaas.test OR custom_domain)
                  │                                               │
      ┌───────────┴───────────┐                       ┌───────────┴───────────┐
      ▼                       ▼                       ▼                       ▼
Public SaaS Site      Super-Admin Console      Tenant Resolution         Tenant Workspace
- Hero & Showcase     - 6 Real-time KPIs       - 10-Min Host Cache       - Branded Login
- Dynamic Pricing     - School Directory       - Status Check (403/404)  - Trial Days Remaining
- Subdomain API       - Suspend / Restore      - Binds currentTenant     - Onboarding Checklist
- Self-Registration   - Signed Impersonation   - Shares view data        - Feature Gating
- Email Verification  - Plan Manager                                     - SIS & Academics
```

### 1. Dynamic Host-Header Multi-Tenancy
- **Central Domain (`config('app.central_domain') = schoolsaas.test`)**: Serves public marketing pages, self-serve school registration, signed email verification, and the Super-Admin panel (`/super-admin`).
- **Tenant Subdomains (`{subdomain}.schoolsaas.test`)**: Automatically routes to the school's isolated portal based on the subdomain.
- **Custom Domains (e.g., `portal.stxavier.edu.in`)**: When verified by Super-Admin, points via CNAME (`cname.schoolsaas.test`) and resolves seamlessly to the tenant.

### 2. Strict Tenant Isolation
- Every tenant record uses a **UUID primary key**.
- All tenant-scoped tables contain a `tenant_id` foreign key referencing `tenants.id` with cascade deletion and index.
- All tenant models implement the `BelongsToTenant` trait and global `TenantScope`. When operating inside a school portal, queries are scoped to `$currentTenant->id` automatically, and newly created records automatically inherit the current tenant ID.
- Cross-tenant data leakage is prevented at both the database level and the HTTP authentication guard.

### 3. Plan & Feature Gating
- Every `Tenant` is linked to a `Plan` defining student capacity (`max_students`) and feature flags stored in JSON (`attendance`, `fees`, `bulk_import`, `notices`, `sms_alerts`, `custom_domain`).
- `CheckTenantSubscriptionMiddleware` enforces that expired trials or lapsed subscriptions redirect to a renewal screen.
- `CheckPlanFeatureMiddleware` (`feature:{feature_name}`) blocks disabled modules with `403 Forbidden` and prompts an upgrade.

### 4. Immutable Audit Logs
- The `audit_logs` table records every critical action: tenant registration, email verification, trial activation, settings update, student admission, plan changes, manual suspension, and Super-Admin impersonation.

---

## 🚀 Completed Modules & Features

### Step 1A: Public Marketing, Registration & Trial Provisioning
- **Public Landing Page (`GET /`)**:
  - Hero section with trial CTA: *"Start Your 1-Month Free Trial — No Credit Card Required"*.
  - Feature showcase grid (SIS, Attendance, Fees, Parent Portal, Bulk Import, Custom Domains).
  - Dynamic Pricing & Plan comparison table pulled directly from the `plans` database table.
  - Interactive FAQ section.
- **Real-Time Subdomain Availability Check (`GET /api/check-subdomain`)**:
  - Live Alpine.js debounced check verifying length (3–30 characters), alphanumeric/hyphen formatting, reserved system subdomains (`admin`, `super-admin`, `api`, `mail`, `app`, `staging`, `demo`, `portal`, etc.), and database uniqueness.
- **Self-Serve Registration Form (`GET /register` & `POST /register`)**:
  - Collects School Name, Administrator Name, Email, Phone, and Password.
  - Domain toggle for **Option 1: Subdomain** (`{subdomain}.schoolsaas.test`) or **Option 2: Custom Domain** (`portal.school.com`) with instant CNAME instructions (`cname.schoolsaas.test`).
  - **Atomic Transactional Provisioning**: Creates the `Tenant` record with `pending_verification` status, creates initial `User` with `role = 'school_admin'`, logs `tenant.registered` in `audit_logs`, and dispatches a signed Laravel verification email.
- **Email Verification & Activation Handler (`GET /email/verify/{id}/{hash}`)**:
  - Verifies cryptographic signature and email hash.
  - Marks email as verified.
  - Activates tenant: updates `status = 'trial'` and sets `trial_ends_at = now()->addDays(30)`.
  - Records `tenant.trial_activated` in `audit_logs`.
  - Clears cached host bindings and redirects to `http://{tenant_domain}/login?verified=1`.

---

### Step 1B: Tenant Resolution, Branded Login & Plan-Gated Workspace
- **Middleware Pipeline**:
  - `ResolveTenantMiddleware`: Resolves tenant by host via 10-minute cache (`tenant:host:{host}`). Displays custom `errors.pending_verification` (403) with a resend button if email is unverified, displays `errors.suspended` (403) if suspended, and binds `currentTenant` to the application container and Blade views.
  - `CheckTenantSubscriptionMiddleware`: Checks expiration and redirects past-due tenants to `/subscription-expired`.
  - `CheckPlanFeatureMiddleware`: Reads `$tenant->plan->hasFeature($feature)` and aborts with `403` if the module is disabled.
- **School Branded Authentication (`GET /login` & `POST /login`)**:
  - Dynamically styled using the school's logo and `primary_color`.
  - Authenticates strictly where `tenant_id = currentTenant->id` and `is_active = true` (cross-tenant login attempts are rejected).
  - Displays a green confirmation alert when redirected from email verification.
- **Tenant Dashboard (`/dashboard`)**:
  - **Trial Banner**: Displays remaining days (e.g. *"⏳ Free Trial: 30 days remaining — Plan: Starter Trial"*).
  - **4-Step Onboarding Checklist**:
    1. Configure Profile & Logo (`/settings/school`)
    2. Set Academic Year (`/academic-years`)
    3. Create Classes & Sections (`/classes`)
    4. Import Students (`/students`)
  - Dynamic navigation menu rendering based on active plan features and user role.
- **School Profile & Custom Domain Settings (`/settings/school`)**:
  - Update School Name, primary brand color (via color picker), fee receipt prefix (e.g. `DPS-2026/`).
  - School logo upload with preview.
  - Custom domain configuration with DNS CNAME verification notice.

---

### Step 1C: Platform Super-Admin Control Panel
- **Isolated Super-Admin Auth (`/super-admin/login`)**:
  - Restricted strictly to platform administrator accounts (`tenant_id IS NULL` and `role = 'super_admin'`).
  - Pre-seeded account: `admin@schoolsaas.test` / `Password123!`.
- **Platform Overview Dashboard (`/super-admin/dashboard`)**:
  - Real-time KPI cards:
    1. *Total Registered Schools*
    2. *Active 30-Day Trials*
    3. *Paid Subscriptions*
    4. *Suspended Schools*
    5. *Expiring Trials (Next 7 Days)*
    6. *Total Enrolled Students*
  - Recent school registrations table with quick management links.
- **School Directory (`/super-admin/tenants`)**:
  - Filterable by status (`trial`, `active`, `suspended`, `pending_verification`), subscription plan, and text search (School name, subdomain, custom domain).
  - Displays school logos, domains, administrator contacts, student counts vs plan limits, expiry dates, and status badges.
- **School Detail & Access Control View (`/super-admin/tenants/{tenant}`)**:
  - Full school profile, admin contact info, last login timestamp.
  - **One-Click Suspension**: Modal requiring a reason &rarr; sets `status = 'suspended'`, flushes cache, immediately locks out tenant users with 403, and logs `tenant.suspended`.
  - **Restore Access**: Reactivates school account (`tenant.restored`).
  - **Permanent Purge**: Requires typing the school's subdomain to confirm deletion.
  - **Subscription & Domain Controls**: Extend trial by *X* days, set manual subscription expiration date, change plan tier, and toggle `custom_domain_verified = true`.
  - **Single-Use Impersonation ("Login as School Admin")**: Generates a temporary signed URL to the tenant portal, logs in as the school admin without a password, and logs `super_admin.impersonated` in `audit_logs`.
- **Subscription Plan Manager (`/super-admin/plans`)**:
  - List, create, and edit subscription tiers (pricing in rupees, trial duration, student limit, and feature flags).

---

### Step 2: Academic Structure & Student Information System (SIS)
- **Academic Sessions (`/academic-years`)**:
  - List and create academic years (e.g. `2026-2027`).
  - One-click **"Set as Current"** action.
  - **Enforced Business Rule**: Setting any session to `is_current = true` automatically unsets `is_current` on all other sessions for that tenant.
- **Classes & Sections Management (`/classes`)**:
  - Classes sorted by `numeric_order` (e.g. `Grade 1`, `Class 10`). Auto-generates default Section `A`.
  - Add sections with custom student capacities (e.g. Section `B`, capacity `35`).
  - Assign class teachers from registered faculty.
- **Faculty & Staff Directory (`/staff`)**:
  - Create teacher, accountant, and school admin staff accounts.
- **Student Admission Dossier (`/students/create` & `POST /students`)**:
  - **Plan Limit Enforcement**: Before saving, verifies that active student count is less than `plan.max_students`. Blocks creation with a validation error if the cap is reached.
  - **Live Sibling Lookup (Alpine.js)**: Typing a guardian phone number queries `GET /api/guardians/lookup?phone=...`. If found, displays *"Existing Guardian record found! Linking as sibling"* and auto-populates fields, preventing duplicate guardian entries.
  - **Guardian & Parent Account**: If a new guardian provides an email, an optional parent user account (`role = 'parent'`) is provisioned.
  - **Atomic Transaction**: Creates `Student`, links `Guardian` via `guardian_student` pivot (`is_primary_payer = true`), enrolls student into the active `AcademicYear`, and logs `student.admitted` in `audit_logs`.
- **Searchable Student Directory (`/students`)**:
  - Filterable by Class, Section, Status, and search query (name, admission number, guardian phone).
  - Eager-loaded queries eliminating N+1 performance bottlenecks.
- **Comprehensive Student Profile (`/students/{student}`)**:
  - Displays personal dossier (photo, DOB, gender, blood group, admission date).
  - Current academic placement (Grade, Section, Roll number, Academic Year).
  - Guardian contact information.
  - **Linked Siblings Card**: Automatically resolves and displays other students enrolled in the school who share the same guardian.
  - **Academic Progression History**: Table listing past and current enrollments.

---

### Step 2B: Worldwide Internationalization (i18n) & Overseas Readiness
- **Global Country & Dial Code Integration (`config/countries.php` & `CountryHelper`)**:
  - Comprehensive database covering 25+ international educational markets (United States, United Kingdom, UAE, Saudi Arabia, Canada, Australia, Singapore, India, Germany, South Africa, etc.).
  - Country selection dropdown during self-serve registration and inside School Settings.
- **Standardized International Phone Format (E.164)**:
  - Phone inputs equipped with country dial code selectors across Registration (`/register`), Staff Directory (`/staff`), and Student Admissions (`/students/create`).
  - Automatic normalization removing leading zeros and formatting to E.164 standards (e.g. `+14155552671`, `+971501234567`, `+447911123456`, `+919876543210`).
  - Sibling Guardian lookup API (`/api/guardians/lookup`) seamlessly matches both local and international phone formats.
- **Multi-Currency & Regional Settings**:
  - Configurable operating currency (USD, EUR, GBP, AED, SAR, AUD, CAD, INR, SGD, etc.) and currency symbols.
  - Regional campus timezone configuration (e.g., `America/New_York`, `Europe/London`, `Asia/Dubai`, `Asia/Singapore`).
  - Customizable date formats (`YYYY-MM-DD`, `DD/MM/YYYY`, `MM/DD/YYYY`, `DD-MM-YYYY`).

---

### Step 3: Universal Fee Management Module & Student Accounting
A complete, enterprise-grade, multi-currency financial and student billing engine designed for worldwide educational institutions.

#### 1. Core Financial Engine & Currency Precision
- **Single School Currency Principle**: Every school configures its single operating currency (`currency_code`, `currency_symbol`, `currency_minor_units`) in `tenant_finance_settings`.
- **Zero Currency Conversion**: No exchange rates or multi-currency conversions are performed. All fee structures, invoices, ledgers, adjustments, payments, advance wallets, and refunds exist purely in the school's configured currency.
- **BigInteger Minor Unit Storage**: Zero floating-point rounding errors. All monetary figures are stored as integers representing minor units (`2` for INR/USD/AED/GBP/EUR e.g. \$10.50 = `1050`, `0` for JPY e.g. ¥1500 = `1500`, `3` for KWD/BHD e.g. 1.250 KWD = `1250`).
- **MoneyFormatter Helper (`app/Support/MoneyFormatter.php`)**: Localized display formatting with symbol placement and configurable decimals.

#### 2. Multi-Tenant Finance Settings & Tax Engine
- **Tenant Finance Settings (`/finance/settings`)**: Configurable currency, tax labels (e.g. `GST`, `VAT`, `Sales Tax`), tax registration number, and customizable numbering prefixes (`INV`, `RCPT`, `CN`).
- **Configurable Tax Rates (`tax_rates`)**: Supports basis points precision (`rate_bps`, e.g. `1800` = 18.00%, `500` = 5.00%).
- **Inclusive vs Exclusive Tax Formulas**:
  - *Exclusive*: `Tax = Round(BaseAfterDiscount * rate_bps / 10000)`. Net payable equals `BaseAfterDiscount + Tax`.
  - *Inclusive*: `Tax = Round((BaseAfterDiscount * rate_bps) / (10000 + rate_bps))`. Net payable equals `BaseAfterDiscount`.

#### 3. Fee Heads, Categories & Structure Modeling
- **Fee Heads (`fee_heads`)**: Categorized by `tuition`, `transport`, `boarding`, `activity`, `deposit`, and `other`, with refundable flags and linked tax rates.
- **Fee Structures (`/finance/structures`)**: Linked to Academic Year, class/section (or all classes), billing cycles (`one_time`, `monthly`, `quarterly`, `termly`, `annual`), base amount in minor units, and due dates.
- **Automated Late Fine Rules (`fine_rules`)**: Supports `grace_days` and multiple fine calculation modes (`fixed`, `per_day`, or `percentage` with optional `max_fine_cap`).

#### 4. Discounts & Corporate/Sponsor Payer Splits
- **Discount Policies (`discount_policies`)**: Percentage-based (in basis points) or flat-amount discounts with optional `max_discount_cap` and specific fee head applicability.
- **Corporate & Guardian Payer Splits (`student_payer_splits`)**: Supports corporate sponsorship grants, scholarships, and parental co-pay structures (e.g. 70% corporate sponsor / 30% parent split) that automatically generate split, independent ledger obligations.

#### 5. Immutable Student Fee Ledgers & Adjustments Engine
- **Student Fee Ledgers (`student_fee_ledgers`)**: Line-item tracking for obligations (`base_amount`, `discount_amount`, `tax_amount`, `fine_amount`, `adjustment_net_amount`, `net_payable_amount`, `paid_amount`, `due_date`, `status`).
- **Universal Adjustment Engine (`applyAdjustment`)**: Issues immutable Credit Notes, Debit Notes, Fine Waivers, and Concessions.
  - Automatically logs before/after deltas to `audit_logs`.
  - **Auto-Credit into Student Advance Wallet**: When a Credit Note reduces `net_payable_amount` below what was already paid, the excess is deposited into `student_advance_wallets.balance`.

#### 6. Omnichannel Payments, Wallet Allocations & Reversals
- **Payment Collection (`/students/{student}/fees`)**: Omnichannel recording supporting `cash`, `card`, `bank_transfer`, `upi`, `cheque`, `online_gateway`, and `advance_wallet`.
- **Advance Wallet Auto-Deduction**: If enabled in settings, available advance wallet credit is applied to pay off outstanding invoices. Excess payments auto-deposit into the wallet.
- **Payment Voiding & Cheque Bounce Handling**: Fully atomic transaction reversals that restore unpaid ledger balances, mark cheque statuses as bounced, and generate audit log trails.
- **Server-Side PDF Generation (DomPDF)**:
  - **A5 Landscape Payment Receipts**: Printable receipts with school logo, payer details, breakdown of allocated invoices, payment method metadata, and cashier signature lines.
  - **A4 Portrait Fee Invoices**: Professional student fee invoices displaying line-item breakdowns, inclusive/exclusive tax breakdown, discount policies, payment status, and due date.

#### 7. Parent Portal & Multi-Child Family Hub
- **Dedicated Parent Workspace (`/dashboard`)**:
  - Automatically activates when a user with `role = 'parent'` logs in.
  - Complete isolation from administrative staff features (staff directory, academic settings, class management, and fee structure configuration return `403 Forbidden`).
  - **Dynamic Multi-Child Switcher**: Allows parents with multiple enrolled siblings to toggle between their children seamlessly via a clean dropdown selector (`?child_id=`).
  - **Itemized Invoice & Due Balance Tracking**: Real-time breakdown of billed fees, applied concessions/discounts, paid amounts, balance due, and overdue alerts.
  - **Direct PDF Downloads**: Dedicated 1-click downloads for A4 Student Invoices and A5 Official Payment Receipts, with strict IDOR protections ensuring parents can only view documents for their own children.
  - **Advance Wallet Visibility**: Displays advance credit balance available for tuition settlement.

#### 8. Advanced Class Fee Management & Bulk Assignment
- **Idempotent Class Fee Assignment (`/finance/structures`)**:
  - Assign fee structures to an entire class or across "All Classes" in a single click.
  - **Idempotency Guarantee**: Re-assigning a fee structure only generates invoices for newly enrolled students who do not already have that fee structure, safely skipping existing students.
- **Mid-Session Admission Auto-Fee Assignment (`/students/create`)**:
  - During mid-session student admission, administrators can toggle "Apply Fees for this Student" and select applicable fee schedules to automatically generate student ledger invoices upon enrollment.
- **Class Student Fees Matrix (`/finance/class-fees`)**:
  - Comprehensive campus-wide and class-by-class fee overview.
  - Multi-parameter filtering by Class, Section, Fee Schedule, Invoice Status (`unpaid`, `partial`, `paid`, `waived`), and student search.
  - Real-time financial KPI summary cards (Total Billed, Discounts, Net Payable, Collected, Outstanding Due).
  - **Inline Fee Adjustment**: Staff can immediately adjust or change fees for any specific student (apply scholarship/concession discounts, credit notes, debit notes, or late fine waivers) with automated audit logging.

---

## 🗺 Full Roadmap & Master Build Specification

| Step | Module | Status |
| :---: | :--- | :---: |
| **Step 1** | **Public SaaS Website, Self-Serve Trial Onboarding, Tenant Login & Super-Admin Panel** | ✅ Complete |
| **Step 2** | **Academic Structure & Student Information System (SIS)** | ✅ Complete |
| **Step 3** | **Universal Fee Management Module & Student Accounting** (Multi-currency, tax engine, ledgers, wallet, PDF receipts) | ✅ Complete |
| **Step 4** | **Bulk CSV/Excel Data Onboarding Engine** (Dry-run validator, sibling auto-link, plan limit checks) | ⏳ Pending |
| **Step 5** | **Daily Attendance & Automated Parent Alerts** (Mobile grid, queued email/SMS absence alerts) | ⏳ Pending |
| **Step 6** | **Parent Portal, Notices & Homework** (Multi-child switcher, homework feed, IDOR protection) | ⏳ Pending |
| **Step 7** | **Operational Dashboards, Reports & Production Hardening** (Defaulters report, PWA manifest, rate limits) | ⏳ Pending |

---

## 💻 Installation & Local Setup Guide

### 1. Prerequisites
- **PHP 8.3+** with extensions: `pdo_mysql`, `pdo_sqlite`, `curl`, `mbstring`, `bcmath`
- **Composer 2.7+**
- **MySQL 8.0+**
- **Node.js 18+ & NPM** (optional for asset building; Tailwind is loaded via CDN)

---

### 2. Configure Local Hostnames (`/etc/hosts`)
Because the application routes dynamically based on subdomains and domains, add these local mappings to your `/etc/hosts` file:

```sh
sudo nano /etc/hosts
```

Add the following line:
```text
127.0.0.1 schoolsaas.test stxavier.schoolsaas.test dps.schoolsaas.test portal.stxavier.edu.in
```
Save and exit (`Ctrl + O`, `Enter`, `Ctrl + X`).

---

### 3. Environment & Database Configuration
Verify your database connection in `.env`:

```ini
APP_NAME=EduSaaS
APP_ENV=local
APP_KEY=base64:...
APP_DEBUG=true
APP_URL=http://schoolsaas.test
CENTRAL_DOMAIN=schoolsaas.test

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=ourSchholApp
DB_USERNAME=root
DB_PASSWORD=admin@123

SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=sync
MAIL_MAILER=log
```

---

### 4. Run Migrations & Seeders
Execute database migrations and seed default plans, platform Super-Admin, and full realistic demo schools:

```sh
php artisan migrate:fresh --seed
php artisan storage:link
```

You can also seed or re-seed only the demo schools at any time:
```sh
php artisan db:seed --class=DemoSchoolsSeeder
```

---

### 5. Start the Application Server

#### Option A: Port 80 (Standard Web Port — Clean URLs without port numbers)
```sh
sudo php artisan serve --host=0.0.0.0 --port=80
```
Access in browser:
- Marketing & Central: `http://schoolsaas.test`
- Super-Admin: `http://schoolsaas.test/super-admin/login`
- School 1 (Greenfield): `http://greenfield.schoolsaas.test/login`
- School 2 (Al Noor): `http://alnoor.schoolsaas.test/login` or `http://portal.alnooracademy.test/login`

#### Option B: Port 8000
```sh
php artisan serve --host=0.0.0.0 --port=8000
```
Access in browser:
- Marketing & Central: `http://schoolsaas.test:8000`
- Super-Admin: `http://schoolsaas.test:8000/super-admin/login`
- School 1 (Greenfield): `http://greenfield.schoolsaas.test:8000/login`
- School 2 (Al Noor): `http://alnoor.schoolsaas.test:8000/login`

---

## 🔑 Default Credentials & Demo Schools

All seeded demo accounts use the standard password: **`Password@123`**

### 1. Platform Super-Admin
- **URL:** `http://schoolsaas.test/super-admin/login`
- **Email:** `superadmin@schoolsaas.test` (or `admin@schoolsaas.test`)
- **Password:** `Password@123`
- **Role:** `super_admin` (`tenant_id = null`)

### 2. School 1: Greenfield Public School (`greenfield`)
- **Subdomain Portal:** `http://greenfield.schoolsaas.test/login`
- **Status:** Active (1-Year Subscription)
- **Currency & Tax:** `INR ₹` (GST 18%, 2 minor units)

| Role | Name | Email | Password | Details |
| :--- | :--- | :--- | :--- | :--- |
| **School Admin** | Rajesh Sharma | `admin@greenfield.test` | `Password@123` | Full School Admin Privileges |
| **Accountant** | Priya Verma | `accounts@greenfield.test` | `Password@123` | Bursar & Fee Collection Console |
| **Teacher** | Anita Kaur | `anita@greenfield.test` | `Password@123` | Class Teacher: Grade 1-A & Grade 10-A |
| **Teacher** | Vikram Gill | `vikram@greenfield.test` | `Password@123` | Class Teacher: Grade 5-A |
| **Parent (Family 1)** | Gurpreet Singh | `gurpreet.parent@greenfield.test` | `Password@123` | Aarav (G1-A, Paid) & Simran (G5-A, 15% Sibling Disc) |
| **Parent (Family 2)** | Meena Kapoor | `meena.parent@greenfield.test` | `Password@123` | Kabir Kapoor (G1-A, Partial Cash Paid) |
| **Parent (Family 3)** | Suresh Nair | `suresh.parent@greenfield.test` | `Password@123` | Diya Nair (G10-A, Overpaid with Advance Wallet) |
| **Parent (Family 4)** | Harpreet Kaur | `harpreet.parent@greenfield.test` | `Password@123` | Rohan Gill (G10-A, Debit Note Applied) |

### 3. School 2: Al Noor International Academy (`alnoor`)
- **Subdomain Portal:** `http://alnoor.schoolsaas.test/login`
- **Verified Custom Domain Portal:** `http://portal.alnooracademy.test/login`
- **Status:** 30-Day Free Trial (25 Days Remaining)
- **Currency & Tax:** `AED` (UAE VAT 5%, 2 minor units)

| Role | Name | Email | Password | Details |
| :--- | :--- | :--- | :--- | :--- |
| **School Admin** | Tariq Al-Mansoori | `admin@alnoor.test` | `Password@123` | School Executive Administrator |
| **Accountant** | Sarah Jenkins | `bursar@alnoor.test` | `Password@123` | Campus Bursar |
| **Teacher** | David Miller | `david@alnoor.test` | `Password@123` | Class Teacher: Year 3 - Emerald |
| **Teacher** | Fatima Hassan | `fatima@alnoor.test` | `Password@123` | Class Teacher: Year 8 - Sapphire |
| **Parent (Family 1)** | Omar Al-Farsi | `omar.parent@alnoor.test` | `Password@123` | Zayd (80% Emirates Sponsor Split) & Layla (Bounced Chq) |
| **Parent (Family 2)** | Claire Dubois | `claire.parent@alnoor.test` | `Password@123` | Lucas Dubois (Year 3 - Emerald, Paid via Card) |
| **Parent (Family 3)** | Ahmed Khalid | `ahmed.parent@alnoor.test` | `Password@123` | Noor Khalid (Year 8 - Sapphire, Fine Waived) |

---

### Default Subscription Plans (Seeded)
1. **Starter Trial** (`slug: starter-trial`):
   - Monthly: ₹2,999 (`price_monthly = 299900` paise)
   - Capacity: 200 Students
   - Trial: 30 Days
   - Features: Attendance, Fees, Bulk Import, Notices, Custom Domain
2. **Growth** (`slug: growth`):
   - Monthly: ₹5,999 (`price_monthly = 599900` paise)
   - Capacity: 600 Students
   - Trial: 30 Days
   - Features: All Starter features + SMS Alerts
3. **Enterprise** (`slug: enterprise`):
   - Monthly: ₹11,999 (`price_monthly = 1199900` paise)
   - Capacity: 2,000 Students
   - Trial: 30 Days
   - Features: All Growth features + Dedicated Support

---

## 🧪 Automated Verification & Testing

The project is backed by a feature test suite covering multi-tenant resolution, tenant isolation, feature gating, super-admin governance, and the student information system.

### Running the Test Suite
```sh
php artisan test
```

### Test Suite Execution Output
```text
PASS  Tests\Feature\Step1\PublicRegistrationTest
✓ public landing page loads and renders active subscription plans
✓ subdomain availability check endpoint accurately validates format and uniqueness
✓ public registration creates tenant with pending_verification, school admin, dispatches verification email, and writes audit log
✓ registration rejects reserved subdomains and duplicate emails

PASS  Tests\Feature\Step1\EmailVerificationAndTrialActivationTest
✓ email verification activates 30-day free trial and redirects to tenant subdomain login
✓ tampered email verification signature returns 403

PASS  Tests\Feature\Step1\TenantResolutionTest
✓ subdomain and custom domain resolve to the right tenant; unknown domain returns 404
✓ tenant in pending_verification state displays verification required notice with 403
✓ suspended tenant displays account suspended page with 403

PASS  Tests\Feature\Step1\TenantIsolationAndWorkspaceTest
✓ tenant A admin cannot log in to tenant B portal
✓ tenant A cannot access tenant B data via Eloquent TenantScope and BelongsToTenant
✓ tenant workspace dashboard displays trial banner and onboarding checklist
✓ school admin can customize school settings, logo, and request custom domain

PASS  Tests\Feature\Step1\PlanFeatureGatingAndSubscriptionTest
✓ plan feature flags allow enabled modules and block disabled modules with 403
✓ expired trial redirects to subscription expired screen

PASS  Tests\Feature\Step1\SuperAdminControlPanelTest
✓ super admin authentication is restricted strictly to platform super admins
✓ super admin can view school details, switch plans, extend trial, and verify custom domain
✓ super admin can suspend tenant immediately blocking tenant login, and restore access
✓ super admin can impersonate school admin with audit logging

PASS  Tests\Feature\SisTest
✓ only one academic year can have is current true per tenant
✓ admitting two students with the same guardian phone links both to the same guardian record
✓ duplicate admission number is blocked within same tenant but allowed across different tenants
✓ plan max students limit blocks creating students beyond plan cap
✓ tenant a cannot view or query tenant b students classes or guardians

PASS  Tests\Feature\InternationalizationTest
✓ tenant self registration accepts global country and formats e164 phone
✓ staff creation formats international phone numbers to e164
✓ student admission stores e164 guardian phone and matches existing guardian globally
✓ school settings allows updating country timezone currency and date format
✓ international country list helper loads active countries and dials correctly

PASS  Tests\Feature\MultiTenantTest
✓ basic multi-tenant resolution and isolation verification

PASS  Tests\Feature\UniversalFeeTest
✓ school currency formatting and settings without conversion
✓ tax and discount precision calculation in minor units
✓ credit note excess auto deposits to wallet and pays future invoice
✓ debit note increases payable and fine waiver reduces fine with audit log
✓ corporate and parent payer split generates two accurate ledgers
✓ payment voiding restores unpaid ledger and records audit log
✓ tenant isolation blocks cross tenant fee access and collection

Tests:    38 passed (271 assertions)
Duration: 0.79s
```

---

## 🗄 Database Schema Reference

All tables feature UUID primary keys, and all tenant-scoped tables enforce cascade delete on `tenant_id`.

```mermaid
erDiagram
    plans ||--o{ tenants : "has many"
    tenants ||--o{ users : "has many"
    tenants ||--o{ audit_logs : "has many"
    tenants ||--o{ academic_years : "has many"
    tenants ||--o{ school_classes : "has many"
    tenants ||--o{ sections : "has many"
    tenants ||--o{ guardians : "has many"
    tenants ||--o{ students : "has many"
    tenants ||--o{ enrollments : "has many"

    school_classes ||--o{ sections : "has many"
    users ||--o{ sections : "class teacher"
    guardians ||--o{ users : "linked parent login"
    guardians }o--o{ students : "guardian_student (siblings)"
    students ||--o{ enrollments : "enrollment history"
    academic_years ||--o{ enrollments : "academic session"
    school_classes ||--o{ enrollments : "class"
    sections ||--o{ enrollments : "section"

    tenants ||--o| tenant_finance_settings : "single config"
    tenants ||--o{ tax_rates : "has many"
    tenants ||--o{ fee_heads : "has many"
    tenants ||--o{ fine_rules : "has many"
    tenants ||--o{ fee_structures : "has many"
    tenants ||--o{ discount_policies : "has many"
    tenants ||--o{ student_payer_splits : "has many"
    tenants ||--o{ student_fee_ledgers : "has many"
    tenants ||--o{ fee_adjustments : "has many"
    tenants ||--o{ student_advance_wallets : "has many"
    tenants ||--o{ payments : "has many"
    tenants ||--o{ fee_refunds : "has many"

    fee_heads ||--o| tax_rates : "tax profile"
    fee_structures ||--o| fee_heads : "head"
    fee_structures ||--o| fine_rules : "late fine policy"
    student_fee_ledgers ||--o| fee_structures : "structure"
    student_fee_ledgers ||--o{ fee_adjustments : "adjustments"
    payments ||--o{ payment_allocations : "allocations"
    student_fee_ledgers ||--o{ payment_allocations : "allocated payments"
    students ||--o| student_advance_wallets : "wallet balance"

    plans {
        uuid id PK
        string name
        string slug UK
        bigint price_monthly
        bigint price_yearly
        int trial_days
        int max_students
        json features
        boolean is_active
    }

    tenants {
        uuid id PK
        uuid plan_id FK
        string school_name
        string subdomain UK
        string custom_domain UK
        boolean custom_domain_verified
        string primary_color
        string status
        timestamp trial_ends_at
        timestamp subscription_ends_at
        json settings
    }

    users {
        uuid id PK
        uuid tenant_id FK "null = Super Admin"
        string name
        string email
        string phone
        string password
        string role "super_admin, school_admin, teacher, parent, accountant"
        timestamp email_verified_at
        boolean is_active
        timestamp last_login_at
    }

    students {
        uuid id PK
        uuid tenant_id FK
        string admission_number
        string first_name
        string last_name
        date dob
        string gender
        string blood_group
        string status "active, inactive, graduated, transferred"
        date admission_date
        string photo_path
    }

    academic_years {
        uuid id PK
        uuid tenant_id FK
        string name
        date start_date
        date end_date
        boolean is_current
    }

    school_classes {
        uuid id PK
        uuid tenant_id FK
        string name
        int numeric_order
    }

    sections {
        uuid id PK
        uuid tenant_id FK
        uuid school_class_id FK
        uuid class_teacher_id FK
        string name
        int capacity
    }

    guardians {
        uuid id PK
        uuid tenant_id FK
        uuid user_id FK
        string full_name
        string relationship
        string phone
        string email
        string occupation
        text address
    }

    enrollments {
        uuid id PK
        uuid tenant_id FK
        uuid student_id FK
        uuid academic_year_id FK
        uuid school_class_id FK
        uuid section_id FK
        string roll_number
        string status
    }

    tenant_finance_settings {
        uuid id PK
        uuid tenant_id UK
        string currency_code
        string currency_symbol
        tinyint currency_minor_units
        string tax_label
        string tax_registration_number
        string invoice_prefix
        string receipt_prefix
        string credit_note_prefix
        boolean auto_apply_advance_credit
    }

    tax_rates {
        uuid id PK
        uuid tenant_id FK
        string name
        int rate_bps
        boolean is_inclusive
        boolean is_active
    }

    fee_heads {
        uuid id PK
        uuid tenant_id FK
        string name
        string code
        string category
        uuid tax_rate_id FK
        boolean is_refundable
    }

    fine_rules {
        uuid id PK
        uuid tenant_id FK
        string name
        int grace_days
        string fine_type
        bigint fine_value
        bigint max_fine_cap
    }

    fee_structures {
        uuid id PK
        uuid tenant_id FK
        uuid academic_year_id FK
        uuid school_class_id FK
        uuid fee_head_id FK
        uuid fine_rule_id FK
        string name
        string billing_cycle
        bigint amount
        date due_date
        boolean is_optional
    }

    discount_policies {
        uuid id PK
        uuid tenant_id FK
        string name
        string discount_type
        bigint value
        bigint max_discount_cap
        uuid applicable_fee_head_id FK
        boolean requires_approval
        boolean is_active
    }

    student_payer_splits {
        uuid id PK
        uuid tenant_id FK
        uuid student_id FK
        uuid academic_year_id FK
        string payer_name
        uuid guardian_id FK
        uuid fee_head_id FK
        int split_percentage_bps
    }

    student_fee_ledgers {
        uuid id PK
        uuid tenant_id FK
        string invoice_number UK
        uuid student_id FK
        uuid academic_year_id FK
        uuid fee_structure_id FK
        uuid fee_head_id FK
        uuid payer_split_id FK
        bigint base_amount
        bigint discount_amount
        bigint tax_amount
        bigint fine_amount
        bigint adjustment_net_amount
        bigint net_payable_amount
        bigint paid_amount
        date due_date
        string status
    }

    fee_adjustments {
        uuid id PK
        uuid tenant_id FK
        string reference_number
        uuid student_fee_ledger_id FK
        string adjustment_type
        bigint amount
        string direction
        text reason
        uuid discount_policy_id FK
        uuid approved_by FK
        uuid created_by FK
    }

    student_advance_wallets {
        uuid id PK
        uuid tenant_id FK
        uuid student_id UK
        bigint balance
    }

    payments {
        uuid id PK
        uuid tenant_id FK
        string receipt_number UK
        uuid student_id FK
        uuid guardian_id FK
        uuid collected_by FK
        string payment_mode
        bigint total_amount
        string gateway_name
        string gateway_transaction_id
        string cheque_number
        string cheque_status
        timestamp paid_at
        string status
    }

    payment_allocations {
        uuid id PK
        uuid payment_id FK
        uuid student_fee_ledger_id FK
        bigint allocated_amount
    }

    fee_refunds {
        uuid id PK
        uuid tenant_id FK
        string refund_number
        uuid student_id FK
        uuid payment_id FK
        uuid student_fee_ledger_id FK
        string refund_mode
        bigint amount
        text reason
        uuid processed_by FK
        timestamp refunded_at
    }
```

---

## 📄 License
This project is proprietary software built in accordance with the Multi-Tenant School Management SaaS Master Build Specification.
