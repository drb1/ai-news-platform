<?php

return [
    // Operator-supplied public address; never infer it from an HTTP Host header.
    'origin_ipv4' => env('CUSTOM_DOMAIN_ORIGIN_IPV4', ''),
];
