<?php
return [
 'registration_enabled'=>env('COMMERCIAL_REGISTRATION_ENABLED',false),
 'notifications_enabled'=>env('COMMERCIAL_NOTIFICATIONS_ENABLED',false),
 'non_vat_invoices_enabled'=>env('COMMERCIAL_NON_VAT_INVOICES_ENABLED',false),
 'legal_name'=>env('COMMERCIAL_LEGAL_NAME'),
 'legal_address'=>env('COMMERCIAL_LEGAL_ADDRESS'),
 'contact_email'=>env('COMMERCIAL_CONTACT_EMAIL'),
 'agreements_required'=>env('COMMERCIAL_AGREEMENTS_REQUIRED',false),
];
