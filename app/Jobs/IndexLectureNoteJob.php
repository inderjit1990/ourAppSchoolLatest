<?php

namespace App\Jobs;

use App\Models\LectureNote;
use App\Models\NoteChunk;
use App\Services\AI\Contracts\EmbeddingGatewayInterface;
use App\Services\AI\TextChunkerService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

class IndexLectureNoteJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public LectureNote $lectureNote)
    {
    }

    public function handle(TextChunkerService $chunker, EmbeddingGatewayInterface $embedder): void
    {
        $note = $this->lectureNote->fresh(['attachments', 'subject']);
        if (! $note) {
            return;
        }

        NoteChunk::where('tenant_id', $note->tenant_id)
            ->where('lecture_note_id', $note->id)
            ->delete();

        if (! $note->is_published) {
            return;
        }

        $fullText = $chunker->extractNoteText($note);
        $chunks = $chunker->chunkText($fullText, 500, 50);

        $sourceLabel = trim(($note->lecture_date?->format('d M Y') ?? '') . ' - ' . $note->topic_title);
        $isPgsql = DB::getDriverName() === 'pgsql';

        foreach ($chunks as $idx => $chunkData) {
            $vector = $embedder->embed($chunkData['content']);

            $chunk = NoteChunk::create([
                'tenant_id' => $note->tenant_id,
                'lecture_note_id' => $note->id,
                'school_class_id' => $note->school_class_id,
                'subject_id' => $note->subject_id,
                'chunk_index' => $idx,
                'source_label' => $sourceLabel,
                'content' => $chunkData['content'],
                'token_count' => $chunkData['token_count'],
                'embedding_json' => $vector,
            ]);

            if ($isPgsql && count($vector) === 1536) {
                $pgVector = '[' . implode(',', $vector) . ']';
                DB::statement('UPDATE note_chunks SET embedding = ?::vector WHERE id = ?', [$pgVector, $chunk->id]);
            }
        }
    }
}
