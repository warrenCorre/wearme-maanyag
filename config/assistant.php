<?php

return [
    'mode' => env('ASSISTANT_MODE', 'agentic'),
    'agentic_scope_audit' => true,
    'send_store_results_to_gemini' => env('ASSISTANT_SEND_STORE_RESULTS_TO_GEMINI', false),
    'store_sharing_reviewed' => env('ASSISTANT_STORE_SHARING_REVIEWED', false),
    'rag_embeddings' => env('ASSISTANT_RAG_EMBEDDINGS', false),
    'rag_min_score' => (float) env('ASSISTANT_RAG_MIN_SCORE', 0.55),
];
