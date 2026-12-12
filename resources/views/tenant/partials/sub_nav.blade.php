@php
    $user = auth()->user();
    $tabs = [];
    $groupTitle = null;

    if ($user && !$user->isParent() && !$user->isStudent()) {
        if (request()->routeIs('tenant.students.*', 'tenant.data-center.*', 'tenant.bulk-import')) {
            $groupTitle = 'Students & SIS';
            $tabs = [
                ['label' => 'Student Directory', 'route' => 'tenant.students.index', 'active' => 'tenant.students.index', 'show' => $user->hasPermission('students.view')],
                ['label' => 'Admit Student', 'route' => 'tenant.students.create', 'active' => 'tenant.students.create', 'show' => $user->hasPermission('students.create')],
                ['label' => 'Bulk Import', 'route' => 'tenant.data-center.imports', 'active' => 'tenant.data-center.*', 'show' => $user->hasAnyPermission(['students.bulk_import', 'settings.manage'])],
            ];
        } elseif (request()->routeIs('tenant.academic-years.*', 'tenant.classes.*', 'tenant.academics.*', 'tenant.classroom.subjects*')) {
            $groupTitle = 'Academics & Timetable';
            $tabs = [
                ['label' => 'Academic Years', 'route' => 'tenant.academic-years.index', 'active' => 'tenant.academic-years.*', 'show' => true],
                ['label' => 'Classes & Sections', 'route' => 'tenant.classes.index', 'active' => 'tenant.classes.*', 'show' => true],
                ['label' => 'Subjects & Teacher Mapping', 'route' => 'tenant.academics.subjects', 'active' => ['tenant.academics.subjects*', 'tenant.classroom.subjects*'], 'show' => $user->hasPermission('academics.manage_subjects')],
                ['label' => 'Class Timetable', 'route' => 'tenant.academics.timetable.classes', 'active' => ['tenant.academics.timetable', 'tenant.academics.timetable.classes'], 'show' => $user->hasPermission('timetable.manage')],
                ['label' => 'Teacher Matrix', 'route' => 'tenant.academics.timetable.matrix', 'active' => 'tenant.academics.timetable.matrix', 'show' => $user->hasPermission('timetable.manage')],
                ['label' => 'Substitutions', 'route' => 'tenant.academics.substitutions', 'active' => 'tenant.academics.substitutions*', 'show' => $user->hasPermission('timetable.manage')],
                ['label' => 'Teacher Workloads', 'route' => 'tenant.academics.timetable.workloads', 'active' => 'tenant.academics.timetable.workloads', 'show' => $user->hasPermission('timetable.manage')],
            ];
        } elseif (request()->routeIs('tenant.attendance*', 'tenant.settings.notifications*')) {
            $groupTitle = 'Attendance';
            $tabs = [
                ['label' => 'Mark Attendance', 'route' => 'tenant.attendance.mark', 'active' => ['tenant.attendance', 'tenant.attendance.mark'], 'show' => $user->hasPermission('attendance.mark')],
                ['label' => 'Monthly Register', 'route' => 'tenant.attendance.reports', 'active' => 'tenant.attendance.reports*', 'show' => $user->hasPermission('attendance.view_reports')],
                ['label' => 'Alert Settings', 'route' => 'tenant.settings.notifications', 'active' => 'tenant.settings.notifications*', 'show' => $user->isSchoolAdmin() || $user->hasPermission('settings.manage')],
            ];
        } elseif (request()->routeIs('tenant.fees*', 'tenant.finance.*')) {
            $groupTitle = 'Fees & Finance';
            $tabs = [
                ['label' => 'Student Ledgers', 'route' => 'tenant.finance.class-fees', 'active' => 'tenant.finance.class-fees', 'show' => $user->hasPermission('fees.view')],
                ['label' => 'Fee Structures', 'route' => 'tenant.fees', 'active' => ['tenant.fees', 'tenant.finance.structures'], 'show' => $user->hasPermission('fees.manage_structures')],
                ['label' => 'Finance Settings', 'route' => 'tenant.finance.settings', 'active' => 'tenant.finance.settings*', 'show' => $user->hasPermission('fees.manage_structures')],
            ];
        } elseif (request()->routeIs('tenant.classroom.notes.*', 'tenant.classroom.catchup-doubts*', 'tenant.classroom.tests.*', 'tenant.notices.*', 'tenant.classroom.my-timetable')) {
            $groupTitle = 'Digital Classroom';
            $tabs = [
                ['label' => 'Lecture Notes Vault', 'route' => 'tenant.classroom.notes.index', 'active' => 'tenant.classroom.notes.*', 'show' => $user->hasAnyPermission(['classroom.manage_notes', 'classroom.view_notes'])],
                ['label' => 'Doubts Queue', 'route' => 'tenant.classroom.catchup-doubts', 'active' => 'tenant.classroom.catchup-doubts*', 'show' => $user->hasPermission('classroom.manage_notes')],
                ['label' => 'Online Tests & Question Bank', 'route' => 'tenant.classroom.tests.index', 'active' => 'tenant.classroom.tests.*', 'show' => $user->hasAnyPermission(['tests.manage', 'tests.grade'])],
                ['label' => 'My Timetable', 'route' => 'tenant.classroom.my-timetable', 'active' => 'tenant.classroom.my-timetable', 'show' => $user->isTeacher() || $user->hasPermission('timetable.edit_own') || $user->hasPermission('timetable.manage')],
                ['label' => 'Notices', 'route' => 'tenant.notices.index', 'active' => 'tenant.notices.*', 'show' => true],
            ];
        } elseif (request()->routeIs('tenant.communications.*', 'tenant.sms-alerts')) {
            $groupTitle = 'Communications';
            $tabs = [
                ['label' => 'SMS & WhatsApp Campaigns', 'route' => 'tenant.communications.sms.index', 'active' => 'tenant.communications.sms.index', 'show' => $user->hasAnyPermission(['sms.send', 'sms.manage'])],
                ['label' => 'Delivery Logs', 'route' => 'tenant.communications.sms.logs', 'active' => 'tenant.communications.sms.logs', 'show' => $user->hasAnyPermission(['sms.send', 'sms.manage'])],
                ['label' => 'Gateway Settings', 'route' => 'tenant.communications.sms.settings', 'active' => 'tenant.communications.sms.settings', 'show' => $user->hasPermission('sms.manage')],
            ];
        } elseif (request()->routeIs('tenant.staff.*', 'tenant.roles.*', 'tenant.settings.edit', 'tenant.reports.*')) {
            $groupTitle = 'Administration';
            $tabs = [
                ['label' => 'Staff Directory', 'route' => 'tenant.staff.index', 'active' => 'tenant.staff.*', 'show' => $user->isSchoolAdmin()],
                ['label' => 'Roles & Permissions', 'route' => 'tenant.roles.index', 'active' => 'tenant.roles.*', 'show' => $user->isSchoolAdmin() || $user->hasPermission('roles.manage')],
                ['label' => 'School Branding & Domain', 'route' => 'tenant.settings.edit', 'active' => 'tenant.settings.edit', 'show' => $user->isSchoolAdmin() || $user->hasPermission('settings.manage')],
                ['label' => 'Exports Hub', 'route' => 'tenant.reports.index', 'active' => 'tenant.reports.*', 'show' => $user->hasAnyPermission(['students.view', 'fees.view_reports', 'settings.manage'])],
            ];
        }
    }

    $visibleTabs = collect($tabs)->filter(fn ($t) => $t['show'] ?? true);
@endphp

@if($visibleTabs->isNotEmpty())
    <div class="mb-6 bg-white border border-gray-200 rounded-2xl px-4 py-2.5 shadow-sm">
        <div class="flex flex-wrap items-center gap-2">
            @foreach($visibleTabs as $tab)
                @php
                    $isActive = request()->routeIs($tab['active']);
                @endphp
                <a href="{{ route($tab['route']) }}"
                   class="px-3.5 py-2 rounded-xl text-xs font-semibold transition {{ $isActive ? 'bg-indigo-600 text-white shadow-sm' : 'text-gray-600 hover:bg-gray-100 hover:text-gray-900' }}">
                    {{ $tab['label'] }}
                </a>
            @endforeach
        </div>
    </div>
@endif
