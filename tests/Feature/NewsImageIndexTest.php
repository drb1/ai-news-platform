<?php
namespace Tests\Feature;

use App\Editorial\{MediaObjects,NewsImageIndex};
use App\Models\Website;
use App\Tenancy\CurrentSite;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

final class NewsImageIndexTest extends TestCase{
 public function test_remote_cache_is_local_and_mutation_changes_identity():void{
  Storage::fake('local');
  // No cloud disk or credentials are configured: cache lookup must not contact them.
  $site=(new Website)->forceFill(['id'=>101]);
  app(CurrentSite::class)->run($site,function(){
   $source='sites/101/objects/articles/source.jpg';
   $logo='sites/101/objects/logos/mark.png';
   $target='sites/101/watermarked/'.str_repeat('a',64).'.webp';
   Storage::disk('local')->put($target,'generated derivative');
   $key=NewsImageIndex::key($source,$logo,'Publisher','renderer-v1');
   $this->assertNotNull($key);
   $this->assertNull(NewsImageIndex::read($key));
   NewsImageIndex::remember($key,$target);
   $this->assertSame($target,NewsImageIndex::read($key));
   $this->assertNotSame($key,NewsImageIndex::key($source,$logo,'Publisher','renderer-v2'));
   NewsImageIndex::mutate($logo,function()use($source,$logo){
    $this->assertNull(NewsImageIndex::key($source,$logo,'Publisher','renderer-v1'));
   });
   $newKey=NewsImageIndex::key($source,$logo,'Publisher','renderer-v1');
   $this->assertNotSame($key,$newKey);
   $this->assertNull(NewsImageIndex::read($newKey));
   NewsImageIndex::remember($newKey,$target);
   NewsImageIndex::mutate($source,fn()=>null);
   $this->assertNull(NewsImageIndex::read(NewsImageIndex::key($source,$logo,'Publisher','renderer-v1')));
   $this->assertNull(NewsImageIndex::key('sites/999/objects/articles/source.jpg',$logo,'Publisher','renderer-v1'));
   NewsImageIndex::remember($newKey,'sites/999/watermarked/'.str_repeat('b',64).'.webp');
   $this->assertSame($target,NewsImageIndex::read($newKey));
  });
  app(CurrentSite::class)->run((new Website)->forceFill(['id'=>102]),function(){
   $this->assertNull(NewsImageIndex::key('sites/101/objects/articles/source.jpg',null,'Publisher','renderer-v1'));
  });
 }
 public function test_pruning_preserves_originals_and_watermark_source_marks():void{
  Storage::fake('local');$disk=Storage::disk('local');
  $paths=['sites/101/watermarked/'.str_repeat('a',64).'.webp','sites/101/watermarked/mark-'.str_repeat('b',64).'.png','sites/101/articles/'.str_repeat('c',64).'.webp'];
  foreach($paths as $path){$disk->put($path,'bytes');touch($disk->path($path),time()-40*86400);}
  $this->assertSame(1,NewsImageIndex::prune()['files']);
  $this->assertTrue($disk->exists($paths[0]));
  $this->assertSame(1,NewsImageIndex::prune(true)['files']);
  $this->assertFalse($disk->exists($paths[0]));
  $this->assertTrue($disk->exists($paths[1]));
  $this->assertTrue($disk->exists($paths[2]));
 }
}
