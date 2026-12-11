<?php
return [
 'signup_alert_email'=>env('COMMERCIAL_SIGNUP_ALERT_EMAIL'),
 'telegram_enabled'=>env('COMMERCIAL_TELEGRAM_ENABLED',false),
 'telegram_bot_token'=>env('COMMERCIAL_TELEGRAM_BOT_TOKEN'),
 'telegram_chat_id'=>env('COMMERCIAL_TELEGRAM_CHAT_ID'),
 'telegram_daily_limit'=>(int)env('COMMERCIAL_TELEGRAM_DAILY_LIMIT',100),
 'self_service_enabled'=>env('COMMERCIAL_SELF_SERVICE_ENABLED',false),
 'self_service_wildcard_ready'=>env('COMMERCIAL_SELF_SERVICE_WILDCARD_READY',false),
 'registration_enabled'=>env('COMMERCIAL_REGISTRATION_ENABLED',false),
 'notifications_enabled'=>env('COMMERCIAL_NOTIFICATIONS_ENABLED',false),
 'non_vat_invoices_enabled'=>env('COMMERCIAL_NON_VAT_INVOICES_ENABLED',false),
 'legal_name'=>env('COMMERCIAL_LEGAL_NAME'),
 'legal_address'=>env('COMMERCIAL_LEGAL_ADDRESS'),
 'contact_email'=>env('COMMERCIAL_CONTACT_EMAIL'),
 'agreements_required'=>env('COMMERCIAL_AGREEMENTS_REQUIRED',false),
];
