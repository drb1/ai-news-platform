<?php
return [
 'captcha_enabled'=>env('RECAPTCHA_ENABLED',!in_array(env('APP_ENV','production'),['local','testing'],true)),
 'captcha_site_key'=>env('RECAPTCHA_SITE_KEY'),
 'captcha_secret'=>env('RECAPTCHA_SECRET_KEY'),
 'captcha_score'=>env('RECAPTCHA_MIN_SCORE',0.5),
];