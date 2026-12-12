<?php

namespace App\Http\Controllers\Tenant;

use App\Http\Controllers\Controller;
use App\Models\AiTutorConversation;
use App\Models\Subject;
use App\Services\AI\ClassNotesRagService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AiTutorController extends Controller
{
    public function index(Request $request): View
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isStudent() && $user->student && $user->student->tenant_id === $tenant->id, 403);

        $student = $user->student;
        $subjects = Subject::where('tenant_id', $tenant->id)->orderBy('name')->get();

        $conversations = AiTutorConversation::where('tenant_id', $tenant->id)
            ->where('student_id', $student->id)
            ->with('subject')
            ->latest('updated_at')
            ->limit(15)
            ->get();

        $activeConversation = $request->filled('conversation_id')
            ? AiTutorConversation::where('tenant_id', $tenant->id)
                ->where('student_id', $student->id)
                ->with('messages')
                ->find($request->string('conversation_id'))
            : $conversations->first()?->load('messages');

        return view('tenant.portal.ai_tutor', [
            'student' => $student,
            'subjects' => $subjects,
            'conversations' => $conversations,
            'activeConversation' => $activeConversation,
        ]);
    }

    public function ask(Request $request, ClassNotesRagService $rag): RedirectResponse
    {
        $tenant = app('currentTenant');
        $user = auth()->user();
        abort_unless($user->isStudent() && $user->student && $user->student->tenant_id === $tenant->id, 403);

        $validated = $request->validate([
            'subject_id' => ['required', 'uuid', Rule::exists('subjects', 'id')->where('tenant_id', $tenant->id)],
            'question' => ['required', 'string', 'max:2000'],
            'conversation_id' => ['nullable', 'uuid', Rule::exists('ai_tutor_conversations', 'id')->where('tenant_id', $tenant->id)->where('student_id', $user->student->id)],
        ]);

        $result = $rag->ask(
            $user->student,
            $validated['subject_id'],
            $validated['question'],
            $validated['conversation_id'] ?? null
        );

        return redirect()->route('tenant.portal.student.ai-tutor', [
            'conversation_id' => $result['conversation']->id,
        ]);
    }
}
