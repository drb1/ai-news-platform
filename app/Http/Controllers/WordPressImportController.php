<?php
namespace App\Http\Controllers;

use App\Editorial\Access;
use App\Import\{WordPressExport,WordPressMigration};
use App\Models\WordPressImport;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Storage,Log,DB};
use Illuminate\Support\Str;

final class WordPressImportController{
 public function index(Access $access){
  $access->requireOwner();
  return response()->view('admin.wordpress-import',['jobs'=>WordPressImport::latest()->paginate(15),'job'=>null])->header('Cache-Control','private, no-store');
 }
 public function show(WordPressImport $migration,Access $access){
  $access->requireOwner();
  return response()->view('admin.wordpress-import',['jobs'=>null,'job'=>$migration])->header('Cache-Control','private, no-store');
 }
 public function preview(Request $r,Access $access){
  $access->requireOwner();
  try{$r->validate(['export'=>'required|file|max:32768','media'=>'nullable|file|max:24576','limit'=>'required|in:10,100,1000,0','language'=>'required|in:ne,en','publish'=>'nullable|boolean','allow_missing_media'=>'nullable|boolean']);}
  catch(\Illuminate\Validation\ValidationException $e){throw $e->redirectTo(route('publisher.wordpress.index'));}
  $file=$r->file('export');$format=strtolower($file->getClientOriginalExtension());
  if(!in_array($format,['json','csv','sql'],true))return redirect()->route('publisher.wordpress.index')->withErrors(['export'=>'Choose a JSON, CSV or SQL export.']);
  $zip=null;
  try{
   $source=app(WordPressExport::class)->read($file->getRealPath(),$format,(int)$r->input('limit'),$r->input('language'));
   if($r->hasFile('media')){
    $zip='sites/'.app(CurrentSite::class)->id().'/imports/'.Str::uuid().'.zip';
    $stream=fopen($r->file('media')->getRealPath(),'rb');try{Storage::disk('local')->put($zip,$stream);}finally{fclose($stream);}
   }
   $job=app(WordPressMigration::class)->preview($source,$zip,$r->boolean('allow_missing_media'),$r->boolean('publish'),$r->user()->id);
   return redirect()->route('publisher.wordpress.show',$job);
  }catch(\Throwable $e){
   if($zip)Storage::disk('local')->delete($zip);
   Log::warning('WordPress export validation failed',['website_id'=>app(CurrentSite::class)->id(),'exception'=>get_class($e)]);
   $message=$e instanceof \JsonException?'Invalid or truncated JSON. Export again with complete related arrays.':($e::class===\RuntimeException::class?$e->getMessage():'Could not validate the export. Check its format and size.');
   return redirect()->route('publisher.wordpress.index')->withErrors(['export'=>$message]);
  }
 }
 public function advance(Request $r,WordPressImport $migration,Access $access){
  $access->requireOwner();abort_unless((int)$migration->user_id===(int)$r->user()->id,403);
  try{$job=app(WordPressMigration::class)->advance($migration->id,$r->user()->id,5);}
  catch(\Throwable $e){
   $message=$e::class===\RuntimeException::class?$e->getMessage():'A record could not be committed. Previous batches are safe. Check logs and retry.';
   if($r->expectsJson())return response()->json(['message'=>$message],422);
   return redirect()->route('publisher.wordpress.show',$migration)->withErrors(['import'=>$message]);
  }
  if($r->expectsJson())return response()->json($job->only(['status','processed','total','imported','skipped']));
  return redirect()->route('publisher.wordpress.show',$migration)->with('notice','Import progress saved.');
 }
 public function cancel(Request $r,WordPressImport $migration,Access $access){
  $access->requireOwner();abort_unless((int)$migration->user_id===(int)$r->user()->id,403);
  DB::transaction(function()use($migration){$job=WordPressImport::lockForUpdate()->findOrFail($migration->id);if($job->status==='completed')return;$job->update(['status'=>'cancelled','payload'=>null]);});
  $migration->refresh();if($migration->status==='cancelled'&&$migration->media_zip){Storage::disk('local')->delete($migration->media_zip);$migration->update(['media_zip'=>null]);}
  return redirect()->route('publisher.wordpress.show',$migration)->with('notice','Remaining import cancelled. Previously imported articles remain unchanged.');
 }

