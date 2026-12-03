<?php
namespace App\Security;
final class PlatformTotp{
 private const ALPHABET='ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
 public static function required():bool{return (bool)(config('lnn.platform_mfa_required')??app()->environment('production'));}
 public static function secret():string{
  $bits='';foreach(str_split(random_bytes(20)) as $c)$bits.=str_pad(decbin(ord($c)),8,'0',STR_PAD_LEFT);
  $out='';foreach(str_split($bits,5) as $b)$out.=self::ALPHABET[bindec($b)];return $out;
 }
 public static function code(string $secret,int $step):string{
  $bits='';foreach(str_split($secret) as $c){$n=strpos(self::ALPHABET,$c);if($n===false)throw new \InvalidArgumentException('Invalid authenticator secret.');$bits.=str_pad(decbin($n),5,'0',STR_PAD_LEFT);}
  $key='';foreach(str_split($bits,8) as $b)if(strlen($b)===8)$key.=chr(bindec($b));
  $digest=hash_hmac('sha1',pack('N2',intdiv($step,4294967296),$step%4294967296),$key,true);
  $offset=ord($digest[19])&15;$value=unpack('N',substr($digest,$offset,4))[1]&0x7fffffff;
  return str_pad((string)($value%1000000),6,'0',STR_PAD_LEFT);
 }
 public static function match(string $secret,string $code,?int $last):?int{
  if(!preg_match('/^[0-9]{6}$/D',$code))return null;
  $step=intdiv(now()->timestamp,30);
  foreach([$step,$step-1,$step+1] as $candidate)if($candidate>=0&&($last===null||$candidate>$last)&&hash_equals(self::code($secret,$candidate),$code))return $candidate;
  return null;
 }
 public static function verified(\Illuminate\Http\Request $r,\App\Models\User $user):bool{
  return $r->session()->get('platform.mfa.user')===$user->id&&(string)$r->session()->get('platform.mfa.version')===(string)$user->session_version;
 }
}
