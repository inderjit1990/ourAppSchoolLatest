<?php

namespace App\Services\AI\Gateways;

use App\Services\AI\Contracts\EmbeddingGatewayInterface;
use App\Services\AI\Contracts\LlmChatGatewayInterface;
use Illuminate\Support\Facades\Http;

class OllamaGateway implements EmbeddingGatewayInterface, LlmChatGatewayInterface
{
    public function embed(string $text): array
    {
        $baseUrl = rtrim((string) env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'), '/');
        $response = Http::timeout(30)
            ->post("{$baseUrl}/api/embeddings", [
                'model' => 'nomic-embed-text',
                'prompt' => $text,
            ])
            ->throw();

        return $response->json('embedding', []);
    }

    public function chat(string $systemPrompt, string $userPrompt): array
    {
        $baseUrl = rtrim((string) env('OLLAMA_BASE_URL', 'http://127.0.0.1:11434'), '/');
        $response = Http::timeout(60)
            ->post("{$baseUrl}/api/chat", [
                'model' => 'llama3',
                'stream' => false,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ])
            ->throw();

        return [
            'content' => (string) $response->json('message.content', ''),
            'tokens_used' => (int) ($response->json('eval_count', 0) + $response->json('prompt_eval_count', 0)),
        ];
    }
}
