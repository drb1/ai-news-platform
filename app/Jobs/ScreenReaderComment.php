<?php
namespace App\Jobs;
use App\Models\{Website,ReaderComment};
use App\Tenancy\CurrentSite;
use App\Editorial\CommentScreening;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
final class ScreenReaderComment implements ShouldQueue{
 use Queueable;
 public int $tries=1;
 public int $timeout=90;
 public function __construct(public int $websiteId,public int $commentId){}
 public function handle():void{
  $site=Website::whereNull('remote_server_id')->where('active',true)->find($this->websiteId);
  if($site)app(CurrentSite::class)->run($site,function(){
   $comment=ReaderComment::find($this->commentId);
   if($comment&&$comment->status==='pending')app(CommentScreening::class)->screen($comment);
  });
 }
}
