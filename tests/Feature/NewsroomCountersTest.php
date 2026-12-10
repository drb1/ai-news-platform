<?php
namespace Tests\Feature;

use App\Editorial\NewsroomCounters;
use App\Models\{Article,Category,Website,User};
use App\Tenancy\CurrentSite;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\{Cache,DB};
use Tests\TestCase;

final class NewsroomCountersTest extends TestCase{
 use RefreshDatabase;
 public function test_counts_match_original_scope_and_cache_isolated_by_publisher_and_author():void{
  $this->seed();config(['cache.default'=>'array']);Cache::flush();
  $site=Website::firstOrFail();
  $other=Website::create(['organisation_id'=>$site->organisation_id,'name'=>'Counter test other','domain'=>'counter-other.example.test','active'=>true]);
  $one=User::create(['name'=>'One','email'=>'counter-one@example.test','password'=>'test-password-123']);
  $two=User::create(['name'=>'Two','email'=>'counter-two@example.test','password'=>'test-password-123']);
  $ctx=app(CurrentSite::class);$service=app(NewsroomCounters::class);
  $ctx->run($site,function()use($service,$site,$one,$two){
   $normal=Category::firstOrFail();
   $short=Category::firstOrCreate(['slug'=>'shorts'],['name_ne'=>'छोटो','name_en'=>'Shorts']);
   $create=function(array $data)use($normal,$one){
    static $n=0;
    return Article::create($data+['category_id'=>$normal->id,'user_id'=>$one->id,'title'=>'Test','body'=>'Body','slug'=>'counter-test-'.(++$n),'status'=>'draft']);
   };
   $draft=$create([]);
   $create(['user_id'=>$two->id,'status'=>'published']);
   $create(['is_short'=>true]);
   $legacy=$create(['category_id'=>$short->id,'youtube_id'=>'abcdefghijk']);
   $demo=$create([]);$demo->forceFill(['demo_media_type'=>'shorts'])->save();
   $create(['category_id'=>$short->id]); // category alone does not classify a short
   foreach([null,$one->id,$two->id] as $author){
    $original=Article::newsOnly()->when($author!==null,fn($q)=>$q->where('user_id',$author))->toBase()->selectRaw('status,COUNT(*) as total')->groupBy('status')->pluck('total','status');
    $counts=$service->get($author);
    $this->assertSame((int)$original->sum(),$counts['all']);
    $this->assertSame((int)($original['draft']??0),$counts['draft']);
    $this->assertSame((int)($original['published']??0),$counts['published']);
   }
   DB::enableQueryLog();DB::flushQueryLog();
   try{$this->assertSame(3,$service->get()['all']);$this->assertSame(2,$service->get($one->id)['all']);$this->assertSame([],DB::getQueryLog());}
   finally{DB::disableQueryLog();DB::flushQueryLog();}
   $draft->update(['status'=>'published']);
   NewsroomCounters::invalidate($site->id);
   $this->assertSame(2,$service->get()['published']);
   $this->assertSame(1,$service->get($one->id)['published']);
   DB::table('articles')->where('id',$draft->id)->update(['status'=>'archived']);
   $this->travel(31)->seconds();
   $this->assertSame(1,$service->get()['archived']);
   $this->travelBack();
  });
  $ctx->run($other,fn()=>$this->assertSame(0,$service->get()['all']));
 }
}
