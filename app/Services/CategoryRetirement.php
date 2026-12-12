<?php
namespace App\Services;

use App\Models\{Article,ArticleRevision,Category,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Editorial\{PublicFeed,NewsroomCounters};
use Illuminate\Support\Facades\{Cache,DB};
use RuntimeException;

/** Retire unused categories without rewriting immutable article or AI history. */
final class CategoryRetirement
{
 private function ledger() {
  return DB::table('category_retirements')->where('website_id',app(CurrentSite::class)->id());
 }

 public function retired(int $id): bool {
  return $this->ledger()->where('category_id',$id)->exists();
 }

 public function retiredSlug(string $slug): bool {
  return $this->ledger()->where('slug',$slug)->exists();
 }

 public function missingUrl(string $slug,bool $english) {
  $retired=$this->ledger()->where('slug',$slug)->first();
  abort_unless($retired,404);
  if($retired->redirect_slug && ($target=Category::where('slug',$retired->redirect_slug)->first())){
   return redirect()->route($english?'category.en':'category',['category'=>$target->slug],301);
  }
  abort(410,'This category has been retired.');
 }

 /** Restore historical content without restoring a deliberately retired taxonomy. */
 public function restoreCategories(array $data,Article $article): array {
  $primary=(int)($data['category_id']??0);
  if(!Category::whereKey($primary)->exists()){
   if(!$this->retired($primary))Category::findOrFail($primary);
   $primary=(int)$article->category_id;
   abort_unless(Category::whereKey($primary)->exists(),422,'Select a current category before restoring this revision.');
  }
  $additional=[];
  foreach(array_unique(array_map('intval',$data['additional_category_ids']??[])) as $id){
   if($id===$primary)continue;
   if(Category::whereKey($id)->exists())$additional[]=$id;
   elseif(!$this->retired($id))abort(422,'A historical category is missing.');
  }
  $data['category_id']=$primary;
  $data['additional_category_ids']=$additional;
  return $data;
 }

 /** Preview/execute exact tenant-scoped IDs; caller must quiesce all writers for execution. */
 public function retire(array $ids,array $redirects,int $actor,bool $execute=false): array {
  $site=app(CurrentSite::class)->get();
  if(config('remote.mode')||!$site->active||$site->remote_server_id)throw new RuntimeException('Active central publisher required.');
  if(!$ids||count($ids)>100||count(array_unique($ids))!==count($ids)||min($ids)<1)throw new RuntimeException('Explicit unique positive category IDs required.');
  $archive=Cache::lock('category-archive-run:'.$site->id,1800);
  if(!$archive->get())throw new RuntimeException('Archive runner is active.');
  try {
   $classify=Cache::lock('category-classification:'.$site->id,300);
   if(!$classify->get())throw new RuntimeException('Category classification is active.');
   try {
    $result=DB::transaction(function()use($site,$ids,$redirects,$actor,$execute){
     Website::lockForUpdate()->findOrFail($site->id);
     if(!$site->members()->where('users.id',$actor)->wherePivot('role','owner')->exists())throw new RuntimeException('Exact publisher owner required.');
     $categories=Category::whereIn('id',$ids)->orderBy('id')->lockForUpdate()->get();
     if($categories->count()!==count($ids)||Category::count()<=count($ids))throw new RuntimeException('Invalid retirement set; at least one active category must remain.');
     $bySlug=$categories->keyBy('slug');
     foreach($redirects as $old=>$new){
      if(!$bySlug->has($old)||$bySlug->has($new)||!Category::where('slug',$new)->exists())throw new RuntimeException('Redirect must point to a surviving category on this website.');
     }
     if($this->ledger()->where(fn($q)=>$q->whereIn('category_id',$ids)->orWhereIn('slug',$bySlug->keys()->all()))->exists())throw new RuntimeException('Category retirement already recorded.');
     if(DB::table('category_archive_runs')->where('website_id',$site->id)->where(fn($q)=>$q->whereNotIn('status',['complete','closed'])->orWhereNotNull('pending_group'))->exists())throw new RuntimeException('Finish or close archive runs first.');
     if(DB::table('category_classification_groups')->where('website_id',$site->id)->whereIn('status',['started','uncertain','review'])->exists())throw new RuntimeException('Resolve pending classification groups first.');
     $report=[];$blocked=false;
     $layouts=WebsiteDesign::all();
     foreach($categories as $category){
      $id=(int)$category->id;
      $live=Article::inCategory($id)->count();
      $designRefs=0;
      foreach($layouts as $design)foreach([$design->draft??[],$design->published??[]] as $d){
       $refs=array_merge($d['menu']??[],array_values($d['province_categories']??[]),array_column($d['sections']??[],'category_id'),array_column($d['homepage_blocks']??[],'category_id'));
       if(in_array($id,array_map('intval',$refs),true))$designRefs++;
      }
      $revisions=ArticleRevision::where(fn($q)=>$q->where('snapshot->category_id',$id)->orWhereJsonContains('snapshot->additional_category_ids',$id))->count();
      $report[]=['id'=>$id,'slug'=>$category->slug,'live_articles'=>$live,'design_references'=>$designRefs,'revision_references_preserved'=>$revisions,'redirect_slug'=>$redirects[$category->slug]??null];
      $blocked=$blocked||$live>0||$designRefs>0;
     }
     if($execute && $blocked)throw new RuntimeException('Live article or layout references remain.');
     if($execute){
      foreach($categories as $category){
       DB::table('category_retirements')->insert(['website_id'=>$site->id,'category_id'=>$category->id,'slug'=>$category->slug,'name_ne'=>$category->name_ne,'name_en'=>$category->name_en,'redirect_slug'=>$redirects[$category->slug]??null,'retired_by'=>$actor,'retired_at'=>now()]);
       if(!$category->delete())throw new RuntimeException('Category deletion failed.');
      }
     }
     return ['mode'=>$execute?'EXECUTE':'PREVIEW','status'=>$blocked?'blocked':($execute?'complete':'ready'),'website_id'=>$site->id,'categories_selected'=>count($ids),'categories_retired'=>$execute?count($ids):0,'active_categories'=>Category::count(),'articles'=>Article::count(),'categories'=>$report];
    });
   } finally {$classify->release();}
  } finally {$archive->release();}
  if($execute){PublicFeed::invalidate($site->id);NewsroomCounters::invalidate($site->id);}
  return $result;
 }
}
