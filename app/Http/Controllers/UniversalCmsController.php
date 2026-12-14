<?php
namespace App\Http\Controllers;
use App\Billing\Entitlements;
use App\Cms\{ContentLanguage,ContentTranslation,EntryData,WebsiteTypes};
use App\Editorial\Access;
use App\Models\{CmsEntry,CmsEnquiry,MediaAsset,Website};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

final class UniversalCmsController{
 private function site():Website{
  $site=app(CurrentSite::class)->get();abort_unless(WebsiteTypes::enabled($site),404);return $site;
 }
 private function staff():Website{
  $site=$this->site();app(Access::class)->requirePermission('cms.content');app(Entitlements::class)->require('cms');return $site;
 }
 private function type(string $type,Website $site):void{abort_unless(in_array($type,WebsiteTypes::modules($site),true),404);}
 private function form(CmsEntry $entry,Website $site){
  $assets=MediaAsset::latest('id')->limit(100)->get(['id','name']);
  $selected=collect($entry->draft['blocks']??[])->pluck('asset_id')->filter()->unique();
  $assets=$assets->merge(MediaAsset::whereIn('id',$selected)->get(['id','name']))->unique('id');
  return response()->view('cms.edit',compact('site','entry','assets'))->header('Cache-Control','private, no-store');
 }
 public function index(Request $r){
  $site=$this->staff();$type=$r->validate(['type'=>'nullable|string|max:32'])['type']??null;
  if($type!==null)$this->type($type,$site);
  $entries=CmsEntry::when($type,fn($q)=>$q->where('type',$type))->latest('updated_at')->orderByDesc('id')->simplePaginate(25)->withQueryString();
  return response()->view('cms.index',compact('site','entries','type'))->header('Cache-Control','private, no-store');
 }
 public function create(string $type){
  $site=$this->staff();$this->type($type,$site);
  $entry=new CmsEntry(['type'=>$type,'locale'=>'en','slug'=>'','draft'=>['title'=>'','blocks'=>[['type'=>'hero','heading'=>'','text'=>'']]],'revision'=>1]);return $this->form($entry,$site);
 }
 public function edit(int $entry){$site=$this->staff();return $this->form(CmsEntry::findOrFail($entry),$site);}
 public function save(Request $r,?int $entry=null){
  $site=$this->staff();
  $d=$r->validate(['type'=>['required',Rule::in(WebsiteTypes::modules($site))],'locale'=>ContentLanguage::rules(),'slug'=>'required|string|max:120|regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/D','revision'=>'required|integer|min:1','action'=>'required|in:draft,publish,unpublish']);
  $payload=EntryData::validate($site,$d['type'],$r->all());
  $saved=DB::transaction(function()use($site,$entry,$d,$payload){
   Website::lockForUpdate()->findOrFail($site->id);
   $row=$entry?CmsEntry::lockForUpdate()->findOrFail($entry):new CmsEntry;
   if($row->exists){
    abort_unless($row->revision===(int)$d['revision'],409,'Another editor changed this page. Reload before saving.');
    abort_unless($row->type===$d['type']&&$row->locale===$d['locale']&&$row->slug===$d['slug'],422,'Existing URLs and content types are immutable.');
   }else abort_if(CmsEntry::where('type',$d['type'])->where('locale',$d['locale'])->where('slug',$d['slug'])->exists(),422,'This URL already exists.');
   if(!$row->exists){$row->fill(['type'=>$d['type'],'locale'=>$d['locale'],'slug'=>$d['slug'],'revision'=>1]);}
   else $row->revision++;
   $row->draft=$payload;
   if($d['action']==='publish'){$row->published=$payload;$row->published_at=now();}
   if($d['action']==='unpublish'){$row->published=null;$row->published_at=null;}
   $row->save();return $row;
  },3);
  return redirect()->route('cms.edit',$saved->id)->with('notice',match($d['action']){'publish'=>'Published successfully.','unpublish'=>'Removed from public view.',default=>'Draft saved. Published content is unchanged.'});
 }
 public function translate(Request $r,int $entry){
  $site=$this->staff();$d=$r->validate(['target_locale'=>ContentLanguage::rules(),'revision'=>'required|integer|min:1']);
  $source=CmsEntry::findOrFail($entry);
  abort_unless($source->revision===(int)$d['revision'],409,'Reload the saved source before translating.');
  abort_if(CmsEntry::where('type',$source->type)->where('slug',$source->slug)->where('locale',$d['target_locale'])->exists(),422,'This language edition already exists. Edit it separately.');
  $data=app(ContentTranslation::class)->suggest($source,$d['target_locale']);
  $entry=new CmsEntry(['type'=>$source->type,'locale'=>$d['target_locale'],'slug'=>$source->slug,'revision'=>1,'draft'=>$data]);
  return $this->form($entry,$site);
 }
 public function aiDraft(Request $r){
  $this->staff();$d=$r->validate(['brief'=>'required|string|max:2500','locale'=>ContentLanguage::rules()]);
  $draft=app(\App\Cms\PageDraftAssistant::class)->suggest($d['brief'],$d['locale']);
  return response()->view('cms.ai-draft',['draft'=>$draft,'locale'=>$d['locale']])->header('Cache-Control','private, no-store');
 }
 public function settings(Request $r){
  $site=$this->staff();app(Access::class)->requireOwner();
  $d=$r->validate(['theme'=>'required|in:editorial,modern,classic','contact_enabled'=>'nullable|boolean']);
  DB::transaction(function()use($site,$d){
   $fresh=Website::lockForUpdate()->findOrFail($site->id);$p=$fresh->publisher_profile??[];
   $p['cms_theme']=$d['theme'];$p['cms_contact_enabled']=(bool)($d['contact_enabled']??false);$fresh->update(['publisher_profile'=>$p]);
  });
  return back()->with('notice','Website settings saved.');
 }
 public function enquiries(){
  $site=$this->staff();app(Access::class)->requireOwner();$enquiries=CmsEnquiry::latest('id')->simplePaginate(25);
  return response()->view('cms.enquiries',compact('site','enquiries'))->header('Cache-Control','private, no-store');
 }
 public function enquiryStatus(Request $r,int $enquiry){
  $this->staff();app(Access::class)->requireOwner();$d=$r->validate(['status'=>'required|in:new,reviewed,closed']);
  CmsEnquiry::findOrFail($enquiry)->update($d);return back()->with('notice','Enquiry status updated.');
 }
}
