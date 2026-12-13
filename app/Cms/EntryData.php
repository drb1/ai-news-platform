<?php
namespace App\Cms;
use App\Models\{MediaAsset,Website};
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Illuminate\Validation\Rule;

/** Typed sections only: text is escaped by Blade, no user-supplied HTML, script or CSS. */
final class EntryData {
 public const BLOCKS=['hero'=>'Hero','text'=>'Text section','image'=>'Image','cta'=>'Call to action','quote'=>'Quote / testimonial'];
 public static function validate(Website $site,string $type,array $input):array{
  abort_unless(in_array($type,WebsiteTypes::modules($site),true),404);
  $d=Validator::make($input,[
   'title'=>'required|string|max:200','summary'=>'nullable|string|max:500','seo_description'=>'nullable|string|max:320',
   'navigation'=>'nullable|boolean','blocks'=>'nullable|array|max:24','blocks.*'=>'array:type,heading,text,asset_id,link,label',
   'blocks.*.type'=>['required',Rule::in(array_keys(self::BLOCKS))],
   'blocks.*.heading'=>'nullable|string|max:200','blocks.*.text'=>'nullable|string|max:5000',
   'blocks.*.asset_id'=>'nullable|integer|min:1','blocks.*.link'=>'nullable|string|max:500','blocks.*.label'=>'nullable|string|max:100',
   'fields'=>'nullable|array','fields.*'=>'nullable|string|max:500',
  ])->validate();
  $blocks=[];
  foreach($d['blocks']??[] as $i=>$block){
   $link=trim($block['link']??'');
   if($link!==''&&!self::safeLink($link))throw ValidationException::withMessages(["blocks.$i.link"=>'Use an HTTPS URL or a local absolute path.']);
   $id=$block['type']==='image'?(int)($block['asset_id']??0):0;
   if($block['type']==='image'&&(!$id||!MediaAsset::whereKey($id)->exists()))throw ValidationException::withMessages(["blocks.$i.asset_id"=>'Choose an image from this website’s media library.']);
   $blocks[]=['type'=>$block['type'],'heading'=>trim($block['heading']??''),'text'=>trim($block['text']??''),'asset_id'=>$id?:null,'link'=>$block['type']==='cta'?$link:'','label'=>trim($block['label']??'')];
  }
  $fields=[];
  foreach(WebsiteTypes::FIELDS[$type]??[] as $key=>$label)$fields[$key]=trim($d['fields'][$key]??'');
  return ['title'=>trim($d['title']),'summary'=>trim($d['summary']??''),'seo_description'=>trim($d['seo_description']??''),'navigation'=>$type==='page'&&(bool)($d['navigation']??false),'blocks'=>$blocks,'fields'=>$fields];
 }
 public static function safeLink(string $link):bool{
  if(preg_match('/[\x00-\x20\x7f\\\\]/',$link))return false;
  if(str_starts_with($link,'/')&&!str_starts_with($link,'//'))return true;
  $parts=parse_url($link);
  return is_array($parts)&&($parts['scheme']??null)==='https'&&!empty($parts['host'])&&!isset($parts['user'])&&!isset($parts['pass'])&&filter_var($link,FILTER_VALIDATE_URL)!==false;
 }
}
