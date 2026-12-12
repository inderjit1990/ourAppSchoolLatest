<?php

namespace App\Services\AI\Contracts;

interface LlmChatGatewayInterface
{
    /**
     * Generate a grounded chat completion response.
     *
     * @return array{content: string, tokens_used: int}
     */
    public function chat(string $systemPrompt, string $userPrompt): array;
}
