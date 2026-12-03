<?php
namespace App\Http\Middleware;
use Closure;use Illuminate\Http\Request;use App\Tenancy\CurrentSite;use App\Billing\Entitlements;
class RequireEditor {public function handle(Request $request,Closure $next){$site=app(CurrentSite::class)->get();abort_unless($request->user()&&$site->members()->where('users.id',$request->user()->id)->wherePivotIn('role',['owner','editor','contributor'])->exists(),403);app(Entitlements::class)->require('cms');return $next($request);}}