 public function bulkStatus(Access $access){
  $access->requireOwner();
  $runs=\App\Import\BulkMigrationMonitor::all();
  foreach($runs as &$run){
   if(!empty($run['pending'])&&($job=WordPressImport::find($run['pending']))&&$job->bulk_key===$run['key']){
    $run['processed']=($run['processed']??0)+$job->processed;
    $run['imported']=($run['imported']??0)+$job->imported;
    $run['skipped']=($run['skipped']??0)+$job->skipped;
   }
   $run['report_url']=route('publisher.wordpress.bulkReport',['key'=>$run['key']],false);
  }
  unset($run);
  return response()->json(['runs'=>$runs])->header('Cache-Control','private, no-store');
 }
 public function bulkReport(string $key,Access $access){
  $access->requireOwner();
  $run=\App\Import\BulkMigrationMonitor::read($key,true);
  abort_unless($run,404);
  $site=app(CurrentSite::class)->get();
  return response()->streamDownload(function()use($key,$run,$site){
   app(CurrentSite::class)->run($site,function()use($key,$run){
   $out=fopen('php://output','wb');
   $this->csv($out,['Record','Import ID','Legacy ID','Headline','Category','Language','Publication UTC','State','Missing images','Comments','Target article ID','Details']);
   $this->csv($out,['Summary','','','','','','',$run['status'],'','','','Source '.$run['source_id'].'; round '.($run['round']??1).'; processed '.($run['processed']??0).'/'.($run['total']??0).'; retries '.($run['retries']??0).'; '.($run['error']??'')]);
   foreach(WordPressImport::where('bulk_key',$key)->lazyById(100) as $job)$this->reportRows($out,$job->id,$job->report);
   foreach(\App\Import\BulkMigrationMonitor::batchReports($key) as $batch){
    foreach($batch['preview']??[] as $p)$this->csv($out,['Preflight / review',null,$p['id'],$p['title'],$p['category'],$p['language'],$p['date'],$p['status'],$p['missing'],$p['comments'],null,$p['details']??'']);
   }
   if(isset($run['blocked_preview']))$this->reportRows($out,null,$run['blocked_preview']);
   fclose($out);
   });
  },'bulk-migration-'.substr($key,0,12).'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
 }
 public function report(WordPressImport $migration,Access $access){
  $access->requireOwner();
  return response()->streamDownload(function()use($migration){
   $out=fopen('php://output','wb');
   $this->csv($out,['Record','Import ID','Legacy ID','Headline','Category','Language','Publication UTC','State','Missing images','Comments','Target article ID','Details']);
   $this->reportRows($out,$migration->id,$migration->report);fclose($out);
  },'migration-'.$migration->id.'.csv',['Content-Type'=>'text/csv; charset=UTF-8','Cache-Control'=>'private, no-store']);
 }
 private function csv($out,array $row):void{
  // Prevent spreadsheet formulas in untrusted WordPress headlines, category names and warnings.
  $safe=array_map(fn($v)=>is_string($v)&&preg_match('/^[\s]*[=+\-@\t\r\n]/u',$v)?"'".$v:$v,$row);
  fputcsv($out,$safe,',','"','');
 }
 private function reportRows($out,?int $id,array $report):void{
  $results=[];foreach($report['results']??[] as $r)$results[$r['id']]=$r;
  foreach($report['preview']??[] as $p){
   $r=$results[$p['id']]??null;
   $this->csv($out,['Article',$id,$p['id'],$p['title'],$p['category'],$p['language'],$p['date'],$r['status']??$p['status'],$p['missing'],$r['comments']??$p['comments'],$r['article_id']??null,$p['details']??'']);
   unset($results[$p['id']]);
  }
  foreach($results as $r)$this->csv($out,['Article',$id,$r['id'],'','','','',$r['status'],'',$r['comments'],$r['article_id'],'']);
  foreach($report['warnings']??[] as $warning)$this->csv($out,['Warning',$id,'','','','','','','','','',$warning]);
 }
}
