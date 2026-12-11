<?php
namespace App\Hosting;
use App\Editorial\CentralMedia;
use App\Models\{CdnSetting,Website};
use App\Tenancy\PlatformDomains;
use Illuminate\Support\Facades\Http;

final class CloudflareCdn{
 public function settings():?CdnSetting{return config('remote.mode')?null:CdnSetting::find(1);}
 private function client(CdnSetting $s){return Http::withToken($s->token)->acceptJson()->asJson()->connectTimeout(3)->timeout(8)->withoutRedirecting();}
 private function api(CdnSetting $s,string $method,string $path,array $data=[]):array{
  if(!preg_match('/^[a-f0-9]{32}$/D',$s->zone_id))throw new \RuntimeException('Invalid zone configuration.');
  $url='https://api.cloudflare.com/client/v4/zones/'.$s->zone_id.$path;
  $response=$method==='GET'?$this->client($s)->get($url,$data):$this->client($s)->post($url,$data);
  if(!$response->successful()||$response->json('success')!==true)throw new \RuntimeException('Cloudflare API request failed (HTTP '.$response->status().').');
  return (array)$response->json('result');
 }
 public function verify(CdnSetting $s):void{
  $zone=$this->api($s,'GET','');
  $host=CentralMedia::host();
  if(($zone['name']??null)!==$s->zone_name||($zone['status']??null)!=='active'||!PlatformDomains::validHost($s->zone_name)||$host===''||!str_ends_with($host,'.'.$s->zone_name))throw new \RuntimeException('The active zone must own the configured central CDN hostname.');
 }
 public function purge(CdnSetting $s,array $prefixes):void{
  $this->verify($s);$host=preg_quote(CentralMedia::host(),'~');
  foreach($prefixes as $p)if(!preg_match('~^'.$host.'/media/[1-9][0-9]*/(?:[1-9][0-9]*/)?$~D',$p))throw new \RuntimeException('Invalid tenant media purge scope.');
  if(!$prefixes||count($prefixes)>20)throw new \RuntimeException('Invalid purge batch.');
  $this->api($s,'POST','/purge_cache',['prefixes'=>array_values($prefixes)]);
 }
 public function ensureDns(CdnSetting $s,Website $site):string{
  $this->verify($s);$host=$site->domain;
  if($site->remote_server_id!==null||!PlatformDomains::managed($host)||PlatformDomains::baseDomain()!==$s->zone_name||!filter_var($s->origin_ipv4,FILTER_VALIDATE_IP,FILTER_FLAG_IPV4|FILTER_FLAG_NO_PRIV_RANGE|FILTER_FLAG_NO_RES_RANGE))throw new \RuntimeException('Not an eligible managed central publisher.');
  $records=$this->api($s,'GET','/dns_records',['name'=>$host,'per_page'=>100]);
  if($records){$matching=false;foreach($records as $record){if(($record['type']??'')==='A'&&($record['content']??'')===$s->origin_ipv4)$matching=true;elseif(in_array($record['type']??'',['A','AAAA','CNAME'],true))throw new \RuntimeException('An existing DNS record conflicts; no changes made.');}if($matching)return 'existing';}
  $this->api($s,'POST','/dns_records',['type'=>'A','name'=>$host,'content'=>$s->origin_ipv4,'ttl'=>300,'proxied'=>false,'comment'=>'Managed central publisher '.$site->id]);
  return 'created';
 }
 public function analytics(CdnSetting $s,?Website $site=null):array{
  $this->verify($s);
  $filter=['datetime_geq'=>now()->subDay()->utc()->format('Y-m-d\TH:i:s\Z'),'datetime_leq'=>now()->utc()->format('Y-m-d\TH:i:s\Z'),'clientRequestHTTPHost'=>CentralMedia::host(),'clientRequestPath_like'=>'/media/'.($site?$site->id.'/':'').'%'];
  $query='query($zone:String!,$filter:ZoneHttpRequestsAdaptiveGroupsFilter_InputObject!){viewer{zones(filter:{zoneTag:$zone}){httpRequestsAdaptiveGroups(limit:100,filter:$filter){count sum{edgeResponseBytes} dimensions{cacheStatus}}}}}';
  $r=$this->client($s)->post('https://api.cloudflare.com/client/v4/graphql',['query'=>$query,'variables'=>['zone'=>$s->zone_id,'filter'=>$filter]]);
  if(!$r->successful()||$r->json('errors')||!is_array($rows=$r->json('data.viewer.zones.0.httpRequestsAdaptiveGroups')))throw new \RuntimeException('Analytics unavailable for this token or plan.');
  $requests=0;$hits=0;$bytes=0;$hitBytes=0;$statuses=[];
  foreach($rows as $row){$n=(int)($row['count']??0);$b=(int)($row['sum']['edgeResponseBytes']??0);$requests+=$n;$bytes+=$b;$status=strtolower((string)($row['dimensions']['cacheStatus']??'unknown'));if($status==='')$status='unknown';$statuses[$status]??=['requests'=>0,'bytes'=>0];$statuses[$status]['requests']+=$n;$statuses[$status]['bytes']+=$b;if($status==='hit'){$hits+=$n;$hitBytes+=$b;}}
  ksort($statuses);return ['statuses'=>$statuses,'requests'=>$requests,'hits'=>$hits,'bytes'=>$bytes,'hit_bytes'=>$hitBytes,'hit_ratio'=>$requests?round(100*$hits/$requests,2):null,'as_of'=>now()->toIso8601String()];
 }
}
