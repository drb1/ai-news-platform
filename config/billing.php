<?php
return [
 'recurring_enabled'=>env('BILLING_RECURRING_ENABLED',false),
 'live_enabled'=>env('BILLING_LIVE_ENABLED',false),
 'gateway_bundles'=>['small'=>['amount_minor'=>1000],'standard'=>['amount_minor'=>2500],'large'=>['amount_minor'=>5000]],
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
