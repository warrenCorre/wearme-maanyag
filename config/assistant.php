<?php

return [
    'mode' => env('ASSISTANT_MODE', 'agentic'),
    'agentic_scope_audit' => true,
    'quick_answers' => env('ASSISTANT_QUICK_ANSWERS', true),
    'send_store_results_to_gemini' => env('ASSISTANT_SEND_STORE_RESULTS_TO_GEMINI', false),
    'share_product_details' => env('ASSISTANT_SHARE_PRODUCT_DETAILS', false),
    'store_sharing_reviewed' => env('ASSISTANT_STORE_SHARING_REVIEWED', false),
    'rag_embeddings' => env('ASSISTANT_RAG_EMBEDDINGS', false),
    'rag_min_score' => (float) env('ASSISTANT_RAG_MIN_SCORE', 0.55),
    'snapshot_unpaid_observation_window_minutes' => (int) env('ASSISTANT_SNAPSHOT_UNPAID_WINDOW_MINUTES', 35),
    'snapshot_lock_wait_seconds' => (int) env('ASSISTANT_SNAPSHOT_LOCK_WAIT_SECONDS', 10),
    'questions_per_minute' => (int) env('ASSISTANT_QUESTIONS_PER_MINUTE', 10),
    'questions_per_day' => (int) env('ASSISTANT_QUESTIONS_PER_DAY', 200),
    'conversation_retention_days' => (int) env('ASSISTANT_CONVERSATION_RETENTION_DAYS', 30),
];
