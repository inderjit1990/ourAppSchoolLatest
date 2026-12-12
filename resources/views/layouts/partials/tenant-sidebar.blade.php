@php
    $user = auth()->user();
    $plan = $currentTenant->plan;
@endphp

@if($user->isParent())
    @php
        $myChildren = $user->children();
        $activeChildId = session('active_child_id', $myChildren->first()?->id);
    @endphp
    <div class="p-4 space-y-4">
        @if($myChildren->count() > 1)
            <div class="p-3 bg-blue-50 border border-blue-200 rounded-xl">
                <span class="text-[10px] font-bold text-blue-900 uppercase block mb-1">👨‍👧‍👦 Active Child</span>
                <div class="space-y-1">
                    @foreach($myChildren as $ch)
                        <a href="{{ route('tenant.dashboard', ['child_id' => $ch->id]) }}"
                           class="flex items-center justify-between px-2.5 py-1.5 rounded-lg text-xs font-bold transition {{ $ch->id == $activeChildId ? 'bg-tenant-primary text-white shadow-sm' : 'text-blue-900 hover:bg-blue-100' }}">
                            <span class="truncate">{{ $ch->full_name }}</span>
                            <span class="text-[10px] opacity-80 font-normal">({{ $ch->currentEnrollment?->schoolClass?->name ?? 'Student' }})</span>
                        </a>
                    @endforeach
                </div>
            </div>
        @elseif($myChildren->isNotEmpty())
            <div class="p-3 bg-gray-50 border border-gray-200 rounded-xl">
                <span class="text-[10px] text-gray-400 uppercase font-bold block">Student</span>
                <span class="text-xs font-bold text-gray-800 block">{{ $myChildren->first()->full_name }}</span>
                <span class="text-[11px] text-gray-500 block">{{ $myChildren->first()->currentEnrollment?->schoolClass?->name }} (Sec {{ $myChildren->first()->currentEnrollment?->section?->name }})</span>
            </div>
        @endif

        <nav class="space-y-1 text-sm font-medium">
            <a href="{{ route('tenant.portal.parent') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.parent') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                <span>🏠</span><span>Dashboard</span>
            </a>
            @if($plan?->hasFeature('digital_classroom'))
                <a href="{{ route('tenant.portal.parent.catchup') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.parent.catchup') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📦</span><span>Missed-Class Catch-Up</span>
                </a>
                <a href="{{ route('tenant.portal.student.notes') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.student.notes') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📓</span><span>Lecture Notes Vault</span>
                </a>
            @endif
            <a href="{{ route('tenant.portal.parent.fees') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.parent.fees*') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                <span>💳</span><span>Pay Fees Online</span>
            </a>
            <a href="{{ route('tenant.portal.parent.results') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.parent.results') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                <span>🏆</span><span>Report Cards</span>
            </a>
            @if($plan?->hasFeature('notices'))
                <a href="{{ route('tenant.notices.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.notices.*') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📢</span><span>Notices</span>
                </a>
            @endif
            <a href="{{ route('guide.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('guide.*') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                <span>🧭</span><span>Platform Guide &amp; Workflows</span>
            </a>
        </nav>
    </div>
@elseif($user->isStudent())
    <div class="p-4 space-y-2">
        <nav class="space-y-1 text-sm font-medium">
            <a href="{{ route('tenant.portal.student') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.student') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                <span>🎓</span><span>Dashboard</span>
            </a>
            @if($plan?->hasFeature('digital_classroom'))
                <a href="{{ route('tenant.portal.student.notes') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.student.notes') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📓</span><span>Lecture Notes Vault</span>
                </a>
                <a href="{{ route('tenant.portal.student.catchup') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.student.catchup') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📦</span><span>Missed-Class Catch-Up</span>
                </a>
                <a href="{{ route('tenant.portal.student.tests.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.student.tests.*') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📝</span><span>Online Tests</span>
                </a>
                @if($plan?->hasFeature('ai_tutor'))
                    <a href="{{ route('tenant.portal.student.ai-tutor') }}"
                       class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.student.ai-tutor*') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                        <span>🤖</span><span>Ask AI Tutor</span>
                    </a>
                @endif
            @endif
            <a href="{{ route('tenant.portal.student.results') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.portal.student.results') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                <span>🏆</span><span>Report Cards</span>
            </a>
            @if($plan?->hasFeature('notices'))
                <a href="{{ route('tenant.notices.index') }}"
                   class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('tenant.notices.*') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                    <span>📢</span><span>Notices</span>
                </a>
            @endif
            <a href="{{ route('guide.index') }}"
               class="flex items-center gap-3 px-3 py-2.5 rounded-xl {{ request()->routeIs('guide.*') ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50' }}">
                <span>🧭</span><span>Platform Guide &amp; Workflows</span>
            </a>
        </nav>
    </div>
