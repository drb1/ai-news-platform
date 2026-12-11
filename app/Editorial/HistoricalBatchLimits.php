<?php
namespace App\Editorial;
use App\Models\{Website,AiUsage};
use Illuminate\Support\Facades\DB;
final class HistoricalBatchLimits{
 public const RULES=['historical_enabled'=>'required|boolean','historical_daily_translations'=>'required|integer|min:0|max:10000','historical_daily_tokens'=>'required|integer|min:0|max:1000000000','historical_batch_size'=>'required|integer|min:1|max:100'];
 public static function forSite(Website $site):array{
  $v=$site->editorial_ai_limits??[];
  return ['enabled'=>(bool)($v['historical_enabled']??false),'daily_translations'=>max(0,(int)($v['historical_daily_translations']??1000)),'daily_tokens'=>max(0,(int)($v['historical_daily_tokens']??30000000)),'batch_size'=>max(1,min(100,(int)($v['historical_batch_size']??10)))];
 }
 public static function attemptsToday():int{
  return AiUsage::where('historical_batch',true)->where('created_at','>=',now()->startOfDay())->count();
 }
 public static function tokensToday():int{
  return (int)AiUsage::where('historical_batch',true)->where('created_at','>=',now()->startOfDay())->sum(DB::raw('COALESCE(batch_reserved_tokens,COALESCE(input_tokens,0)+COALESCE(output_tokens,0))'));
 }
}
