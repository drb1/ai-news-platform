<?php
namespace App\Http\Controllers;
use App\Models\{Organisation,PlatformAudit};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
final class PublisherEnquiryController{
 private function publicHost():void{abort_if(config('remote.mode')||request()->getHost()!==\App\Tenancy\PlatformDomains::publicHost(),404);}
 public function form(){
  $this->publicHost();return response()->view('platform.apply',['planGroups'=>\App\Commercial\PublicPlanCatalogue::groups()])->header('Cache-Control','private, no-store');
 }
 public function submit(Request $r){
  $this->publicHost();$d=$r->validate(['website_type'=>['sometimes','string',\Illuminate\Validation\Rule::in(array_keys(\App\Cms\WebsiteTypes::LABELS))],'publisher'=>'required|string|max:150','contact'=>'required|string|max:150','email'=>'required|email|max:254','domain'=>'nullable|string|max:253','hosting'=>'required|in:managed,self-hosted','licence'=>'required|in:subscription,lifetime,undecided','message'=>'nullable|string|max:2000','consent'=>'accepted','website_url'=>'nullable|size:0']);
  if(!empty($d['domain'])&&!\App\Tenancy\PlatformDomains::validHost(strtolower($d['domain'])))return redirect()->route('platform.apply')->withErrors(['domain'=>'Enter a hostname without https:// or a path.'])->withInput($r->only(['publisher','contact','email','domain','hosting','licence','message','consent']));
  if(($d['website_type']??'news')!=='news')$d['message']=mb_substr('Website category: '.\App\Cms\WebsiteTypes::LABELS[$d['website_type']]."\n".($d['message']??''),0,2000);
  DB::table('publisher_enquiries')->insert(array_intersect_key($d,array_flip(['publisher','contact','email','domain','hosting','licence','message']))+['status'=>'new','created_at'=>now(),'updated_at'=>now()]);
  return redirect()->route('platform.apply')->with('notice','Enquiry received. No licence, website or payment has been created.');
 }
 public function index(){abort_if(config('remote.mode'),404);return view('platform.enquiries',['enquiries'=>DB::table('publisher_enquiries')->latest('id')->paginate(25),'organisations'=>Organisation::orderBy('name')->get(['id','name'])]);}
 public function update(Request $r,int $enquiry){
  abort_if(config('remote.mode'),404);$d=$r->validate(['status'=>'required|in:new,contacted,approved,provisioned,closed','organisation_id'=>'nullable|exists:organisations,id|required_if:status,provisioned']);
  DB::transaction(function()use($d,$enquiry){$row=DB::table('publisher_enquiries')->where('id',$enquiry)->lockForUpdate()->first();abort_unless($row,404);DB::table('publisher_enquiries')->where('id',$enquiry)->update(['status'=>$d['status'],'organisation_id'=>$d['organisation_id']??null,'updated_at'=>now()]);PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>'publisher.enquiry_updated','subject_type'=>'PublisherEnquiry','subject_id'=>$enquiry,'details'=>['status'=>$d['status'],'organisation_id'=>$d['organisation_id']??null]]);});
  return redirect()->route('platform.enquiries')->with('notice','Enquiry updated. Provisioning and licence grant remain explicit operator actions.');
 }
}
