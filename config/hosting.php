<?php
return ['hetzner_token'=>env('HOSTING_HETZNER_TOKEN'),'allow_provision'=>env('HOSTING_ALLOW_PROVISION',false),'stripe_secret'=>env('HOSTING_STRIPE_SECRET'),'stripe_webhook_secret'=>env('HOSTING_STRIPE_WEBHOOK_SECRET'),'stripe_test_enabled'=>env('HOSTING_STRIPE_TEST_ENABLED',false),'stripe_live_enabled'=>env('HOSTING_STRIPE_LIVE_ENABLED',false)];
