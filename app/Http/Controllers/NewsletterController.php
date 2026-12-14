<?php
namespace App\Http\Controllers;
use App\Editorial\Access;
use App\Tenancy\CurrentSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Mail,Log};
final class NewsletterController{
 private function site(){return app(CurrentSite::class)->get();}
 private function rows(){return DB::table('newsletter_subscribers')->where('website_id',$this->site()->id);}
 public function subscribe(Request $r){
  abort_unless($this->site()->newsletter_enabled,404);
  $d=$r->validate(['email'=>'required|email|max:254','language'=>'required|in:ne,en','consent'=>'accepted']);
  $email=mb_strtolower(trim($d['email']));$site=$this->site();$token=bin2hex(random_bytes(32));$unsubscribe=bin2hex(random_bytes(32));
  $send=DB::transaction(function()use($email,$site,$d,$token,$unsubscribe){
   \App\Models\Website::lockForUpdate()->findOrFail($site->id);
   $row=$this->rows()->where('email',$email)->first();
   if($row&&(($row->confirmed_at&&!$row->unsubscribed_at)||($row->confirm_until&&\Illuminate\Support\Carbon::parse($row->updated_at)->gt(now()->subMinutes(15)))))return false;
   DB::table('newsletter_subscribers')->upsert([['website_id'=>$site->id,'email'=>$email,'language'=>$d['language'],'confirm_hash'=>hash('sha256',$token),'confirm_until'=>now()->addHours(24),'unsubscribe_hash'=>hash('sha256',$unsubscribe),'confirmed_at'=>null,'unsubscribed_at'=>null,'created_at'=>now(),'updated_at'=>now()]],['website_id','email'],['language','confirm_hash','confirm_until','unsubscribe_hash','confirmed_at','unsubscribed_at','updated_at']);
   return true;
  });
  if($send)try{
   $link=route('newsletter.confirm',['token'=>$token]);$stop=route('newsletter.unsubscribe',['token'=>$unsubscribe]);
   Mail::raw(($d['language']==='en'?"Confirm your subscription: ":"सदस्यता पुष्टि गर्नुहोस्: ").$link."\nUnsubscribe: ".$stop,fn($m)=>$m->to($email)->subject($site->name.' — Confirm newsletter subscription'));
  }catch(\Throwable $e){Log::warning('Newsletter mail failed',['website_id'=>$site->id,'exception'=>get_class($e)]);}
  return back()->with('newsletter_notice','Check your email to confirm your subscription if eligible.');
 }
 public function confirmForm(string $token){return view('themes.newsletter-action',['token'=>$token,'confirm'=>true]);}
 public function unsubscribeForm(string $token){return view('themes.newsletter-action',['token'=>$token,'confirm'=>false]);}
 public function confirm(string $token){
  $n=$this->rows()->where('confirm_hash',hash('sha256',$token))->where('confirm_until','>=',now())->update(['confirmed_at'=>now(),'confirm_hash'=>null,'confirm_until'=>null,'updated_at'=>now()]);
  return view('themes.newsletter-result',['message'=>$n?'Subscription confirmed.':'This confirmation link is invalid or expired.']);
 }
 public function unsubscribe(string $token){
  $this->rows()->where('unsubscribe_hash',hash('sha256',$token))->update(['unsubscribed_at'=>now(),'confirm_hash'=>null,'confirm_until'=>null,'updated_at'=>now()]);
  return view('themes.newsletter-result',['message'=>'You are unsubscribed if this link was valid.']);
 }
 public function index(Access $access){$access->requirePermission('newsletter.manage');return view('admin.newsletter',['site'=>$this->site(),'subscribers'=>$this->rows()->whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->latest('confirmed_at')->paginate(30)]);}
 public function settings(Request $r,Access $access){$access->requirePermission('newsletter.manage');$data=['newsletter_enabled'=>$r->boolean('newsletter_enabled')];if($access->role()==='owner'&&$r->has('search_indexing'))$data['search_indexing']=$r->boolean('search_indexing');$this->site()->update($data);return back()->with('notice','Reader and indexing settings saved.');}
}