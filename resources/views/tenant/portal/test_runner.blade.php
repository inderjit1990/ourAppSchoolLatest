@extends('layouts.tenant')

@section('title', 'Exam Runner — ' . $test->title)

@section('content')
<div class="max-w-7xl mx-auto"
     x-data="examRunner({
         remainingSeconds: {{ $remainingSeconds }},
         saveUrl: '{{ route('tenant.portal.student.tests.save', $attempt->id) }}',
         violationUrl: '{{ route('tenant.portal.student.tests.violation', $attempt->id) }}',
         submitUrl: '{{ route('tenant.portal.student.tests.submit', $attempt->id) }}',
         proctoringEnabled: {{ $test->proctoring_enabled ? 'true' : 'false' }},
         maxTabSwitches: {{ $test->max_tab_switches }},
         csrfToken: '{{ csrf_token() }}'
     })"
     x-init="init()">

    {{-- Top Exam Bar --}}
    <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-4 mb-6 flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-lg font-bold text-gray-900">{{ $test->title }}</h1>
            <p class="text-xs text-gray-500">{{ $test->subject?->name }} · Total Marks: {{ $test->total_marks }}</p>
        </div>
        <div class="flex items-center gap-4">
            @if($test->proctoring_enabled)
                <div class="px-3 py-1.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-semibold">
                    Tab Switches: <span x-text="tabSwitches">{{ $attempt->tab_switch_count }}</span> / {{ $test->max_tab_switches }}
                </div>
            @endif
            <div class="px-4 py-2 rounded-xl font-mono text-sm font-bold"
                 :class="remainingSeconds <= 120 ? 'bg-red-100 text-red-700' : 'bg-indigo-50 text-indigo-700'">
                ⏱ <span x-text="formattedTime()"></span>
            </div>
            <form method="POST" action="{{ route('tenant.portal.student.tests.submit', $attempt->id) }}" onsubmit="return confirm('Submit your test now?')">
                @csrf
                <button type="submit" class="px-5 py-2 rounded-xl bg-emerald-600 text-white text-sm font-semibold hover:bg-emerald-700">
                    Submit Test
                </button>
            </form>
        </div>
    </div>

    <div x-show="proctorWarning" x-cloak class="mb-4 p-4 rounded-xl bg-red-50 border border-red-300 text-red-800 text-sm font-semibold">
        ⚠️ Tab switch detected! Leaving the exam window is recorded and may auto-submit your test.
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        {{-- Questions Column --}}
        <div class="lg:col-span-3 space-y-5">
            @foreach($testQuestions as $index => $tq)
                @php
                    $q = $tq->question;
                    $ans = $answers->get($q->id);
                    $selectedOpts = (array) ($ans?->selected_options ?? []);
                @endphp
                <div id="question-{{ $index + 1 }}" class="bg-white rounded-2xl border border-gray-200 shadow-sm p-6 space-y-4">
                    <div class="flex items-center justify-between text-xs font-semibold text-gray-500">
                        <span>Question {{ $index + 1 }} of {{ $testQuestions->count() }} · {{ strtoupper(str_replace('_', ' ', $q->question_type)) }}</span>
                        <span>+{{ $tq->marks }} marks @if($tq->negative_marks > 0) / -{{ $tq->negative_marks }} @endif</span>
                    </div>

                    <div class="text-base font-medium text-gray-900">{{ $q->question_text }}</div>

                    @if($q->question_type === 'single_mcq' || $q->question_type === 'true_false')
                        @php
                            $opts = $q->options ?? ['True', 'False'];
                        @endphp
                        <div class="space-y-2">
                            @foreach($opts as $opt)
                                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 hover:bg-gray-50 cursor-pointer">
                                    <input type="radio"
                                           name="q_{{ $q->id }}"
                                           value="{{ $opt }}"
                                           @checked(in_array($opt, $selectedOpts, true))
                                           @change="saveObjective('{{ $q->id }}', [$event.target.value], {{ $index + 1 }})"
                                           class="text-indigo-600">
                                    <span class="text-sm text-gray-800">{{ $opt }}</span>
                                </label>
                            @endforeach
                        </div>
                    @elseif($q->question_type === 'multiple_mcq')
                        <div class="space-y-2">
                            @foreach(($q->options ?? []) as $opt)
                                <label class="flex items-center gap-3 p-3 rounded-xl border border-gray-200 hover:bg-gray-50 cursor-pointer">
                                    <input type="checkbox"
                                           class="multi-opt-{{ $q->id }} rounded text-indigo-600"
                                           value="{{ $opt }}"
                                           @checked(in_array($opt, $selectedOpts, true))
                                           @change="saveMulti('{{ $q->id }}', {{ $index + 1 }})">
                                    <span class="text-sm text-gray-800">{{ $opt }}</span>
                                </label>
                            @endforeach
                        </div>
                    @elseif($q->question_type === 'fill_blank' || $q->question_type === 'short_answer' || $q->question_type === 'long_descriptive')
                        <div>
                            <textarea rows="{{ $q->question_type === 'long_descriptive' ? 5 : 2 }}"
                                      class="w-full rounded-xl border-gray-300 text-sm"
                                      placeholder="Type your answer here..."
                                      @blur="saveText('{{ $q->id }}', $event.target.value, {{ $index + 1 }})">{{ $ans?->text_answer }}</textarea>
                        </div>
                    @elseif($q->question_type === 'file_upload')
                        <div class="space-y-2">
                            <input type="file" @change="saveFile('{{ $q->id }}', $event.target.files[0], {{ $index + 1 }})" class="text-sm">
                            @if($ans?->uploaded_file_path)
                                <div class="text-xs text-emerald-700">Uploaded: {{ basename($ans->uploaded_file_path) }}</div>
                            @endif
                        </div>
                    @endif
                </div>
            @endforeach
        </div>

        {{-- Question Palette --}}
        <div class="bg-white rounded-2xl border border-gray-200 shadow-sm p-5 h-fit sticky top-6 space-y-4">
            <h2 class="text-sm font-bold text-gray-900">Question Palette</h2>
            <div class="grid grid-cols-5 gap-2">
                @foreach($testQuestions as $index => $tq)
                    @php
                        $hasAns = $answers->has($tq->question_bank_id);
                    @endphp
                    <a href="#question-{{ $index + 1 }}"
                       :class="answeredMap[{{ $index + 1 }}] ? 'bg-emerald-600 text-white' : 'bg-gray-100 text-gray-700'"
                       class="h-9 rounded-lg flex items-center justify-center text-xs font-bold">
                        {{ $index + 1 }}
                    </a>
                @endforeach
            </div>
            <div class="text-xs text-gray-500 pt-2 border-t border-gray-100">
                Answers auto-save immediately when selected or blurred.
            </div>
        </div>
    </div>
