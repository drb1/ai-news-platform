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

 public function test_editor_layout_preserves_formatting_and_links():void{
  $article=new \App\Models\Article(['body'=>'<h2>Headline</h2><p><strong>Bold</strong> <a href="https://example.com/story">Link</a></p>','body_format'=>'html']);
  $layout=new \App\Editorial\TranslationLayout($article);
  $html=$layout->renderResponse(['segment_1'=>'Edited headline','segment_2'=>'Edited bold','segment_3'=>'Edited link']);
  $this->assertStringContainsString('<h2>Edited headline</h2>',$html);
  $this->assertStringContainsString('<strong>Edited bold</strong>',$html);
  $this->assertStringContainsString('href="https://example.com/story"',$html);
 }
}
