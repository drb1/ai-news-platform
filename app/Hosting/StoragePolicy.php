<?php
namespace App\Hosting;

use Illuminate\Validation\ValidationException;

/** Agreed allowances, not a live reference to a mutable catalogue package. */
final class StoragePolicy{
 public static function rules():array{return [
  'storage_type'=>'nullable|in:legacy,local,cloud,hybrid',
  'local_allowance_gib'=>'nullable|integer|min:0|max:100000',
  'cloud_allowance_gib'=>'nullable|integer|min:0|max:100000',
  'enforce_storage'=>'nullable|boolean',
  'extra_local_pence'=>'nullable|integer|min:0|max:10000000',
  'extra_cloud_pence'=>'nullable|integer|min:0|max:10000000',
 ];}
 public static function fields():array{return array_keys(self::rules());}
 public static function encode(array $data):?string{
  $type=$data['storage_type']??'legacy';if($type==='legacy')return null;
  $local=(int)($data['local_allowance_gib']??0);$cloud=(int)($data['cloud_allowance_gib']??0);
  if(($type==='local'&&($local<1||$cloud!==0))||($type==='cloud'&&($cloud<1||$local!==0))||($type==='hybrid'&&($local<1||$cloud<1)))throw ValidationException::withMessages(['storage_type'=>'Local needs a positive local allowance only; cloud needs a positive cloud allowance only; hybrid needs both.']);
  return json_encode(['type'=>$type,'local_gib'=>$local,'cloud_gib'=>$cloud,'hard'=>(bool)($data['enforce_storage']??false),'extra_local_pence'=>isset($data['extra_local_pence'])?(int)$data['extra_local_pence']:null,'extra_cloud_pence'=>isset($data['extra_cloud_pence'])?(int)$data['extra_cloud_pence']:null],JSON_THROW_ON_ERROR);
 }
 public static function decode(?string $value):?array{return $value===null?null:json_decode($value,true,512,JSON_THROW_ON_ERROR);}
 public static function apply(array $profile,?string $encoded):array{
  $policy=self::decode($encoded);
  if($policy===null){unset($profile['hosting_storage_policy']);return $profile;}
  $profile['hosting_storage_policy']=$policy;
  if($policy['type']==='local'){$profile['media_storage_mode']='local';unset($profile['media_storage_uuid']);}
  // A cloud package does not create a paid bucket or silently redirect to local storage.
  return $profile;
 }
 public static function assertDestination(?array $policy,bool $remote):void{
  if(!$policy)return;
  if(($policy['type']==='cloud'&&!$remote)||($policy['type']==='local'&&$remote))throw new \RuntimeException('Media destination is incompatible with the hosting storage plan. Configure a matching storage destination.');
 }
 public static function level(?int $bytes,int $gib):?string{
  if($bytes===null)return null;
  if($gib===0)return $bytes>0?'excluded':null;
  $ratio=$bytes/($gib*1073741824);
  return $ratio>=1?'limit':($ratio>=.9?'90%':($ratio>=.8?'80%':'normal'));
 }
}
