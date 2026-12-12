<?php

namespace App\Services\AI\Gateways;

use App\Services\AI\Contracts\EmbeddingGatewayInterface;
use App\Services\AI\Contracts\LlmChatGatewayInterface;
use Illuminate\Support\Facades\Http;

class OpenAiGateway implements EmbeddingGatewayInterface, LlmChatGatewayInterface
{
    public function embed(string $text): array
    {
        $apiKey = config('services.openai.key', env('OPENAI_API_KEY'));
        $response = Http::withToken($apiKey)
            ->timeout(30)
            ->post('https://api.openai.com/v1/embeddings', [
                'model' => 'text-embedding-3-small',
                'input' => $text,
            ])
            ->throw();

        return $response->json('data.0.embedding', []);
    }

    public function chat(string $systemPrompt, string $userPrompt): array
    {
        $apiKey = config('services.openai.key', env('OPENAI_API_KEY'));
        $response = Http::withToken($apiKey)
            ->timeout(45)
            ->post('https://api.openai.com/v1/chat/completions', [
                'model' => 'gpt-4o-mini',
                'temperature' => 0.2,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
            ])
            ->throw();

        return [
            'content' => (string) $response->json('choices.0.message.content', ''),
            'tokens_used' => (int) $response->json('usage.total_tokens', 0),
        ];
    }
}
