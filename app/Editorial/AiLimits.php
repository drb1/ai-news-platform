<?php
namespace App\Editorial;
use App\Models\{Website,AiUsage};
use App\Tenancy\CurrentSite;
final class AiLimits{
 public const RULES=['daily_attempts'=>'required|integer|min:0|max:100000','daily_tokens'=>'required|integer|min:0|max:1000000000','daily_thumbnails'=>'required|integer|min:0|max:10000','translation_daily_limit'=>'required|integer|min:0|max:100000'];
 public static function forSite(Website $site):array{
  $stored=$site->editorial_ai_limits??[];
  return [
   'daily_attempts'=>max(0,(int)($stored['daily_attempts']??config('lnn.ai_daily_attempt_limit',50))),
   'daily_tokens'=>max(0,(int)($stored['daily_tokens']??config('lnn.ai_daily_token_limit',250000))),
   'daily_thumbnails'=>max(0,(int)($stored['daily_thumbnails']??10)),
   'translation_daily_limit'=>max(0,(int)$site->translation_daily_limit),
  ];
 }
 public static function current():array{return self::forSite(app(CurrentSite::class)->get());}
 public static function attemptsToday():\Illuminate\Database\Eloquent\Builder{
  return AiUsage::where('historical_batch',false)->where('created_at','>=',now()->startOfDay())->where(fn($q)=>$q->whereNull('error_code')->orWhereNotIn('error_code',['gateway_allowance_exhausted','automatic_translation_waits_for_publication']));
 }
}
