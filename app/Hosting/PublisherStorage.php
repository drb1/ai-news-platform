<?php
namespace App\Hosting;
use App\Models\{PublisherStorageProfile,Website};
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
final class PublisherStorage{
 public static function rules():array{return ['provider'=>'required|in:s3,spaces,r2,contabo,backblaze','bucket'=>'required|string|regex:/^[a-z0-9][a-z0-9-]{1,61}[a-z0-9]$/D','region'=>'required|string|max:40','account'=>'nullable|string|regex:/^[a-f0-9]{32}$/D','access_key'=>'required|string|max:256','secret_key'=>'required|string|max:512'];}
 public function config(PublisherStorageProfile $p):array{
  $region=$p->region;$endpoint=null;
  // No user-supplied arbitrary endpoints: avoid sending credentials to private services.
  if($p->provider==='spaces'){if(!preg_match('/^(?:nyc[123]|sfo[23]|ams3|sgp1|fra1|lon1|blr1|syd1|tor1|atl1|ric1)$/D',$region))throw new \RuntimeException('Unsupported Spaces region.');$endpoint='https://'.$region.'.digitaloceanspaces.com';}
  elseif($p->provider==='r2'){if(!preg_match('/^[a-f0-9]{32}$/D',(string)$p->account)||$region!=='auto')throw new \RuntimeException('R2 requires an account ID and auto region.');$endpoint='https://'.$p->account.'.r2.cloudflarestorage.com';}
  elseif($p->provider==='s3'){if(!preg_match('/^(?:us|eu|ap|sa|ca|me|af|il|mx)-[a-z]+-[0-9]$/D',$region))throw new \RuntimeException('Unsupported AWS region.');$endpoint='https://s3.'.$region.'.amazonaws.com';}
  elseif($p->provider==='backblaze'){
   // Accept a region identifier only, never an arbitrary endpoint.
   if(!preg_match('/^(?:us|eu|ap|ca|sa|me|af)-[a-z]+-[0-9]{3}$/D',$region))throw new \RuntimeException('Unsupported Backblaze B2 region. Use the full S3 endpoint region.');
   $endpoint='https://s3.'.$region.'.backblazeb2.com';
  }
  elseif($p->provider==='contabo'){
   // Region is the storage location, not the S3 signature region.
   $endpoint=match($region){
    'eu2'=>'https://eu2.contabostorage.com',
    'usc1'=>'https://usc1.contabostorage.com',
    'sin1'=>'https://sin1.contabostorage.com',
    default=>throw new \RuntimeException('Unsupported Contabo storage region.'),
   };
   $region='default';
  }
  else throw new \RuntimeException('Unsupported provider.');
  return ['driver'=>'s3','key'=>$p->credentials['key'],'secret'=>$p->credentials['secret'],'region'=>$region,'bucket'=>$p->bucket,'endpoint'=>$endpoint,'use_path_style_endpoint'=>true,'visibility'=>'private','throw'=>true,'http'=>['connect_timeout'=>5,'timeout'=>30,'allow_redirects'=>false]];
 }
 public function disk(PublisherStorageProfile $p){return Storage::build($this->config($p));}
 public function profile(Website $site,string $purpose,string $uuid):PublisherStorageProfile{return PublisherStorageProfile::where('website_id',$site->id)->where('purpose',$purpose)->where('uuid',$uuid)->firstOrFail();}
 public function active(Website $site,string $purpose):?PublisherStorageProfile{
  $uuid=$site->publisher_profile[$purpose.'_storage_uuid']??null;
  return $uuid?$this->profile($site,$purpose,$uuid):null;
 }
 public function test(PublisherStorageProfile $p):void{
  $disk=$this->disk($p);$path='sites/'.$p->website_id.'/connection-check/'.Str::uuid().'.txt';$bytes=random_bytes(32);
  try{if(!$disk->put($path,$bytes)||!hash_equals($bytes,$disk->get($path)))throw new \RuntimeException('Storage verification failed.');}
  finally{if($disk->exists($path))$disk->delete($path);}
  // Verify list permission as required for inventory/backup. Consume at most one entry.
  foreach($disk->getDriver()->listContents('sites/'.$p->website_id,false) as $entry)break;
 }
 /** Verify the exact storage-profile namespace, not merely the tenant ID. */
 public static function ownsObject(array $source,string $path):bool{
  if(!str_starts_with($path,rtrim($source['prefix'],'/').'/')||!\App\Editorial\MediaObjects::remote($path))return false;
  $dedicated=preg_match('~^sites/[0-9]+/objects/b-[a-f0-9-]{36}/~D',$path)===1;
  return $source['uuid']!==null?$dedicated:!$dedicated;
 }
 /** All historical profiles remain readable even after selecting a different destination. */
 public function objectSources(Website $site):iterable{
  if(config('filesystems.disks.news_objects.bucket'))yield ['disk'=>Storage::disk('news_objects'),'prefix'=>'sites/'.$site->id.'/objects','uuid'=>null];
  foreach(PublisherStorageProfile::where('website_id',$site->id)->where('purpose','media')->cursor() as $profile)
   yield ['disk'=>$this->disk($profile),'prefix'=>'sites/'.$site->id.'/objects/b-'.$profile->uuid,'uuid'=>$profile->uuid];
 }
}
