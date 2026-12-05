<?php
namespace App\Hosting;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Fixed trusted API origin. No arbitrary URL, no automatic paid POST retry. */
final class HetznerProvider{
 private function client(){
  $token=(string)config('hosting.hetzner_token');if(!$token)throw new RuntimeException('Configure HOSTING_HETZNER_TOKEN locally.');
  return Http::baseUrl('https://api.hetzner.cloud/v1')->withToken($token)->acceptJson()->asJson()->connectTimeout(5)->timeout(30)->withOptions(['allow_redirects'=>false]);
 }
 public function type(string $name):array{
  $r=$this->client()->get('/server_types',['name'=>$name])->throw()->json('server_types');
  if(!is_array($r)||count($r)!==1||($r[0]['name']??null)!==$name)throw new RuntimeException('Unknown or ambiguous server type.');
  return $r[0];
 }
 public function create(object $q):array{
  $r=$this->client()->post('/servers',['name'=>$q->server_name,'server_type'=>$q->server_type,'location'=>$q->location,'image'=>'ubuntu-24.04','ssh_keys'=>[(int)$q->ssh_key_id],'labels'=>['news-platform-request'=>$q->request_key],'public_net'=>['enable_ipv4'=>true,'enable_ipv6'=>true],'start_after_create'=>true])->throw()->json('server');
  return $this->verify($r,$q);
 }
 public function lookup(object $q):?array{
  $r=$this->client()->get('/servers',['name'=>$q->server_name])->throw()->json('servers');
  if(!is_array($r)||count($r)>1)throw new RuntimeException('Ambiguous provider lookup.');
  return $r?$this->verify($r[0],$q):null;
 }
 private function verify(mixed $r,object $q):array{
  if(!is_array($r)||($r['name']??null)!==$q->server_name||($r['labels']['news-platform-request']??null)!==$q->request_key||($r['server_type']['name']??null)!==$q->server_type||empty($r['id']))throw new RuntimeException('Provider identity mismatch; reconcile manually.');
  return $r;
 }
}
