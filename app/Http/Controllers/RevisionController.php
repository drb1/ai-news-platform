<?php
namespace App\Http\Controllers;
use App\Models\{Article,ArticleRevision,Category,MediaAsset};
use App\Editorial\{Access,Workflow,ArticleText};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
final class RevisionController{
 public function index(Article $article,Access $access){$access->editable($article);return view('admin.revisions',['article'=>$article,'revisions'=>ArticleRevision::where('article_id',$article->id)->with('actor')->latest('revision')->paginate(20)]);}
 public function restore(Request $r,Article $article,ArticleRevision $revision,Access $access){
 $access->requirePublisher();abort_unless($revision->article_id===$article->id,404);
 DB::transaction(function()use($r,$article,$revision){
  \App\Models\Website::lockForUpdate()->findOrFail(app(\App\Tenancy\CurrentSite::class)->id());
  $a=Article::lockForUpdate()->findOrFail($article->id);abort_unless($r->integer('revision')===$a->revision,409,'Article changed.');
  $data=array_intersect_key($revision->snapshot,array_flip(ArticleRevision::FIELDS));$data=app(\App\Services\CategoryRetirement::class)->restoreCategories($data,$a);$data['source_language']=$data['source_language']??'ne';$data['body_format']=$data['body_format']??'plain';$data['is_short']=(bool)($data['is_short']??false);$data['featured']=(bool)($data['featured']??false);
  $access=app(Access::class);if($access->custom()&&!$access->can('shorts.manage')){abort_if(!empty($data['is_short'])||(!empty($data['youtube_id'])&&Category::whereKey($data['category_id']??0)->whereIn('slug',['shorts','demo-shorts'])->exists()),403);}
  if(!empty($data['image_path'])&&!\App\Editorial\MediaObjects::exists($data['image_path']))abort(422,'The historical featured image is missing.');
  foreach($data['inline_media']??[] as $m){$asset=MediaAsset::findOrFail($m['asset_id']);abort_unless(\App\Editorial\MediaObjects::exists($asset->path),422,'A historical inline image is missing.');}
  if(($data['body_format']??'plain')==='html')$data['body']=ArticleText::sanitize($data['body']);
  $old=$a->status;$a->update($data+['revision'=>$a->revision+1,'status'=>'draft','published_at'=>null,'scheduled_at'=>null,'retained_translation'=>null]);
  $a->outputs()->update(['approved_at'=>null]);app(Workflow::class)->record($a,$old,$r->user()->id,'revision_restored');
 });
 return redirect()->route('admin.edit',$article)->with('notice','Revision restored as a new draft. Review before publishing.');
 }
}