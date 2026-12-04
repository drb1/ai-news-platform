<?php
// Standalone connector smoke: isolate WordPress stubs from Laravel feature tests.
define('ABSPATH',__DIR__);
$options=[];$scheduled=null;$responses=[];$requests=[];
function add_action(...$args){}
function register_deactivation_hook(...$args){}
function get_option($k,$default=false){return $GLOBALS['options'][$k]??$default;}
function update_option($k,$v,$autoload=false){$GLOBALS['options'][$k]=$v;return true;}
function add_option($k,$v,...$args){if(array_key_exists($k,$GLOBALS['options']))return false;$GLOBALS['options'][$k]=$v;return true;}
function delete_option($k){unset($GLOBALS['options'][$k]);}
function wp_clear_scheduled_hook($event){$GLOBALS['scheduled']=null;}
function wp_next_scheduled($event){return $GLOBALS['scheduled']??false;}
function wp_schedule_single_event($time,$event){$GLOBALS['scheduled']=$time;return true;}
function wp_salt($type){return 'connector-test-only-salt';}
function wp_parse_url($s){return parse_url($s);}
function wp_http_validate_url($s){return $s;}
function wp_json_encode($v,$flags=0){return json_encode($v,$flags);}
function wp_safe_remote_post($url,$args){$GLOBALS['requests'][]=json_decode($args['body'],true);if(!$GLOBALS['responses'])throw new RuntimeException('Unexpected request');return array_shift($GLOBALS['responses']);}
function is_wp_error($v){return false;}
function wp_remote_retrieve_response_code($v){return $v['code'];}
function wp_remote_retrieve_body($v){return json_encode($v['body']);}
function wp_remote_retrieve_header($v,$key){return $v['headers'][$key]??'';}
function home_url($path){return 'https://old.example/';}
function check($ok,$message){if(!$ok)throw new RuntimeException($message);}
require __DIR__.'/../../integrations/wordpress/news-platform-migration/news-platform-migration.php';
$encrypt=new ReflectionMethod(News_Platform_Migration::class,'encrypt');
$step=new ReflectionMethod(News_Platform_Migration::class,'step');
$options['news_platform_migration_connection']=['endpoint'=>'https://target.example/migration/wordpress/receive','token'=>$encrypt->invoke(null,'1.'.str_repeat('a',64))];
$options['news_platform_migration_running']=true;
$base=['source_url'=>'https://old.example/','total'=>2,'audited'=>2,'through'=>2,'audit_cursor'=>2,'import_cursor'=>0,'processed'=>0];
$responses[]=['code'=>200,'body'=>['status'=>'awaiting_approval']+$base];
$s=$step->invoke(null);
check($s['status']==='awaiting_approval'&&$options['news_platform_migration_running']===true,'Approval must not stop connector');
check(count($requests)===1&&$requests[0]['op']==='status','Waiting must not send articles before approval');
$responses[]=['code'=>200,'body'=>['status'=>'awaiting_approval']+$base];
News_Platform_Migration::cron();
check(count($requests)===2&&$scheduled!==null,'Waiting cron must schedule another poll without spinning');
$responses[]=['code'=>429,'body'=>['message'=>'Rate limited'],'headers'=>['retry-after'=>'90']];
$s=$step->invoke(null);
check($s['status']==='retrying'&&$s['retry_after']===90&&$options['news_platform_migration_running'],'Rate limit must preserve runner');
$responses[]=['code'=>409,'body'=>['message'=>'Transfer busy; retry.']];
check($step->invoke(null)['status']==='retrying','Lock conflict must be retried');
$responses[]=['code'=>200,'body'=>['status'=>'completed']+$base];
check($step->invoke(null)['status']==='completed'&&!$options['news_platform_migration_running']&&$scheduled===null,'Completion must stop runner');
$options['news_platform_migration_running']=true;
$responses[]=['code'=>409,'body'=>['message'=>'Source content or media changed after preflight; create a new transfer.']];
check($step->invoke(null)['status']==='paused'&&!$options['news_platform_migration_running'],'Integrity errors must pause, not bypass preflight');
echo "Connector approval and retry checks passed.\n";
