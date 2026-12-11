<?php
namespace Tests\Feature;

use App\Editorial\CategoryClassificationCodec;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CategoryClassificationCodecTest extends TestCase
{
    private function classificationFixture(int $id=1,string $primary='uk',array $additional=['politics']):array {
        return ['article_id'=>$id,'primary'=>$primary,'additional'=>$additional,'requires_review'=>false,'reason'=>'The subject is in the UK.'];
    }
    private function response(array $results):array {
        return ['status'=>'completed','output'=>[['content'=>[['type'=>'output_text','text'=>json_encode(['results'=>$results],JSON_THROW_ON_ERROR)]]]]];
    }
    public function test_request_uses_only_allowed_slugs_and_ids():void {
        $request=CategoryClassificationCodec::request([['id'=>1,'title'=>'लन्डनमा कार्यक्रम','body'=>'Article']], [['slug'=>'uk'],['slug'=>'politics']]);
        $fields=$request['text']['format']['schema']['properties']['results']['items']['properties'];
        $this->assertSame([1],$fields['article_id']['enum']);
        $this->assertSame(['uk','politics'],$fields['primary']['enum']);
    }
    public function test_decodes_valid_result():void {
        $result=$this->classificationFixture();
        $this->assertSame([1=>$result],CategoryClassificationCodec::decode($this->response([$result]),[1],['uk','politics']));
    }
    public function test_rejects_unapproved_slug():void {
        $this->expectException(RuntimeException::class);
        CategoryClassificationCodec::decode($this->response([$this->classificationFixture(1,'legacy')]),[1],['uk','politics']);
    }
    public function test_rejects_duplicate_article_id():void {
        $this->expectException(RuntimeException::class);
        CategoryClassificationCodec::decode($this->response([$this->classificationFixture(),$this->classificationFixture()]),[1,2],['uk','politics']);
    }
    public function test_rejects_primary_as_additional():void {
        $this->expectException(RuntimeException::class);
        CategoryClassificationCodec::decode($this->response([$this->classificationFixture(1,'uk',['uk'])]),[1],['uk','politics']);
    }
    public function test_rejects_missing_results():void {
        $this->expectException(RuntimeException::class);
        CategoryClassificationCodec::decode($this->response([$this->classificationFixture()]),[1,2],['uk','politics']);
    }
}
