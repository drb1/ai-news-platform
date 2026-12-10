<?php
namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Log};

/** Opt-in aggregate newsroom diagnostics. Never log SQL, parameters, URLs or account identifiers. */
final class AdminRequestProfile
{
 public function handle(Request $request,Closure $next){
  if(!config('lnn.admin_request_profile',false)||!$request->isMethod('GET')||!$request->is('newsroom','newsroom/*','platform-admin','platform-admin/*'))return $next($request);
  $connection=DB::connection();$start=hrtime(true);$memory=memory_get_usage(true);
  $ownsLog=!$connection->logging();
  $offset=count($connection->getQueryLog());
  if($ownsLog)$connection->enableQueryLog();
  try{
   $response=$next($request);
   return $response;
  }finally{
   $queries=array_slice($connection->getQueryLog(),$offset);
   if($ownsLog){$connection->disableQueryLog();$connection->flushQueryLog();}
   try{
    Log::info($request->is('platform-admin','platform-admin/*')?'Platform performance profile':'Newsroom performance profile',[
     'route'=>$request->route()?->getName(),
     'status'=>isset($response)?$response->getStatusCode():null,
     'duration_ms'=>round((hrtime(true)-$start)/1e6,2),
     'db_queries'=>count($queries),'db_ms'=>round(array_sum(array_column($queries,'time')),2),
     'db_max_ms'=>round(max([0,...array_column($queries,'time')]),2),'db_slow_queries'=>count(array_filter($queries,fn($q)=>($q['time']??0)>=50)),
     'response_bytes'=>isset($response)&&is_string($body=$response->getContent())?strlen($body):null,
     'memory_delta_bytes'=>memory_get_usage(true)-$memory,
     'peak_memory_bytes'=>memory_get_peak_usage(true),
    ]);
   }catch(\Throwable){/* Diagnostics must not break the response. */}
  }
 }
}
