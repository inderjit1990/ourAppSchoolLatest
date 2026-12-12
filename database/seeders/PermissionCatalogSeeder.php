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

            [
                'module' => 'academics',
                'name' => 'timetable.manage',
                'label' => 'Manage Timetable & Teacher Substitutions',
                'description' => 'Configure bell schedules, weekly class timetables, teacher leaves, and daily proxy substitutions.',
                'required_plan_feature' => null,
            ],
            [
                'module' => 'academics',
                'name' => 'timetable.edit_own',
                'label' => 'Edit Own Timetable Slots',
                'description' => 'Allow teachers to update room numbers or swap their own free-period slots within assigned sections.',
                'required_plan_feature' => null,
            ],
            [
                'module' => 'academics',
                'name' => 'exams.manage',
                'label' => 'Manage Exams & Grading Scales',
                'description' => 'Configure grading scales, exam terms, exams, and subject max/passing marks.',
                'required_plan_feature' => null,
            ],
            [
                'module' => 'academics',
                'name' => 'exams.enter_marks',
                'label' => 'Enter & Update Exam Marks',
                'description' => 'Enter bulk theory/practical marks and attendance status for students.',
                'required_plan_feature' => null,
            ],
            [
                'module' => 'academics',
                'name' => 'exams.publish_results',
                'label' => 'Compile & Publish Report Cards',
                'description' => 'Compile term results, assign remarks, and publish PDF report cards to portals.',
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

            // Academics: Subjects
            [
                'module' => 'academics',
                'name' => 'academics.manage_subjects',
                'label' => 'Manage Subjects & Teacher Assignments',
                'description' => 'Create subjects and map subject teachers to classes and sections.',
                'required_plan_feature' => 'digital_classroom',
            ],

            // Digital Classroom: Lecture Notes Vault
            [
                'module' => 'classroom',
                'name' => 'classroom.manage_notes',
                'label' => 'Publish & Manage Lecture Notes',
                'description' => 'Create syllabus chapters, publish daily lecture notes, and upload class attachments.',
                'required_plan_feature' => 'digital_classroom',
            ],
            [
                'module' => 'classroom',
                'name' => 'classroom.view_notes',
                'label' => 'View Lecture Notes & Catchup Packs',
                'description' => 'Browse lecture notes vault, download attachments, and view absentee catchup packs.',
                'required_plan_feature' => 'digital_classroom',
            ],
            [
                'module' => 'classroom',
                'name' => 'tests.manage',
                'label' => 'Manage Question Bank & Online Tests',
                'description' => 'Create question bank items, assemble online tests, and publish assessments.',
                'required_plan_feature' => 'digital_classroom',
            ],
            [
                'module' => 'classroom',
                'name' => 'tests.grade',
                'label' => 'Grade Online Tests',
                'description' => 'Review subjective answers, award marks, and finalize online test evaluations.',
                'required_plan_feature' => 'digital_classroom',
            ],
            [
                'module' => 'classroom',
                'name' => 'tests.take',
                'label' => 'Take Online Tests',
                'description' => 'Attempt published online tests and view scorecards in the student portal.',
                'required_plan_feature' => 'digital_classroom',
            ],

            // SMS & WhatsApp Communications module
            [
                'module' => 'communications',
                'name' => 'sms.manage',
                'label' => 'Manage SMS/WhatsApp Templates & Gateway',
                'description' => 'Configure SMS/WhatsApp gateway providers, sender IDs, and DLT templates.',
                'required_plan_feature' => 'sms_alerts',
            ],
            [
                'module' => 'communications',
                'name' => 'sms.send',
                'label' => 'Send SMS & WhatsApp Campaigns',
                'description' => 'Compose and broadcast SMS/WhatsApp messages and view delivery logs.',
                'required_plan_feature' => 'sms_alerts',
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
