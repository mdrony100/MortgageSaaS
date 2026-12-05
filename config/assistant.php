<?php

return [
    // File assistant: answers questions about one open loan file only. Uses the same OpenAI key as bank extraction.
    'enabled' => (bool) env('FILE_ASSISTANT_ENABLED', true),
    'model' => env('FILE_ASSISTANT_MODEL'), // falls back to bank.openai.model, then gpt-4.1
    'max_output_tokens' => (int) env('FILE_ASSISTANT_MAX_OUTPUT_TOKENS', 1200),
    'timeout' => 60,
    'history_turns' => 20,
    'max_context_chars' => 150000,
    'per_user_hour' => (int) env('FILE_ASSISTANT_PER_USER_HOUR', 20),
    'per_org_day' => (int) env('FILE_ASSISTANT_PER_ORG_DAY', 100),
];
