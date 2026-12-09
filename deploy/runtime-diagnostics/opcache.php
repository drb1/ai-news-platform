<?php
// Only the opt-in, container-loopback Apache listener may execute this probe.
if(($_SERVER['SERVER_ADDR']??'')!=='127.0.0.1'||($_SERVER['REMOTE_ADDR']??'')!=='127.0.0.1'||(int)($_SERVER['SERVER_PORT']??0)!==18081||($_SERVER['REQUEST_METHOD']??'')!=='GET'){
 http_response_code(404);exit;
}
header('Content-Type: application/json');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
$status=function_exists('opcache_get_status')?opcache_get_status(false):false;
$stats=$status['opcache_statistics']??[];
$memory=$status['memory_usage']??[];
$report=[
 'sapi'=>PHP_SAPI,'opcache_enabled'=>(bool)($status['opcache_enabled']??false),
 'configured_memory_mib'=>(int)ini_get('opcache.memory_consumption'),
 'configured_max_files'=>(int)ini_get('opcache.max_accelerated_files'),
 'validate_timestamps'=>(bool)ini_get('opcache.validate_timestamps'),
 'used_bytes'=>$memory['used_memory']??null,'free_bytes'=>$memory['free_memory']??null,
 'wasted_bytes'=>$memory['wasted_memory']??null,'cache_full'=>$status['cache_full']??null,
 'cached_scripts'=>$stats['num_cached_scripts']??null,'cached_keys'=>$stats['num_cached_keys']??null,
 'max_cached_keys'=>$stats['max_cached_keys']??null,'hits'=>$stats['hits']??null,'misses'=>$stats['misses']??null,
 'hit_rate'=>$stats['opcache_hit_rate']??null,'oom_restarts'=>$stats['oom_restarts']??null,
 'hash_restarts'=>$stats['hash_restarts']??null,'manual_restarts'=>$stats['manual_restarts']??null,
];
echo json_encode($report,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),PHP_EOL;