</div>

<script>
function examRunner(config) {
    return {
        remainingSeconds: config.remainingSeconds,
        tabSwitches: {{ $attempt->tab_switch_count }},
        proctorWarning: false,
        answeredMap: {
            @foreach($testQuestions as $index => $tq)
                {{ $index + 1 }}: {{ $answers->has($tq->question_bank_id) ? 'true' : 'false' }},
            @endforeach
        },
        init() {
            const timer = setInterval(() => {
                if (this.remainingSeconds > 0) {
                    this.remainingSeconds--;
                } else {
                    clearInterval(timer);
                    window.location.reload();
                }
            }, 1000);

            if (config.proctoringEnabled) {
                document.addEventListener('visibilitychange', () => {
                    if (document.hidden) {
                        this.proctorWarning = true;
                        fetch(config.violationUrl, {
                            method: 'POST',
                            headers: { 'X-CSRF-TOKEN': config.csrfToken, 'Accept': 'application/json' }
                        })
                        .then(r => r.json())
                        .then(data => {
                            this.tabSwitches = data.tab_switch_count;
                            if (data.auto_submitted && data.redirect_url) {
                                window.location.href = data.redirect_url;
                            }
                        });
                    }
                });
            }
        },
        formattedTime() {
            const m = Math.floor(this.remainingSeconds / 60);
            const s = this.remainingSeconds % 60;
            return String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0');
        },
        saveObjective(questionId, selectedOptions, idx) {
            this.postJson({ question_bank_id: questionId, selected_options: selectedOptions }, idx);
        },
        saveMulti(questionId, idx) {
            const checked = Array.from(document.querySelectorAll('.multi-opt-' + questionId + ':checked')).map(el => el.value);
            this.postJson({ question_bank_id: questionId, selected_options: checked }, idx);
        },
        saveText(questionId, text, idx) {
            this.postJson({ question_bank_id: questionId, text_answer: text }, idx);
        },
        saveFile(questionId, file, idx) {
            if (!file) return;
            const form = new FormData();
            form.append('question_bank_id', questionId);
            form.append('uploaded_file', file);
            fetch(config.saveUrl, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': config.csrfToken, 'Accept': 'application/json' },
                body: form
            }).then(r => {
                if (r.ok) this.answeredMap[idx] = true;
            });
        },
        postJson(payload, idx) {
            fetch(config.saveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': config.csrfToken,
                    'Accept': 'application/json'
                },
                body: JSON.stringify(payload)
            }).then(r => r.json().then(data => ({ ok: r.ok, data })))
              .then(({ ok, data }) => {
                  if (ok) {
                      this.answeredMap[idx] = true;
                  } else if (data.redirect_url) {
                      window.location.href = data.redirect_url;
                  }
              });
        }
    };
}
</script>
@endsection
