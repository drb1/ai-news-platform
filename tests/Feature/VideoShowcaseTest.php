<?php
namespace Tests\Feature;

use App\Models\{Article,Category,User,Website,WebsiteDesign};
use App\Tenancy\CurrentSite;
use App\Themes\Design;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VideoShowcaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_showcase_is_optional_edition_scoped_and_only_published_videos_are_selectable():void
    {
        $this->seed();
        $site=Website::firstOrFail();
        $owner=User::create(['name'=>'Video editor','email'=>'video-showcase@example.test','password'=>'test-password-123456']);
        $site->members()->attach($owner->id,['role'=>'owner']);
        $first=app(CurrentSite::class)->run($site,function()use($owner){
            $cat=Category::firstOrFail();
            $first=null;
            for($i=1;$i<=7;$i++){
                $a=Article::create(['category_id'=>$cat->id,'user_id'=>$owner->id,'slug'=>'showcase-'.$i,'title'=>'Showcase fixture '.$i,'body'=>'Video story','youtube_id'=>sprintf('showcase%03d',$i),'status'=>$i===7?'draft':'published','published_at'=>$i===7?null:now()->subMinutes($i)]);
                if($i===1)$first=$a;
            }
            $d=array_replace(app(Design::class)->defaults(),['sections'=>[['category_id'=>$cat->id,'layout'=>'video_showcase','title'=>'Video showcase','title_en'=>'Video showcase','video_autoplay'=>true]]]);
            WebsiteDesign::create(['draft'=>$d,'published'=>$d,'revision'=>1]);
            return $first;
        });
        $response=$this->get('http://'.$site->domain.'/')->assertOk()->assertSee('Video showcase')->assertSee('data-video-showcase',false)->assertSee('data-video-id="showcase001"',false)->assertDontSee('data-video-id="showcase007"',false);
        $this->assertSame(4,substr_count($response->getContent(),'data-showcase-select'));
        $this->assertSame(1,substr_count($response->getContent(),'data-showcase-player'));
        $this->get('http://'.$site->domain.app(CurrentSite::class)->run($site,fn()=>$first->publicUrl(false,false)))->assertOk()->assertSee('youtube-nocookie.com/embed/showcase001',false);
    }
}
