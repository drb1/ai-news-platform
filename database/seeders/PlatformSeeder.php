<?php
namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

/** Platform catalogue only. Does not create a publisher, account or licence. */
final class PlatformSeeder extends Seeder {
 public function run():void {
  Plan::firstOrCreate(['code'=>'standard'],['name'=>'Standard','features'=>['cms','ai.editor','ai.summary','ai.translation','ai.audio'],'website_limit'=>1,'editor_limit'=>5,'active'=>true]);
 }
}
