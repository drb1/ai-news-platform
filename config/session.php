<?php
return [
 'driver'=>env('SESSION_DRIVER','database'),
 'lifetime'=>(int)env('SESSION_LIFETIME',90),
 'expire_on_close'=>env('SESSION_EXPIRE_ON_CLOSE',false),
 'encrypt'=>env('SESSION_ENCRYPT',false),
 'files'=>storage_path('framework/sessions'),
 'connection'=>env('SESSION_CONNECTION'),
 'table'=>env('SESSION_TABLE','sessions'),
 'store'=>env('SESSION_STORE'),
 'lottery'=>[2,100],
 // New cookie namespace intentionally expires legacy browser sessions on rollout.
 // Host-only prevents a sibling publisher from receiving a shared session cookie.
 'cookie'=>(env('APP_ENV')==='production'||env('FORCE_HTTPS',false)||env('SESSION_SECURE_COOKIE',false)?'__Host-':'').'news_platform_session_v2',
 'path'=>'/',
 'domain'=>null,
 'secure'=>env('APP_ENV')==='production'||env('FORCE_HTTPS',false)||env('SESSION_SECURE_COOKIE',false),
 // Serialise requests for the same session ID, so in-flight requests cannot
 // write an authenticated session back after logout destroys it.
 'block'=>true,
 'block_lock_seconds'=>30,
 'block_wait_seconds'=>10,
 'http_only'=>true,
 'same_site'=>'lax',
 'partitioned'=>false,
 ];
