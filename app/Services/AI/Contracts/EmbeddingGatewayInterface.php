<?php

namespace App\Services\AI\Contracts;

interface EmbeddingGatewayInterface
{
    /**
     * Generate a numeric embedding vector for the given text.
     *
     * @return array<int, float>
     */
    public function embed(string $text): array;
}
