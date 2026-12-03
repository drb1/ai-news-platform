<?php
namespace Tests\Feature;
use App\Services\SemanticNews;
use Tests\TestCase;
class EditorialAiToolsTest extends TestCase{
 public function test_cosine_similarity():void{
  $a=array_fill(0,256,0.0);$a[0]=1;
  $b=$a;$b[0]=0;$b[1]=1;
  $this->assertEqualsWithDelta(1,SemanticNews::cosine($a,$a),0.00001);
  $this->assertEqualsWithDelta(0,SemanticNews::cosine($a,$b),0.00001);
  $this->assertSame(0.0,SemanticNews::cosine([],[]));
 }
}