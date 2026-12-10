<?php
namespace App\Editorial;

use App\Tenancy\CurrentSite;
use App\Themes\{Design,Edition,HomepageBuilder};
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Cache only the public homepage content, never a response or a reader session. */
final class HomepageFragmentCache{
 private const CAPTURE='homepage.fragment.capture';
 private const MAX_BYTES=524288;
 private const MAX_SLOTS=64;

 public function handle(callable $live):mixed{
  $r=request();
  $ttl=max(0,min(10,(int)config('lnn.homepage_microcache_ttl',5)));
  $reason=!$ttl?'ttl_disabled':$this->ineligibleReason($r);
  if($reason!==null){
   $this->diagnostic('SKIP',$reason);
   return $live();
  }
  $design=app(Design::class)->current();
  $site=app(CurrentSite::class)->get();
  try{
   $store=FeedCandidateCache::store();
   $revision=(string)$store->get(PublicFeed::key($site->id),'initial');
   // Host/scheme, site, edition, current design and timezone are all live.
   $key='public-home-fragment:v2:'.$site->id.':'.($r->routeIs('home.en')?'en':'ne').':'.hash('sha256',json_encode([
    $r->getSchemeAndHttpHost(),$revision,$design,Edition::timezone(),CentralMedia::host(),CentralMedia::enabled($site),($site->publisher_profile['versioned_cdn_urls']??false),
   ],JSON_THROW_ON_ERROR));
   $entry=$this->read($store,$key,$revision,$site->id);
   if($entry!==null)return $this->page($entry,'HIT');
   $lock=$store->lock($key.':refresh',10);
   $acquired=$lock->get();
   if(!$acquired){
    for($i=0;$i<4;$i++){
     usleep(25000);
     $entry=$this->read($store,$key,$revision,$site->id);
     if($entry!==null)return $this->page($entry,'HIT');
    }
    return $this->bypass($live,'lock_wait_elapsed');
   }
  }catch(\Throwable){
   return $this->bypass($live,'cache_read_or_lock_failed');
  }
  try{
   try{$entry=$this->read($store,$key,$revision,$site->id);}
   catch(\Throwable){return $this->bypass($live,'cache_read_failed');}
   if($entry!==null)return $this->page($entry,'HIT');
   $started=now()->timestamp;
   $view=$live();
   if(!$view instanceof View||$view->name()!=='home'){
    $this->diagnostic('SKIP','unexpected_view');
    return $view;
   }
   $data=$view->getData();
   if(!isset($data['articles'])||$data['articles']->currentPage()!==1){
    $this->diagnostic('SKIP','not_first_page');
    return $view;
   }
   $capture=(object)['slots'=>[],'prefix'=>bin2hex(random_bytes(16))];
   $r->attributes->set(self::CAPTURE,$capture);
   try{
    $html=view('themes.home-first-page',$data+['d'=>$design,'en'=>Edition::english(),'isLead'=>$design['template']==='lead'])->render();
   }finally{$r->attributes->remove(self::CAPTURE);}
   // Fail closed if a future view change adds forms or a session CSRF token.
   $token=$r->session()->token();
   if(strlen($html)>self::MAX_BYTES||count($capture->slots)>self::MAX_SLOTS
     ||preg_match('/<\s*form\b|csrf-token|name\s*=\s*["\x27]_token["\x27]/i',$html)
     ||(is_string($token)&&$token!==''&&str_contains($html,$token))){
    return $this->bypass(fn()=>$view,'fragment_safety_guard');
   }
   $entry=['html'=>$html,'slots'=>$capture->slots,'expires'=>$started+$ttl];
   $stored=false;
   try{
    if($this->sameRevision($store,$revision,$site->id)&&now()->timestamp<$entry['expires']){
     if($store->put($key,$entry,max(1,$entry['expires']-now()->timestamp)))$stored=true;
    }
   }catch(\Throwable){/* A cache write failure must not break a public page. */}
   if($stored)return $this->page($entry,'MISS');
   return $this->bypass(fn()=>$view,'revision_expiry_or_write_failed');
  }finally{
   try{$lock->release();}catch(\Throwable){}
  }
 }

