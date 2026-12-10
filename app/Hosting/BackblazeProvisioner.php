<?php
namespace App\Hosting;
use App\Models\{Website,PublisherStorageProfile,PlatformAudit};
use Illuminate\Support\Facades\{DB,Http};
use Illuminate\Support\Str;
use RuntimeException;

final class BackblazeProvisioner{
 public static function enabled():bool{return !config('remote.mode')&&config('hosting.backblaze.enabled')&&filled(config('hosting.backblaze.key'))&&filled(config('hosting.backblaze.secret'));}
 private function client(){return Http::acceptJson()->asJson()->connectTimeout(5)->timeout(12)->withoutRedirecting();}
 private function auth(string $key,string $secret):array{
  try{$r=$this->client()->withBasicAuth($key,$secret)->get('https://api.backblazeb2.com/b2api/v4/b2_authorize_account');}catch(\Throwable){throw new RuntimeException('Backblaze authorisation unavailable.');}
  if(!$r->successful())throw new RuntimeException('Backblaze authorisation failed. Check application key.');
  $j=$r->json();$s=$j['apiInfo']['storageApi']??[];
  if(!is_string($j['accountId']??null)||!is_string($j['authorizationToken']??null)||!preg_match('~^https://api[0-9]+\.backblazeb2\.com$~D',$s['apiUrl']??'')||!preg_match('~^https://s3\.((?:us|eu|ap|ca|sa|me|af)-[a-z]+-[0-9]{3})\.backblazeb2\.com$~D',$s['s3ApiUrl']??'',$m))throw new RuntimeException('Unexpected Backblaze authorisation response.');
  return ['account'=>$j['accountId'],'token'=>$j['authorizationToken'],'url'=>$s['apiUrl'],'region'=>$m[1],'caps'=>$s['allowed']['capabilities']??[],'restricted'=>$s['allowed']['buckets']??null];
 }
 private function session():array{
  if(!self::enabled())throw new RuntimeException('Backblaze provisioning is disabled or not configured.');
  $s=$this->auth((string)config('hosting.backblaze.key'),(string)config('hosting.backblaze.secret'));
  if($s['restricted']!==null||array_diff(['listBuckets','writeBuckets','writeKeys','deleteKeys','readBucketEncryption','writeBucketEncryption'],$s['caps']))throw new RuntimeException('Management key lacks required account-level capabilities.');
  // writeKeys effectively grants full account access; independently verify the backup account.
  $backup=config('filesystems.disks.news_backups');
  if(config('filesystems.news_backup_destination')!=='s3'||!preg_match('~^https://s3\.[a-z0-9-]+\.backblazeb2\.com$~D',$backup['endpoint']??'')||!filled($backup['key']??null)||!filled($backup['secret']??null))throw new RuntimeException('Configure independent Backblaze system backup credentials first.');
  $b=$this->auth((string)$backup['key'],(string)$backup['secret']);
  if(hash_equals($b['account'],$s['account']))throw new RuntimeException('Provisioning and system backups must use different Backblaze accounts.');
  return $s;
 }
 private function call(array $s,string $method,array $data):array{
  try{$r=$this->client()->withHeaders(['Authorization'=>$s['token']])->post($s['url'].'/b2api/v4/'.$method,$data);}catch(\Throwable){throw new RuntimeException('Backblaze request unavailable. Reconcile created resources before retrying.');}
  if(!$r->successful()||!is_array($r->json()))throw new RuntimeException('Backblaze request failed (HTTP '.$r->status().'). Check permissions and account limits.');
  return $r->json();
 }
 private function buckets(array $s):array{
  $r=$this->call($s,'b2_list_buckets',['accountId'=>$s['account']]);
  if(!is_array($r['buckets']??null))throw new RuntimeException('Unexpected bucket list response.');
  return $r['buckets'];
 }
 public function inventory():array{
  $s=$this->session();
  return ['region'=>$s['region'],'buckets'=>array_map(fn($b)=>['name'=>$b['bucketName']??'','type'=>$b['bucketType']??'','encryption'=>$b['defaultServerSideEncryption']['value']['mode']??'Unknown','retention'=>$b['lifecycleRules']??[]],$this->buckets($s))];
 }
 public function provision(Website $website,string $name,?int $retention,int $operator,PublisherStorage $storage):PublisherStorageProfile{
  if(!preg_match('/^[a-z0-9][a-z0-9-]{4,61}[a-z0-9]$/D',$name)||str_starts_with($name,'b2-')||($retention!==null&&($retention<7||$retention>365)))throw new RuntimeException('Invalid bucket name or retention.');
  $s=$this->session();$keyId=null;
  try{
   return DB::transaction(function()use($website,$name,$retention,$operator,$storage,$s,&$keyId){
    $site=Website::lockForUpdate()->findOrFail($website->id);
    if(($site->publisher_profile['hosting_storage_policy']['type']??null)==='local')throw new RuntimeException('Local-only hosting terms exclude cloud uploads.');
    if($site->remote_server_id||config('remote.mode'))throw new RuntimeException('Only central publishers can be provisioned here.');
    if(PublisherStorageProfile::where('website_id',$site->id)->where('purpose','media')->where('provider','backblaze')->exists()||!empty($site->publisher_profile['media_storage_uuid']))throw new RuntimeException('Publisher already has a media bucket.');
    if(PublisherStorageProfile::where('provider','backblaze')->where('bucket',$name)->exists())throw new RuntimeException('Bucket is already recorded by the platform.');
    // Authenticated marker permits recovery after a partial creation, but never adopts arbitrary buckets.
    $marker=hash_hmac('sha256','publisher-media:'.$site->id.':'.$name,(string)config('app.key'));
    $bucket=null;
    foreach($this->buckets($s) as $b)if(strcasecmp($b['bucketName']??'',$name)===0){$bucket=$b;break;}
    if($bucket){
     if(($bucket['bucketInfo']['newsPlatformOwner']??'')!==$marker)throw new RuntimeException('Bucket name is already in use.');
    }else{
     $data=['accountId'=>$s['account'],'bucketName'=>$name,'bucketType'=>'allPrivate','bucketInfo'=>['newsPlatformOwner'=>$marker],'defaultServerSideEncryption'=>['mode'=>'SSE-B2','algorithm'=>'AES256']];
     if($retention!==null)$data['lifecycleRules']=[['fileNamePrefix'=>'','daysFromUploadingToHiding'=>null,'daysFromHidingToDeleting'=>$retention]];
     $bucket=$this->call($s,'b2_create_bucket',$data);
    }
    $bucketId=$bucket['bucketId']??null;
    if(!is_string($bucketId)||$bucketId===''||($bucket['bucketType']??null)!=='allPrivate'||($bucket['bucketName']??null)!==$name||($bucket['defaultServerSideEncryption']['value']['mode']??null)!=='SSE-B2')throw new RuntimeException('Bucket privacy or encryption could not be verified.');
    $caps=['listBuckets','readBuckets','listFiles','readFiles','writeFiles','deleteFiles'];
    $key=$this->call($s,'b2_create_key',['accountId'=>$s['account'],'keyName'=>'news-media-'.$site->id.'-'.Str::lower(Str::random(12)),'capabilities'=>$caps,'bucketIds'=>[$bucketId]]);
    $keyId=is_string($key['applicationKeyId']??null)?$key['applicationKeyId']:null;
    if(!$keyId||!is_string($key['applicationKey']??null)||$key['applicationKey']===''||($key['bucketIds']??null)!==[$bucketId]||array_diff($caps,$key['capabilities']??[])||array_diff($key['capabilities']??[],$caps))throw new RuntimeException('Restricted application key could not be verified.');
    $p=new PublisherStorageProfile(['website_id'=>$site->id,'uuid'=>(string)Str::uuid(),'purpose'=>'media','provider'=>'backblaze','bucket'=>$name,'region'=>$s['region'],'credentials'=>['key'=>$keyId,'secret'=>$key['applicationKey']]]);
    try{$storage->test($p);}catch(\Throwable){throw new RuntimeException('New bucket failed S3 connection verification.');}
    $p->save();$settings=$site->publisher_profile??[];$settings['media_storage_uuid']=$p->uuid;$settings['media_storage_mode']='own';$site->update(['publisher_profile'=>$settings]);
    PlatformAudit::create(['user_id'=>$operator,'action'=>'website.backblaze_provisioned','subject_type'=>'Website','subject_id'=>$site->id,'details'=>['bucket'=>$name,'profile'=>$p->uuid,'retention_days'=>$retention]]);
    return $p;
   });
  }catch(\Throwable $e){
   if($keyId){
    try{$this->call($s,'b2_delete_key',['applicationKeyId'=>$keyId]);}catch(\Throwable){throw new RuntimeException('Provisioning failed; newly issued key may need manual revocation. No bucket was automatically deleted.');}
   }
   throw new RuntimeException('Provisioning did not complete. Check existing bucket, account permissions and connection; a created private bucket may remain for safe retry.');
  }
 }
}
