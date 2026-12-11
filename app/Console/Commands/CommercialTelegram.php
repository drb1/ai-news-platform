<?php
namespace App\Console\Commands;
use App\Commercial\TelegramAlerts;
use Illuminate\Console\Command;
final class CommercialTelegram extends Command{
 protected $signature='commercial:telegram {action=chats} {--confirm}';
 protected $description='Discover private Telegram chat IDs or send an explicitly confirmed test alert';
 public function handle(TelegramAlerts $telegram):int{
  if(config('remote.mode')){$this->error('Central platform only.');return 1;}
  try{
   if($this->argument('action')==='chats'){
    $chats=$telegram->chats();if(!$chats){$this->warn('No private chat found. Open your bot and send /start first.');return 1;}
    foreach($chats as $id)$this->line($id);
    return 0;
   }
   if($this->argument('action')==='test'&&$this->option('confirm')){
    $telegram->send('News platform: Telegram notification test.');$this->info('Telegram accepted the test message. Check your device.');return 0;
   }
   $this->error('Use chats, or test --confirm.');return 1;
  }catch(\Throwable){$this->error('Telegram request failed. Verify bot configuration, chat ID and connectivity.');return 1;}
 }
}
