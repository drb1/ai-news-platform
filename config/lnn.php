<?php
return [
 'demo_ai_enabled'=>env('DEMO_AI_ENABLED',true),
 'platform_host'=>env('PLATFORM_ADMIN_HOST','localhost'),
 'openai_key' => env('OPENAI_API_KEY'), 'openai_model' => env('OPENAI_MODEL','gpt-5-mini'),
 'speech_key' => env('AZURE_SPEECH_KEY'), 'speech_region' => env('AZURE_SPEECH_REGION','uksouth'),
 'speech_voice' => env('AZURE_SPEECH_VOICE','ne-NP-HemkalaNeural'),
];
