<div class="rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-2.5 text-xs">
    <div class="flex items-center justify-between border-b border-slate-200 pb-2">
        <span class="font-bold text-slate-700 uppercase tracking-wider text-[10px]">UI Preview Schematic</span>
        <span class="flex gap-1">
            <span class="w-2 h-2 rounded-full bg-red-400"></span>
            <span class="w-2 h-2 rounded-full bg-amber-400"></span>
            <span class="w-2 h-2 rounded-full bg-emerald-400"></span>
        </span>
    </div>

    @if($type === 'timetable_matrix')
        <div class="grid grid-cols-4 gap-1.5 text-[10px] font-semibold">
            <div class="p-1.5 rounded bg-white border text-slate-600">Anita Kaur</div>
            <div class="p-1.5 rounded bg-blue-100 text-blue-800 text-center">10-A Math</div>
            <div class="p-1.5 rounded bg-emerald-100 text-emerald-800 text-center">FREE</div>
            <div class="p-1.5 rounded bg-amber-100 text-amber-800 text-center">PROXY 8-B</div>
            <div class="p-1.5 rounded bg-white border text-slate-600">Vikram Gill</div>
            <div class="p-1.5 rounded bg-red-100 text-red-700 text-center">ON LEAVE</div>
            <div class="p-1.5 rounded bg-red-100 text-red-700 text-center">ON LEAVE</div>
            <div class="p-1.5 rounded bg-blue-100 text-blue-800 text-center">9-A Physics</div>
        </div>
    @elseif($type === 'fee_ledger')
        <div class="bg-white rounded-lg border p-3 space-y-2">
            <div class="flex justify-between font-bold text-slate-800">
                <span>Q1 Tuition (INV-2026-014)</span>
                <span class="text-emerald-600">PAID ✓</span>
            </div>
            <div class="flex justify-between text-slate-500 text-[11px]">
                <span>Receipt: RCPT-2026-0092</span>
                <span>₹15,000.00</span>
            </div>
            <div class="px-2 py-1 rounded bg-indigo-50 text-indigo-700 text-[10px] font-semibold">
                Advance Wallet Credit: ₹1,200.00
            </div>
        </div>
    @elseif($type === 'catchup_pack')
        <div class="bg-white rounded-lg border p-3 space-y-2">
            <div class="flex justify-between font-bold text-slate-800">
                <span>📦 Missed-Class Pack (12 Oct)</span>
                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px]">In Progress</span>
            </div>
            <div class="text-[11px] text-slate-600">✓ Physics: Laws of Motion Notes</div>
            <div class="text-[11px] text-indigo-700 font-semibold">💬 Doubt: "Can you explain friction?"</div>
        </div>
    @elseif($type === 'report_card')
        <div class="bg-white rounded-lg border p-3 space-y-2">
            <div class="flex justify-between font-bold text-slate-800">
                <span>Annual Report Card (A4 PDF)</span>
                <span class="text-indigo-600">Rank #1</span>
            </div>
            <div class="grid grid-cols-3 gap-1 text-center text-[10px] bg-blue-50 p-1.5 rounded">
                <div><strong>96.0%</strong><br>Overall</div>
                <div><strong>A1</strong><br>Grade</div>
                <div><strong>98%</strong><br>Attendance</div>
            </div>
        </div>
    @elseif($type === 'ai_chat')
        <div class="bg-white rounded-lg border p-3 space-y-2">
            <div class="bg-indigo-600 text-white rounded-lg px-2.5 py-1.5 text-[11px] ml-6">
                How does chlorophyll help in photosynthesis?
            </div>
            <div class="bg-slate-100 text-slate-800 rounded-lg px-2.5 py-1.5 text-[11px] mr-4">
                Chlorophyll absorbs solar energy to convert CO₂ and water into glucose.
                <div class="mt-1 text-[10px] text-indigo-700 font-semibold">📎 12 Oct - Photosynthesis Basics</div>
            </div>
        </div>
    @elseif($type === 'exam_runner')
        <div class="bg-white rounded-lg border p-3 space-y-2">
            <div class="flex justify-between items-center">
                <span class="font-bold text-slate-800">Physics Mid-Term</span>
                <span class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-700 font-mono font-bold">⏱ 28:42</span>
            </div>
            <div class="flex gap-1">
                <span class="w-6 h-6 rounded bg-emerald-600 text-white flex items-center justify-center font-bold">1</span>
                <span class="w-6 h-6 rounded bg-emerald-600 text-white flex items-center justify-center font-bold">2</span>
                <span class="w-6 h-6 rounded bg-slate-200 text-slate-700 flex items-center justify-center font-bold">3</span>
            </div>
        </div>
    @elseif($type === 'sms_campaign')
        <div class="bg-white rounded-lg border p-3 space-y-1.5">
            <div class="flex justify-between font-bold text-slate-800">
                <span>WhatsApp Fee Reminder</span>
                <span class="text-emerald-600">Delivered (142)</span>
            </div>
            <div class="text-[11px] text-slate-600 italic">"Dear {guardian_name}, fee of {amount} for {student_name} is due on {due_date}."</div>
        </div>
    @else
        <div class="bg-white rounded-lg border p-3 space-y-2">
            <div class="grid grid-cols-3 gap-2 text-center">
                <div class="p-2 rounded bg-blue-50"><strong class="text-blue-700">640</strong><br><span class="text-[10px] text-slate-500">Students</span></div>
                <div class="p-2 rounded bg-emerald-50"><strong class="text-emerald-700">96%</strong><br><span class="text-[10px] text-slate-500">Attendance</span></div>
                <div class="p-2 rounded bg-indigo-50"><strong class="text-indigo-700">₹12.4L</strong><br><span class="text-[10px] text-slate-500">Collected</span></div>
            </div>
        </div>
    @endif
</div>
