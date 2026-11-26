<?php

namespace Database\Seeders;

use App\Models\Permission;
use Illuminate\Database\Seeder;

class PermissionCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $permissions = [
            // Students module
            [
                'module' => 'students',
                'name' => 'students.view',
                'label' => 'View Students & Profiles',
                'description' => 'View enrolled students, profiles, and basic admission records.',
                'required_plan_feature' => null,
            ],
            [
                'module' => 'students',
                'name' => 'students.create',
                'label' => 'Add / Register New Students',
                'description' => 'Enroll new students and create student profiles.',
                'required_plan_feature' => null,
            ],
            [
                'module' => 'students',
                'name' => 'students.edit',
                'label' => 'Edit Student Details & Enrollments',
                'description' => 'Update student bio, parent links, and class enrollments.',
                'required_plan_feature' => null,
            ],
            [
                'module' => 'students',
                'name' => 'students.delete',
                'label' => 'Delete / Archive Students',
                'description' => 'Permanently remove or archive student profiles.',
                'required_plan_feature' => null,
            ],
            [
                'module' => 'students',
                'name' => 'students.bulk_import',
                'label' => 'Bulk CSV Import Students',
                'description' => 'Import large batches of students via CSV upload.',
                'required_plan_feature' => 'bulk_import',
            ],

            // Academics module
            [
                'module' => 'academics',
                'name' => 'academics.manage',
                'label' => 'Manage Classes, Sections & Subjects',
                'description' => 'Create and configure grades, classes, sections, and academic sessions.',
                'required_plan_feature' => null,
            ],

            // Attendance module
            [
                'module' => 'attendance',
                'name' => 'attendance.mark',
                'label' => 'Mark Daily Attendance',
                'description' => 'Record and update daily student and section attendance.',
                'required_plan_feature' => 'attendance',
            ],
            [
                'module' => 'attendance',
                'name' => 'attendance.view_reports',
                'label' => 'View Attendance Reports & Summaries',
                'description' => 'Access section-level and student-level attendance statistics.',
                'required_plan_feature' => 'attendance',
            ],

            // Fees module
            [
                'module' => 'fees',
                'name' => 'fees.view',
                'label' => 'View Fee Ledgers & Invoices',
                'description' => 'View student fee accounts, payment histories, and invoices.',
                'required_plan_feature' => 'fees',
            ],
            [
                'module' => 'fees',
                'name' => 'fees.collect',
                'label' => 'Collect Payments & Issue Receipts',
                'description' => 'Accept fee payments, allocate against invoices, and issue receipts.',
                'required_plan_feature' => 'fees',
            ],
            [
                'module' => 'fees',
                'name' => 'fees.adjust',
                'label' => 'Issue Credit/Debit Notes & Discounts',
                'description' => 'Apply fee adjustments, concessions, waivers, or debit notes.',
                'required_plan_feature' => 'fees',
            ],
            [
                'module' => 'fees',
                'name' => 'fees.void_payment',
                'label' => 'Void Payments & Reverse Receipts',
                'description' => 'Void dishonored or erroneous transactions and reverse ledgers.',
                'required_plan_feature' => 'fees',
            ],
            [
                'module' => 'fees',
                'name' => 'fees.refund',
                'label' => 'Process Caution Money & Fee Refunds',
                'description' => 'Issue refunds for caution money and refundable deposits.',
                'required_plan_feature' => 'fees',
            ],
            [
                'module' => 'fees',
                'name' => 'fees.manage_structures',
                'label' => 'Configure Fee Structures & Heads',
                'description' => 'Manage fee heads, quarters, late fine policies, and schedules.',
                'required_plan_feature' => 'fees',
            ],
            [
                'module' => 'fees',
                'name' => 'fees.view_reports',
                'label' => 'Access Financial & Collection Reports',
                'description' => 'Generate collection summaries, fee aging, and defaulter lists.',
                'required_plan_feature' => 'fees',
            ],

            // Communications module
            [
                'module' => 'communications',
                'name' => 'notices.manage',
                'label' => 'Publish Campus Notices & Circulars',
                'description' => 'Create, edit, and broadcast notices to staff, parents, and students.',
                'required_plan_feature' => 'notices',
            ],
            [
                'module' => 'communications',
                'name' => 'sms.send',
                'label' => 'Send SMS / Broadcast Alerts',
                'description' => 'Dispatch SMS messages and urgent alerts to guardians.',
                'required_plan_feature' => 'sms_alerts',
            ],

            // Reports module
            [
                'module' => 'reports',
                'name' => 'reports.view',
                'label' => 'View School-wide Analytics & Exports',
                'description' => 'View operational dashboards, enrollment metrics, and export data.',
                'required_plan_feature' => null,
            ],

            // Settings module
            [
                'module' => 'settings',
                'name' => 'settings.manage',
                'label' => 'Manage Campus & Finance Settings',
                'description' => 'Configure school branding, localized currency, tax profiles, and domains.',
                'required_plan_feature' => null,
            ],

            // Roles module
            [
                'module' => 'roles',
                'name' => 'roles.manage',
                'label' => 'Manage Staff Roles & Permissions',
                'description' => 'Create custom roles, edit permission matrices, and assign staff access.',
                'required_plan_feature' => null,
            ],
        ];

        foreach ($permissions as $p) {
            Permission::updateOrCreate(
                ['name' => $p['name']],
                [
                    'module' => $p['module'],
                    'label' => $p['label'],
                    'description' => $p['description'],
                    'required_plan_feature' => $p['required_plan_feature'],
                ]
            );
        }
    }
}
