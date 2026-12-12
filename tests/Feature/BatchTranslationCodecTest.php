<?php
namespace Tests\Feature;
use App\Editorial\BatchTranslationCodec;
use App\Models\Article;
use Tests\TestCase;
final class BatchTranslationCodecTest extends TestCase{
 public function test_keyed_layout_is_preserved_and_provider_markup_escaped():void{
  $a=new Article(['title'=>'Original','body'=>'<p>First <strong>second</strong></p><p>Third</p>','body_format'=>'html','source_language'=>'ne']);
  $codec=app(BatchTranslationCodec::class);$body=$codec->request($a,'gpt-5-mini');
  $keys=array_keys(json_decode($body['input'],true)['segments']);
  $this->assertCount(3,$keys);$this->assertFalse($body['store']);
  $data=['title'=>'Translated','segments'=>array_combine($keys,['Hello ','<script>bad</script>','Third']),'summary_points'=>['One concise sentence.']];
  $response=['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode($data)]]]]];
  $result=$codec->decode($a,$response);
  $this->assertSame('en',$result['language']);$this->assertStringContainsString('<strong>',$result['body_html']);$this->assertStringNotContainsString('<script>',$result['body_html']);
  unset($data['segments'][$keys[1]]);$response['output'][0]['content'][0]['text']=json_encode($data);
  $this->expectExceptionMessage('translation_layout_mismatch');$codec->decode($a,$response);
 }
}
