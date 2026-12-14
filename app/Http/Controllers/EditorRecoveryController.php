<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Models\{Article,MediaAsset};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Storage};
final class EditorRecoveryController{
 public function upload(Request $r,Access $access){
  $access->requirePublisher();$d=$r->validate(['image'=>'required|image|mimes:jpg,jpeg,png,webp|max:5120','credit'=>'nullable|string|max:255','alt_text'=>'nullable|string|max:255']);
  $file=$r->file('image');$path=\App\Editorial\MediaObjects::upload($file,'library');
  abort_unless($path,500);try{$asset=MediaAsset::create(['path'=>$path,'user_id'=>$r->user()->id,'name'=>mb_substr(pathinfo($file->getClientOriginalName(),PATHINFO_FILENAME),0,200),'credit'=>$d['credit']??null,'alt_text'=>$d['alt_text']??null]);}catch(\Throwable $e){\App\Editorial\MediaObjects::delete($path);throw $e;}
  return response()->json(['id'=>$asset->id,'name'=>$asset->name,'alt_text'=>$asset->alt_text,'url'=>route('editorial.media.image',$asset)]);
 }
 private function key(Request $r,Access $access):array{
  $id=$r->integer('article_id');if($id)$access->editable(Article::findOrFail($id));elseif($access->custom())abort_unless($access->canCreateArticles(),403);
  return ['website_id'=>app(CurrentSite::class)->id(),'user_id'=>$r->user()->id,'article_key'=>$id?:0];
 }
 public function recover(Request $r,Access $access){
  $row=DB::table('editor_recoveries')->where($this->key($r,$access))->where('updated_at','>=',now()->subDays(30))->first();
  return response()->json(['draft'=>$row?json_decode($row->payload,true):null,'saved_at'=>$row?->updated_at])->header('Cache-Control','private, no-store');
 }
 public function save(Request $r,Access $access){
  $d=$r->validate(['article_id'=>'nullable|integer|min:1','draft'=>'required|array','draft.rev'=>'required|string','draft.values'=>'required|array','draft.values.*'=>'array|size:2','draft.values.*.0'=>'required|string|max:200','draft.values.*.1'=>'nullable|string']);
  $key=$this->key($r,$access);if($key['article_key'])abort_unless((string)Article::findOrFail($key['article_key'])->revision===$d['draft']['rev'],409,'Article revision changed.');$values=[];
  foreach($d['draft']['values'] as [$name,$value]){if(in_array($name,['_token','_method','revision'],true)||str_contains($name,'password'))continue;$values[]=[$name,$value];}
  DB::table('editor_recoveries')->upsert([$key+['payload'=>json_encode(['rev'=>$d['draft']['rev'],'values'=>$values,'time'=>(int)(microtime(true)*1000)],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'updated_at'=>now()]],array_keys($key),['payload','updated_at']);
  return response()->noContent();
 }
 public function discard(Request $r,Access $access){DB::table('editor_recoveries')->where($this->key($r,$access))->delete();return response()->noContent();}
}