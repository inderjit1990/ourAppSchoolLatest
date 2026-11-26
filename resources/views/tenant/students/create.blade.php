@extends('layouts.tenant')

@section('title', 'Admit New Student — ' . $tenant->school_name)

@section('content')
<div class="max-w-4xl mx-auto space-y-8"
     x-data="{
        classes: {{ json_encode($classes) }},
        selectedClassId: '{{ old('school_class_id', $classes->first()?->id ?? '') }}',
        sections: [],
        dialCode: '{{ old('guardian_phone_dial_code', '+1') }}',
        phone: '{{ old('guardian_phone', '') }}',
        guardianName: '{{ old('guardian_name', '') }}',
        guardianRelationship: '{{ old('guardian_relationship', 'father') }}',
        guardianEmail: '{{ old('guardian_email', '') }}',
        guardianOccupation: '{{ old('guardian_occupation', '') }}',
        guardianAddress: '{{ old('guardian_address', '') }}',
        existingGuardianId: '{{ old('existing_guardian_id', '') }}',
        lookupStatus: null,
        lookupMessage: '',
        lookupTimer: null,

        init() {
            this.updateSections();
        },

        updateSections() {
            const found = this.classes.find(c => c.id == this.selectedClassId);
            this.sections = found ? found.sections : [];
        },

        lookupGuardian() {
            if (!this.phone || this.phone.length < 5) {
                this.lookupStatus = null;
                this.lookupMessage = '';
                this.existingGuardianId = '';
                return;
            }
            clearTimeout(this.lookupTimer);
            this.lookupTimer = setTimeout(() => {
                fetch('{{ route('tenant.api.guardians.lookup') }}?phone=' + encodeURIComponent(this.phone) + '&dial_code=' + encodeURIComponent(this.dialCode))
                    .then(res => res.json())
                    .then(data => {
                        if (data.found) {
                            this.lookupStatus = 'found';
                            this.existingGuardianId = data.guardian.id;
                            this.guardianName = data.guardian.full_name;
                            this.guardianRelationship = data.guardian.relationship;
                            this.guardianEmail = data.guardian.email || '';
                            this.guardianOccupation = data.guardian.occupation || '';
                            this.guardianAddress = data.guardian.address || '';
                            this.lookupMessage = 'Existing Guardian record found! Linking as sibling.';
                        } else {
                            this.lookupStatus = 'not_found';
                            this.existingGuardianId = '';
                            this.lookupMessage = 'New Guardian profile will be created.';
                        }
                    })
                    .catch(() => {
                        this.lookupStatus = 'error';
                    });
            }, 350);
        }
     }">

    <div>
        <a href="{{ route('tenant.students.index') }}" class="text-xs font-semibold text-blue-600 hover:underline mb-1 inline-block">&larr; Back to Student Directory</a>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Student Admission Dossier</h1>
        <p class="text-sm text-gray-500 mt-1">Enroll a new student into the active academic session with guardian linking.</p>
    </div>

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <p class="font-bold mb-1">Please correct the following errors:</p>
            <ul class="list-disc list-inside">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form action="{{ route('tenant.students.store') }}" method="POST" enctype="multipart/form-data" class="space-y-8">
        @csrf

        <input type="hidden" name="existing_guardian_id" :value="existingGuardianId">

        <!-- Student Personal Details -->
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 space-y-6">
            <h2 class="text-base font-bold text-gray-900 border-b border-gray-100 pb-3">1. Student Information</h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Admission Number *</label>
                    <input type="text" name="admission_number" value="{{ old('admission_number') }}" required placeholder="e.g. ADM-2026-001"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none focus:border-blue-600 focus:ring-1 focus:ring-blue-600">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">First Name *</label>
                    <input type="text" name="first_name" value="{{ old('first_name') }}" required placeholder="Aarav"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Last Name *</label>
                    <input type="text" name="last_name" value="{{ old('last_name') }}" required placeholder="Sharma"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-4 gap-6">
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Date of Birth *</label>
                    <input type="date" name="dob" value="{{ old('dob') }}" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Gender *</label>
                    <select name="gender" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                        <option value="male" {{ old('gender') === 'male' ? 'selected' : '' }}>Male</option>
                        <option value="female" {{ old('gender') === 'female' ? 'selected' : '' }}>Female</option>
                        <option value="other" {{ old('gender') === 'other' ? 'selected' : '' }}>Other</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Blood Group</label>
                    <input type="text" name="blood_group" value="{{ old('blood_group') }}" placeholder="O+, B+, A-..."
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Admission Date *</label>
                    <input type="date" name="admission_date" value="{{ old('admission_date', date('Y-m-d')) }}" required
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2 text-xs outline-none">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-gray-700">Student Photo (Optional)</label>
                <input type="file" name="photo" accept="image/*"
                       class="mt-1 block w-full text-xs text-gray-500 file:mr-4 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100 cursor-pointer">
            </div>
        </div>

        <!-- Academic Enrollment Placement -->
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 space-y-6">
            <h2 class="text-base font-bold text-gray-900 border-b border-gray-100 pb-3">2. Academic Session & Class Placement</h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-6">
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Class / Grade *</label>
                    <select name="school_class_id" x-model="selectedClassId" @change="updateSections()" required
                            class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        <template x-for="c in classes" :key="c.id">
                            <option :value="c.id" x-text="c.name"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Section *</label>
                    <select name="section_id" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        <template x-for="s in sections" :key="s.id">
                            <option :value="s.id" x-text="'Section ' + s.name + ' (Cap: ' + s.capacity + ')'"></option>
                        </template>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Roll Number (Optional)</label>
                    <input type="text" name="roll_number" value="{{ old('roll_number') }}" placeholder="e.g. 01, 14..."
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>
            </div>
        </div>

        <!-- Guardian & Sibling Lookup -->
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 space-y-6">
            <div class="border-b border-gray-100 pb-3 flex items-center justify-between">
                <div>
                    <h2 class="text-base font-bold text-gray-900">3. Primary Guardian Profile & Sibling Linking</h2>
                    <p class="text-xs text-gray-500 mt-0.5">Type phone number to auto-link with existing family guardians.</p>
                </div>
            </div>

            <!-- Phone Lookup Field -->
            <div>
                <label class="block text-xs font-semibold text-gray-700">Guardian Phone Number * (Used for Sibling Lookup)</label>
                <div class="mt-1 flex max-w-sm rounded-xl shadow-sm">
                    <select name="guardian_phone_dial_code" x-model="dialCode" @change="lookupGuardian()"
                            class="rounded-l-xl border border-r-0 border-gray-300 bg-gray-50 px-2.5 py-2 text-xs font-semibold text-gray-700 outline-none">
                        @foreach($dialCodes ?? [] as $d)
                            <option value="{{ $d['dial_code'] }}" {{ old('guardian_phone_dial_code', '+1') === $d['dial_code'] ? 'selected' : '' }}>
                                {{ $d['flag'] }} {{ $d['dial_code'] }}
                            </option>
                        @endforeach
                    </select>
                    <input type="text" name="guardian_phone" x-model="phone" @input="lookupGuardian()" required
                           placeholder="415 555 2671"
                           class="block w-full min-w-0 flex-1 rounded-none rounded-r-xl border border-gray-300 p-2.5 text-xs outline-none focus:border-blue-600 focus:ring-1 focus:ring-blue-600 font-mono">
                </div>
                <p class="text-[11px] text-gray-400 mt-1">Country code and number will be stored in international format.</p>
            </div>

                <!-- Feedback Badge -->
                <div class="mt-2 text-xs" x-cloak>
                    <template x-if="lookupStatus === 'found'">
                        <span class="p-2 rounded-lg bg-green-50 border border-green-200 text-green-800 font-semibold inline-block">
                            ✓ <span x-text="lookupMessage"></span>
                        </span>
                    </template>
                    <template x-if="lookupStatus === 'not_found'">
                        <span class="text-gray-500 italic block">
                            ℹ️ <span x-text="lookupMessage"></span>
                        </span>
                    </template>
                </div>
            </div>

            <!-- Guardian Form Fields -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 pt-2">
                <div>
                    <label class="block text-xs font-semibold text-gray-700">Guardian Full Name *</label>
                    <input type="text" name="guardian_name" x-model="guardianName" required placeholder="e.g. Ramesh Sharma"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Relationship *</label>
                    <select name="guardian_relationship" x-model="guardianRelationship" required class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                        <option value="father">Father</option>
                        <option value="mother">Mother</option>
                        <option value="guardian">Guardian</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Guardian Email (Optional — Creates Parent Portal Login)</label>
                    <input type="email" name="guardian_email" x-model="guardianEmail" placeholder="parent@gmail.com"
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-gray-700">Occupation</label>
                    <input type="text" name="guardian_occupation" x-model="guardianOccupation" placeholder="Engineer, Business..."
                           class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none">
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-gray-700">Residential Address</label>
                    <textarea name="guardian_address" x-model="guardianAddress" rows="2" placeholder="House number, Street, City..."
                              class="mt-1 block w-full rounded-xl border border-gray-300 p-2.5 text-xs outline-none"></textarea>
                </div>
            </div>
        </div>

        @if($tenant->plan?->hasFeature('fees') && $feeStructures->isNotEmpty())
        <!-- 3. Fee Assignment (Mid-Session Admission) -->
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 sm:p-8 space-y-4" x-data="{ applyFees: true }">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-gray-100 pb-3">
                <div>
                    <h2 class="text-base font-bold text-gray-900">3. Fee Assignment (Mid-Session Admission)</h2>
                    <p class="text-xs text-gray-500">Auto-assign and generate active fee ledgers for this student upon admission.</p>
                </div>
                <label class="inline-flex items-center gap-2 cursor-pointer bg-blue-50 px-3 py-1.5 rounded-xl border border-blue-200">
                    <input type="checkbox" name="apply_fees" value="1" x-model="applyFees" class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 w-4 h-4" checked>
                    <span class="text-xs font-bold text-blue-900">Apply Applicable Fees</span>
                </label>
            </div>

            <div x-show="applyFees" class="space-y-3 pt-2">
                <p class="text-xs text-gray-600 font-semibold">The following fee schedules match the selected class and will be generated on admission:</p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    @foreach($feeStructures as $st)
                        <label class="p-3.5 rounded-xl border border-gray-200 bg-gray-50/70 hover:bg-gray-100 cursor-pointer flex items-center justify-between gap-3 transition"
                               x-show="!selectedClassId || '{{ $st->school_class_id }}' === '' || '{{ $st->school_class_id }}' === selectedClassId">
                            <div class="flex items-center gap-2.5">
                                <input type="checkbox" name="selected_fee_structures[]" value="{{ $st->id }}" checked
                                       class="rounded border-gray-300 text-blue-600 focus:ring-blue-500 w-4 h-4">
                                <div>
                                    <span class="font-bold text-xs text-gray-900 flex items-center gap-1.5">
                                        <span>{{ $st->name }}</span>
                                        @if($st->is_one_time || $st->is_admission_fee)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase bg-amber-100 text-amber-800 border border-amber-300">
                                                📌 One-Time Fee
                                            </span>
                                        @endif
                                    </span>
                                    <span class="text-[11px] text-gray-500">{{ $st->feeHead?->name }} &bull; {{ ucfirst(str_replace('_', ' ', $st->billing_cycle)) }}</span>
                                </div>
                            </div>
                            <span class="font-mono text-xs font-bold text-gray-900">
                                {{ \App\Support\MoneyFormatter::format($st->amount, $tenant) }}
                            </span>
                        </label>
                    @endforeach
                </div>
                <p class="text-[11px] text-gray-400 italic">Students can also have custom discounts or payer splits configured in the fee ledger after registration.</p>
            </div>
        </div>
        @endif

        <div class="flex items-center justify-end gap-4 pt-4">
            <a href="{{ route('tenant.students.index') }}" class="px-5 py-2.5 text-xs font-semibold text-gray-600 bg-gray-100 rounded-xl hover:bg-gray-200">
                Cancel
            </a>
            <button type="submit"
                    class="px-8 py-3 text-sm font-bold text-white bg-blue-600 hover:bg-blue-700 rounded-xl shadow-md transition">
                Admit Student & Complete Enrollment &rarr;
            </button>
        </div>
    </form>
</div>
@endsection
