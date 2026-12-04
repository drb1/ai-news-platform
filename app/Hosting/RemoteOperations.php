<?php
namespace App\Hosting;
use App\Models\{RemoteServer,RemoteRelease,Website,User};
use App\Editorial\{PublisherBranding,OwnerAccounts,MediaObjects};
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\{Storage,DB};
use Illuminate\Http\UploadedFile;

/** Only fixed operations; never execute shell text from the control plane. */
final class RemoteOperations{
 public const REPORT='remote-installation/report.json';
 public const APPLIED='remote-installation/config-revision.json';
 public static function validImage(string $image):bool{
  $repo=(string)config('remote.image_repository');
  return $repo!==''&&preg_match('~^'.preg_quote($repo,'~').'@sha256:[a-f0-9]{64}$~D',$image)===1;
 }
 public function desired(RemoteServer $s,bool $active,?string $updatesUntil):?array{
  $r=$s->desiredRelease;
  if(!$active||!$r||!$r->available||($updatesUntil!==null&&$r->created_at->gt(\Illuminate\Support\Carbon::parse($updatesUntil))))return null;
  return ['id'=>$r->id,'version'=>$r->version,'image'=>$r->image,'rollback_safe'=>$r->rollback_safe];
 }
 public function appliedRevision():int{
  try{$disk=Storage::disk('local');return $disk->exists(self::APPLIED)?max(0,(int)$disk->get(self::APPLIED)):0;}catch(\Throwable){return 0;}
 }
 public function report():array{
  try{$disk=Storage::disk('local');$d=$disk->exists(self::REPORT)?json_decode($disk->get(self::REPORT),true):[];return is_array($d)?$d:[];}catch(\Throwable){return [];}
 }
 public function saveReport(array $data):void{
  $disk=Storage::disk('local');$data=array_replace($this->report(),$data);$tmp=self::REPORT.'.'.bin2hex(random_bytes(8)).'.tmp';
  try{if(!$disk->put($tmp,json_encode($data,JSON_THROW_ON_ERROR))||!$disk->move($tmp,self::REPORT))throw new \RuntimeException('Could not write operations report.');}finally{if($disk->exists($tmp))$disk->delete($tmp);}
 }
 public function deployment():array{
  $d=app(RemoteLease::class)->stored();$release=$d['release']??null;
  if(!config('remote.mode')||!$d||($d['active']??false)!==true||!is_array($release)||!self::validImage((string)($release['image']??''))||!preg_match('/^[A-Za-z0-9][A-Za-z0-9_.-]{0,99}$/D',(string)($release['version']??'')))throw new \RuntimeException('No authorised deployment release.');
  return $release;
 }
 /** Apply explicitly queued configuration once. Credentials are never transferred. */
 public function apply(Website $site,array $claims,?string $logoBytes=null):void{
  $revision=(int)($claims['config_revision']??0);$config=$claims['config']??[];
  if($revision<=$this->appliedRevision()||!is_array($config)||($claims['active']??false)!==true)return;
  $written=null;$temp=null;
  try{
   if(!empty($config['logo_sha256'])){
    if(!is_string($logoBytes)||strlen($logoBytes)>5*1024*1024||!hash_equals($config['logo_sha256'],hash('sha256',$logoBytes)))throw new \RuntimeException('Logo digest mismatch.');
    $temp=tempnam(sys_get_temp_dir(),'remote-logo-');if(!$temp||file_put_contents($temp,$logoBytes)!==strlen($logoBytes))throw new \RuntimeException('Logo temporary write failed.');
    $info=@getimagesize($temp);
    if(!$info||$info[0]>4096||$info[1]>4096||!in_array($info['mime'],['image/png','image/jpeg','image/webp'],true))throw new \RuntimeException('Invalid remote logo.');
   }
   $ownerToNotify=null;
   DB::transaction(function()use($site,$config,$temp,&$written,&$ownerToNotify){
    $s=Website::lockForUpdate()->findOrFail($site->id);
    $actor=$s->members()->wherePivot('role','owner')->first()??User::where('role','platform_admin')->first();
    if(!empty($config['owner_email'])){
     $email=strtolower($config['owner_email']);$member=$s->members()->wherePivot('role','owner')->first();
     if(!$member){
      if(User::whereRaw('LOWER(email) = ?',[$email])->exists())throw new \RuntimeException('Owner email already exists locally; resolve it first.');
      $lic=$s->organisation->licence()->with('plan')->firstOrFail();
      if($s->members()->count()>=$lic->plan->editor_limit)throw new \RuntimeException('Owner seat unavailable.');
      $actor=app(OwnerAccounts::class)->create($s,['owner_name'=>$config['owner_name'],'owner_email'=>$email,'password_setup'=>'email']);$ownerToNotify=$actor;
     }elseif(strcasecmp($member->email,$email)!==0)throw new \RuntimeException('Existing owner differs; use local owner management.');
    }
    $changes=array_intersect_key($config,array_flip(['primary_color','secondary_color','remove_logo']));
    if($temp&&!$actor)throw new \RuntimeException('Create a local owner or administrator before applying a logo.');
    if($changes||$temp)app(PublisherBranding::class)->apply($s,$changes,$temp?new UploadedFile($temp,'publisher-logo',null,null,true):null,$actor?->id??0,$written);
   });
   // DB committed; a failed marker write must not delete the referenced logo.
   $written=null;
   if(!Storage::disk('local')->put(self::APPLIED,(string)$revision))throw new \RuntimeException('Revision marker write failed.');
   if($ownerToNotify)app(OwnerAccounts::class)->sendSetup($site->fresh(),$ownerToNotify);
  }catch(\Throwable $e){app(PublisherBranding::class)->cleanup($site,$written);throw $e;}
  finally{if($temp&&is_file($temp))unlink($temp);}
 }
}
