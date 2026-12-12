<?php

namespace App\Services\AI\Gateways;

use App\Services\AI\Contracts\EmbeddingGatewayInterface;
use App\Services\AI\Contracts\LlmChatGatewayInterface;

class FakeAiGateway implements EmbeddingGatewayInterface, LlmChatGatewayInterface
{
    /**
     * Generate a deterministic 32-dimension normalized bag-of-words hash vector.
     *
     * @return array<int, float>
     */
    public function embed(string $text): array
    {
        $dims = 32;
        $vec = array_fill(0, $dims, 0.0);
        $words = preg_split('/[^a-z0-9]+/i', strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            if (strlen($word) < 3) {
                continue;
            }
            $bucket = abs(crc32($word)) % $dims;
            $vec[$bucket] += 1.0;
        }

        $norm = sqrt(array_sum(array_map(fn ($v) => $v * $v, $vec)));
        if ($norm > 0) {
            $vec = array_map(fn ($v) => round($v / $norm, 6), $vec);
        } else {
            $vec[0] = 1.0;
        }

        return $vec;
    }

    public function chat(string $systemPrompt, string $userPrompt): array
    {
        if (str_contains($systemPrompt, 'NO_CONTEXT_AVAILABLE')) {
            return [
                'content' => "I couldn't find any published class notes for this subject/class to answer your question.",
                'tokens_used' => 24,
            ];
        }

        // Extract first source line from injected context for grounded test verification
        preg_match('/\[Source: ([^\]]+)\]\s*(.+)/s', $systemPrompt, $matches);
        $source = $matches[1] ?? 'Class Notes';
        $snippet = isset($matches[2]) ? trim(substr(preg_replace('/\s+/', ' ', $matches[2]), 0, 220)) : '';

        return [
            'content' => "Based on your teacher's notes ({$source}): {$snippet}",
            'tokens_used' => 64,
        ];
    }
}
