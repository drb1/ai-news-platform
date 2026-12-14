<?php
namespace App\Http\Controllers;
use App\Cms\{ContentLanguage,WebsiteTypes};
use App\Models\{CmsEntry,CmsEnquiry,MediaAsset};
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;

final class UniversalWebsiteController {
 private function site(){ $site=app(CurrentSite::class)->get();abort_unless(WebsiteTypes::enabled($site),404);return $site; }
 private function locale(?string $locale):string{abort_unless(ContentLanguage::valid($locale??'en'),404);return $locale??'en';}
 private function render($site,string $locale,?CmsEntry $entry=null,?string $collection=null){
  $nav=CmsEntry::visible()->where('locale',$locale)->where('type','page')->orderBy('id')->limit(100)->get()->filter(fn($p)=>($p->published['navigation']??false)&&$p->slug!=='home');
  $entries=$collection?CmsEntry::visible()->where('locale',$locale)->where('type',$collection)->latest('published_at')->simplePaginate(12):null;
  $modules=WebsiteTypes::modules($site);
  $homeCollections=[];
  if($entry?->type==='page'&&$entry->slug==='home'||(!$entry&&!$collection)){
   foreach(array_diff($modules,['page']) as $type){
    $rows=CmsEntry::visible()->where('locale',$locale)->where('type',$type)->latest('published_at')->limit(3)->get();
    if($rows->isNotEmpty())$homeCollections[$type]=$rows;
   }
  }
  $languages=CmsEntry::visible()->when($entry,fn($q)=>$q->where('type',$entry->type)->where('slug',$entry->slug),fn($q)=>$q->when($collection,fn($q)=>$q->where('type',$collection)))->select('locale')->distinct()->orderBy('locale')->limit(100)->pluck('locale');
  return response()->view('cms.public',compact('site','locale','entry','collection','nav','entries','modules','homeCollections','languages'))->header('Cache-Control','private, no-store');
 }
 public function home(?string $locale=null){$site=$this->site();$locale=$this->locale($locale);$entry=CmsEntry::visible()->where('locale',$locale)->where('type','page')->where('slug','home')->first();return $this->render($site,$locale,$entry);}
 public function collection(string $locale,string $type){$site=$this->site();$locale=$this->locale($locale);abort_unless(in_array($type,WebsiteTypes::modules($site),true),404);return $this->render($site,$locale,null,$type);}
 public function entry(string $locale,string $type,string $slug){$site=$this->site();$locale=$this->locale($locale);abort_unless(in_array($type,WebsiteTypes::modules($site),true),404);return $this->render($site,$locale,CmsEntry::visible()->where('locale',$locale)->where('type',$type)->where('slug',$slug)->firstOrFail());}
 public function image(int $entry,int $asset){
  $this->site();$row=CmsEntry::visible()->findOrFail($entry);
  abort_unless(collect($row->published['blocks']??[])->contains(fn($b)=>($b['type']??null)==='image'&&(int)($b['asset_id']??0)===$asset),404);
  $media=MediaAsset::findOrFail($asset);
  return \App\Editorial\MediaObjects::response($media->path,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
 }
 public function contact(Request $r){
  $site=$this->site();abort_unless((bool)($site->publisher_profile['cms_contact_enabled']??false),404);
  $d=$r->validate(['name'=>'required|string|max:150','email'=>'required|email|max:254','message'=>'required|string|max:2000','consent'=>'accepted','website_url'=>'nullable|size:0','locale'=>ContentLanguage::rules()]);
  CmsEnquiry::create(array_intersect_key($d,array_flip(['name','email','message'])));
  return redirect()->route('cms.public.home',['locale'=>$d['locale']])->with('notice','Your enquiry has been received.');
 }
 public function sitemap(){
  $site=$this->site();$xml='<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
  $escape=fn($v)=>htmlspecialchars($v,ENT_XML1|ENT_QUOTES,'UTF-8');
  if($site->search_indexing)foreach(CmsEntry::visible()->orderBy('id')->limit(50000)->cursor() as $entry){
   $url=route('cms.public.entry',[$entry->locale,$entry->type,$entry->slug]);
   $xml.='<url><loc>'.$escape($url).'</loc><lastmod>'.$entry->published_at->toAtomString().'</lastmod></url>';
  }
  return response($xml.'</urlset>',200,['Content-Type'=>'application/xml; charset=UTF-8','Cache-Control'=>'private, no-store']);
 }
}
