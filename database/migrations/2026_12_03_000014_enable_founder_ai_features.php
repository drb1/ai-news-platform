<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
return new class extends Migration {
 private array $features=['ai.categorise','ai.seo','ai.duplicate','ai.factcheck','ai.social','ai.embedding','ai.moderation'];
 public function up():void{foreach(DB::table('plans')->where('code','founder')->get() as $plan){$old=json_decode($plan->features,true)??[];DB::table('plans')->where('id',$plan->id)->update(['features'=>json_encode(array_values(array_unique(array_merge($old,$this->features))))]);}}
 public function down():void{foreach(DB::table('plans')->where('code','founder')->get() as $plan){$old=json_decode($plan->features,true)??[];DB::table('plans')->where('id',$plan->id)->update(['features'=>json_encode(array_values(array_diff($old,$this->features)))]);}}
};