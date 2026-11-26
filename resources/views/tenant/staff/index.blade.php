@extends('layouts.tenant')

@section('title', 'Staff & Teachers — ' . $tenant->school_name)

@section('content')
<div class="space-y-6" x-data="staffManager()">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Faculty &amp; Staff Directory</h1>
            <p class="text-sm text-gray-500 mt-1">Manage school educators, accountants, administrators, and assign RBAC roles.</p>
        </div>
        <button type="button" @click="openCreateModal()"
                class="px-4 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition">
            + Add Staff Member
        </button>
    </div>

    <!-- Status Alerts -->
    @if(session('status'))
        <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span>✅</span>
                <span>{{ session('status') }}</span>
            </div>
        </div>
    @endif

    @if(session('error'))
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
            <span>❌ {{ session('error') }}</span>
        </div>
    @endif

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Staff Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Name</th>
                        <th class="px-6 py-3.5">Email</th>
                        <th class="px-6 py-3.5">Phone</th>
                        <th class="px-6 py-3.5">Assigned Roles</th>
                        <th class="px-6 py-3.5">Status</th>
                        <th class="px-6 py-3.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($staffMembers as $staff)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4 font-bold text-gray-900">{{ $staff->name }}</td>
                        <td class="px-6 py-4 text-xs font-mono">{{ $staff->email }}</td>
                        <td class="px-6 py-4 text-xs text-gray-500">{{ $staff->phone ?? '—' }}</td>
                        <td class="px-6 py-4">
                            <div class="flex flex-wrap gap-1">
                                @forelse($staff->roles as $role)
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold
                                        {{ $role->slug === 'school_admin' ? 'bg-blue-100 text-blue-700' : '' }}
                                        {{ $role->slug === 'accountant' ? 'bg-emerald-100 text-emerald-700' : '' }}
                                        {{ $role->slug === 'teacher' ? 'bg-indigo-100 text-indigo-700' : '' }}
                                        {{ !in_array($role->slug, ['school_admin', 'accountant', 'teacher']) ? 'bg-purple-100 text-purple-700' : '' }}">
                                        {{ $role->name }}
                                    </span>
                                @empty
                                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-gray-100 text-gray-600">
                                        {{ ucfirst(str_replace('_', ' ', $staff->role)) }}
                                    </span>
                                @endforelse
                            </div>
                        </td>
                        <td class="px-6 py-4 text-xs text-green-600 font-semibold">Active</td>
                        <td class="px-6 py-4 text-right">
                            <button type="button"
                                    @click="openEditModal(@js($staff), @js($staff->roles->pluck('id')))"
                                    class="px-3 py-1 text-xs font-semibold text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-lg transition">
                                ✏️ Edit
                            </button>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="6" class="px-6 py-8 text-center text-sm text-gray-400">No staff accounts registered.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($staffMembers->hasPages())
            <div class="px-6 py-4 border-t border-gray-100">
                {{ $staffMembers->links() }}
            </div>
        @endif
    </div>

    <!-- Create / Edit Staff Modal -->
    <div x-show="showModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-lg w-full max-h-[90vh] flex flex-col shadow-xl overflow-hidden" @click.away="showModal = false">
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                <h3 class="text-base font-bold text-gray-900" x-text="isEditing ? 'Edit Staff Member' : 'Add Staff Member'"></h3>
                <button type="button" @click="showModal = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">✕</button>
            </div>

            <form :action="formAction" method="POST" class="flex flex-col flex-1 overflow-hidden">
                @csrf
                <template x-if="isEditing">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="p-6 overflow-y-auto space-y-4 flex-1">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Full Name <span class="text-rose-500">*</span></label>
                        <input type="text" name="name" x-model="staffForm.name" required placeholder="e.g. Prof. Arvind Verma"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Email Address <span class="text-rose-500">*</span></label>
                        <input type="email" name="email" x-model="staffForm.email" required placeholder="arvind@school.edu"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-semibold text-gray-700">Phone Number</label>
                            <input type="text" name="phone" x-model="staffForm.phone" placeholder="+91 98765 43210"
                                   class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-gray-700">Primary Role (Legacy)</label>
                            <select name="role" x-model="staffForm.role" class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none bg-white">
                                <option value="teacher">Teacher</option>
                                <option value="accountant">Accountant</option>
                                <option value="school_admin">School Admin</option>
                            </select>
                        </div>
                    </div>

                    <!-- Dynamic RBAC Roles Selection -->
                    <div>
                        <label class="block text-xs font-bold text-gray-700 mb-1.5">Assigned Roles &amp; Permissions</label>
                        <p class="text-[11px] text-gray-500 mb-2">Select one or multiple roles to grant permissions to this staff member.</p>
                        <div class="space-y-2 max-h-48 overflow-y-auto p-3 bg-gray-50 rounded-xl border border-gray-200">
                            @foreach($roles as $roleOption)
                                <label class="flex items-start gap-2.5 p-2 bg-white rounded-lg border border-gray-200 hover:border-blue-400 cursor-pointer text-xs transition">
                                    <input type="checkbox"
                                           name="role_ids[]"
                                           value="{{ $roleOption->id }}"
                                           :checked="staffForm.role_ids.includes('{{ $roleOption->id }}')"
                                           @change="toggleRole('{{ $roleOption->id }}')"
                                           class="rounded text-blue-600 focus:ring-blue-500 mt-0.5">
                                    <div class="flex-1">
                                        <div class="flex items-center justify-between">
                                            <span class="font-bold text-gray-800">{{ $roleOption->name }}</span>
                                            @if($roleOption->isSystem())
                                                <span class="text-[10px] text-gray-400 font-medium">System</span>
                                            @else
                                                <span class="text-[10px] text-purple-600 font-medium">Custom</span>
                                            @endif
                                        </div>
                                        <p class="text-[10px] text-gray-400">{{ $roleOption->description ?: 'No description' }}</p>
                                    </div>
                                </label>
                            @endforeach
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-semibold text-gray-700">
                            <span x-text="isEditing ? 'New Password (leave blank to keep current)' : 'Initial Password *'"></span>
                        </label>
                        <input type="password" name="password" minlength="8"
                               :required="!isEditing"
                               :placeholder="isEditing ? '••••••••' : 'Password123!'"
                               class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                    </div>
                </div>

                <div class="px-6 py-4 border-t border-gray-200 bg-gray-50 flex items-center justify-end gap-2">
                    <button type="button" @click="showModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">
                        <span x-text="isEditing ? 'Update Staff Member' : 'Create Account'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function staffManager() {
    return {
        showModal: false,
        isEditing: false,
        formAction: '{{ route("tenant.staff.store") }}',
        staffForm: {
            id: null,
            name: '',
            email: '',
            phone: '',
            role: 'teacher',
            role_ids: []
        },

        openCreateModal() {
            this.isEditing = false;
            this.formAction = '{{ route("tenant.staff.store") }}';
            this.staffForm = {
                id: null,
                name: '',
                email: '',
                phone: '',
                role: 'teacher',
                role_ids: []
            };
            this.showModal = true;
        },

        openEditModal(staff, assignedRoleIds) {
            this.isEditing = true;
            this.formAction = '{{ url("/staff") }}/' + staff.id;
            this.staffForm = {
                id: staff.id,
                name: staff.name,
                email: staff.email,
                phone: staff.phone || '',
                role: staff.role || 'teacher',
                role_ids: Array.isArray(assignedRoleIds) ? [...assignedRoleIds] : []
            };
            this.showModal = true;
        },

        toggleRole(id) {
            const idx = this.staffForm.role_ids.indexOf(id);
            if (idx > -1) {
                this.staffForm.role_ids.splice(idx, 1);
            } else {
                this.staffForm.role_ids.push(id);
            }
        }
    };
}
</script>
@endsection
