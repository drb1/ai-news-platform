<?php
/**
 * Plugin Name: News Platform Migration
 * Description: Push public WordPress articles and referenced local media to a publisher's News Platform migration wizard.
 * Version: 1.2.0
 * Requires at least: 6.2
 * Requires PHP: 8.0
 * License: GPL-2.0-or-later
 */
defined('ABSPATH') || exit;

final class News_Platform_Migration_Retry extends RuntimeException {
 public function __construct(string $message,public int $delay=30){parent::__construct($message);}
}
final class News_Platform_Migration {
 private const SETTINGS='news_platform_migration_connection';
 private const RUN='news_platform_migration_running';
 private const LOCK='news_platform_migration_lock';
 private const LAST='news_platform_migration_status';
 private const EVENT='news_platform_migration_tick';
 public static function boot():void{
  add_action('admin_menu',function(){add_management_page('News Platform Migration','News Platform Migration','manage_options','news-platform-migration',[self::class,'page']);});
  add_action('admin_post_news_platform_migration_save',[self::class,'save']);
  add_action('wp_ajax_news_platform_migration_step',[self::class,'ajax']);
  add_action(self::EVENT,[self::class,'cron']);
  register_deactivation_hook(__FILE__,[self::class,'deactivate']);
 }
 private static function put(string $key,mixed $value):void{update_option($key,$value,false);}
 private static function encrypt(string $secret):string{
  if(!function_exists('openssl_encrypt'))throw new RuntimeException('OpenSSL is required to store the transfer token.');
  $iv=random_bytes(12);$tag='';$cipher=openssl_encrypt($secret,'aes-256-gcm',hash('sha256',wp_salt('auth'),true),OPENSSL_RAW_DATA,$iv,$tag);
  if(!is_string($cipher))throw new RuntimeException('Token encryption failed.');
  return base64_encode($iv.$tag.$cipher);
 }
 private static function decrypt(string $stored):string{
  if(!function_exists('openssl_decrypt'))throw new RuntimeException('OpenSSL is required.');
  $raw=base64_decode($stored,true);
  if(!is_string($raw)||strlen($raw)<29)throw new RuntimeException('Re-enter the transfer token.');
  $token=openssl_decrypt(substr($raw,28),'aes-256-gcm',hash('sha256',wp_salt('auth'),true),OPENSSL_RAW_DATA,substr($raw,0,12),substr($raw,12,16));
  if(!is_string($token))throw new RuntimeException('Token cannot be decrypted; re-enter it.');
  return $token;
 }
 private static function endpoint(string $url):string{
  $url=trim($url);$parts=wp_parse_url($url);
  if(!is_array($parts)||($parts['scheme']??'')!=='https'||empty($parts['host'])||($parts['path']??'')!=='/migration/wordpress/receive'||isset($parts['user'])||isset($parts['pass'])||isset($parts['query'])||isset($parts['fragment'])||!wp_http_validate_url($url))throw new RuntimeException('Enter the exact public HTTPS receiver URL shown in the publisher wizard.');
  return $url;
 }
 public static function deactivate():void{self::put(self::RUN,false);wp_clear_scheduled_hook(self::EVENT);}
 public static function save():void{
  if(!current_user_can('manage_options'))wp_die('Permission denied.',403);
  check_admin_referer('news_platform_migration_save');
  try{
   self::deactivate();
   if(isset($_POST['disconnect'])){delete_option(self::SETTINGS);delete_option(self::LAST);}
   else{
    $url=self::endpoint((string)wp_unslash($_POST['endpoint']??''));
    $token=trim((string)wp_unslash($_POST['token']??''));
    $old=get_option(self::SETTINGS,[]);
    if($token===''){
     if(($old['endpoint']??'')!==$url||empty($old['token']))throw new RuntimeException('A token is required for a new receiver.');
     $encrypted=$old['token'];
    }else{
     if(!preg_match('/^[1-9][0-9]{0,17}\.[a-f0-9]{64}$/D',$token))throw new RuntimeException('Invalid transfer token format.');
     $encrypted=self::encrypt($token);
    }
    self::put(self::SETTINGS,['endpoint'=>$url,'token'=>$encrypted]);delete_option(self::LAST);
   }
   wp_safe_redirect(admin_url('tools.php?page=news-platform-migration&saved=1'));exit;
  }catch(Throwable $e){wp_die(esc_html($e->getMessage()),'Migration connection',['response'=>400]);}
 }
 private static function call(array $data):array{
  $cfg=get_option(self::SETTINGS,[]);
  if(empty($cfg['endpoint'])||empty($cfg['token']))throw new RuntimeException('Save the receiver URL and transfer token first.');
  $url=self::endpoint($cfg['endpoint']);$token=self::decrypt($cfg['token']);
  $body=wp_json_encode($data,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
  if(!is_string($body)||strlen($body)>20*1024*1024)throw new RuntimeException('Article transfer exceeds the request limit; review this record with the migration operator.');
  // Safe HTTP API blocks private destinations, verifies TLS, and never follows redirects carrying credentials.
  $response=wp_safe_remote_post($url,['headers'=>['Authorization'=>'Bearer '.$token,'Content-Type'=>'application/json','Accept'=>'application/json'],'body'=>$body,'timeout'=>45,'redirection'=>0,'sslverify'=>true,'limit_response_size'=>262144]);
  if(is_wp_error($response))throw new News_Platform_Migration_Retry('Could not reach the migration receiver. Retrying safely.',30);
  $code=wp_remote_retrieve_response_code($response);$result=json_decode(wp_remote_retrieve_body($response),true);
  if($code!==200||!is_array($result)||!isset($result['status'])){
   $message=is_array($result)&&is_string($result['message']??null)?mb_substr(strip_tags($result['message']),0,300):'Receiver returned HTTP '.$code.'.';
   if(in_array($code,[429,408,502,503,504],true)||($code===409&&$message==='Transfer busy; retry.')){
    $delay=max(15,min(300,(int)wp_remote_retrieve_header($response,'retry-after')?:30));throw new News_Platform_Migration_Retry($message,$delay);
   }
   throw new RuntimeException($message);
  }
  return $result;
 }
 private static function manifest(?int $through=null):array{
  global $wpdb;
  if($through===null){
   $through=(int)$wpdb->get_var("SELECT MAX(ID) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish' AND post_password=''");
  }
  $count=(int)$wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish' AND post_password='' AND ID<=%d",$through));
  if($wpdb->last_error)throw new RuntimeException('Source database query failed.');
  return ['source_url'=>home_url('/'),'through'=>$through,'total'=>$count];
 }
 private static function next(int $cursor,int $through):int{
  global $wpdb;
  $id=(int)$wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type='post' AND post_status='publish' AND post_password='' AND ID>%d AND ID<=%d ORDER BY ID LIMIT 1",$cursor,$through));
  if($wpdb->last_error)throw new RuntimeException('Source database query failed.');
  return $id;
 }
 /** Only explicitly referenced supported files under this site's actual uploads directory. */
 private static function path(string $url,array $uploads):?string{
  if($url==='')return null;
  if(preg_match('~^https?://([0-9]{4}/(?:0[1-9]|1[0-2])/[^?#]+)$~iD',$url,$m))$url=$m[1];
  elseif(str_contains($url,'://')){
   $parsed=wp_parse_url($url);$source=wp_parse_url(home_url('/'));$base=wp_parse_url($uploads['baseurl']);
   if(!is_array($parsed)||!in_array(strtolower((string)($parsed['host']??'')),array_filter([strtolower((string)($source['host']??'')),strtolower((string)($base['host']??''))]),true))return null;
   $raw=$parsed['path']??'';$marker='/wp-content/uploads/';$at=strpos($raw,$marker);
   if($at===false)return null;
   $url=substr($raw,$at+strlen($marker));
  }
  $path=ltrim(rawurldecode($url),'/');
  if(strlen($path)>500||preg_match('/[\x00-\x1f\\\\]/',$path)||preg_match('~(?:^|/)\.\.?(?:/|$)~',$path)||!preg_match('~\.(?:jpe?g|png|webp|gif|bmp)$~iD',$path))return null;
  return $path;
 }
 private static function article(int $id,bool $includeMedia=true):array{
  global $wpdb;
  $p=get_post($id,ARRAY_A,'raw');
  if(!$p||$p['post_type']!=='post'||$p['post_status']!=='publish'||$p['post_password']!=='')throw new RuntimeException('Source post changed during transfer.');
  $row=['ID'=>$id];
  foreach(['post_title','post_content','post_excerpt','post_name','post_type','post_status','post_password','post_date_gmt','post_modified_gmt','guid'] as $key)$row[$key]=(string)$p[$key];
  $row['author']=(string)get_the_author_meta('display_name',(int)$p['post_author']);
  $row['legacy_permalink']=(string)get_permalink($id);
  if(function_exists('pll_get_post_language'))$row['language']=(string)pll_get_post_language($id,'slug');
  $row['metadata']=[];
  foreach(['_thumbnail_id','_yoast_wpseo_title','_yoast_wpseo_metadesc','_yoast_wpseo_primary_category','_yoast_wpseo_focuskw','post_views_count','views','image_credit','photo_credit','youtube_id','video_url'] as $key){
   $value=get_post_meta($id,$key,true);if(is_scalar($value)&&(string)$value!=='')$row['metadata'][]=['key'=>$key,'value'=>(string)$value];
  }
  $row['categories_and_tags']=[];
  foreach(['category','post_tag'] as $taxonomy){
   $terms=wp_get_object_terms($id,$taxonomy,['orderby'=>'term_id','order'=>'ASC']);
   if(is_wp_error($terms))throw new RuntimeException('Cannot read source terms.');
   foreach($terms as $term)$row['categories_and_tags'][]=['id'=>(int)$term->term_id,'name'=>$term->name,'slug'=>$term->slug,'taxonomy'=>$taxonomy,'parent'=>(int)$term->parent];
  }
  // No emails, IP addresses, logins, password hashes, options or private plugin metadata.
  $comments=$wpdb->get_results($wpdb->prepare("SELECT comment_ID,comment_parent,comment_author,comment_content,comment_date_gmt FROM {$wpdb->comments} WHERE comment_post_ID=%d AND comment_approved='1' AND comment_type IN ('','comment') ORDER BY comment_ID LIMIT 5001",$id),ARRAY_A);
  if($wpdb->last_error)throw new RuntimeException('Cannot read approved comments.');
  $row['comments']=[];foreach($comments as $c)$row['comments'][]=['id'=>(int)$c['comment_ID'],'parent'=>(int)$c['comment_parent'],'author'=>$c['comment_author'],'content'=>$c['comment_content'],'date'=>$c['comment_date_gmt']];
  $thumb=(int)get_post_thumbnail_id($id);
  $row['featured_image']=$thumb?(string)wp_get_attachment_url($thumb):null;
  $attached=$thumb?get_post_meta($thumb,'_wp_attached_file',true):null;
  $row['featured_image_path']=is_string($attached)&&$attached!==''?$attached:null;
  if(!$includeMedia)return ['op'=>'article','article'=>$row,'media'=>[]];
  $uploads=wp_get_upload_dir();$root=realpath($uploads['basedir']);$paths=[];
  if($row['featured_image_path']||$row['featured_image']){
   $path=self::path((string)($row['featured_image_path']?:$row['featured_image']),$uploads);if($path)$paths[$path]=true;
  }
  $html=new WP_HTML_Tag_Processor($row['post_content']);
  while($html->next_tag('IMG')){
   $src=$html->get_attribute('src');if(!is_string($src))continue;
   $path=self::path($src,$uploads);if($path)$paths[$path]=true;
  }
  // Deterministic order ensures the second pass can detect any change.
  $media=[];$bytes=0;
  foreach(array_keys($paths) as $path){
   if(!$root||count($media)>=200)break;
   $file=realpath($root.DIRECTORY_SEPARATOR.$path);
   if(!$file||!str_starts_with($file,$root.DIRECTORY_SEPARATOR)||!is_file($file)||!is_readable($file))continue;
   $size=filesize($file);
   if(!$size||$size>10*1024*1024||$bytes+$size>12*1024*1024)continue;
   $image=@getimagesize($file);
   if(!$image||$image[0]<1||$image[1]<1||$image[0]>12000||$image[1]>12000||$image[0]*$image[1]>30000000||!in_array($image[2],[IMAGETYPE_JPEG,IMAGETYPE_PNG,IMAGETYPE_WEBP,IMAGETYPE_GIF,IMAGETYPE_BMP],true))continue;
   $data=file_get_contents($file);if(!is_string($data)||strlen($data)!==$size)continue;
   $media[]=['path'=>$path,'data'=>base64_encode($data)];$bytes+=$size;unset($data);
  }
  return ['op'=>'article','article'=>$row,'media'=>$media];
 }
 private static function schedule(int $delay=60):void{
  if(get_option(self::RUN,false)&&!wp_next_scheduled(self::EVENT))wp_schedule_single_event(time()+max(60,$delay),self::EVENT);
 }
 private static function step():array{
  // An interrupted request can be retried after the short local lock expires.
  $lock=time().':'.bin2hex(random_bytes(8));
  if(!add_option(self::LOCK,$lock,'','no')){
   $old=(string)get_option(self::LOCK,'');
   if((int)explode(':',$old,2)[0]>=time()-180)return ['status'=>'busy'];
   delete_option(self::LOCK);if(!add_option(self::LOCK,$lock,'','no'))return ['status'=>'busy'];
  }
  try{
   $s=self::call(['op'=>'status']);
   if($s['status']==='created'){
    $m=self::manifest();if(!$m['total'])throw new RuntimeException('No eligible public WordPress posts found.');
    $s=self::call(['op'=>'begin','incremental_protocol'=>1]+$m);
   }
   if(in_array($s['status'],['preflight','importing'],true)){
    if($s['source_url']!==home_url('/'))throw new RuntimeException('Source URL changed. Reconnect with a new transfer.');
    $cursor=(int)($s['status']==='preflight'?$s['audit_cursor']:$s['import_cursor']);$through=(int)$s['through'];
    $id=self::next($cursor,$through);
    if($id)$s=self::call(self::article($id,$id>(int)($s['incremental_baseline']??0)));
    else{
     if(self::manifest($through)['total']!==(int)$s['total'])throw new RuntimeException('Source post count changed; create a new transfer.');
     $s=self::call(['op'=>'finish']);
    }
   }
   // Approval is a waiting phase, not a terminal state.
   if(!in_array($s['status'],['preflight','awaiting_approval','importing','created'],true))self::deactivate();
   if($s['status']==='awaiting_approval'){$s['message']='Preflight complete. Waiting for approval in the publisher CMS; import resumes automatically after approval.';$s['retry_after']=15;}
   self::put(self::LAST,$s);
   return $s;
  }catch(News_Platform_Migration_Retry $e){
   $s=['status'=>'retrying','message'=>mb_substr(strip_tags($e->getMessage()),0,300),'retry_after'=>$e->delay];self::put(self::LAST,$s);return $s;
  }catch(Throwable $e){
   self::deactivate();$s=['status'=>'paused','message'=>mb_substr(strip_tags($e->getMessage()),0,300)];self::put(self::LAST,$s);return $s;
  }finally{if(get_option(self::LOCK)===$lock)delete_option(self::LOCK);}
 }
 public static function cron():void{
  if(!get_option(self::RUN,false))return;
  $start=microtime(true);
  // Work in small steps; browser runner or real WP-Cron may continue independently.
  $delay=60;
  for($i=0;$i<5&&get_option(self::RUN,false)&&microtime(true)-$start<15;$i++){$s=self::step();$delay=max(60,(int)($s['retry_after']??60));if(in_array($s['status'],['busy','awaiting_approval','retrying'],true))break;}
  self::schedule($delay);
 }
 public static function ajax():void{
  if(!current_user_can('manage_options'))wp_send_json_error(['message'=>'Permission denied.'],403);
  check_ajax_referer('news_platform_migration_step','nonce');
  $mode=sanitize_key($_POST['mode']??'step');
  if($mode==='pause'){self::deactivate();wp_send_json_success(['status'=>'paused','message'=>'Paused locally. Server progress is retained.']);}
  if($mode==='start')self::put(self::RUN,true);
  if(!get_option(self::RUN,false))wp_send_json_success(['status'=>'paused','message'=>'Click Start / Resume to continue.']);
  $s=self::step();self::schedule((int)($s['retry_after']??60));wp_send_json_success($s);
 }
 public static function page():void{
  if(!current_user_can('manage_options'))return;
  $cfg=get_option(self::SETTINGS,[]);$last=get_option(self::LAST,[]);
  ?>
  <div class="wrap"><h1>News Platform Migration</h1>
   <p>Connect to your new publisher's migration wizard. Only public posts, approved comments and referenced local images are transferred. Your old site and database remain unchanged.</p>
   <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
    <input type="hidden" name="action" value="news_platform_migration_save">
    <?php wp_nonce_field('news_platform_migration_save'); ?>
    <table class="form-table"><tr><th><label for="npm-endpoint">Receiver URL</label></th><td><input id="npm-endpoint" type="url" class="regular-text" name="endpoint" value="<?php echo esc_attr($cfg['endpoint']??''); ?>" placeholder="https://publisher.example/migration/wordpress/receive" required></td></tr>
    <tr><th><label for="npm-token">Transfer token</label></th><td><input id="npm-token" type="password" class="regular-text" name="token" autocomplete="new-password" placeholder="<?php echo empty($cfg['token'])?'Paste the token':'Stored securely; leave blank to retain'; ?>"></td></tr></table>
    <p><button class="button button-primary">Save connection</button> <button class="button" name="disconnect" value="1" formnovalidate>Disconnect locally</button></p>
   </form>
   <hr><h2>Preflight and import</h2>
   <p>Start the preflight, review and approve it in the target publisher wizard. Incremental mode is selected in the receiving CMS: historical articles are checked without uploading their images again. The connector waits for approval and automatically starts importing when approved (keep this page open or enable working WP-Cron). If previously paused, click Start / Resume once. The import creates drafts. Keep the old site available and avoid editing historical articles during both passes. New posts beyond the starting ID can be transferred separately.</p>
   <p>Individual images up to 10 MiB, total media up to 12 MiB per article. Missing, unsupported or over-limit images are reported by the receiver. External images are not downloaded. Large archives can use browser-run mode or WP-Cron; if your host disables WP-Cron, keep this page open or configure real cron.</p>
   <p><button type="button" class="button button-primary" id="npm-start">Start / Resume</button> <button type="button" class="button" id="npm-pause">Pause</button></p>
   <pre id="npm-status" style="white-space:pre-wrap"><?php echo esc_html(wp_json_encode($last,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE)); ?></pre>
   <script>
   (()=>{const endpoint=<?php echo wp_json_encode(admin_url('admin-ajax.php')); ?>,nonce=<?php echo wp_json_encode(wp_create_nonce('news_platform_migration_step')); ?>;
   const out=document.getElementById('npm-status');let running=<?php echo get_option(self::RUN,false)?'true':'false'; ?>,busy=false,timer=null;
   const active=new Set(['preflight','awaiting_approval','importing','created','busy','retrying']);
   async function request(mode){const b=new URLSearchParams({action:'news_platform_migration_step',nonce,mode});const r=await fetch(endpoint,{method:'POST',credentials:'same-origin',body:b});const j=await r.json();if(!r.ok||!j.success)throw new Error(j.data?.message||'Request failed');return j.data;}
   async function loop(mode){if(busy||!running)return;busy=true;let delay=1000;try{const s=await request(mode);out.textContent=JSON.stringify(s,null,2);if(!active.has(s.status))running=false;delay=Math.max(1000,Math.min(300000,(Number(s.retry_after)|| (s.status==='busy'?5:1))*1000));}catch(e){out.textContent='Connection interrupted. Click Start / Resume to retry safely. '+e.message;running=false;}finally{busy=false;if(running)timer=setTimeout(()=>loop('step'),delay);}}
   document.getElementById('npm-start').addEventListener('click',()=>{if(running)return;running=true;loop('start');});
   document.getElementById('npm-pause').addEventListener('click',async()=>{running=false;clearTimeout(timer);try{out.textContent=JSON.stringify(await request('pause'),null,2);}catch(e){out.textContent=e.message;}});
   if(running)loop('step');
   })();
   </script>
  </div>
  <?php
 }
}
News_Platform_Migration::boot();
