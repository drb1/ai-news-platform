<?php
namespace App\Import;

use App\Models\{Article,Category,MediaAsset,ReaderAccount,ReaderComment,Website,WordPressImport};
use App\Editorial\Workflow;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{DB,Storage,Log};
use Illuminate\Support\Str;

final class WordPressMigration{
 public function preview(array $source,?string $zip,bool $allowMissing,bool $publish,int $owner,?string $bulkKey=null,bool $compare=false,?array $production=null,?int $connector=null):WordPressImport{
  if($production!==null){
   $site=app(CurrentSite::class)->get();
   if(!$bulkKey||!$compare||!$allowMissing||ProductionIncremental::options($site,$owner,$production['domain'],$production['baseline'],$production['fallback'])!=$production)throw new \RuntimeException('Invalid production incremental job.');
  }elseif($publish&&config('lnn.deployment_role')!=='staging')throw new \RuntimeException('Published imports are available only on staging.');
  if($connector!==null){
   if($production!==null||$publish||!$compare||!$allowMissing||count($source['articles'])!==1)throw new \RuntimeException('Connector incremental jobs must be single-record drafts.');
   ConnectorIncremental::plan(ConnectorIncremental::transfer($connector,$owner),$source['articles'][0]);
  }
  $report=$this->inspect($source,$zip,$compare);
  if($connector!==null)$report['incremental_connector']=$connector;
  if($production!==null)$report['production_incremental']=$production;
  return WordPressImport::create(['user_id'=>$owner,'total'=>count($source['articles']),'publish'=>$publish,'allow_missing_media'=>$allowMissing,'payload'=>$source['articles'],'report'=>$report,'media_zip'=>$zip,'bulk_key'=>$bulkKey])->refresh();
 }
 public function inspect(array $source,?string $zip,bool $compare=false):array{
  $rows=$source['articles'];$site=app(CurrentSite::class)->get();
  $report=['available'=>$source['available'],'compare'=>$compare,'prefix'=>$source['prefix'],'warnings'=>$source['warnings'],'new'=>0,'existing'=>0,'review'=>0,'conflicts'=>0,'missing_media'=>0,'comments'=>0,'preview'=>[],'results'=>[]];
  $archive=$this->openZip($zip);
  try{
   $slugs=[];
   foreach($rows as $row){
    $id=$row['legacy_id'];$slug=$row['slug'];
    $existing=Article::where('legacy_id',$id)->first();
    $same=$existing&&$existing->slug===$slug&&($existing->legacy_data['source']??null)===($row['legacy_data']['source']??'wordpress');
    $conflict=($existing&&!$same)||(!$existing&&Article::where('slug',$slug)->exists())||isset($slugs[$slug]);
    $slugs[$slug]=true;
    $review=$compare&&$same&&(($existing->legacy_data['source_fingerprint']??null)!==MigrationFingerprint::of($row));
    $state=$review?'Review':($same?'Existing':($conflict?'Conflict':'New'));
    $report[$review?'review':($same?'existing':($conflict?'conflicts':'new'))]++;
    if($review)$report['warnings'][]='Post '.$id.': source changed or baseline unavailable; target retained for editorial review.';
    $missing=0;$missingPaths=[];
    if(!$same&&!$conflict){
     $missing+=(int)($row['unresolved_inline']??0);
     if($row['has_image']&&!$row['image']){$missing++;$missingPaths[]='Unresolved featured attachment';}
     if($row['image']&&!$this->image($archive,$row['image'])){$missing++;$missingPaths[]=$row['image'];}
     foreach($row['inline'] as $image)if(!$this->image($archive,$image['path'])){$missing++;$missingPaths[]=$image['path'];}
     if(!empty($row['unresolved_inline']))$missingPaths[]='Unresolved inline image references: '.$row['unresolved_inline'];
    }
    $report['missing_media']+=$missing;$report['comments']+=count($row['comments']);
    if(count($report['preview'])<100)$report['preview'][]=['id'=>$id,'title'=>$row['title'],'category'=>$row['category_name'],'language'=>$row['source_language'],'date'=>$row['published_at'],'status'=>$state,'missing'=>$missing,'comments'=>count($row['comments']),'details'=>implode('; ',array_merge($row['migration_issues']??[],$missingPaths))];
   }
  }finally{$archive?->close();}
  return $report;
 }
 private function openZip(?string $path):?\ZipArchive{
  if(!$path)return null;
  $archive=new \ZipArchive();$full=Storage::disk('local')->path($path);
  if($archive->open($full,\ZipArchive::RDONLY)!==true)throw new \RuntimeException('Invalid media ZIP.');
  if($archive->numFiles>50000){$archive->close();throw new \RuntimeException('Media ZIP has too many entries.');}
  return $archive;
 }
 // No extraction, remote requests, or arbitrary filesystem access. Read only
 // referenced images from exact, normalized paths, with bounded decoded size.
 private function image(?\ZipArchive $archive,string $path):?array{
  if(!$archive)return null;
  foreach([$path,'uploads/'.$path,'wp-content/uploads/'.$path] as $candidate){
   $index=$archive->locateName($candidate);if($index===false)continue;
   $info=$archive->statIndex($index);if(!$info||$info['size']<1||$info['size']>10*1024*1024)return null;
   $bytes=$archive->getFromIndex($index,10*1024*1024+1);if(!is_string($bytes)||strlen($bytes)!==$info['size'])return null;
   $data=@getimagesizefromstring($bytes);$ext=match($data[2]??null){IMAGETYPE_JPEG=>'jpg',IMAGETYPE_PNG=>'png',IMAGETYPE_WEBP=>'webp',default=>null};
   if(!$ext||$data[0]*$data[1]>30000000||$data[0]>12000||$data[1]>12000)return null;
   $decoded=@imagecreatefromstring($bytes);if(!$decoded)return null;unset($decoded);
   return [$bytes,$ext];
  }
  return null;
 }
 private function storeImage(?\ZipArchive $archive,?string $source,array &$written,bool $allowMissing):?string{
  if(!$source)return null;
  $image=$this->image($archive,$source);if(!$image){if(!$allowMissing)throw new \RuntimeException('Missing or unsupported image.');return null;}
  [$bytes,$ext]=$image;$path=\App\Editorial\MediaObjects::newPath('articles','wp-'.Str::uuid().'.'.$ext);
  $written[]=$path;\App\Editorial\MediaObjects::put($path,$bytes);return $path;
 }
 public function advance(int $jobId,int $owner,int $batch=5,?array $production=null,?int $connector=null):WordPressImport{
  // Each article and its associated progress update commit together; a later
  // request can resume a partially completed import without duplicate rows.
  for($i=0;$i<max(1,min(20,$batch));$i++){
   $written=[];
   try{
    $done=DB::transaction(function()use($jobId,$owner,&$written,$production,$connector){
     $job=WordPressImport::lockForUpdate()->findOrFail($jobId);
     if($job->status==='completed'||$job->status==='cancelled')return true;
     if((int)$job->user_id!==$owner)throw new \RuntimeException('Only the owner who previewed this migration can continue it.');
     $connectorTransfer=null;
     if(($job->report['incremental_connector']??null)!=$connector)throw new \RuntimeException('Incremental connector jobs must be resumed through their transfer.');
     if($connector!==null){
      if($production!==null||$job->publish||!$job->allow_missing_media||!($job->report['compare']??false))throw new \RuntimeException('Invalid connector incremental job.');
      $connectorTransfer=ConnectorIncremental::transfer($connector,$owner,$jobId);
     }
     $jobProduction=$job->report['production_incremental']??null;
     if($jobProduction!=$production)throw new \RuntimeException('Production incremental jobs must be resumed with the original CLI options.');
     if($production!==null){
      if(!$job->bulk_key||!($job->report['compare']??false)||!$job->allow_missing_media||ProductionIncremental::options(app(CurrentSite::class)->get(),$owner,$production['domain'],$production['baseline'],$production['fallback'])!=$production)throw new \RuntimeException('Invalid production incremental job.');
     }elseif($job->publish&&config('lnn.deployment_role')!=='staging')throw new \RuntimeException('Published imports require staging.');
     if($job->report['missing_media']>0&&!$job->allow_missing_media)throw new \RuntimeException('Upload the missing media or preview again with missing media permitted.');
     if($job->report['conflicts']>0)throw new \RuntimeException('Resolve existing article ID or slug conflicts before importing.');
     $row=$job->payload[$job->processed]??null;if(!$row)throw new \RuntimeException('Import payload unavailable.');
     $site=app(CurrentSite::class)->get();$lockedSite=Website::lockForUpdate()->findOrFail($site->id);
     if($production!==null){ProductionIncremental::assertTarget($lockedSite,$owner);if($lockedSite->domain!==$production['domain'])throw new \RuntimeException('Target domain changed; stop this import.');}
     if($connectorTransfer)ConnectorIncremental::eligible($lockedSite,$owner);
     $existing=Article::where('legacy_id',$row['legacy_id'])->first();
     if($existing){
      if($existing->slug!==$row['slug']||($existing->legacy_data['source']??null)!==($row['legacy_data']['source']??'wordpress'))throw new \RuntimeException('Article ID collision.');
      $outcome='skipped';$count=0;
     }else{
      if(Article::where('slug',$row['slug'])->exists())throw new \RuntimeException('Article slug collision.');
      $categoryPlan=null;
      if($production!==null){
       if((int)$row['legacy_id']<=$production['baseline'])throw new \RuntimeException('Historical missing ID requires manual review.');
       $categoryPlan=ProductionIncremental::categories($row,$production['fallback']);
       $row['migration_issues']=array_values(array_unique(array_merge($row['migration_issues']??[],$categoryPlan['issues'])));
       // Do not automatically charge the publisher for translations during catch-up.
       $row['defer_translation']=true;
      }
      if($connectorTransfer){
       $categoryPlan=ConnectorIncremental::plan($connectorTransfer,$row);
       $row['migration_issues']=array_values(array_unique(array_merge($row['migration_issues']??[],$categoryPlan['issues'])));
       $row['defer_translation']=true;
      }
      $zip=$this->openZip($job->media_zip);
      try{
       if($production!==null||$connectorTransfer){
        $missing=(int)($row['unresolved_inline']??0);
        if(($row['has_image']??false)&&!$row['image'])$missing++;
        if($row['image']&&!$this->image($zip,$row['image']))$missing++;
        foreach($row['inline'] as $image)if(!$this->image($zip,$image['path']))$missing++;
        if($missing)$row['migration_issues'][]='Missing or unsupported source media: '.$missing;
       }
       [$article,$count]=$this->article($row,$owner,$job->publish&&empty($row['migration_issues']),$job->allow_missing_media,$zip,$written,$categoryPlan);}
      finally{$zip?->close();}
      $outcome='imported';
     }
     $report=$job->report;
     $resultStatus=$outcome==='imported'&&!empty($row['migration_issues'])?'held_draft':$outcome;
     if($existing&&($report['compare']??false)&&(($existing->legacy_data['source_fingerprint']??null)!==MigrationFingerprint::of($row)))$resultStatus='review';
     $report['results'][]=['id'=>$row['legacy_id'],'article_id'=>$existing?->id??$article->id,'status'=>$resultStatus,'comments'=>$count];
     $job->processed++;$job->{$outcome}++;$job->report=$report;$job->status=$job->processed===$job->total?'completed':'running';
     if($job->status==='completed')$job->payload=null;
     $job->save();return $job->status==='completed';
    });
   }catch(\Throwable $e){
    foreach($written as $path){try{\App\Editorial\MediaObjects::delete($path);}catch(\Throwable $cleanup){Log::warning('Media cleanup failed',['website_id'=>app(CurrentSite::class)->id()]);}}
    // Preserve progress, do not persist exception messages that may contain
    // SQL values or other confidential article content.
    Log::warning('WordPress migration stopped',['website_id'=>app(CurrentSite::class)->id(),'import_id'=>$jobId,'exception'=>get_class($e)]);
    throw $e;
   }
   if($done)break;
  }
  $job=WordPressImport::findOrFail($jobId);
  if($job->status==='completed'&&$job->media_zip){Storage::disk('local')->delete($job->media_zip);$job->update(['media_zip'=>null]);}
  return $job;
 }
 private function article(array $row,int $owner,bool $publish,bool $allowMissing,?\ZipArchive $zip,array &$written,?array $categoryPlan=null):array{
  $cat=$categoryPlan['primary']??Category::firstOrCreate(['slug'=>$row['category_slug']],['name_ne'=>$row['category_name'],'name_en'=>$row['category_name']]);
  $path=$this->storeImage($zip,$row['image'],$written,$allowMissing);
  $inline=[];$after=1;
  foreach($row['inline'] as $image){
   $assetPath=$this->storeImage($zip,$image['path'],$written,$allowMissing);if(!$assetPath)continue;
   $asset=MediaAsset::create(['user_id'=>$owner,'name'=>mb_substr(basename($image['path']),0,150),'path'=>$assetPath,'alt_text'=>$image['alt']?:null]);
   $inline[]=['asset_id'=>$asset->id,'after'=>$after++,'alt_text'=>$image['alt']];
  }
  $a=Article::create(['legacy_id'=>$row['legacy_id'],'slug'=>$row['slug'],'title'=>$row['title'],'body'=>$row['body'],'body_format'=>'html','source_language'=>$row['source_language'],'category_id'=>$cat->id,'additional_category_ids'=>$categoryPlan['additional']??WordPressCategories::apply(WordPressCategories::plan($row['legacy_data'],(int)$cat->id,[])),'user_id'=>$owner,'author_name'=>$row['author_name']?:null,'status'=>$publish?'published':'draft','published_at'=>$row['published_at'],'image_path'=>$path,'image_credit'=>$row['image_credit']?:null,'seo_description'=>$row['seo_description']?:null,'youtube_id'=>$row['youtube_id'],'inline_media'=>$inline,'revision'=>1]);
  $legacy=$row['legacy_data'];$legacy['source_fingerprint']=MigrationFingerprint::of($row);if(!empty($row['migration_issues']))$legacy['migration_issues']=$row['migration_issues'];if(!empty($row['migration_media_recovery']))$legacy['migration_media_recovery']=$row['migration_media_recovery'];
  $a->forceFill(['legacy_data'=>$legacy,'views'=>$row['views'],'import_translation'=>empty($row['migration_issues'])&&empty($row['defer_translation'])])->save();
  app(Workflow::class)->record($a,null,$owner,'wordpress_import');
  $count=$this->comments($a,$row['comments']);
  return [$a,$count];
 }
 private function comments(Article $article,array $rows):int{
  $remaining=[];foreach($rows as $row)$remaining[$row['id']]=$row;
  $created=[];$count=0;
  while($remaining){
   $progress=false;
   foreach($remaining as $id=>$row){
    if($row['parent']&&isset($remaining[$row['parent']]))continue;
    $parent=$created[$row['parent']]??null;
    if($parent&&$parent->depth()>=ReaderComment::MAX_DEPTH)$parent=null;
    $created[$id]=$this->comment($article,$row,$parent);unset($remaining[$id]);$count++;$progress=true;
   }
   if(!$progress){
    // Cycle or malformed parent graph: retain original parent ID for audit,
    // import as roots, and hold every comment for editorial review.
    foreach($remaining as $id=>$row){$created[$id]=$this->comment($article,$row,null);$count++;}
    break;
   }
  }
  return $count;
 }
 private function comment(Article $article,array $row,?ReaderComment $parent):ReaderComment{
  // Legacy display-only identities cannot authenticate via Google/Facebook.
  $reader=ReaderAccount::firstOrCreate(['provider'=>'wordpress-legacy','provider_subject'=>'comment:'.$row['id']],['name'=>$row['name']]);
  $c=new ReaderComment(['article_id'=>$article->id,'reader_account_id'=>$reader->id,'parent_id'=>$parent?->id,'body'=>$row['body'],'status'=>'pending']);
  $c->forceFill(['legacy_id'=>$row['id'],'legacy_parent_id'=>$row['parent']?:null]);
  if($row['date'])$c->created_at=$row['date'];
  $c->save();return $c;
 }
}
