<?php

namespace App\Console\Commands;

use App\Models\{Website,User};
use App\Services\HistoricalCategoryClassification;
use App\Tenancy\CurrentSite;
use Illuminate\Console\Command;
use Illuminate\Support\Str;
use RuntimeException;

final class HistoricalCategoryCommand extends Command
{
    protected $signature='news:category-batch {action=preview} {--domain=} {--owner=} {--allow=*} {--source=*} {--limit=10} {--after=0} {--group=} {--max-input-bytes=} {--confirm-domain=} {--published-only}';
    protected $description='Preview, classify, inspect, apply or roll back historical categories for a central publisher';

    public function handle():int {
        try{
            $domain=(string)$this->option('domain');$action=(string)$this->argument('action');
            if(!in_array($action,['preview','classify','status','apply','rollback'],true))throw new RuntimeException('Unknown action.');
            $site=Website::where('domain',$domain)->where('active',true)->whereNull('remote_server_id')->firstOrFail();
            $owner=User::where('email',$this->option('owner'))->firstOrFail();
            if(!$site->members()->where('users.id',$owner->id)->wherePivot('role','owner')->exists()||config('remote.mode'))throw new RuntimeException('Exact publisher owner required.');
            if(in_array($action,['classify','apply','rollback'],true)&&$domain!==$this->option('confirm-domain'))throw new RuntimeException('Confirm exact publisher domain.');
            $group=$this->option('group');
            if($group!==null&&!Str::isUuid($group))throw new RuntimeException('Invalid group ID.');
            if(in_array($action,['apply','rollback'],true)&&!$group)throw new RuntimeException('Group required.');
            $source=$this->option('source');
            foreach($source as $id)if(!ctype_digit($id)||(int)$id<1)throw new RuntimeException('Positive source category IDs required.');
            $result=app(CurrentSite::class)->run($site,function()use($action,$group,$source){
                $service=app(HistoricalCategoryClassification::class);
                return match($action){
                    'preview'=>$service->prepare($this->option('allow'),(int)$this->option('limit'),(int)$this->option('after'),array_map('intval',$source),null,(bool)$this->option('published-only')),
                    'classify'=>$service->classify($this->option('allow'),(int)$this->option('limit'),(int)$this->option('after'),array_map('intval',$source),(int)$this->option('max-input-bytes'),null,null,null,(bool)$this->option('published-only')),
                    'status'=>$service->inspect($group),
                    'apply','rollback'=>$service->apply($group,$action==='rollback')
                };
            });
            unset($result['request']);
            $this->line(json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
            return 0;
        }catch(\Throwable $e){
            $this->error('Category operation stopped: '.($e::class===RuntimeException::class?$e->getMessage():$e::class));
            return 1;
        }
    }
}