@else
    @php
        $groups = [
            [
                'label' => 'Students & SIS',
                'icon' => '👨‍🎓',
                'active' => request()->routeIs('tenant.students.*', 'tenant.data-center.imports*', 'tenant.bulk-import'),
                'children' => [
                    ['label' => 'Student Directory', 'route' => 'tenant.students.index', 'active' => 'tenant.students.index', 'show' => $user->hasPermission('students.view')],
                    ['label' => 'Admit New Student', 'route' => 'tenant.students.create', 'active' => 'tenant.students.create', 'show' => $user->hasPermission('students.create')],
                    ['label' => 'Guardians & Siblings', 'route' => 'tenant.students.index', 'active' => 'tenant.students.show', 'show' => $user->hasPermission('students.view')],
                    ['label' => 'Bulk Excel/CSV Import', 'route' => 'tenant.data-center.imports', 'active' => 'tenant.data-center.imports*', 'show' => $user->hasAnyPermission(['students.bulk_import', 'settings.manage'])],
                ],
            ],
            [
                'label' => 'Academics & Timetable',
                'icon' => '🗓️',
                'active' => request()->routeIs('tenant.academic-years.*', 'tenant.classes.*', 'tenant.academics.*', 'tenant.classroom.subjects*'),
                'children' => [
                    ['label' => 'Academic Years', 'route' => 'tenant.academic-years.index', 'active' => 'tenant.academic-years.*', 'show' => $user->isSchoolAdmin() || $user->hasPermission('settings.manage') || $user->hasPermission('academics.manage_subjects')],
                    ['label' => 'Classes & Sections', 'route' => 'tenant.classes.index', 'active' => 'tenant.classes.*', 'show' => $user->isSchoolAdmin() || $user->hasPermission('settings.manage') || $user->hasPermission('academics.manage_subjects')],
                    ['label' => 'Subjects & Teacher Mapping', 'route' => 'tenant.academics.subjects', 'active' => ['tenant.academics.subjects*', 'tenant.classroom.subjects*'], 'show' => $user->hasPermission('academics.manage_subjects')],
                    ['label' => 'Bell Schedule (Periods)', 'route' => 'tenant.academics.timetable.classes', 'active' => 'tenant.academics.timetable.periods*', 'show' => $user->hasPermission('timetable.manage')],
                    ['label' => 'Class Timetable & Auto-Generator', 'route' => 'tenant.academics.timetable.classes', 'active' => ['tenant.academics.timetable', 'tenant.academics.timetable.classes'], 'show' => $user->hasPermission('timetable.manage')],
                    ['label' => 'Teacher Live Status Matrix', 'route' => 'tenant.academics.timetable.matrix', 'active' => 'tenant.academics.timetable.matrix', 'show' => $user->hasPermission('timetable.manage')],
                    ['label' => 'Daily Proxy Substitutions', 'route' => 'tenant.academics.substitutions', 'active' => 'tenant.academics.substitutions*', 'show' => $user->hasPermission('timetable.manage')],
                    ['label' => 'Teacher Workload Quotas', 'route' => 'tenant.academics.timetable.workloads', 'active' => 'tenant.academics.timetable.workloads', 'show' => $user->hasPermission('timetable.manage')],
                    ['label' => 'Exams & Report Cards', 'route' => 'tenant.academics.exams.index', 'active' => 'tenant.academics.exams.*', 'show' => $user->hasAnyPermission(['exams.manage', 'exams.enter_marks', 'exams.publish_results'])],
                ],
            ],
            [
                'label' => 'Attendance',
                'icon' => '📋',
                'active' => request()->routeIs('tenant.attendance*', 'tenant.settings.notifications*'),
                'children' => [
                    ['label' => 'Mark Daily Attendance', 'route' => 'tenant.attendance.mark', 'active' => ['tenant.attendance', 'tenant.attendance.mark'], 'show' => ($plan?->hasFeature('attendance') ?? true) && $user->hasPermission('attendance.mark')],
                    ['label' => 'Monthly Attendance Register', 'route' => 'tenant.attendance.reports', 'active' => 'tenant.attendance.reports*', 'show' => ($plan?->hasFeature('attendance') ?? true) && $user->hasPermission('attendance.view_reports')],
                    ['label' => 'Absence Alert Settings', 'route' => 'tenant.settings.notifications', 'active' => 'tenant.settings.notifications*', 'show' => $user->isSchoolAdmin() || $user->hasPermission('settings.manage')],
                ],
            ],
            [
                'label' => 'Fees & Finance',
                'icon' => '💳',
                'active' => request()->routeIs('tenant.fees*', 'tenant.finance.*', 'tenant.students.fees*', 'tenant.exports.fee*'),
                'children' => [
                    ['label' => 'Student Fee Ledgers & Collection', 'route' => 'tenant.finance.class-fees', 'active' => ['tenant.finance.class-fees', 'tenant.students.fees*'], 'show' => ($plan?->hasFeature('fees') ?? true) && $user->hasPermission('fees.view')],
                    ['label' => 'Fee Structures & Bulk Billing', 'route' => 'tenant.finance.structures', 'active' => ['tenant.finance.structures', 'tenant.fees'], 'show' => ($plan?->hasFeature('fees') ?? true) && $user->hasPermission('fees.manage_structures')],
                    ['label' => 'Fee Heads & Tax Rates (GST/VAT)', 'route' => 'tenant.fees', 'active' => 'tenant.finance.fee-heads*', 'show' => ($plan?->hasFeature('fees') ?? true) && $user->hasPermission('fees.manage_structures')],
                    ['label' => 'Discounts & Late Fine Rules', 'route' => 'tenant.fees', 'active' => 'tenant.finance.fine-rules*', 'show' => ($plan?->hasFeature('fees') ?? true) && $user->hasPermission('fees.manage_structures')],
                    ['label' => 'Fee Defaulters & Collection Reports', 'route' => 'tenant.reports.index', 'active' => 'tenant.exports.fee*', 'show' => ($plan?->hasFeature('fees') ?? true) && $user->hasAnyPermission(['fees.view', 'fees.view_reports'])],
                    ['label' => 'Finance & Currency Settings', 'route' => 'tenant.finance.settings', 'active' => 'tenant.finance.settings', 'show' => ($plan?->hasFeature('fees') ?? true) && $user->hasPermission('fees.manage_structures')],
                    ['label' => 'Online Payment Gateways', 'route' => 'tenant.finance.settings.gateways', 'active' => 'tenant.finance.settings.gateways', 'show' => $user->hasPermission('settings.manage')],
                ],
            ],
            [
                'label' => 'Digital Classroom',
                'icon' => '📚',
                'active' => request()->routeIs('tenant.classroom.notes.*', 'tenant.classroom.catchup-doubts*', 'tenant.classroom.tests.*', 'tenant.classroom.my-timetable', 'tenant.notices.*'),
                'children' => [
                    ['label' => 'Lecture Notes Vault', 'route' => 'tenant.classroom.notes.index', 'active' => 'tenant.classroom.notes.*', 'show' => ($plan?->hasFeature('digital_classroom') ?? true) && $user->hasAnyPermission(['classroom.manage_notes', 'classroom.view_notes'])],
                    ['label' => 'Missed-Class Doubts Queue', 'route' => 'tenant.classroom.catchup-doubts', 'active' => 'tenant.classroom.catchup-doubts*', 'show' => ($plan?->hasFeature('digital_classroom') ?? true) && $user->hasPermission('classroom.manage_notes')],
                    ['label' => 'Online Tests & Question Bank', 'route' => 'tenant.classroom.tests.index', 'active' => 'tenant.classroom.tests.*', 'show' => ($plan?->hasFeature('digital_classroom') ?? true) && $user->hasAnyPermission(['tests.manage', 'tests.grade'])],
                    ['label' => 'My Timetable', 'route' => 'tenant.classroom.my-timetable', 'active' => 'tenant.classroom.my-timetable', 'show' => $user->isTeacher() || $user->hasPermission('timetable.edit_own')],
                    ['label' => 'School Notice Board', 'route' => 'tenant.notices.index', 'active' => 'tenant.notices.*', 'show' => ($plan?->hasFeature('notices') ?? true) && ($user->hasPermission('notices.manage') || $user->isSchoolAdmin())],
                ],
            ],
            [
                'label' => 'Communications',
                'icon' => '💬',
                'active' => request()->routeIs('tenant.communications.*', 'tenant.sms-alerts'),
                'children' => [
                    ['label' => 'SMS & WhatsApp Campaigns', 'route' => 'tenant.communications.sms.index', 'active' => 'tenant.communications.sms.index', 'show' => ($plan?->hasFeature('sms_alerts') ?? true) && $user->hasAnyPermission(['sms.send', 'sms.manage'])],
                    ['label' => 'Message Templates', 'route' => 'tenant.communications.sms.settings', 'active' => 'tenant.communications.sms.settings', 'show' => ($plan?->hasFeature('sms_alerts') ?? true) && $user->hasPermission('sms.manage')],
                    ['label' => 'Delivery Logs & Credits', 'route' => 'tenant.communications.sms.logs', 'active' => ['tenant.communications.sms.logs', 'tenant.sms-alerts'], 'show' => ($plan?->hasFeature('sms_alerts') ?? true) && $user->hasAnyPermission(['sms.send', 'sms.manage'])],
                ],
            ],
            [
                'label' => 'Reports & Exports',
                'icon' => '📈',
                'active' => request()->routeIs('tenant.reports.*', 'tenant.exports.*'),
                'children' => [
                    ['label' => 'Reports & Excel Exports Hub', 'route' => 'tenant.reports.index', 'active' => 'tenant.reports.*', 'show' => $user->hasAnyPermission(['students.view', 'fees.view_reports', 'settings.manage'])],
                ],
            ],
            [
                'label' => 'Administration',
                'icon' => '⚙️',
                'active' => request()->routeIs('tenant.staff.*', 'tenant.roles.*', 'tenant.settings.edit'),
                'children' => [
                    ['label' => 'Staff Directory', 'route' => 'tenant.staff.index', 'active' => 'tenant.staff.*', 'show' => $user->isSchoolAdmin()],
                    ['label' => 'Roles & Permissions Matrix', 'route' => 'tenant.roles.index', 'active' => 'tenant.roles.*', 'show' => $user->isSchoolAdmin() || $user->hasPermission('roles.manage')],
                    ['label' => 'School Branding & Custom Domain', 'route' => 'tenant.settings.edit', 'active' => 'tenant.settings.edit', 'show' => $user->isSchoolAdmin() || $user->hasPermission('settings.manage')],
                ],
            ],
        ];
    @endphp

    <nav class="p-3 space-y-1 text-sm font-medium">
        <a href="{{ route('tenant.dashboard') }}"
           class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition {{ request()->routeIs('tenant.dashboard') ? 'bg-blue-50/80 text-tenant-primary font-bold border-l-4 border-tenant-primary' : 'text-gray-700 hover:bg-gray-50' }}">
            <span>📊</span>
            <span>Dashboard</span>
        </a>

        <a href="{{ route('guide.index') }}"
           class="flex items-center gap-3 px-3 py-2.5 rounded-xl transition {{ request()->routeIs('guide.*') ? 'bg-blue-50/80 text-tenant-primary font-bold border-l-4 border-tenant-primary' : 'text-gray-700 hover:bg-gray-50' }}">
            <span>🧭</span>
            <span>Platform Guide &amp; Workflows</span>
        </a>

        @foreach($groups as $group)
            @php
                $visibleChildren = collect($group['children'])->filter(fn ($c) => $c['show'] ?? false);
            @endphp

            @if($visibleChildren->isNotEmpty())
                @php
                    $isGroupActive = (bool) $group['active'];
                @endphp
                <div x-data="{ open: {{ $isGroupActive ? 'true' : 'false' }} }" class="space-y-1">
                    <button type="button"
                            @click="open = !open"
                            aria-expanded="{{ $isGroupActive ? 'true' : 'false' }}"
                            :aria-expanded="open.toString()"
                            class="w-full flex items-center justify-between px-3 py-2.5 rounded-xl text-left transition {{ $isGroupActive ? 'bg-blue-50/80 text-tenant-primary font-bold border-l-4 border-tenant-primary' : 'text-gray-700 hover:bg-gray-50' }}">
                        <span class="flex items-center gap-3 min-w-0">
                            <span>{{ $group['icon'] }}</span>
                            <span class="truncate">{{ $group['label'] }}</span>
                        </span>
                        <svg class="w-4 h-4 shrink-0 transition-transform duration-200" :class="{ 'rotate-180': open }" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/>
                        </svg>
                    </button>

                    <div x-show="open" x-transition x-cloak class="border-l-2 border-slate-200 ml-4 pl-3 space-y-1">
                        @foreach($visibleChildren as $child)
                            @php
                                $isChildActive = request()->routeIs($child['active']);
                            @endphp
                            <a href="{{ route($child['route']) }}"
                               class="flex items-center gap-2 px-2.5 py-1.5 rounded-lg text-xs transition {{ $isChildActive ? 'bg-blue-50 text-tenant-primary font-bold' : 'text-gray-600 hover:bg-gray-50 hover:text-gray-900' }}">
                                <span class="w-1.5 h-1.5 rounded-full shrink-0 {{ $isChildActive ? 'bg-tenant-primary' : 'bg-slate-300' }}"></span>
                                <span class="truncate">{{ $child['label'] }}</span>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif
        @endforeach
    </nav>
@endif
