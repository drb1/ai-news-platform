<?php
namespace App\Console\Commands;

use App\Models\{Website,User};
use App\Services\CategoryRetirement;
use App\Tenancy\CurrentSite;
use Illuminate\Console\Command;
use RuntimeException;

final class CategoryRetirementCommand extends Command
{
 protected $signature='news:retire-categories {--domain=} {--owner=} {--confirm-domain=} {--category=*} {--redirect=* : Explicit old-slug:new-slug redirect} {--execute}';
 protected $description='Preview or retire unused categories while preserving editorial and classification history';

 public function handle(): int {
  try {
   $domain=(string)$this->option('domain');
   $site=Website::where('domain',$domain)->where('active',true)->whereNull('remote_server_id')->firstOrFail();
   $owner=User::where('email',$this->option('owner'))->firstOrFail();
   $execute=(bool)$this->option('execute');
   if(!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new RuntimeException('Exact publisher owner required.');
   if($execute && ($domain!==$this->option('confirm-domain')||!app()->isDownForMaintenance()))throw new RuntimeException('Confirm exact domain and enter maintenance mode; stop all other writers before execution.');
   $ids=$this->option('category');
   foreach($ids as $id)if(!ctype_digit($id)||(int)$id<1)throw new RuntimeException('Positive category IDs required.');
   $redirects=[];
   foreach($this->option('redirect') as $entry){
    $parts=explode(':',$entry);
    if(count($parts)!==2||!$parts[0]||!$parts[1]||isset($redirects[$parts[0]]))throw new RuntimeException('Use unique old-slug:new-slug redirects.');
    $redirects[$parts[0]]=$parts[1];
   }
   $result=app(CurrentSite::class)->run($site,fn()=>app(CategoryRetirement::class)->retire(array_map('intval',$ids),$redirects,(int)$owner->id,$execute));
   $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
   return $result['status']==='blocked'?1:0;
  }catch(\Throwable $e){
   $this->error('Retirement stopped: '.($e::class===RuntimeException::class?$e->getMessage():$e::class));
   return 1;
  }
 }
}
