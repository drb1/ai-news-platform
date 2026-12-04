<?php
namespace App\Editorial;

use App\Models\{MediaAsset,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** One published design for website, newsroom, sign-in and image watermarking. */
final class PublisherBranding{
 public const PRIMARY='#b4232b';
 public const SECONDARY='#142539';
 public static function rules():array{
  return ['primary_color'=>'nullable|string|regex:/^#[0-9a-fA-F]{6}$/D','secondary_color'=>'nullable|string|regex:/^#[0-9a-fA-F]{6}$/D','logo_upload'=>'nullable|image|mimes:jpg,jpeg,png,webp|max:5120|dimensions:max_width=4096,max_height=4096','remove_logo'=>'nullable|boolean'];
 }
 public function apply(Website $site,array $data,?UploadedFile $upload,int $actor,?string &$written):void{
  if($upload&&!empty($data['remove_logo']))throw ValidationException::withMessages(['logo_upload'=>'Choose either a replacement logo or remove the current logo.']);
  if(!$upload&&empty($data['remove_logo'])&&empty($data['primary_color'])&&empty($data['secondary_color']))return;
  app(CurrentSite::class)->run($site,function()use($site,$data,$upload,$actor,&$written){
   Website::lockForUpdate()->findOrFail($site->id);
   $design=app(Design::class);$row=WebsiteDesign::lockForUpdate()->first();
   $published=array_replace($design->defaults(),$row?->published??[]);
   $draft=array_replace($published,$row?->draft??[]);
   $change=[];
   if(!empty($data['primary_color']))$change['accent']=strtolower($data['primary_color']);
   if(!empty($data['secondary_color']))$change['header']=strtolower($data['secondary_color']);
   if($upload){
    $written=MediaObjects::upload($upload,'library');
    $asset=MediaAsset::create(['user_id'=>$actor,'name'=>'Publisher logo','path'=>$written,'alt_text'=>$site->name]);
    $change+=['logo_id'=>$asset->id,'logo_shape'=>'original','logo_trim'=>0];
   }elseif(!empty($data['remove_logo']))$change+=['logo_id'=>null,'logo_shape'=>'original','logo_trim'=>0];
   $values=['published'=>array_replace($published,$change),'draft'=>array_replace($draft,$change),'revision'=>($row?->revision??0)+1,'published_at'=>now()];
   if($row)$row->update($values);else WebsiteDesign::create($values);
  });
 }
 public function cleanup(?Website $site,?string $path):void{
  if(!$site||!$path)return;
  try{app(CurrentSite::class)->run($site,fn()=>MediaObjects::delete($path));}
  catch(\Throwable $e){\Illuminate\Support\Facades\Log::warning('Publisher logo rollback cleanup failed',['website_id'=>$site->id,'exception'=>get_class($e)]);}
 }
 public function settings(Website $site):array{
  return app(CurrentSite::class)->run($site,function(){
   $design=app(Design::class);
   return array_replace($design->defaults(),$design->record()?->published??[]);
  });
 }
}
