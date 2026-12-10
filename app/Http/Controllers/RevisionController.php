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
  $a=Article::lockForUpdate()->findOrFail($article->id);abort_unless($r->integer('revision')===$a->revision,409,'Article changed.');
  $data=array_intersect_key($revision->snapshot,array_flip(ArticleRevision::FIELDS));Category::findOrFail($data['category_id']);$data['additional_category_ids']=array_values(array_filter(array_map('intval',$data['additional_category_ids']??[]),fn($id)=>$id!==(int)$data['category_id']));abort_unless(Category::whereIn('id',$data['additional_category_ids'])->count()===count($data['additional_category_ids']),422,'A historical category is missing.');$data['source_language']=$data['source_language']??'ne';$data['is_short']=(bool)($data['is_short']??false);$data['featured']=(bool)($data['featured']??false);
  if(!empty($data['image_path'])&&!\App\Editorial\MediaObjects::exists($data['image_path']))abort(422,'The historical featured image is missing.');
  foreach($data['inline_media']??[] as $m){$asset=MediaAsset::findOrFail($m['asset_id']);abort_unless(\App\Editorial\MediaObjects::exists($asset->path),422,'A historical inline image is missing.');}
  if(($data['body_format']??'plain')==='html')$data['body']=ArticleText::sanitize($data['body']);
  $old=$a->status;$a->update($data+['revision'=>$a->revision+1,'status'=>'draft','published_at'=>null,'scheduled_at'=>null,'retained_translation'=>null]);
  $a->outputs()->update(['approved_at'=>null]);app(Workflow::class)->record($a,$old,$r->user()->id,'revision_restored');
 });
 return redirect()->route('admin.edit',$article)->with('notice','Revision restored as a new draft. Review before publishing.');
 }
}