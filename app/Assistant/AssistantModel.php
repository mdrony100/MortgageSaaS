<?php

namespace App\Assistant;

interface AssistantModel
{
    /**
     * @param  array  $context  Compact pack for exactly one loan file.
     * @param  array  $history  Earlier turns: [['role' => 'user'|'assistant', 'content' => string], ...]
     * @return array{answer: string, in_scope: bool, citations: array<int, array{document: string, location: string}>, usage: array}
     */
    public function answer(array $context, array $history, string $question): array;
}
