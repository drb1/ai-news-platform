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
  $r->validate(['export'=>'required|file|max:32768','media'=>'nullable|file|max:24576','limit'=>'required|in:10,100,1000,0','language'=>'required|in:ne,en','publish'=>'nullable|boolean','allow_missing_media'=>'nullable|boolean']);
  $file=$r->file('export');$format=strtolower($file->getClientOriginalExtension());
  if(!in_array($format,['json','csv','sql'],true))return back()->withErrors(['export'=>'Choose a JSON, CSV or SQL export.']);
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
   return back()->withErrors(['export'=>$message]);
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
}
