<?php

return [
    'openai' => [
        'api_key' => env('OPENAI_API_KEY'),
        'vision_model' => env('OPENAI_VISION_MODEL', 'gpt-4o-mini'),
        'embedding_model' => env('OPENAI_EMBEDDING_MODEL', 'text-embedding-3-small'),
        'embedding_dimension' => (int) env('OPENAI_EMBEDDING_DIMENSION', 1536),
    ],

    'max_tokens_vision' => (int) env('OPENAI_VISION_MAX_TOKENS', 300),
];
