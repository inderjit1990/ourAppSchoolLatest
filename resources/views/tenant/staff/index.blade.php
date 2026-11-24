@extends('layouts.tenant')

@section('title', 'Staff & Teachers — ' . $tenant->school_name)

@section('content')
<div class="space-y-6" x-data="{ showModal: false }">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Faculty & Staff Directory</h1>
            <p class="text-sm text-gray-500 mt-1">Manage school educators, accountants, and staff profiles.</p>
        </div>
        <button type="button" @click="showModal = true"
                class="px-4 py-2.5 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow transition">
            + Add Staff Member
        </button>
    </div>

    <!-- Staff Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm text-gray-600">
                <thead class="bg-gray-50 text-xs font-semibold uppercase text-gray-500 border-b border-gray-200">
                    <tr>
                        <th class="px-6 py-3.5">Name</th>
                        <th class="px-6 py-3.5">Email</th>
                        <th class="px-6 py-3.5">Phone</th>
                        <th class="px-6 py-3.5">Role</th>
                        <th class="px-6 py-3.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200">
                    @forelse($staffMembers as $staff)
                    <tr class="hover:bg-gray-50 transition">
                        <td class="px-6 py-4 font-bold text-gray-900">{{ $staff->name }}</td>
                        <td class="px-6 py-4 text-xs">{{ $staff->email }}</td>
                        <td class="px-6 py-4 text-xs text-gray-500">{{ $staff->phone ?? '—' }}</td>
                        <td class="px-6 py-4">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold
                                {{ $staff->role === 'teacher' ? 'bg-indigo-100 text-indigo-700' : '' }}
                                {{ $staff->role === 'school_admin' ? 'bg-blue-100 text-blue-700' : '' }}
                                {{ $staff->role === 'accountant' ? 'bg-emerald-100 text-emerald-700' : '' }}">
                                {{ ucfirst(str_replace('_', ' ', $staff->role)) }}
                            </span>
                        </td>
                        <td class="px-6 py-4 text-xs text-green-600 font-semibold">Active</td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="5" class="px-6 py-8 text-center text-sm text-gray-400">No staff accounts registered.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Create Staff Modal -->
    <div x-show="showModal" x-cloak class="fixed inset-0 bg-black/50 z-50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-xl" @click.away="showModal = false">
            <h3 class="text-lg font-bold text-gray-900 mb-4">Add Staff Member</h3>
            <form action="{{ route('tenant.staff.store') }}" method="POST" class="space-y-4">
                @csrf
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Full Name</label>
                    <input type="text" name="name" required placeholder="e.g. Prof. Arvind Verma"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Email Address</label>
                    <input type="email" name="email" required placeholder="arvind@school.edu"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Phone Number</label>
                        <div class="mt-1 flex rounded-xl shadow-sm">
                            <select name="phone_dial_code" class="rounded-l-xl border border-r-0 border-gray-300 bg-gray-50 px-2 py-2 text-xs outline-none">
                                @foreach($dialCodes ?? [] as $d)
                                    <option value="{{ $d['dial_code'] }}" {{ old('phone_dial_code', '+1') === $d['dial_code'] ? 'selected' : '' }}>
                                        {{ $d['flag'] }} {{ $d['dial_code'] }}
                                    </option>
                                @endforeach
                            </select>
                            <input type="text" name="phone" placeholder="415 555 0100"
                                   class="block w-full min-w-0 flex-1 rounded-none rounded-r-xl border border-gray-300 p-2 text-xs outline-none">
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-gray-700">Role</label>
                        <select name="role" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none bg-white">
                            <option value="teacher">Teacher</option>
                            <option value="accountant">Accountant</option>
                            <option value="school_admin">School Admin</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Initial Password</label>
                    <input type="password" name="password" required minlength="8" value="Password123!"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div class="flex items-center justify-end gap-2 pt-2">
                    <button type="button" @click="showModal = false" class="px-4 py-2 text-xs font-semibold text-gray-600 bg-gray-100 rounded-lg">Cancel</button>
                    <button type="submit" class="px-4 py-2 text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-lg">Create Account</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
