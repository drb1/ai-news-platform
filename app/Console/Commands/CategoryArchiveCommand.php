<?php
namespace App\Console\Commands;
use App\Models\{Website,User};
use App\Services\CategoryArchiveRunner;
use App\Tenancy\CurrentSite;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;
final class CategoryArchiveCommand extends Command{
 protected $signature='news:category-archive {action=status} {--domain=} {--owner=} {--confirm-domain=} {--run=} {--allow=*} {--source=*} {--limit=10} {--after=0} {--groups=1} {--budget-microusd=} {--input-rate=} {--output-rate=} {--published-only} {--secondary-of=} {--group=} {--accept-uncertain-cost}';
 protected $description='Create and advance bounded historical category classification runs with explicit provider cost reservations';
 public function handle():int{
  try{
   $action=(string)$this->argument('action');$domain=(string)$this->option('domain');
   if(!in_array($action,['create','status','run','pause','resume','close','reconcile','recovery-preview','recover-interrupted'],true))throw new RuntimeException('Unknown archive action.');
   $site=Website::where('domain',$domain)->where('active',true)->whereNull('remote_server_id')->firstOrFail();
   $owner=User::where('email',$this->option('owner'))->firstOrFail();
   if(config('remote.mode')||!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists())throw new RuntimeException('Exact publisher owner required.');
   if($action!=='status'&&$domain!==$this->option('confirm-domain'))throw new RuntimeException('Confirm exact publisher domain.');
   $id=(string)$this->option('run');if($action!=='create'&&!Str::isUuid($id))throw new RuntimeException('Valid run UUID required.');
   $sources=$this->option('source');foreach($sources as $source)if(!ctype_digit($source)||(int)$source<1)throw new RuntimeException('Positive category IDs required.');
   foreach(['limit','after','groups'] as $option)if(!ctype_digit((string)$this->option($option)))throw new RuntimeException('Invalid numeric option.');
   if($this->option('secondary-of')!==null&&$action!=='create')throw new RuntimeException('Secondary parent is only accepted when creating a run.');
   if($action==='create')foreach(['budget-microusd','input-rate','output-rate'] as $option)if(!ctype_digit((string)$this->option($option)))throw new RuntimeException('Explicit monetary values required.');
   if($action==='recover-interrupted'&&!$this->option('accept-uncertain-cost'))throw new RuntimeException('Explicit --accept-uncertain-cost required; provider may have charged the interrupted attempt.');
   $result=app(CurrentSite::class)->run($site,function()use($action,$id,$sources){
    $runner=app(CategoryArchiveRunner::class);
    return match($action){
     'create'=>$runner->create($this->option('allow'),array_map('intval',$sources),(int)$this->option('limit'),(int)$this->option('budget-microusd'),(int)$this->option('input-rate'),(int)$this->option('output-rate'),(int)$this->option('after'),(bool)$this->option('published-only'),$this->option('secondary-of')),
     'status'=>$runner->status($id),
     'run'=>$runner->run($id,(int)$this->option('groups')),
     'reconcile'=>$runner->reconcile($id),
     'recovery-preview','recover-interrupted'=>$runner->recoverInterrupted($id,(string)$this->option('group'),$action==='recover-interrupted'),
     default=>$runner->control($id,$action)
    };
   });
   $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
   return $result['status']==='blocked'?1:0;
  }catch(\Throwable $e){$this->error('Archive operation stopped: '.($e::class===RuntimeException::class?$e->getMessage():$e::class));return 1;}
 }
}
