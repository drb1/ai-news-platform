<?php
return [
 'ai_daily_attempt_limit'=>env('AI_DAILY_ATTEMPT_LIMIT',50),
 'ai_daily_token_limit'=>env('AI_DAILY_TOKEN_LIMIT',250000),
 'ai_max_output_tokens'=>env('AI_MAX_OUTPUT_TOKENS',12000),
 'demo_ai_enabled'=>env('DEMO_AI_ENABLED',true),
 'platform_name'=>env('PLATFORM_NAME','AI News Platform'),
 'public_host'=>env('PLATFORM_PUBLIC_HOST',''),
 'publisher_base_domain'=>env('PUBLISHER_BASE_DOMAIN',''),
 'platform_host'=>env('PLATFORM_ADMIN_HOST','localhost'),
 'auto_comment_screening'=>env('AUTO_COMMENT_SCREENING',false),
 'vector_backend'=>env('VECTOR_BACKEND','local'),
 'semantic_enabled'=>env('SEMANTIC_SEARCH_ENABLED',false),
 'semantic_daily_limit'=>env('SEMANTIC_SEARCH_DAILY_LIMIT',100),
 'openai_key' => env('OPENAI_API_KEY'), 'openai_model' => env('OPENAI_MODEL','gpt-5-mini'),
 'speech_key' => env('AZURE_SPEECH_KEY'), 'speech_region' => env('AZURE_SPEECH_REGION','uksouth'),
 'speech_voice' => env('AZURE_SPEECH_VOICE','ne-NP-HemkalaNeural'),
];
