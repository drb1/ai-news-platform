<?php
namespace Tests\Feature;
use App\Editorial\HistoricalBatchErrors as E;
use Tests\TestCase;
final class HistoricalBatchErrorsTest extends TestCase{
 public function test_explicit_model_rejection_is_recoverable_but_missing_or_billed_result_is_not():void{
  $r=['response'=>['status_code'=>404,'body'=>['error'=>['code'=>'model_not_found']]]];
  $this->assertSame(E::RETRYABLE,E::code($r));
  $r['response']['body']['usage']=['input_tokens'=>10];
  $this->assertNotSame(E::RETRYABLE,E::code($r));
  $this->assertNotSame(E::RETRYABLE,E::code([]));
 }
 public function test_whole_batch_rejection_requires_zero_requests_and_explicit_model_error():void{
  $b=['status'=>'failed','request_counts'=>['total'=>0,'completed'=>0,'failed'=>0],'errors'=>['data'=>[['code'=>'model_not_found','param'=>'body.model']]]];
  $this->assertTrue(E::allRejected($b));
  $b['request_counts']['total']=1;
  $this->assertFalse(E::allRejected($b));
 }
 public function test_circuit_breaker():void{
  $this->assertFalse(E::shouldPause(1,10,false));
  $this->assertTrue(E::shouldPause(2,10,false));
  $this->assertTrue(E::shouldPause(1,100,true));
 }
}
