@extends('layouts.tenant')

@section('title', 'Roles & Permissions — ' . $tenant->school_name)

@section('content')
<div class="space-y-6" x-data="rolesManager()">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900 tracking-tight">Roles &amp; Permissions</h1>
            <p class="text-sm text-gray-500 mt-1">Configure role-based access control (RBAC), data scopes, and granular module permissions.</p>
        </div>
        <button type="button" @click="openCreateModal()"
                class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-sm transition">
            <span>➕</span>
            <span>Create Custom Role</span>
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

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
            <ul class="list-disc pl-5 space-y-1">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- Roles Grid -->
    <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-3 gap-5">
        @foreach($roles as $role)
            <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 hover:shadow-md transition flex flex-col justify-between">
                <div>
                    <div class="flex items-start justify-between gap-2 mb-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <h3 class="text-base font-bold text-gray-900">{{ $role->name }}</h3>
                                @if($role->isSystem())
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200" title="System default role — cannot be deleted">
                                        🔒 System
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200">
                                        Custom
                                    </span>
                                @endif
                            </div>
                            <span class="text-xs text-gray-400 font-mono">{{ $role->slug }}</span>
                        </div>
                        <span class="px-2.5 py-1 rounded-lg text-[11px] font-semibold bg-gray-100 text-gray-700 capitalize">
                            {{ str_replace('_', ' ', $role->data_scope) }}
                        </span>
                    </div>

                    <p class="text-xs text-gray-500 mb-4 min-h-[32px] line-clamp-2">
                        {{ $role->description ?: 'No description provided.' }}
                    </p>

                    <div class="grid grid-cols-2 gap-2 text-center text-xs py-2.5 px-3 bg-gray-50 rounded-xl mb-4 border border-gray-100">
                        <div>
                            <span class="block text-gray-400 text-[10px] uppercase font-bold">Assigned Users</span>
                            <span class="text-sm font-extrabold text-gray-800">{{ $role->users_count }}</span>
                        </div>
                        <div>
                            <span class="block text-gray-400 text-[10px] uppercase font-bold">Permissions</span>
                            <span class="text-sm font-extrabold text-blue-600">{{ $role->permissions_count }}</span>
                        </div>
                    </div>
                </div>

                <div class="flex items-center justify-end gap-2 pt-3 border-t border-gray-100">
                    <button type="button"
                            @click="openEditModal(@js($role), @js($role->permissions->pluck('id')))"
                            class="px-3 py-1.5 text-xs font-semibold text-blue-600 hover:text-blue-800 hover:bg-blue-50 rounded-lg transition">
                        ✏️ Edit Permissions
                    </button>

                    @if(!$role->isSystem())
                        <form action="{{ route('tenant.roles.destroy', $role) }}" method="POST"
                              onsubmit="return confirm('Are you sure you want to delete the role {{ addslashes($role->name) }}? Any assigned users will lose this role.');"
                              class="inline">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-3 py-1.5 text-xs font-semibold text-rose-600 hover:text-rose-800 hover:bg-rose-50 rounded-lg transition">
                                🗑️ Delete
                            </button>
                        </form>
                    @endif
                </div>
            </div>
        @endforeach
    </div>

    <!-- Role Create/Edit Modal -->
    <div x-show="showModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-4xl w-full max-h-[90vh] flex flex-col shadow-2xl overflow-hidden" @click.away="showModal = false">
            <!-- Modal Header -->
            <div class="px-6 py-4 border-b border-gray-200 flex items-center justify-between bg-gray-50">
                <div>
                    <h3 class="text-base font-bold text-gray-900" x-text="isEditing ? 'Edit Role: ' + roleForm.name : 'Create Custom Role'"></h3>
                    <p class="text-xs text-gray-500 mt-0.5">Assign granular permissions and set data access scope.</p>
                </div>
                <button type="button" @click="showModal = false" class="text-gray-400 hover:text-gray-600 text-lg font-bold">✕</button>
            </div>

            <!-- Modal Body (Scrollable) -->
            <form :action="formAction" method="POST" class="flex flex-col flex-1 overflow-hidden">
                @csrf
                <template x-if="isEditing">
                    <input type="hidden" name="_method" value="PUT">
                </template>

                <div class="p-6 overflow-y-auto space-y-6 flex-1">
                    <!-- Basic Info -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Role Name <span class="text-rose-500">*</span></label>
                            <input type="text" name="name" x-model="roleForm.name" required
                                   placeholder="e.g. Senior Accountant, Lab Assistant"
                                   class="w-full text-xs rounded-xl border border-gray-300 p-2.5 focus:border-blue-500 outline-none">
                        </div>

                        <div>
                            <label class="block text-xs font-bold text-gray-700 mb-1">Data Scope <span class="text-rose-500">*</span></label>
                            <select name="data_scope" x-model="roleForm.data_scope" required
                                    class="w-full text-xs rounded-xl border border-gray-300 p-2.5 focus:border-blue-500 outline-none bg-white">
                                <option value="all_school">All School (Full tenant scope)</option>
                                <option value="assigned_sections">Assigned Sections Only (e.g. Teacher)</option>
                                <option value="linked_children">Linked Children Only (e.g. Parent)</option>
                                <option value="self">Self Record Only (e.g. Student)</option>
                            </select>
                        </div>

                        <div class="md:col-span-2">
                            <label class="block text-xs font-bold text-gray-700 mb-1">Description</label>
                            <textarea name="description" x-model="roleForm.description" rows="2"
                                      placeholder="Briefly describe the responsibilities associated with this role..."
                                      class="w-full text-xs rounded-xl border border-gray-300 p-2.5 focus:border-blue-500 outline-none"></textarea>
                        </div>
                    </div>

                    <!-- Permissions Matrix Header -->
                    <div class="flex items-center justify-between border-t border-gray-200 pt-5">
                        <div>
                            <h4 class="text-sm font-bold text-gray-900">Permissions Matrix</h4>
                            <p class="text-xs text-gray-500">Toggle access to individual features and operations.</p>
                        </div>
                        <div class="flex items-center gap-2">
                            <button type="button" @click="selectAllPermissions()"
                                    class="px-2.5 py-1 text-[11px] font-semibold text-blue-600 bg-blue-50 hover:bg-blue-100 rounded-lg transition">
                                Check All
                            </button>
                            <button type="button" @click="deselectAllPermissions()"
                                    class="px-2.5 py-1 text-[11px] font-semibold text-gray-600 bg-gray-100 hover:bg-gray-200 rounded-lg transition">
                                Uncheck All
                            </button>
                        </div>
                    </div>

                    <!-- Grouped by Module -->
                    <div class="space-y-4">
                        @foreach($permissionsByModule as $module => $modulePermissions)
                            <div class="border border-gray-200 rounded-xl p-4 bg-gray-50/50">
                                <div class="flex items-center justify-between pb-3 mb-3 border-b border-gray-200">
                                    <div class="flex items-center gap-2">
                                        <span class="text-sm font-extrabold uppercase tracking-wider text-gray-700">{{ $module }}</span>
                                        <span class="text-xs text-gray-400">({{ count($modulePermissions) }} permissions)</span>
                                    </div>
                                    <button type="button"
                                            @click="toggleModulePermissions(@js($modulePermissions->pluck('id')))"
                                            class="text-[11px] font-semibold text-blue-600 hover:underline">
                                        Toggle Module
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-3 gap-3">
                                    @foreach($modulePermissions as $perm)
                                        <label class="flex items-start gap-2.5 p-2.5 bg-white rounded-lg border border-gray-200 hover:border-blue-300 cursor-pointer transition select-none">
                                            <input type="checkbox"
                                                   name="permission_ids[]"
                                                   value="{{ $perm->id }}"
                                                   :checked="roleForm.permission_ids.includes('{{ $perm->id }}')"
                                                   @change="toggleSinglePermission('{{ $perm->id }}')"
                                                   class="rounded text-blue-600 focus:ring-blue-500 mt-0.5">
                                            <div class="min-w-0">
                                                <span class="block text-xs font-bold text-gray-800 leading-tight">{{ $perm->label }}</span>
                                                <span class="block text-[10px] font-mono text-gray-400 mt-0.5">{{ $perm->name }}</span>
                                                @if($perm->required_plan_feature)
                                                    <span class="inline-block mt-1 text-[9px] font-semibold px-1.5 py-0.2 bg-amber-50 text-amber-700 border border-amber-200 rounded">
                                                        Plan: {{ $perm->required_plan_feature }}
                                                    </span>
                                                @endif
                                            </div>
                                        </label>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                <!-- Modal Footer -->
                <div class="px-6 py-4 border-t border-gray-200 bg-gray-50 flex items-center justify-end gap-3">
                    <button type="button" @click="showModal = false"
                            class="px-4 py-2 text-xs font-semibold text-gray-600 hover:bg-gray-100 rounded-xl transition">
                        Cancel
                    </button>
                    <button type="submit"
                            class="px-5 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-sm transition">
                        <span x-text="isEditing ? 'Save Changes' : 'Create Role'"></span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function rolesManager() {
    return {
        showModal: false,
        isEditing: false,
        formAction: '{{ route("tenant.roles.store") }}',
        allPermissionIds: @js($permissionsByModule->flatten()->pluck('id')->values()),
        roleForm: {
            id: null,
            name: '',
            description: '',
            data_scope: 'all_school',
            permission_ids: []
        },

        openCreateModal() {
            this.isEditing = false;
            this.formAction = '{{ route("tenant.roles.store") }}';
            this.roleForm = {
                id: null,
                name: '',
                description: '',
                data_scope: 'all_school',
                permission_ids: []
            };
            this.showModal = true;
        },

        openEditModal(role, assignedPermIds) {
            this.isEditing = true;
            this.formAction = '{{ url("/settings/roles") }}/' + role.id;
            this.roleForm = {
                id: role.id,
                name: role.name,
                description: role.description || '',
                data_scope: role.data_scope || 'all_school',
                permission_ids: Array.isArray(assignedPermIds) ? [...assignedPermIds] : []
            };
            this.showModal = true;
        },

        toggleSinglePermission(id) {
            const idx = this.roleForm.permission_ids.indexOf(id);
            if (idx > -1) {
                this.roleForm.permission_ids.splice(idx, 1);
            } else {
                this.roleForm.permission_ids.push(id);
            }
        },

        toggleModulePermissions(modulePermIds) {
            const allSelected = modulePermIds.every(id => this.roleForm.permission_ids.includes(id));
            if (allSelected) {
                // Deselect all in module
                this.roleForm.permission_ids = this.roleForm.permission_ids.filter(id => !modulePermIds.includes(id));
            } else {
                // Select all in module
                modulePermIds.forEach(id => {
                    if (!this.roleForm.permission_ids.includes(id)) {
                        this.roleForm.permission_ids.push(id);
                    }
                });
            }
        },

        selectAllPermissions() {
            this.roleForm.permission_ids = [...this.allPermissionIds];
        },

        deselectAllPermissions() {
            this.roleForm.permission_ids = [];
        }
    };
}
</script>
@endsection
