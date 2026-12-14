<?php
namespace App\Tenancy;
class CustomDomainDns{
 public function owns(string $host,string $token):bool{
  foreach(@dns_get_record('_news-platform.'.$host.'.',DNS_TXT)?:[] as $r)if(hash_equals('news-platform='.$token,(string)($r['txt']??'')))return true;
  return false;
 }
 /** Direct DNS only: an unexpected AAAA, A or CNAME chain fails closed. */
 public function pointsHere(string $host,string $ipv4):bool{
  $seen=[];
  for($i=0;$i<8;$i++){
   if(!PlatformDomains::validHost($host)||isset($seen[$host]))return false;
   $seen[$host]=true;$records=@dns_get_record($host.'.',DNS_A|DNS_AAAA|DNS_CNAME);
   if(!is_array($records)||!$records)return false;
   $a=[];$aliases=[];
   foreach($records as $r){
    if(($r['type']??'')==='AAAA')return false;
    if(($r['type']??'')==='A')$a[]=$r['ip']??'';
    if(($r['type']??'')==='CNAME')$aliases[]=strtolower(rtrim((string)($r['target']??''),'.'));
   }
   if($a)return count(array_unique($a))===1&&$a[0]===$ipv4;
   if(count(array_unique($aliases))!==1)return false;
   $host=$aliases[0];
  }
  return false;
 }
}
