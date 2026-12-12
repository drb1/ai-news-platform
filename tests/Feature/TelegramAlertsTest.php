<?php
namespace Tests\Feature;
use App\Commercial\TelegramAlerts;
use Illuminate\Support\Facades\{Cache,Http};
use Tests\TestCase;
final class TelegramAlertsTest extends TestCase{
 public function test_free_plain_text_alert_to_configured_chat():void{
  config(['remote.mode'=>false,'commercial.telegram_enabled'=>true,'commercial.telegram_bot_token'=>'123456789:fake_token_for_test_only_123456789','commercial.telegram_chat_id'=>'123456']);
  Cache::forget('commercial:telegram:send-slot');
  Http::preventStrayRequests();
  Http::fake(['https://api.telegram.org/*'=>Http::response(['ok'=>true,'result'=>['message_id'=>7,'chat'=>['id'=>123456]]],200)]);
  app(TelegramAlerts::class)->send('New customer signup');
  Http::assertSent(fn($r)=>$r['chat_id']==='123456'&&$r['text']==='New customer signup'&&$r['allow_paid_broadcast']===false&&$r['protect_content']===true);
  Cache::forget('commercial:telegram:send-slot');
 }
 public function test_disabled_transport_never_calls_provider():void{
  config(['commercial.telegram_enabled'=>false]);
  Http::fake();
  try{app(TelegramAlerts::class)->send('test');$this->fail('Expected disabled transport');}
  catch(\RuntimeException $e){$this->assertSame('Telegram alerts disabled.',$e->getMessage());}
  Http::assertNothingSent();
 }
}
