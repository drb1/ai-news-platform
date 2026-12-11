<?php
return [
 'subscription_lifecycle_enabled'=>env('BILLING_SUBSCRIPTION_LIFECYCLE_ENABLED',false),
 'subscription_grace_days'=>env('BILLING_SUBSCRIPTION_GRACE_DAYS',7),
 'subscription_reminder_days'=>env('BILLING_SUBSCRIPTION_REMINDER_DAYS','7,3,0'),
 'package_autopay_enabled'=>env('BILLING_PACKAGE_AUTOPAY_ENABLED',false),
 'package_renewal_enabled'=>env('BILLING_PACKAGE_RENEWAL_ENABLED',false),
 'gateway_settlement_enabled'=>env('BILLING_GATEWAY_SETTLEMENT_ENABLED',false),
 'package_live_enabled'=>env('BILLING_PACKAGE_LIVE_ENABLED',false),
 'gateway_live_enabled'=>env('BILLING_GATEWAY_LIVE_ENABLED',false),
 'test_enabled'=>env('BILLING_TEST_ENABLED',false),
 'stripe_secret'=>env('STRIPE_SECRET'),
 'webhook_secret'=>env('STRIPE_WEBHOOK_SECRET'),
 // Shared provider calls purchased with sandbox credits require explicit opt-in on a local/test instance.
 'allow_test_ai'=>env('BILLING_ALLOW_TEST_AI',false),
 'bundles'=>[
  'small'=>['currency'=>'GBP','amount_minor'=>500,'credits'=>100],
  'standard'=>['currency'=>'GBP','amount_minor'=>1000,'credits'=>220],
  'large'=>['currency'=>'GBP','amount_minor'=>2500,'credits'=>600],
 ],
 // Initial fixed operation prices, not provider token metering.
 'operation_units'=>['thumbnail'=>5,'editor'=>2,'summary'=>1,'translation'=>2,'audio'=>5,'audio_en'=>5,'categorise'=>1,'seo'=>1,'duplicate'=>1,'factcheck'=>2,'social'=>1,'embedding'=>1,'moderation'=>1],
];
