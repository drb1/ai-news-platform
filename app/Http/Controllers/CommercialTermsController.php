<?php
namespace App\Http\Controllers;
use App\Commercial\CommercialTerms;
use App\Models\PlatformAudit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB};
final class CommercialTermsController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function audit(string $event,int $id):void{PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$event,'subject_type'=>'CommercialTerms','subject_id'=>$id,'details'=>[]]);}
 public function admin(){
  $this->central();return view('platform.commercial-terms',['agreements'=>DB::table('commercial_agreements')->latest('id')->paginate(15,['*'],'terms'),'promotions'=>DB::table('commercial_promotions')->latest('id')->paginate(20,['*'],'promo'),'incidents'=>DB::table('commercial_sla_incidents')->latest('id')->paginate(20,['*'],'sla')]);
 }
 public function agreement(Request $r){
  $this->central();$d=$r->validate(['version'=>'required|string|max:50|unique:commercial_agreements,version','body'=>'required|string|max:50000','sla_basis_points'=>'nullable|integer|min:0|max:10000','confirmed'=>'accepted']);
  DB::transaction(function()use($d){$id=DB::table('commercial_agreements')->insertGetId(['version'=>$d['version'],'body'=>$d['body'],'sla_basis_points'=>$d['sla_basis_points']??null,'published_at'=>now(),'created_at'=>now(),'updated_at'=>now()]);$this->audit('commercial.agreement_published',$id);});return back();
 }
 public function promotion(Request $r){
  $this->central();$r->merge(['code'=>strtoupper((string)$r->input('code'))]);$d=$r->validate(['code'=>'required|regex:/^[A-Z0-9_-]{3,40}$/D|unique:commercial_promotions,code','percent'=>'required|integer|min:1|max:100','kind'=>'nullable|in:cms,vps,managed,ai','max_uses'=>'required|integer|min:1|max:100000','starts_at'=>'required|date','ends_at'=>'required|date|after:starts_at']);
  DB::transaction(function()use($d){$id=DB::table('commercial_promotions')->insertGetId($d+['active'=>true,'created_at'=>now(),'updated_at'=>now()]);$this->audit('commercial.promotion_created',$id);});return back();
 }
 public function disable(int $promotion){
  $this->central();DB::transaction(function()use($promotion){$p=DB::table('commercial_promotions')->where('id',$promotion)->lockForUpdate()->first();abort_unless($p,404);DB::table('commercial_promotions')->where('id',$promotion)->update(['active'=>false,'updated_at'=>now()]);$this->audit('commercial.promotion_disabled',$promotion);});return back();
 }
 public function incident(Request $r){
  $this->central();$d=$r->validate(['customer_account_id'=>'required|integer|exists:customer_accounts,id','service'=>'required|string|max:150','started_at'=>'required|date|before_or_equal:now','ended_at'=>'nullable|date|after:started_at|before_or_equal:now','description'=>'required|string|max:5000','excluded'=>'nullable|boolean']);
  DB::transaction(function()use($d){$id=DB::table('commercial_sla_incidents')->insertGetId(array_replace($d,['excluded'=>(bool)($d['excluded']??false),'created_at'=>now(),'updated_at'=>now()]));$this->audit('commercial.sla_recorded',$id);});return back();
 }
 public function close(Request $r,int $incident){
  $this->central();$d=$r->validate(['ended_at'=>'required|date|before_or_equal:now']);
  DB::transaction(function()use($d,$incident){$i=DB::table('commercial_sla_incidents')->where('id',$incident)->lockForUpdate()->first();abort_unless($i&&!$i->ended_at&&strtotime($d['ended_at'])>strtotime($i->started_at),422);DB::table('commercial_sla_incidents')->where('id',$incident)->update(['ended_at'=>$d['ended_at'],'updated_at'=>now()]);$this->audit('commercial.sla_closed',$incident);});return back();
 }
 public function customer(CommercialTerms $terms){
  $id=Auth::guard('customer')->id();return view('customer.agreements',['agreement'=>$terms->latest(),'accepted'=>DB::table('commercial_agreement_acceptances')->join('commercial_agreements','commercial_agreements.id','=','commercial_agreement_acceptances.commercial_agreement_id')->where('customer_account_id',$id)->select('commercial_agreements.version','accepted_at')->latest('accepted_at')->paginate(20,['*'],'accepted'),'incidents'=>DB::table('commercial_sla_incidents')->where('customer_account_id',$id)->latest('started_at')->paginate(20,['*'],'incidents')]);
 }
 public function accept(Request $r,CommercialTerms $terms){
  $d=$r->validate(['agreement'=>'required|integer','confirmed'=>'accepted']);$a=$terms->latest();abort_unless($a&&(int)$a->id===(int)$d['agreement'],409);
  DB::table('commercial_agreement_acceptances')->insertOrIgnore(['customer_account_id'=>Auth::guard('customer')->id(),'commercial_agreement_id'=>$a->id,'accepted_at'=>now()]);return back()->with('notice','Agreement acceptance recorded.');
 }
 public function apply(Request $r,CommercialTerms $terms){
  $d=$r->validate(['code'=>'nullable|string|max:40']);$code=strtoupper(trim($d['code']??''));
  if($code&&!$terms->promotion($code,(int)Auth::guard('customer')->id()))return back()->withErrors(['code'=>'Promotion unavailable.']);
  $r->session()->put('customer_promotion',$code);$r->session()->forget(['customer_order_nonce','customer_order_quote','customer_promotion_quote']);return back();
 }
}
