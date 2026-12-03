<?php
return [
 'demo_ai_enabled'=>env('DEMO_AI_ENABLED',true),
 'platform_host'=>env('PLATFORM_ADMIN_HOST','localhost'),
 'auto_comment_screening'=>env('AUTO_COMMENT_SCREENING',false),
 'semantic_enabled'=>env('SEMANTIC_SEARCH_ENABLED',false),
 'semantic_daily_limit'=>env('SEMANTIC_SEARCH_DAILY_LIMIT',100),
 'openai_key' => env('OPENAI_API_KEY'), 'openai_model' => env('OPENAI_MODEL','gpt-5-mini'),
 'speech_key' => env('AZURE_SPEECH_KEY'), 'speech_region' => env('AZURE_SPEECH_REGION','uksouth'),
 'speech_voice' => env('AZURE_SPEECH_VOICE','ne-NP-HemkalaNeural'),
];
