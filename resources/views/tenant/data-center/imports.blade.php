@extends('layouts.tenant')

@section('title', 'Data Center & Bulk Imports — ' . $tenant->school_name)

@section('content')
<div class="space-y-6" x-data="{
    dragOver: false,
    fileName: '',
    handleDrop(e) {
        this.dragOver = false;
        const files = e.dataTransfer.files;
        if (files.length > 0) {
            this.$refs.fileInput.files = files;
            this.fileName = files[0].name;
        }
    }
}">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-2xl sm:text-3xl font-extrabold text-gray-900">Data Center — Universal Bulk Import</h1>
            <p class="text-xs sm:text-sm text-gray-500 mt-1">
                Upload Excel (.xlsx) or CSV (.csv) sheets with two-step dry-run validation and atomic commit.
            </p>
        </div>
        <a href="{{ route('tenant.reports.index') }}" class="px-4 py-2 text-xs font-bold text-gray-700 bg-white border border-gray-300 rounded-xl hover:bg-gray-50 shadow-sm transition">
            📈 Go to Reports &amp; Exports
        </a>
    </div>

    @if ($errors->any())
        <div class="p-4 bg-red-50 border border-red-200 rounded-xl text-sm text-red-700">
            <ul class="list-disc list-inside space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if ($planLimitError)
        <div class="p-4 bg-amber-50 border border-amber-300 rounded-xl text-sm text-amber-900 font-semibold">
            ⚠️ {{ $planLimitError }}
        </div>
    @endif

    @php
        $typeLabels = [
            'students_and_parents' => ['label' => 'Students & Parents', 'icon' => '👨‍🎓', 'desc' => 'Import students, auto-deduplicate parents/siblings by phone, and enroll in current session.'],
            'staff' => ['label' => 'Staff & Teachers', 'icon' => '👥', 'desc' => 'Bulk onboard teachers, accountants, and staff with tenant RBAC roles.'],
            'fee_structures' => ['label' => 'Fee Structures', 'icon' => '💳', 'desc' => 'Import fee heads and class-wise billing schedules in ' . $tenant->currency() . '.'],
            'opening_fee_dues' => ['label' => 'Opening Fee Dues', 'icon' => '🧾', 'desc' => 'Migrate legacy unpaid/partial balances from Excel or Tally into student fee ledgers.'],
        ];
    @endphp

    <!-- Tabbed Import Type Selector -->
    <div class="flex flex-wrap gap-2 border-b border-gray-200 pb-3">
        @foreach($typeLabels as $key => $meta)
            @if(in_array($key, $allowedTypes, true))
                <a href="{{ route('tenant.data-center.imports', ['type' => $key]) }}"
                   class="px-4 py-2.5 rounded-xl text-xs font-bold transition flex items-center gap-2 {{ $activeType === $key ? 'bg-tenant-primary text-white shadow-sm' : 'bg-white text-gray-600 border border-gray-200 hover:bg-gray-50' }}">
                    <span>{{ $meta['icon'] }}</span>
                    <span>{{ $meta['label'] }}</span>
                </a>
            @endif
        @endforeach
    </div>

    @if(in_array($activeType, $allowedTypes, true))
        <!-- Upload & Template Card -->
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-5">
            <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 border-b border-gray-100 pb-4">
                <div>
                    <h2 class="text-base font-bold text-gray-900">{{ $typeLabels[$activeType]['icon'] }} {{ $typeLabels[$activeType]['label'] }} Importer</h2>
                    <p class="text-xs text-gray-500 mt-0.5">{{ $typeLabels[$activeType]['desc'] }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <a href="{{ route('tenant.data-center.imports.template', ['importType' => $activeType, 'format' => 'xlsx']) }}"
                       class="px-3.5 py-2 text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl hover:bg-emerald-100 transition">
                        ⬇ Download Sample .xlsx Template
                    </a>
                    <a href="{{ route('tenant.data-center.imports.template', ['importType' => $activeType, 'format' => 'csv']) }}"
                       class="px-3.5 py-2 text-xs font-bold text-blue-700 bg-blue-50 border border-blue-200 rounded-xl hover:bg-blue-100 transition">
                        ⬇ Download Sample .csv Template
                    </a>
                </div>
            </div>

            <form action="{{ route('tenant.data-center.imports.preview') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <input type="hidden" name="import_type" value="{{ $activeType }}">

                <!-- Drag-and-Drop Zone -->
                <div @dragover.prevent="dragOver = true"
                     @dragleave.prevent="dragOver = false"
                     @drop.prevent="handleDrop($event)"
                     :class="dragOver ? 'border-blue-500 bg-blue-50/50' : 'border-gray-300 bg-gray-50/70'"
                     class="border-2 border-dashed rounded-2xl p-8 text-center transition cursor-pointer"
                     @click="$refs.fileInput.click()">
                    <input type="file" name="file" x-ref="fileInput" accept=".xlsx,.csv" class="hidden"
                           @change="fileName = $event.target.files[0]?.name || ''" required>
                    <div class="text-3xl mb-2">📄</div>
                    <p class="text-sm font-bold text-gray-800" x-show="!fileName">Drag &amp; drop your .xlsx or .csv file here, or click to browse</p>
                    <p class="text-sm font-bold text-emerald-700" x-show="fileName" x-text="'Selected: ' + fileName"></p>
                    <p class="text-xs text-gray-400 mt-1">Maximum file size: 10 MB. Step 1 performs a safe dry-run validation without modifying records.</p>
                </div>

                @if($activeType === 'students_and_parents')
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 p-4 bg-gray-50 rounded-xl border border-gray-200">
                        <label class="flex items-center gap-2 text-xs font-semibold text-gray-700 cursor-pointer">
                            <input type="checkbox" name="auto_create_classes" value="1" checked class="rounded border-gray-300 text-blue-600">
                            <span>Auto-create missing Classes &amp; Sections</span>
                        </label>
                        <label class="flex items-center gap-2 text-xs font-semibold text-gray-700 cursor-pointer">
                            <input type="checkbox" name="create_parent_logins" value="1" checked class="rounded border-gray-300 text-blue-600">
                            <span>Create Parent Portal Logins</span>
                        </label>
                        <div>
                            <label class="block text-[11px] font-semibold text-gray-500">Default Parent Password</label>
                            <input type="text" name="default_password" value="Password@123" class="mt-1 w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs">
                        </div>
                    </div>
                @elseif($activeType === 'staff')
                    <div class="p-4 bg-gray-50 rounded-xl border border-gray-200 max-w-xs">
                        <label class="block text-[11px] font-semibold text-gray-500">Fallback Initial Password (if blank in sheet)</label>
                        <input type="text" name="default_password" value="Password@123" class="mt-1 w-full rounded-lg border border-gray-300 px-2.5 py-1.5 text-xs">
                    </div>
                @endif

                <div class="flex justify-end">
                    <button type="submit" class="px-5 py-2.5 text-xs font-bold text-white bg-tenant-primary rounded-xl shadow hover:opacity-95 transition">
                        🔍 Upload &amp; Run Dry-Run Validation
                    </button>
                </div>
            </form>
        </div>
    @endif

    <!-- Dry-Run Validation Preview Table -->
    @if($stagedBatch)
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 border-b border-gray-100 pb-4">
                <div>
                    <h3 class="text-base font-bold text-gray-900">Dry-Run Validation Preview: {{ $stagedBatch->file_name }}</h3>
                    <div class="flex flex-wrap gap-3 mt-1 text-xs font-semibold">
                        <span class="text-gray-600">Total Rows: {{ $stagedBatch->total_rows }}</span>
                        <span class="text-emerald-700">✓ Valid: {{ $stagedBatch->valid_rows }}</span>
                        <span class="text-red-600">✕ Errors: {{ $stagedBatch->error_rows }}</span>
                    </div>
                </div>
                <div class="flex flex-wrap gap-2">
                    @if($stagedBatch->error_rows > 0)
                        <a href="{{ route('tenant.data-center.imports.errors', $stagedBatch) }}"
                           class="px-4 py-2 text-xs font-bold text-red-700 bg-red-50 border border-red-200 rounded-xl hover:bg-red-100 transition">
                            ⬇ Download Error Report (.xlsx)
                        </a>
                    @endif
                    @if($stagedBatch->valid_rows > 0 && $stagedBatch->status !== 'completed' && empty($planLimitError))
                        <form action="{{ route('tenant.data-center.imports.commit', $stagedBatch) }}" method="POST">
                            @csrf
                            <button type="submit" class="px-5 py-2 text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 rounded-xl shadow transition">
                                ✓ Confirm &amp; Import {{ $stagedBatch->valid_rows }} Valid Row(s)
                            </button>
                        </form>
                    @endif
                </div>
            </div>

            <div class="overflow-x-auto max-h-96 border border-gray-200 rounded-xl">
                <table class="min-w-full text-xs text-left">
                    <thead class="bg-gray-50 text-gray-600 uppercase text-[11px] sticky top-0">
                        <tr>
                            <th class="px-3 py-2.5">Row</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5">Data Preview</th>
                            <th class="px-3 py-2.5">Validation Feedback</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        @foreach($previewRows as $pRow)
                            <tr class="{{ $pRow['valid'] ? 'bg-emerald-50/40' : 'bg-red-50/50' }}">
                                <td class="px-3 py-2.5 font-mono font-bold text-gray-700">{{ $pRow['row_number'] }}</td>
                                <td class="px-3 py-2.5 whitespace-nowrap">
                                    @if($pRow['valid'])
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">VALID</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-red-100 text-red-800">ERROR</span>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 font-mono text-[11px] text-gray-700 max-w-md truncate">
                                    {{ implode(' | ', array_slice(array_values($pRow['raw_data']), 0, 6)) }}
                                </td>
                                <td class="px-3 py-2.5 text-red-700">
                                    @if($pRow['valid'])
                                        <span class="text-emerald-700">Ready to import</span>
                                    @else
                                        {{ implode('; ', $pRow['errors']) }}
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    <!-- Import History Table -->
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
        <h3 class="text-base font-bold text-gray-900">Import History</h3>
        <div class="overflow-x-auto">
            <table class="min-w-full text-xs text-left">
                <thead class="bg-gray-50 text-gray-500 uppercase text-[11px]">
                    <tr>
                        <th class="px-4 py-2.5">Date</th>
                        <th class="px-4 py-2.5">Type</th>
                        <th class="px-4 py-2.5">File</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5">Counts (Total / Valid / Err / Imported)</th>
                        <th class="px-4 py-2.5">Uploaded By</th>
                        <th class="px-4 py-2.5 text-right">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    @forelse($batches as $b)
                        <tr class="hover:bg-gray-50">
                            <td class="px-4 py-2.5 text-gray-600 whitespace-nowrap">{{ $b->created_at->format('M d, Y H:i') }}</td>
                            <td class="px-4 py-2.5 font-semibold text-gray-800">{{ $typeLabels[$b->import_type]['label'] ?? $b->import_type }}</td>
                            <td class="px-4 py-2.5 font-mono text-gray-700">{{ $b->file_name }}</td>
                            <td class="px-4 py-2.5">
                                @php
                                    $bClass = match($b->status) {
                                        'completed' => 'bg-emerald-100 text-emerald-800',
                                        'validated' => 'bg-blue-100 text-blue-800',
                                        'validation_failed', 'failed' => 'bg-red-100 text-red-800',
                                        default => 'bg-amber-100 text-amber-800',
                                    };
                                @endphp
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold uppercase {{ $bClass }}">{{ str_replace('_', ' ', $b->status) }}</span>
                            </td>
                            <td class="px-4 py-2.5 font-mono">
                                {{ $b->total_rows }} / <span class="text-emerald-700">{{ $b->valid_rows }}</span> / <span class="text-red-600">{{ $b->error_rows }}</span> / <strong class="text-gray-900">{{ $b->imported_count }}</strong>
                            </td>
                            <td class="px-4 py-2.5 text-gray-700">{{ $b->uploader?->name ?? 'System' }}</td>
                            <td class="px-4 py-2.5 text-right space-x-2 whitespace-nowrap">
                                @if($b->error_rows > 0)
                                    <a href="{{ route('tenant.data-center.imports.errors', $b) }}" class="text-red-600 font-semibold hover:underline">Errors .xlsx</a>
                                @endif
                                @if($b->status === 'validated')
                                    <a href="{{ route('tenant.data-center.imports', ['type' => $b->import_type, 'batch_id' => $b->id]) }}" class="text-blue-600 font-semibold hover:underline">Preview</a>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-gray-400">No bulk import batches uploaded yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
