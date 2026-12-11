<?php
namespace App\Commercial;
use Illuminate\Support\Facades\{Cache,Http};

/** Outbound operator notifications only. No commands, paid broadcasts or customer credentials. */
final class TelegramAlerts{
 public function enabled():bool{return !config('remote.mode')&&(bool)config('commercial.telegram_enabled');}
 private function token():string{
  $token=(string)config('commercial.telegram_bot_token');
  if(!preg_match('/^[0-9]{5,20}:[A-Za-z0-9_-]{20,100}$/D',$token))throw new \RuntimeException('Telegram bot token is not configured.');
  return $token;
 }
 private function request(string $method,array $payload):array{
  try{
   $r=Http::asJson()->withOptions(['allow_redirects'=>false])->connectTimeout(5)->timeout(15)->post('https://api.telegram.org/bot'.$this->token().'/'.$method,$payload);
   $json=$r->json();
   if(!$r->successful()||!is_array($json)||($json['ok']??false)!==true||!is_array($json['result']??null))throw new \RuntimeException('Telegram request not accepted.');
   return $json['result'];
  }catch(\Throwable){throw new \RuntimeException('Telegram request failed; check configuration and delivery status.');}
 }
 public function send(string $message):void{
  if(!$this->enabled())throw new \RuntimeException('Telegram alerts disabled.');
  $chat=(string)config('commercial.telegram_chat_id');
  if(!preg_match('/^-?[1-9][0-9]{0,19}$/D',$chat))throw new \RuntimeException('Telegram chat ID is not configured.');
  // Share a single-chat rate limit across all callers. Never retry an uncertain send.
  if(!Cache::add('commercial:telegram:send-slot',true,2))throw new \RuntimeException('Telegram send rate limit.');
  $result=$this->request('sendMessage',['chat_id'=>$chat,'text'=>mb_substr($message,0,3500),'link_preview_options'=>['is_disabled'=>true],'protect_content'=>true,'allow_paid_broadcast'=>false]);
  if(!is_int($result['message_id']??null)||(string)($result['chat']['id']??'')!==$chat)throw new \RuntimeException('Telegram message acceptance not confirmed.');
 }
 /** Read only the chat identifiers; never expose token, message contents or account names. */
 public function chats():array{
  $updates=$this->request('getUpdates',['limit'=>100,'timeout'=>0,'allowed_updates'=>['message']]);$chats=[];
  foreach($updates as $update){$chat=$update['message']['chat']??null;if(is_array($chat)&&($chat['type']??null)==='private'&&isset($chat['id']))$chats[(string)$chat['id']]=(string)$chat['id'];}
  return array_values($chats);
 }
}
