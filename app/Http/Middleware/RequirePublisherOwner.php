<?php
namespace App\Http\Middleware;
use App\Tenancy\CurrentSite;
use Closure;
use Illuminate\Http\Request;
class RequirePublisherOwner {
 public function handle(Request $r,Closure $next){
  $site=app(CurrentSite::class)->get();
  // Until organisation memberships exist, only the founding/primary site owner administers billing.
  abort_unless($r->user()&&(int)$site->id===(int)$site->organisation->websites()->min('id')&&$site->members()->where('users.id',$r->user()->id)->wherePivot('role','owner')->exists(),403);
  $response=$next($r);$response->headers->set('Cache-Control','private, no-store');return $response;
 }
}
