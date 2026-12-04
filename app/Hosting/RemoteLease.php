<?php
namespace App\Hosting;

use App\Models\{Licence,Website};
use Illuminate\Support\Facades\Storage;

/** Detached Ed25519 signatures; only the control plane holds the private key. */
final class RemoteLease{
 public const PATH='remote-installation/lease.json';
 private function decode(string $value,int $length):string{
  $key=base64_decode($value,true);
  if(!is_string($key)||strlen($key)!==$length)throw new \RuntimeException('Invalid signing key or signature.');
  return $key;
 }
 public function publicKey():string{
  $secret=$this->decode((string)config('remote.secret_key'),SODIUM_CRYPTO_SIGN_SECRETKEYBYTES);
  return base64_encode(sodium_crypto_sign_publickey_from_secretkey($secret));
 }
 public function sign(array $claims):array{
  $secret=$this->decode((string)config('remote.secret_key'),SODIUM_CRYPTO_SIGN_SECRETKEYBYTES);
  $body=json_encode($claims,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
  return ['payload'=>base64_encode($body),'signature'=>base64_encode(sodium_crypto_sign_detached($body,$secret))];
 }
 public function verify(array $envelope,?string $nonce=null):array{
  $body=base64_decode((string)($envelope['payload']??''),true);
  if(!is_string($body)||strlen($body)>32768)throw new \RuntimeException('Invalid lease payload.');
  $signature=$this->decode((string)($envelope['signature']??''),SODIUM_CRYPTO_SIGN_BYTES);
  $key=$this->decode((string)config('remote.public_key'),SODIUM_CRYPTO_SIGN_PUBLICKEYBYTES);
  if(!sodium_crypto_sign_verify_detached($signature,$body,$key))throw new \RuntimeException('Invalid lease signature.');
  $d=json_decode($body,true,32,JSON_THROW_ON_ERROR);$id=explode('.',(string)config('remote.token'),2)[0];$now=now()->timestamp;
  if(!is_array($d)||($d['schema']??null)!==1||($d['installation_id']??null)!==$id||($d['domain']??null)!==config('remote.domain')||($nonce!==null&&($d['nonce']??null)!==$nonce)||!is_int($d['issued_at']??null)||!is_int($d['expires_at']??null)||$d['issued_at']>$now+60||$d['expires_at']<=$now||$d['expires_at']>$d['issued_at']+7*86400||!is_array($d['features']??null))throw new \RuntimeException('Lease expired or does not match this installation.');
  return $d;
 }
 public function stored():?array{
  try{$disk=Storage::disk('local');if(!$disk->exists(self::PATH))return null;
   $raw=$disk->get(self::PATH);if(strlen($raw)>50000)return null;
   return $this->verify(json_decode($raw,true,32,JSON_THROW_ON_ERROR));
  }catch(\Throwable){return null;}
 }
 public function permits(Licence $lic,?string $feature=null):bool{
  if(!config('remote.mode'))return true;
  $d=$this->stored();if(!$d||($d['active']??false)!==true)return false;
  if($lic->kind!==($d['kind']??null)||($feature!==null&&!in_array($feature,$d['features'],true)))return false;
  if(!empty($d['ends_at'])&&strtotime($d['ends_at'])<=now()->timestamp)return false;
  return Website::where('organisation_id',$lic->organisation_id)->where('domain',$d['domain'])->whereNull('remote_server_id')->exists();
 }
}
