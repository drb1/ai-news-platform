<?php
namespace App\Editorial;
use App\Models\Website;
final class DomainVerification{
 public function verify(Website $site):bool{
  if(!$site->domain_token||!preg_match('/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',$site->domain))return false;
  $expected='news-platform='.$site->domain_token;
  foreach(@dns_get_record('_news-platform.'.$site->domain.'.',DNS_TXT)?:[] as $row){
   if(hash_equals($expected,(string)($row['txt']??''))){$site->forceFill(['domain_verified_at'=>now()])->save();return true;}
  }
  return false;
 }
}