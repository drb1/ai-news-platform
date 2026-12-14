<?php
namespace App\Http\Controllers;
use App\Editorial\{Access,MediaObjects};
use App\Models\{WebsiteNotice,MediaAsset};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
final class WebsiteNoticeController{
 public function index(Access $access){$access->requirePermission('notices.manage');return view('admin.website-notices',['notices'=>WebsiteNotice::with('media')->orderBy('rank')->orderBy('id')->paginate(25)]);}
 public function form(Access $access,?WebsiteNotice $notice=null){$access->requirePermission('notices.manage');return view('admin.website-notice-form',['notice'=>$notice??new WebsiteNotice]);}
 public function save(Request $r,Access $access,?WebsiteNotice $notice=null){
  $access->requirePermission('notices.manage');
  $d=$r->validate(['title'=>'required|string|max:200','body'=>'nullable|string|max:5000','rank'=>'required|integer|min:1|max:9999','active'=>'nullable|boolean','starts_at'=>'nullable|date','ends_at'=>['nullable','date',...($r->filled('starts_at')?['after:starts_at']:[])],'image'=>'nullable|image|mimes:jpg,jpeg,png,webp,gif|max:10240','remove_image'=>'nullable|boolean','video_url'=>'nullable|url:https|max:2048','link_url'=>'nullable|url:https|max:2048']);
  if(!empty($d['video_url'])&&!preg_match('~\.(mp4|webm)(?:$|[?#])~i',$d['video_url']))throw \Illuminate\Validation\ValidationException::withMessages(['video_url'=>'Use a direct HTTPS MP4 or WebM video URL.']);
  $d['active']=$r->boolean('active');$path=null;
  try{if($r->hasFile('image'))$path=MediaObjects::upload($r->file('image'),'library');
   DB::transaction(function()use($r,$d,$notice,$path){
    $n=$notice?WebsiteNotice::lockForUpdate()->findOrFail($notice->id):new WebsiteNotice;
    $values=collect($d)->except(['image','remove_image'])->all();
    if($r->boolean('remove_image'))$values['media_asset_id']=null;
    if($path){$asset=MediaAsset::create(['user_id'=>$r->user()->id,'name'=>$d['title'],'alt_text'=>$d['title'],'path'=>$path]);$values['media_asset_id']=$asset->id;}
    $n->fill($values)->save();
   });
  }catch(\Throwable $e){if($path)MediaObjects::delete($path);throw $e;}
  return redirect()->route('editorial.notices')->with('notice','Website notice saved.');
 }
 public function destroy(Access $access,WebsiteNotice $notice){$access->requirePermission('notices.manage');$notice->delete();return back()->with('notice','Notice removed. Images remain in the media library.');}
 public function image(WebsiteNotice $notice){$n=WebsiteNotice::visible()->with('media')->findOrFail($notice->id);abort_unless($n->media,404);return MediaObjects::response($n->media->path,['Cache-Control'=>'private, no-cache','X-Content-Type-Options'=>'nosniff']);}
 public function publicList(){
  $notices=WebsiteNotice::visible()->orderBy('rank')->orderBy('id')->limit(30)->get();
  return response()->json(['notices'=>$notices->map(fn($n)=>['id'=>$n->id,'version'=>$n->updated_at?->timestamp,'title'=>$n->title,'body'=>$n->body,'rank'=>$n->rank,'image'=>$n->media_asset_id?route('website.notice.image',$n,false):null,'video'=>$n->video_url,'link'=>$n->link_url])->values()])->header('Cache-Control','private, no-store');
 }
}
