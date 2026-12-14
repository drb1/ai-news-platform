<?php

return [
    // Operator-supplied public address; never infer it from an HTTP Host header.
    // Keep disabled until host cutover orchestration and acceptance testing are complete.
    'cutover_enabled' => env('CUSTOM_DOMAIN_CUTOVER_ENABLED', false),
    'origin_ipv4' => env('CUSTOM_DOMAIN_ORIGIN_IPV4', ''),
];