 private function ineligibleReason(Request $r):?string{
  // Preserve the original short-circuit order and all substantive security exclusions.
  if(!config('lnn.homepage_microcache',false))return 'disabled';
  if(config('lnn.public_feed_cache_store')!=='redis')return 'non_redis_store';
  if(!$r->isMethod('GET')||!$r->routeIs('home','home.en'))return 'method_or_route';
  if($r->getQueryString()!==null)return 'query_string';
  if($r->getBaseUrl()!=='')return 'nonempty_base_url';
  if(!$r->hasSession())return 'missing_session';
  // Apache/PHP can expose an empty HTTP_AUTHORIZATION variable even for
  // anonymous requests. Ignore only empty/OWS values, not actual credentials.
  if($this->hasMeaningfulHeader($r,'Authorization'))return 'authorization_header';
  foreach(['HTTP_AUTHORIZATION','REDIRECT_HTTP_AUTHORIZATION','PHP_AUTH_USER','PHP_AUTH_PW','PHP_AUTH_DIGEST','REMOTE_USER','REDIRECT_REMOTE_USER'] as $key){
   $value=$r->server->get($key);
   if($value!==null&&(!is_string($value)||trim($value," \t")!==''))return 'server_authorization';
  }
  if($this->hasMeaningfulHeader($r,'Range'))return 'range_header';
  if($r->headers->has('If-None-Match')||$r->headers->has('If-Modified-Since'))return 'conditional_request';
  if($r->headers->has('X-Requested-With')||$r->expectsJson())return 'non_html_request';
  if($r->headers->hasCacheControlDirective('no-cache'))return 'request_no_cache';
  if($r->headers->hasCacheControlDirective('no-store'))return 'request_no_store';
  if(DemoNews::allowed())return 'demo';
  if(app(Design::class)->preview())return 'preview';
  if(auth('web')->check()||auth('reader')->check())return 'authenticated';
  if(app(ReaderRecommendations::class)->enabled())return 'personalisation';
  return null;
 }

 private function hasMeaningfulHeader(Request $r,string $name):bool{
  // Check all values, including duplicated headers. Malformed nonempty
  // values remain ineligible; do not parse or try to validate credentials.
  foreach($r->headers->all($name) as $value){
   if(!is_string($value)||trim($value," \t")!=='')return true;
  }
  return false;
 }

 private function diagnostic(string $state,string $reason):void{
  if(!config('lnn.homepage_microcache_diagnostics',false))return;
  // Fixed reason codes only. Never record headers, cookie/session values,
  // URLs, credentials, IP addresses, reader IDs, cache keys or HTML.
  \Illuminate\Support\Facades\Log::info('Homepage microcache diagnostic',[
   'website_id'=>app(CurrentSite::class)->id(),
   'route'=>request()->route()?->getName(),
   'sapi'=>PHP_SAPI,'state'=>$state,'reason'=>$reason,
  ]);
 }

 private function sameRevision($store,string $revision,int $site):bool{
  return (string)$store->get(PublicFeed::key($site),'initial')===$revision;
 }

 private function read($store,string $key,string $revision,int $site):?array{
  $entry=$store->get($key);
  if(!is_array($entry)||!is_string($entry['html']??null)||strlen($entry['html'])>self::MAX_BYTES
   ||!is_array($entry['slots']??null)||count($entry['slots'])>self::MAX_SLOTS
   ||!is_int($entry['expires']??null)||now()->timestamp>=$entry['expires']
   ||!$this->sameRevision($store,$revision,$site))return null;
  foreach($entry['slots'] as $marker=>$slot){
   if(!is_string($marker)||!preg_match('/^<!--home-ad:[a-f0-9]{32}:[0-9]+-->$/D',$marker)
    ||!is_string($slot)||!in_array($slot,Design::allSlots(),true)&&!array_key_exists($slot,HomepageBuilder::placements(app(Design::class)->current())))return null;
  }
  return $entry;
 }

 /** The advertisement Blade partial calls this only during fragment capture. */
 public static function capturing():bool{return request()->attributes->has(self::CAPTURE);}
 public static function adSlot(string $placement):string{
  $capture=request()->attributes->get(self::CAPTURE);
  if(!in_array($placement,Design::allSlots(),true)&&!array_key_exists($placement,HomepageBuilder::placements(app(Design::class)->current())))return '';
  $marker='<!--home-ad:'.$capture->prefix.':'.count($capture->slots).'-->';
  $capture->slots[$marker]=$placement;
  return $marker;
 }

 private function page(array $entry,string $state){
  $this->diagnostic($state,'fragment_served');
  $replacements=[];
  foreach($entry['slots'] as $marker=>$placement){
   $replacements[$marker]=view('advertisement',['placement'=>$placement])->render();
  }
  $content=strtr($entry['html'],$replacements);
  // A live layout generates CSRF, session, footer and reader controls anew.
  // No proxy/browser may cache the assembled personalised response.
  return response()->view('home-fragment-page',['homepageContent'=>$content])
   ->header('Cache-Control','private, no-store')->header('X-Homepage-Cache',$state);
 }

 private function bypass(callable $live,string $reason):mixed{
  $this->diagnostic('BYPASS',$reason);
  $result=$live();
  return $result instanceof View
   ?response($result->render())->header('Cache-Control','private, no-store')->header('X-Homepage-Cache','BYPASS')
   :$result;
 }
}
