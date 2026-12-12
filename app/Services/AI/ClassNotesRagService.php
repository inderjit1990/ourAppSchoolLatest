<?php

namespace App\Services\AI;

use App\Models\AiTutorConversation;
use App\Models\AiTutorMessage;
use App\Models\NoteChunk;
use App\Models\Student;
use App\Services\AI\Contracts\EmbeddingGatewayInterface;
use App\Services\AI\Contracts\LlmChatGatewayInterface;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ClassNotesRagService
{
    public function __construct(
        protected EmbeddingGatewayInterface $embedder,
        protected LlmChatGatewayInterface $llm
    ) {
    }

    /**
     * Answer a student's question strictly grounded in their enrolled class's published lecture notes.
     *
     * @return array{conversation: AiTutorConversation, message: AiTutorMessage, citations: array<int, array<string, mixed>>}
     *
     * @throws AuthorizationException
     */
    public function ask(Student $student, string $subjectId, string $question, ?string $conversationId = null): array
    {
        $enrolledClassIds = $student->enrollments()
            ->where('tenant_id', $student->tenant_id)
            ->pluck('school_class_id')
            ->unique()
            ->values()
            ->all();

        if (empty($enrolledClassIds)) {
            throw new AuthorizationException('Student has no active or historical class enrollment.');
        }

        $queryVector = $this->embedder->embed($question);
        $topChunks = $this->retrieveTopChunks($student->tenant_id, $enrolledClassIds, $subjectId, $queryVector, 5);

        $citations = $topChunks->map(fn (array $item) => [
            'lecture_note_id' => $item['chunk']->lecture_note_id,
            'source_label' => $item['chunk']->source_label,
            'similarity' => round($item['similarity'], 4),
        ])->unique('lecture_note_id')->values()->all();

        if ($topChunks->isEmpty()) {
            $systemPrompt = 'NO_CONTEXT_AVAILABLE: Inform the student that no published class notes were found for this subject.';
        } else {
            $contextBlocks = $topChunks->map(fn (array $item) => "[Source: {$item['chunk']->source_label}]\n{$item['chunk']->content}")->implode("\n\n---\n\n");
            $systemPrompt = "You are a helpful school AI Tutor. Answer ONLY using the teacher's lecture notes provided below. Always cite the exact lecture date and topic.\n\n{$contextBlocks}";
        }

        $aiReply = $this->llm->chat($systemPrompt, $question);

        $conversation = $conversationId
            ? AiTutorConversation::where('tenant_id', $student->tenant_id)
                ->where('student_id', $student->id)
                ->findOrFail($conversationId)
            : AiTutorConversation::create([
                'tenant_id' => $student->tenant_id,
                'student_id' => $student->id,
                'subject_id' => $subjectId,
                'title' => mb_substr(trim($question), 0, 80),
            ]);

        AiTutorMessage::create([
            'tenant_id' => $student->tenant_id,
            'conversation_id' => $conversation->id,
            'role' => 'user',
            'content' => $question,
            'citations' => [],
            'tokens_used' => 0,
        ]);

        $assistantMessage = AiTutorMessage::create([
            'tenant_id' => $student->tenant_id,
            'conversation_id' => $conversation->id,
            'role' => 'assistant',
            'content' => $aiReply['content'],
            'citations' => $citations,
            'tokens_used' => $aiReply['tokens_used'],
        ]);

        return [
            'conversation' => $conversation,
            'message' => $assistantMessage,
            'citations' => $citations,
        ];
    }

    /**
     * Driver-aware similarity search: pgvector <=> on PostgreSQL, PHP cosine similarity on MySQL/SQLite.
     *
     * @param  array<int, string>  $classIds
     * @param  array<int, float>  $queryVector
     * @return Collection<int, array{chunk: NoteChunk, similarity: float}>
     */
    protected function retrieveTopChunks(
        string $tenantId,
        array $classIds,
        string $subjectId,
        array $queryVector,
        int $limit = 5
    ): Collection {
        if (DB::getDriverName() === 'pgsql' && count($queryVector) === 1536) {
            $pgVector = '[' . implode(',', $queryVector) . ']';
            $placeholders = implode(',', array_fill(0, count($classIds), '?'));
            $bindings = array_merge([$pgVector, $tenantId, $subjectId], $classIds, [$pgVector, $limit]);

            $rows = DB::select(
                "SELECT id, (1 - (embedding <=> ?::vector)) AS similarity
                 FROM note_chunks
                 WHERE tenant_id = ? AND subject_id = ? AND school_class_id IN ({$placeholders}) AND embedding IS NOT NULL
                 ORDER BY embedding <=> ?::vector
                 LIMIT ?",
                $bindings
            );

            $chunksById = NoteChunk::whereIn('id', collect($rows)->pluck('id'))->get()->keyBy('id');

            return collect($rows)
                ->filter(fn ($r) => $chunksById->has($r->id))
                ->map(fn ($r) => [
                    'chunk' => $chunksById->get($r->id),
                    'similarity' => (float) $r->similarity,
                ]);
        }

        // MySQL / SQLite: fetch tenant+class+subject scoped chunks and compute cosine similarity in PHP
        $chunks = NoteChunk::where('tenant_id', $tenantId)
            ->where('subject_id', $subjectId)
            ->whereIn('school_class_id', $classIds)
            ->get();

        return $chunks->map(function (NoteChunk $chunk) use ($queryVector) {
            $vec = (array) ($chunk->embedding_json ?? []);
            $similarity = $this->cosineSimilarity($queryVector, $vec);

            return [
                'chunk' => $chunk,
                'similarity' => $similarity,
            ];
        })->sortByDesc('similarity')->take($limit)->values();
    }

    /**
     * @param  array<int, float>  $a
     * @param  array<int, float>  $b
     */
    protected function cosineSimilarity(array $a, array $b): float
    {
        $len = min(count($a), count($b));
        if ($len === 0) {
            return 0.0;
        }

        $dot = 0.0;
        $normA = 0.0;
        $normB = 0.0;

        for ($i = 0; $i < $len; $i++) {
            $va = (float) $a[$i];
            $vb = (float) $b[$i];
            $dot += $va * $vb;
            $normA += $va * $va;
            $normB += $vb * $vb;
        }

        if ($normA <= 0 || $normB <= 0) {
            return 0.0;
        }

        return $dot / (sqrt($normA) * sqrt($normB));
    }
}
