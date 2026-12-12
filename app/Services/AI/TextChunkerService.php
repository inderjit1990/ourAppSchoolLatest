<?php

namespace App\Services\AI;

use App\Models\LectureNote;
use Illuminate\Support\Facades\Storage;

class TextChunkerService
{
    public function extractNoteText(LectureNote $note): string
    {
        $note->loadMissing('attachments');

        $parts = [
            "Topic: {$note->topic_title}",
            'Date: ' . ($note->lecture_date?->format('Y-m-d') ?? ''),
            trim((string) $note->summary_markdown),
        ];

        if (! empty($note->homework_text)) {
            $parts[] = 'Homework: ' . trim((string) $note->homework_text);
        }

        foreach ($note->attachments as $attachment) {
            $ext = strtolower(pathinfo((string) ($attachment->original_name ?? ''), PATHINFO_EXTENSION));
            if (! in_array($ext, ['txt', 'md', 'pdf'], true)) {
                continue;
            }

            if (empty($attachment->file_path) || ! Storage::exists($attachment->file_path)) {
                continue;
            }

            $raw = Storage::get($attachment->file_path);
            if ($ext === 'pdf') {
                // Lightweight printable ASCII fallback extraction if no binary parser is installed
                $extracted = preg_replace('/[^\x20-\x7E\r\n]/', ' ', (string) $raw);
                $parts[] = trim((string) $extracted);
            } else {
                $parts[] = trim((string) $raw);
            }
        }

        return trim(implode("\n\n", array_filter($parts)));
    }

    /**
     * Split text into overlapping chunks (~500 words with 50-word overlap).
     *
     * @return array<int, array{content: string, token_count: int}>
     */
    public function chunkText(string $text, int $maxWords = 500, int $overlapWords = 50): array
    {
        $normalized = trim(preg_replace('/\s+/', ' ', $text) ?? '');
        if ($normalized === '') {
            return [];
        }

        $words = explode(' ', $normalized);
        $totalWords = count($words);
        $step = max(1, $maxWords - $overlapWords);
        $chunks = [];

        for ($offset = 0; $offset < $totalWords; $offset += $step) {
            $slice = array_slice($words, $offset, $maxWords);
            if (empty($slice)) {
                break;
            }

            $content = implode(' ', $slice);
            $chunks[] = [
                'content' => $content,
                'token_count' => (int) ceil(count($slice) * 1.3),
            ];

            if ($offset + $maxWords >= $totalWords) {
                break;
            }
        }

        return $chunks;
    }
}
