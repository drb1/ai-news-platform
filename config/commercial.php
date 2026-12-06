<?php
return [
 'registration_enabled'=>env('COMMERCIAL_REGISTRATION_ENABLED',false),
 'notifications_enabled'=>env('COMMERCIAL_NOTIFICATIONS_ENABLED',false),
 'legal_name'=>env('COMMERCIAL_LEGAL_NAME'),
 'legal_address'=>env('COMMERCIAL_LEGAL_ADDRESS'),
 'contact_email'=>env('COMMERCIAL_CONTACT_EMAIL'),
 'agreements_required'=>env('COMMERCIAL_AGREEMENTS_REQUIRED',false),
];
