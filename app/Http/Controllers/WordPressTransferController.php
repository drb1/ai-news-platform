<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Import\WordPressPush;
use App\Models\{Website,WordPressImport,WordPressTransfer,WordPressTransferItem};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage,Log};

final class WordPressTransferController{
 private const ACTIVE=['created','preflight','awaiting_approval','importing'];
 // The wizard intentionally uses no-referrer. Never fall back to the session's
 // previous URL, which may be a publisher logo, media download or another tab.
 private function validateAction(Request $r,array $rules,?WordPressTransfer $transfer=null):array{
  $url=$transfer?route('publisher.wordpress.transferShow',$transfer):route('publisher.wordpress.transfer');
  try{return $r->validate($rules);}
  catch(\Illuminate\Validation\ValidationException $e){throw $e->redirectTo($url);}
 }
 private function returnToTransfer(WordPressTransfer $transfer){
  return redirect()->route('publisher.wordpress.transferShow',$transfer);
 }
 private function activeTransfer():?WordPressTransfer{
  return WordPressTransfer::whereIn('status',self::ACTIVE)->latest('id')->first();
 }
 private function progressData(?WordPressTransfer $t):array{
  $items=$t&&$t->status==='completed'?WordPressTransferItem::where('wordpress_transfer_id',$t->id)->where('state','imported_ready')->whereNull('released_at')->orderBy('id')->paginate(50,['*'],'release_page')->withPath(route('publisher.wordpress.transferShow',$t))->withQueryString():collect();
  $recent=$t?WordPressTransferItem::where('wordpress_transfer_id',$t->id)->when(in_array($t->status,['importing','completed'],true),fn($q)=>$q->where('legacy_id','<=',$t->import_cursor))->orderByDesc('legacy_id')->limit(10)->get():collect();
  $importCounts=$t&&in_array($t->status,['importing','completed'],true)?WordPressTransferItem::where('wordpress_transfer_id',$t->id)->whereIn('state',['imported_ready','imported_held'])->selectRaw('state, count(*) as total')->groupBy('state')->pluck('total','state'):collect();
  return ['transfer'=>$t,'items'=>$items,'recent'=>$recent,'importCounts'=>$importCounts,'freeBytes'=>disk_free_space(Storage::disk('local')->path(''))];
 }
 private function page($t=null,?string $token=null){
  return response()->view('admin.wordpress-transfer',$this->progressData($t)+['transfers'=>WordPressTransfer::latest()->paginate(15),'token'=>$token,'incrementalSource'=>WordPressTransfer::where('status','completed')->where('through','>',0)->whereNotNull('source_url')->latest('id')->first(),'fallbackCategories'=>\App\Models\Category::orderBy('slug')->get(['slug','name_en'])])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
 }
 public function progress(WordPressTransfer $transfer,Access $access){
  $access->requireOwner();
  return response()->view('admin.wordpress-transfer-progress',$this->progressData($transfer))->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
 }
 public function index(Access $access){
  $access->requireOwner();$active=$this->activeTransfer();
  if($active){request()->session()->keep(['notice','errors','_old_input']);return $this->returnToTransfer($active);}
  return $this->page();
 }
 public function show(WordPressTransfer $transfer,Access $access){$access->requireOwner();return $this->page($transfer);}
 public function create(Request $r,Access $access){
  $access->requireOwner();$d=$this->validateAction($r,['language'=>'required|in:ne,en','mode'=>'nullable|in:full,incremental','fallback_category'=>'nullable|string|max:100']);
  $secret=bin2hex(random_bytes(32));[$t,$created]=DB::transaction(function()use($r,$d,$secret){
   Website::lockForUpdate()->findOrFail(app(CurrentSite::class)->id());
   \App\Tenancy\PublisherDomainOperations::assertIdle(app(CurrentSite::class)->id());
   if($active=$this->activeTransfer())return [$active,false];
   $incremental=[];
   if(($d['mode']??'full')==='incremental'){
    $site=app(CurrentSite::class)->get();
    try{\App\Import\ConnectorIncremental::eligible($site,$r->user()->id);}catch(\RuntimeException $e){throw \Illuminate\Validation\ValidationException::withMessages(['mode'=>$e->getMessage()])->redirectTo(route('publisher.wordpress.transfer'));}
    $previous=WordPressTransfer::where('status','completed')->where('through','>',0)->whereNotNull('source_url')->latest('id')->first();
    if(!$previous||!isset($d['fallback_category'])||!\App\Models\Category::where('slug',$d['fallback_category'])->exists())throw \Illuminate\Validation\ValidationException::withMessages(['mode'=>'A completed connector history and an existing fallback category are required.'])->redirectTo(route('publisher.wordpress.transfer'));
    $baseline=WordPressTransfer::where('status','completed')->where('source_url',$previous->source_url)->max('through');
    $incremental=['source_url'=>$previous->source_url,'incremental_baseline'=>(int)$baseline,'incremental_fallback'=>$d['fallback_category']];
    $d['language']=$previous->language;
   }
   return [WordPressTransfer::create(['user_id'=>$r->user()->id,'session_version'=>(int)$r->user()->session_version,'token_hash'=>hash('sha256',$secret),'expires_at'=>now()->addDays(30),'language'=>$d['language']]+$incremental),true];
  });
  if(!$created)return redirect()->route('publisher.wordpress.transferShow',$t)->with('notice','An unfinished transfer already exists. Resume it, renew its token, or revoke it before starting a new transfer. Existing progress is retained.');
  return $this->page($t,$t->id.'.'.$secret);
 }
 public function rotate(Request $r,WordPressTransfer $transfer,Access $access,WordPressPush $push){
  $access->requireOwner();$secret=bin2hex(random_bytes(32));
  return $push->locked($transfer->id,function()use($r,$transfer,$secret){
   $t=$transfer->fresh();abort_unless(in_array($t->status,self::ACTIVE,true)&&(int)$t->user_id===(int)$r->user()->id,403);
   $t->update(['token_hash'=>hash('sha256',$secret),'session_version'=>(int)$r->user()->session_version,'expires_at'=>now()->addDays(30)]);
   return $this->page($t,$t->id.'.'.$secret);
  });
 }
 public function approve(Request $r,WordPressTransfer $transfer,Access $access,WordPressPush $push){
  $access->requireOwner();$this->validateAction($r,['confirm'=>'accepted'],$transfer);
  return $push->locked($transfer->id,function()use($transfer){$t=$transfer->fresh();abort_unless(in_array($t->status,['awaiting_approval','importing','completed'],true),409);if($t->status==='awaiting_approval')$t->update(['status'=>'importing']);return $this->returnToTransfer($t)->with('notice',$t->status==='completed'?'Import already completed.':'Preflight approved. Connector v1.1 automatically resumes if running. If using an older or paused connector, click Start / Resume in WordPress.');});
 }
 public function revoke(WordPressTransfer $transfer,Access $access,WordPressPush $push){
  $access->requireOwner();return $push->locked($transfer->id,function()use($transfer){
   $t=$transfer->fresh();
   abort_if(in_array($t->status,['completed','revoked'],true),409);
   $t->update(['status'=>'revoked','token_hash'=>hash('sha256',random_bytes(32))]);
   foreach(WordPressTransferItem::where('wordpress_transfer_id',$t->id)->whereNotNull('job_id')->lazyById(100) as $i){
    $zip=DB::transaction(function()use($i){$job=WordPressImport::lockForUpdate()->find($i->job_id);if(!$job||!in_array($job->status,['ready','running'],true))return null;$path=$job->media_zip;$job->update(['status'=>'cancelled','payload'=>null,'media_zip'=>null]);return $path;});
    if($zip)Storage::disk('local')->delete($zip);
   }
   return $this->returnToTransfer($t)->with('notice','Token revoked; already imported articles retained.');
  });
 }
 public function release(Request $r,WordPressTransfer $transfer,Access $access,WordPressPush $push){
  $access->requireOwner();$d=$this->validateAction($r,['items'=>'required|array|min:1|max:50','items.*'=>'required|integer|min:1','confirm'=>'accepted'],$transfer);
  $count=$push->locked($transfer->id,fn()=>$push->release($transfer->fresh(),$d['items'],$r->user()->id));return $this->returnToTransfer($transfer)->with('notice',"$count published with original dates; changed or ineligible records left unchanged.");
 }
 public function report(WordPressTransfer $transfer,Access $access){
  $access->requireOwner();$site=app(CurrentSite::class)->get();
  return response()->streamDownload(function()use($site,$transfer){app(CurrentSite::class)->run($site,function()use($transfer){
   $out=fopen('php://output','wb');fputcsv($out,['Legacy ID','Headline','State','Issues','Target article ID','Released'],',','"','');
   foreach(WordPressTransferItem::where('wordpress_transfer_id',$transfer->id)->lazyById(200) as $i){
    $cells=[$i->legacy_id,$i->report['title']??'',$i->state,$i->report['details']??'',$i->article_id,$i->released_at?->toIso8601String()];
    fputcsv($out,array_map(fn($v)=>is_string($v)&&preg_match('/^[\s]*[=+\-@\t\r\n]/u',$v)?"'".$v:$v,$cells),',','"','');
   }fclose($out);
  });},'wordpress-transfer-'.$transfer->id.'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
 }
 public function plugin(Access $access){
  $access->requireOwner();$source=base_path('integrations/wordpress/news-platform-migration/news-platform-migration.php');
  abort_unless(is_file($source),404);$tmp=tempnam(sys_get_temp_dir(),'wp-transfer-');if(!$tmp)abort(503);
  $zip=new \ZipArchive();
  if($zip->open($tmp,\ZipArchive::CREATE|\ZipArchive::OVERWRITE)!==true){unlink($tmp);abort(503);}
  if(!$zip->addFile($source,'news-platform-migration/news-platform-migration.php')||!$zip->close()){unlink($tmp);abort(503);}
  return response()->download($tmp,'news-platform-migration.zip',['Cache-Control'=>'private, no-store','Content-Type'=>'application/zip'])->deleteFileAfterSend(true);
 }
 public function receive(Request $r,WordPressPush $push){
  abort_unless($r->isSecure()||app()->environment('testing','local'),403,'HTTPS required.');
  $token=$r->bearerToken()??'';$t=$push->authenticate($token);
  $raw=$r->getContent();abort_unless(strlen($raw)<=20*1024*1024,413,'Transfer request too large.');
  try{$d=json_decode($raw,true,128,JSON_THROW_ON_ERROR);}catch(\JsonException){abort(422,'Invalid transfer JSON.');}
  abort_unless(is_array($d)&&is_string($d['op']??null),422,'Invalid transfer request.');
  try{
   $result=$push->locked($t->id,function()use($token,$d,$push){$t=$push->authenticate($token);return match($d['op']){
    'status'=>$push->status($t),'begin'=>$push->begin($t,$d),'article'=>$push->article($t,$d),'finish'=>$push->finish($t),default=>abort(422,'Unsupported operation.')};});
   return response()->json($result)->header('Cache-Control','private, no-store');
  }catch(\RuntimeException $e){
   if($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface)throw $e;
   Log::warning('WordPress transfer stopped',['website_id'=>app(CurrentSite::class)->id(),'transfer_id'=>$t->id,'exception'=>get_class($e)]);
   return response()->json(['message'=>'Transfer paused. Existing commits are safe. Review source data and server logs, then retry.'],422)->header('Cache-Control','private, no-store');
  }
 }
}
