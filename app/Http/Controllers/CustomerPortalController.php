<?php
namespace App\Http\Controllers;
use App\Commercial\{CustomerAccess,CustomerSecurity,CustomerSession,PublisherCustomerAccounts};
use App\Hosting\HostingPayments;
use App\Models\CustomerAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{Auth,DB,Hash,RateLimiter};
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class CustomerPortalController{
 private function central():void{abort_if(config('remote.mode'),404);}
 private function id():int{return (int)Auth::guard('customer')->id();}
 public function loginForm(Request $r){
  $this->central();$a=Auth::guard('customer')->user();
  if($a&&CustomerSecurity::sessionValid($r,$a)&&!Auth::guard('customer')->viaRemember())return redirect()->route('platform.customer.index');
  if($a||$r->session()->has('customer_id')||$r->session()->has(CustomerSession::KEY))app(CustomerSession::class)->clear($r);
  return view('customer.login');
 }
 public function login(Request $r){
  $this->central();$d=$r->validate(['email'=>'required|email|max:254','password'=>'required|string|max:1024']);
  $email=strtolower($d['email']);
  $key='customer-account:'.hash('sha256',$email);
  if(RateLimiter::tooManyAttempts($key,8))throw ValidationException::withMessages(['email'=>'Too many sign-in attempts. Try again shortly.']);
  RateLimiter::hit($key,60);
  if(!Auth::guard('customer')->attempt(['email'=>$email,'password'=>$d['password'],'active'=>true,'setup_hash'=>null])){
   $account=CustomerAccount::where('email',$email)->first();
   if($account&&app(PublisherCustomerAccounts::class)->matchesNewsroomPassword($account,$d['password'])){
    $purpose=CustomerSecurity::verified($account)?'reset':'verify';
    app(CustomerSecurity::class)->issue($account,$purpose);
    return redirect()->route('platform.customer.security.form',$purpose)
     ->with('customer_password_email',$email)
     ->with('notice','Your newsroom password was recognised. Enter the email code to set your customer password. You can choose the same password as your newsroom. If you already have a code, use it; otherwise check your email or request another code.');
   }
   throw ValidationException::withMessages(['email'=>'Invalid customer email or password. If you already use the newsroom, verify your customer email or reset your customer password.']);
  }
  RateLimiter::clear($key);
  $a=Auth::guard('customer')->user();if(!CustomerSecurity::verified($a)){app(CustomerSession::class)->clear($r);return redirect()->route('platform.customer.security.form','verify')->with('notice','Verify your email before signing in.');}
  $sessions=app(CustomerSession::class);$sessions->revoke($r->session()->pull(CustomerSession::KEY));
  $r->session()->regenerate(true);$r->session()->forget(['customer_cart','customer_order_nonce','customer_order_quote','customer_mfa','customer_enrollment','customer_promotion','customer_promotion_quote','customer_agreement_quote','publisher_package_quote','publisher_package_nonce','publisher_package_agreement']);$r->session()->put(['customer_id'=>(int)$a->id,'customer_version'=>(int)$a->session_version,CustomerSession::KEY=>$sessions->start($a)]);
  return redirect()->route('platform.customer.index');
 }
 public function setupForm(){$this->central();return view('customer.setup');}
 public function setup(Request $r){
  $this->central();$d=$r->validate(['code'=>'required|string|regex:/^[a-f0-9]{64}$/D','password'=>'required|string|min:12|max:72|confirmed']);
  if(strlen($d['password'])>72)throw ValidationException::withMessages(['password'=>'Use at most 72 bytes for the password.']);
  DB::transaction(function()use($d){
   $a=CustomerAccount::where('setup_hash',hash('sha256',$d['code']))->where('active',true)->lockForUpdate()->first();
   if(!$a||!$a->setup_until||$a->setup_until->isPast())throw ValidationException::withMessages(['code'=>'Invalid or expired setup code.']);
   $a->update(['password'=>$d['password'],'setup_hash'=>null,'setup_until'=>null,'session_version'=>$a->session_version+1]);
  });
  return redirect()->route('platform.customer.login')->with('notice','Password set. Sign in.');
 }
 public function logout(Request $r){app(CustomerSession::class)->clear($r);return redirect()->route('platform.customer.login')->header('Cache-Control','private, no-store');}
 public function index(CustomerAccess $a){
  $id=$this->id();
  $sites=$a->sites($id)->select('id','name','domain','active','remote_server_id','domain_token','domain_verified_at')->orderBy('name')->paginate(20,['*'],'sites');
  $allocations=$a->allocations($id)->select('id','label','state','cpu','ram_mib','disk_gib','monthly_price_pence','remote_server_id')->orderBy('label')->paginate(20,['*'],'vps');
  $customer=Auth::guard('customer')->user();
  $newsroomOwners=DB::table('website_members')->join('users','users.id','=','website_members.user_id')
   ->whereIn('website_members.website_id',$sites->pluck('id'))->where('website_members.role','owner')->where('users.role','editor')
   ->whereRaw('LOWER(users.email) = ?',[strtolower($customer->email)])->whereNull('users.suspended_at')
   ->pluck('website_members.website_id')->map(fn($id)=>(int)$id)->all();
  return view('customer.index',['newsroomOwners'=>$newsroomOwners,'sites'=>$sites,'allocations'=>$allocations,'licenses'=>DB::table('licences')->join('plans','plans.id','=','licences.plan_id')->whereIn('organisation_id',$a->organisations($id))->select('licences.organisation_id','licences.kind','licences.status','licences.ends_at','plans.name')->get(),'shared'=>$a->invoices($id,'shared')->latest('id')->paginate(20,['*'],'shared'),'vps'=>$a->invoices($id,'vps')->latest('id')->paginate(20,['*'],'dedicated')]);
 }
 public function packageCheckout(Request $r,int $order,\App\Billing\StripeCheckout $stripe){
  $a=Auth::guard('customer')->user();abort_unless($stripe->packageLiveEnabled(),503);
  if(DB::table('commercial_orders')->where('id',$order)->where('customer_account_id',$a->id)->where('status','fulfilled')->exists()){
   if($r->filled('lifecycle_action'))return $this->subscriptionAction($r,$order);
   return $this->renewPackage($r,$order,$stripe);
  }
  $commercial=DB::table('commercial_orders')->where('id',$order)->where('customer_account_id',$a->id)->where('status','approved')->whereNotNull('provisioned_organisation_id')->first();abort_unless($commercial,404);
  $payment=\App\Models\BillingOrder::where('commercial_order_id',$order)->where('organisation_id',$commercial->provisioned_organisation_id)->where('purpose','publisher_package')->where('test_mode',false)->latest('id')->firstOrFail();
  try{
   if($payment->status==='pending'){
    $url=$stripe->resumePackage($payment);
    if($url)return redirect()->away($url);
    return back()->with('notice','Existing payment status refreshed. Check your order.');
   }
   abort_unless($payment->status==='expired',409,'The existing payment needs review.');
   $new=DB::transaction(function()use($a,$r,$order,$commercial,$payment){
    $customer=CustomerAccount::lockForUpdate()->findOrFail($a->id);
    abort_unless(\App\Commercial\CustomerSecurity::sessionValid($r,$customer)&&\App\Commercial\CustomerSecurity::mfaValid($r,$customer),403);
    \App\Models\Organisation::lockForUpdate()->findOrFail($commercial->provisioned_organisation_id);
    $o=DB::table('commercial_orders')->where('id',$order)->where('customer_account_id',$a->id)->lockForUpdate()->first();
    abort_unless($o&&$o->status==='approved'&&(int)$o->provisioned_organisation_id===(int)$payment->organisation_id,409);
    $last=\App\Models\BillingOrder::where('commercial_order_id',$order)->latest('id')->lockForUpdate()->first();
    abort_unless($last&&$last->id===$payment->id&&$last->status==='expired'&&!\App\Models\BillingOrder::where('commercial_order_id',$order)->where('status','paid')->exists(),409);
    $quote=json_decode($o->package_quote,true,512,JSON_THROW_ON_ERROR);$details=json_decode($o->onboarding_details,true,512,JSON_THROW_ON_ERROR);
    abort_unless(\App\Commercial\PublisherPackageQuote::refresh($quote,true)==$quote&&app(\App\Commercial\SelfServicePublisher::class)->eligible($quote,$details),409,'Package needs renewed review.');
    $agreement=app(\App\Commercial\CommercialTerms::class)->latest();
    abort_unless($agreement&&(int)$agreement->id===(int)$o->commercial_agreement_id&&DB::table('commercial_agreement_acceptances')->where('customer_account_id',$a->id)->where('commercial_agreement_id',$agreement->id)->exists(),409);
    abort_unless(\App\Models\Licence::where('organisation_id',$last->organisation_id)->where('status','suspended')->exists()&&!\App\Models\Website::where('organisation_id',$last->organisation_id)->where('active',true)->exists(),409);
    return \App\Models\BillingOrder::create($last->only(['organisation_id','user_id','plan_id','commercial_order_id','purpose','period','currency','amount_minor','test_mode'])+['reference'=>(string)Str::uuid(),'status'=>'pending']);
   });
   return redirect()->away($stripe->session($new,route('platform.customer.orders')));
  }catch(\Throwable){return back()->withErrors(['payment'=>'Unable to resume checkout. The original order is preserved. Contact support if payment was already attempted.']);}
 }
 private function subscriptionAction(Request $r,int $order){
  $d=$r->validate(['lifecycle_action'=>'required|in:cancel,resume,change,clear_change,recover','confirmed'=>'accepted','price_choice'=>'nullable|regex:/^[0-9]+:[0-9]+$/D','billing_id'=>'nullable|integer|min:1']);
  $id=$this->id();
  try{
   DB::transaction(function()use($r,$order,$d,$id){
    $a=CustomerAccount::lockForUpdate()->findOrFail($id);
    abort_unless(\App\Commercial\CustomerSecurity::sessionValid($r,$a)&&\App\Commercial\CustomerSecurity::mfaValid($r,$a),403);
    if($d['lifecycle_action']==='recover'){
     app(\App\Commercial\PackageAutopay::class)->cancelFailed($id,$order,(int)($d['billing_id']??0));return;
    }
    $choice=explode(':',$d['price_choice']??'0:0');
    app(\App\Commercial\SubscriptionLifecycle::class)->action($a,$order,$d['lifecycle_action'],(int)$choice[0],(int)$choice[1]);
   },1);
   return back()->with('notice','Subscription preference or payment state updated. Review the current terms before paying.');
  }catch(\Throwable){return back()->withErrors(['subscription'=>'Unable to confirm this change. Review the current terms or contact support. No new payment was submitted.']);}
 }
 private function renewPackage(Request $r,int $order,\App\Billing\StripeCheckout $stripe){
  abort_unless($stripe->renewalLiveEnabled(),503);
  $d=$r->validate(['renewal_start'=>'required|date_format:Y-m-d','renewal_amount'=>'required|integer|min:30|max:1000000','renewal_plan'=>'required|integer|min:1','renewal_period'=>'required|in:monthly,annual','renewal_confirmed'=>'accepted']);
  $id=$this->id();
  try{
   $payment=DB::transaction(function()use($r,$id,$order,$d){
    $a=CustomerAccount::lockForUpdate()->findOrFail($id);
    abort_unless(\App\Commercial\CustomerSecurity::sessionValid($r,$a)&&\App\Commercial\CustomerSecurity::mfaValid($r,$a),403);
    return app(\App\Commercial\PackageRenewal::class)->create($a,$order,$d['renewal_start'],(int)$d['renewal_amount'],null,(int)$d['renewal_plan'],$d['renewal_period']);
   },3);
   if($payment->stripe_session){
    $url=$stripe->resumePackage($payment);
    return $url?redirect()->away($url):back()->with('notice','Renewal payment status refreshed. Check your order before paying again.');
   }
   // Stripe's idempotency records may expire after 24 hours. An old uncertain
   // session must be reconciled by support, never recreated blindly.
   abort_unless($payment->created_at->gt(now()->subHours(23)),409,'Existing checkout requires operator reconciliation.');
   return redirect()->away($stripe->session($payment,route('platform.customer.orders')));
  }catch(\Throwable){return back()->withErrors(['payment'=>'Renewal could not be confirmed. Check the current order and agreement, or contact support. Do not pay again if a payment was already attempted.']);}
 }
 private function domainSite(int $website,int $customer):\App\Models\Website{
  abort_unless(app(CustomerAccess::class)->sites($customer)->where('id',$website)->whereNull('remote_server_id')->exists(),404);
  return \App\Models\Website::whereNull('remote_server_id')->findOrFail($website);
 }
 public function publisherDomains(int $website){
  $this->central();$site=$this->domainSite($website,$this->id());
  $ops=app(\App\Tenancy\PublisherDomainOperations::class);
  return response()->view('customer.domains',[
   'site'=>$site,'pendingDomain'=>DB::table('pending_publisher_domains')->where('website_id',$site->id)->first(),
   'domainOperation'=>DB::table('publisher_domain_operations')->where('website_id',$site->id)->first(),
   'wwwAlias'=>DB::table('publisher_domain_aliases')->where('website_id',$site->id)->whereNotNull('www_state')->first(),
   'domainTargets'=>$ops->targets($site),
   'domainOrigin'=>\App\Tenancy\ExternalDomainReadiness::validOrigin((string)config('custom-domain-management.origin_ipv4'))?config('custom-domain-management.origin_ipv4'):null,
  ])->header('Cache-Control','private, no-store')->header('Referrer-Policy','no-referrer');
 }
 public function publisherDomainRefresh(Request $r,int $website){
  $this->central();
  $d=$r->validate(['request_id'=>'required|integer|min:1']);
  $queued=DB::transaction(function()use($r,$website,$d){
   $account=CustomerAccount::lockForUpdate()->findOrFail($this->id());
   abort_unless(\App\Commercial\CustomerSecurity::sessionValid($r,$account)&&\App\Commercial\CustomerSecurity::mfaValid($r,$account),403);
   $site=$this->domainSite($website,$account->id);
   return app(\App\Tenancy\PublisherDomainOperations::class)->refreshConnection($site->id,$account->id,'customer',(int)$d['request_id']);
  },3);
  return redirect()->route('platform.customer.publisher.domains',$website)->with('notice',$queued?'Domain check requested. The automatic worker will recheck DNS and HTTPS and connect the domain if ready.':'A recent check is already requested. The automatic worker will continue.');
 }
 public function publisherDomainAction(Request $r,int $website){
  $this->central();
  $d=$r->validate(['action'=>'required|in:connect,cancel,prepare_www,rollback,release,www_connect,www_disconnect,www_release,dismiss,indexing_enable,indexing_disable',
   'hostname'=>'nullable|string|max:253','target_id'=>'nullable|string|max:36','confirm_hostname'=>'nullable|string|max:253','confirm'=>'accepted']);
  DB::transaction(function()use($r,$website,$d){
   $account=CustomerAccount::lockForUpdate()->findOrFail($this->id());
   abort_unless(\App\Commercial\CustomerSecurity::sessionValid($r,$account)&&\App\Commercial\CustomerSecurity::mfaValid($r,$account),403);
   $site=$this->domainSite($website,$account->id);
   $ops=app(\App\Tenancy\PublisherDomainOperations::class);
   if($d['action']==='connect'){
    $r->validate(['hostname'=>'required|string|max:238']);
    $ops->connect($site->id,$account->id,'customer',$d['hostname']);
   }elseif($d['action']==='cancel'){
    $r->validate(['target_id'=>'required|integer|min:1']);
    $ops->cancelConnection($site->id,$account->id,'customer',(int)$d['target_id']);
   }elseif($d['action']==='prepare_www'){
    try{app(\App\Tenancy\VerifiedWwwAlias::class)->request($site->id);}catch(\RuntimeException $e){throw ValidationException::withMessages(['domain_operation'=>'The optional www alias is unavailable. Review your custom domain first.']);}
   }elseif($d['action']==='dismiss'){
    $r->validate(['target_id'=>'required|uuid']);
    $ops->dismiss($site->id,$account->id,$d['target_id'],'customer');
   }else{
    if(empty($d['target_id'])||empty($d['hostname'])||($d['confirm_hostname']??null)!==$d['hostname'])throw ValidationException::withMessages(['domain_operation'=>'Confirm the exact hostname.']);
    if(in_array($d['action'],['indexing_enable','indexing_disable'],true))$ops->indexing($site->id,$account->id,$d['hostname'],$d['action']==='indexing_enable','customer');
    else $ops->request($site->id,$account->id,$d['action'],$d['target_id'],$d['hostname'],'customer');
   }
  },3);
  return redirect()->route('platform.customer.publisher.domains',$website)->with('notice','Domain settings updated. DNS and HTTPS verification run automatically; refresh this page for status.');
 }
 public function publisherDomainVerify(Request $r,int $website,\App\Editorial\DomainVerification $verification){
  $account=Auth::guard('customer')->user();
  $site=DB::transaction(function()use($r,$account,$website,$verification){
   $a=CustomerAccount::lockForUpdate()->findOrFail($account->id);
   abort_unless(\App\Commercial\CustomerSecurity::sessionValid($r,$a)&&\App\Commercial\CustomerSecurity::mfaValid($r,$a),403);
   $candidate=app(CustomerAccess::class)->sites($a->id)->where('id',$website)->where('active',false)->whereNull('remote_server_id')->first();abort_unless($candidate,404);
   \App\Models\Organisation::lockForUpdate()->findOrFail($candidate->organisation_id);
   $site=\App\Models\Website::lockForUpdate()->findOrFail($website);
   abort_unless(!$site->active&&!$site->remote_server_id&&!\App\Tenancy\PlatformDomains::managed($site->domain),409);
   return $verification->verify($site);
  });
  return back()->with('notice',$site?'DNS ownership verified. Routing and TLS still need confirmation before activation.':'TXT record not found. Check DNS and try again.');
 }
 public function publisherSetup(Request $r,int $website,\App\Editorial\OwnerAccounts $owners){
  $a=Auth::guard('customer')->user();$access=app(CustomerAccess::class);
  abort_unless($access->sites($a->id)->where('id',$website)->where('active',true)->whereNull('remote_server_id')->exists(),404);
  $site=\App\Models\Website::findOrFail($website);
  abort_unless($site->organisation->licence?->isActive(),403);
  $owner=$site->members()->wherePivot('role','owner')->where('users.email',$a->email)->where('password_setup_pending',true)->first();
  abort_unless($owner,403,'Use your existing newsroom credentials or its password reset page.');
  $sent=$owners->sendSetup($site,$owner);
  return back()->with('notice',$sent?'Secure newsroom password setup email sent.':'Setup email could not be sent. Check email delivery or contact support.');
 }
 public function publisherBranding(Request $r,int $website,\App\Editorial\PublisherBranding $brand){
  $d=$r->validate(\App\Editorial\PublisherBranding::rules());$a=Auth::guard('customer')->user();
  $site=null;$written=null;
  try{DB::transaction(function()use($a,$r,$website,$brand,$d,&$site,&$written){
   $customer=CustomerAccount::lockForUpdate()->findOrFail($a->id);
   abort_unless(\App\Commercial\CustomerSecurity::sessionValid($r,$customer)&&\App\Commercial\CustomerSecurity::mfaValid($r,$customer),403);
   $candidate=app(CustomerAccess::class)->sites($a->id)->where('id',$website)->whereNull('remote_server_id')->first();abort_unless($candidate,404);
   \App\Models\Organisation::lockForUpdate()->findOrFail($candidate->organisation_id);
   $site=\App\Models\Website::lockForUpdate()->findOrFail($website);
   abort_unless($site->active&&$site->organisation->licence?->isActive(),403);
   $owner=$site->members()->wherePivot('role','owner')->where('users.email',$customer->email)->whereNull('suspended_at')->firstOrFail();
   $brand->apply($site,$d,$r->file('logo_upload'),$owner->id,$written);
  });}catch(\Throwable $e){$brand->cleanup($site,$written);throw $e;}
  return back()->with('notice','Publisher branding saved.');
 }
 public function statement(Request $r,string $kind,int $invoice,CustomerAccess $a){
  $i=$a->invoices($this->id(),$kind)->where('id',$invoice)->first();abort_unless($i,404);
  if($r->boolean('pdf'))return response(app(\App\Commercial\StatementPdf::class)->render($i,$kind,Auth::guard('customer')->user()->name),200,['Content-Type'=>'application/pdf','Content-Disposition'=>'attachment; filename="hosting-statement-'.$kind.'-'.$invoice.'.pdf"','Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
  return response()->view('customer.statement',['invoice'=>$i,'kind'=>$kind])->header('Content-Disposition',$r->boolean('download')?'attachment; filename="hosting-statement-'.$kind.'-'.$invoice.'.html"':'inline')->header('Cache-Control','private, no-store')->header('X-Content-Type-Options','nosniff');
 }
 public function checkout(Request $r,string $kind,int $invoice,CustomerAccess $a,HostingPayments $payments){
  abort_unless($a->invoices($this->id(),$kind)->where('id',$invoice)->exists(),404);
  try{return redirect()->away($payments->checkout($kind,$invoice,route('platform.customer.index'),$this->id(),(int)$r->session()->get('customer_version',-1)));}
  catch(\RuntimeException $e){return back()->withErrors(['payment'=>$e->getMessage()]);}
 }
 public function autopay(\App\Hosting\HostingAutopay $service){
  return view('customer.autopay',['mode'=>$service->mode(),'shared'=>$service->services($this->id(),'shared')->get(),'vps'=>$service->services($this->id(),'vps')->get(),'packages'=>app(\App\Commercial\PackageAutopay::class)->services($this->id()),'mandates'=>DB::table('hosting_autopay_mandates')->where('customer_account_id',$this->id())->latest('id')->paginate(20)]);
 }
 public function autopaySetup(Request $r,\App\Hosting\HostingAutopay $service){
  $d=$r->validate(['kind'=>'required|in:shared,vps,package','service'=>'required|integer|min:1','amount'=>'required|integer|min:30','interval'=>'required|in:monthly,annual','first_period'=>'required|date_format:Y-m-d','consent'=>'accepted']);
  try{return redirect()->away($service->setup($this->id(),$d['kind'],(int)$d['service'],(int)$d['amount'],$d['interval'],$d['first_period'],route('platform.customer.autopay')));}
  catch(\Throwable){return back()->withErrors(['autopay'=>'Setup could not be confirmed. Check billing terms or contact support. No automatic collection is active from an incomplete setup.']);}
 }
 public function autopayFinish(int $mandate,\App\Hosting\HostingAutopay $service){
  try{$service->finish($this->id(),$mandate);return back()->with('notice','Automatic collection authorised for the agreed fixed-price future billing periods.');}
  catch(\Throwable){return back()->withErrors(['autopay'=>'Setup not verified. Complete Stripe setup or contact support.']);}
 }
 public function autopayRevoke(Request $r,int $mandate,\App\Hosting\HostingAutopay $service){
  $r->validate(['confirmed'=>'accepted']);$service->revoke($this->id(),$mandate);return back()->with('notice','Future automatic collection disabled. An already submitted payment may still settle.');
 }
 public function catalogue(Request $r){
  $products=DB::table('commercial_products')->where('active',true)->orderBy('kind')->orderBy('name')->paginate(50);
  $groups=\App\Commercial\PublicPlanCatalogue::groups();
  $hosting=DB::table('hosting_packages')->where('active',true)->where('price_pence','>',0)->orderBy('price_pence')->get();
  $package=null;$packageNonce=null;$agreement=app(\App\Commercial\CommercialTerms::class)->latest();
  if($r->filled('price')){
   $d=$r->validate(['price'=>'required|integer|min:1','hosting'=>'nullable|integer|min:1','hosting_interval'=>'nullable|in:monthly,annual']);
   $package=\App\Commercial\PublisherPackageQuote::build((int)$d['price'],isset($d['hosting'])?(int)$d['hosting']:null,$d['hosting_interval']??null);
   $packageNonce=(string)Str::uuid();
   $r->session()->put(['publisher_package_quote'=>$package,'publisher_package_nonce'=>$packageNonce,'publisher_package_agreement'=>$agreement?->id]);
  }
  return view('customer.catalogue',['products'=>$products,'cart'=>$r->session()->get('customer_cart',[]),'planGroups'=>$groups,'hostingPackages'=>$hosting,'package'=>$package,'packageNonce'=>$packageNonce,'packageAgreement'=>$agreement]);
 }
 public function cart(Request $r){
  $d=$r->validate(['product'=>'required|integer','quantity'=>'required|integer|min:0|max:10']);
  $cart=$r->session()->get('customer_cart',[]);$id=(int)$d['product'];
  if(!$d['quantity'])unset($cart[$id]);
  else{abort_unless(DB::table('commercial_products')->where('id',$id)->where('active',true)->exists(),404);$cart[$id]=(int)$d['quantity'];}
  if(count($cart)>20)throw ValidationException::withMessages(['product'=>'Cart limit is 20 product types.']);
  $r->session()->put('customer_cart',$cart);$r->session()->forget(['customer_order_nonce','customer_order_quote','customer_promotion_quote']);return back();
 }
 public function orders(Request $r){
  $id=$this->id();$orders=DB::table('commercial_orders')->where('customer_account_id',$id)->latest('id')->paginate(20);
  $items=DB::table('commercial_order_items')->whereIn('commercial_order_id',$orders->pluck('id'))->get()->groupBy('commercial_order_id');
  $cart=$r->session()->get('customer_cart',[]);$products=DB::table('commercial_products')->whereIn('id',array_keys($cart))->get();
  $terms=app(\App\Commercial\CommercialTerms::class);$promotion=$terms->promotion($r->session()->get('customer_promotion'),$id);$agreement=$terms->latest();
  $nonce=(string)Str::uuid();$r->session()->put(['customer_order_nonce'=>$nonce,'customer_order_quote'=>$this->quote($products,$cart),'customer_promotion_quote'=>$terms->snapshot($promotion),'customer_agreement_quote'=>$agreement?->id]);

  $packagePayments=\App\Models\BillingOrder::whereIn('commercial_order_id',$orders->pluck('id'))->where('purpose','publisher_package')->where('test_mode',false)->latest('id')->get()->groupBy('commercial_order_id');
  $renewalPayments=\App\Models\BillingOrder::whereIn('commercial_order_id',$orders->pluck('id'))->where('purpose','publisher_renewal')->where('test_mode',false)->latest('id')->get()->groupBy('commercial_order_id');
  $renewalOffers=[];$lifecycleOptions=[];foreach($orders as $order)if($order->status==='fulfilled'){$renewalOffers[$order->id]=app(\App\Commercial\PackageRenewal::class)->offer($order);$lifecycleOptions[$order->id]=app(\App\Commercial\SubscriptionLifecycle::class)->options($order);}
  return view('customer.orders',compact('orders','items','cart','products','nonce','promotion','agreement','packagePayments','renewalPayments','renewalOffers','lifecycleOptions'));
 }
 private function quote(iterable $products,array $cart):array{
  $quote=[];foreach($products as $p)$quote[(int)$p->id]=['name'=>$p->name,'kind'=>$p->kind,'interval'=>$p->interval,'unit_pence'=>(int)$p->amount_pence,'quantity'=>(int)$cart[$p->id]];
  ksort($quote);return $quote;
 }
 private function packageOrder(Request $r){
  $d=$r->validate(['note'=>'nullable|string|max:1000','nonce'=>'required|uuid','confirmed'=>'accepted']+\App\Commercial\SelfServicePublisher::rules());
  $id=$this->id();$quote=$r->session()->get('publisher_package_quote');$version=(int)$r->session()->get('customer_version',-1);
  abort_unless(is_array($quote)&&$r->session()->get('publisher_package_nonce')===$d['nonce'],409,'Review the package again.');
  $agreementId=$r->session()->get('publisher_package_agreement');$details=\App\Commercial\SelfServicePublisher::details($d);
  $self=$r->boolean('self_service');$site=null;$written=null;
  if(!$self&&$r->hasFile('logo_upload'))throw ValidationException::withMessages(['logo_upload'=>'Upload your logo after the reviewed publisher is linked, or use an eligible instant setup package.']);
  try{$payment=DB::transaction(function()use($id,$quote,$version,$d,$agreementId,$details,$self,$r,&$site,&$written){
   $account=CustomerAccount::lockForUpdate()->findOrFail($id);
   abort_unless(\App\Commercial\CustomerSecurity::sessionValid($r,$account)&&\App\Commercial\CustomerSecurity::mfaValid($r,$account)&&$account->session_version===$version,403);
   if(DB::table('commercial_orders')->where('reference',$d['nonce'])->where('customer_account_id',$id)->exists())return null;
   abort_unless(\App\Commercial\PublisherPackageQuote::refresh($quote,true)===$quote,409,'Package terms changed. Review the current price.');
   $agreement=app(\App\Commercial\CommercialTerms::class)->latest();
   abort_unless($agreement?->id===$agreementId,409,'Agreement changed. Review again.');
   if(config('commercial.agreements_required')||$agreement||$self)abort_unless($agreement&&DB::table('commercial_agreement_acceptances')->where('customer_account_id',$id)->where('commercial_agreement_id',$agreement->id)->exists(),422,'Accept the current agreement before ordering.');
   $order=DB::table('commercial_orders')->insertGetId(['customer_account_id'=>$id,'commercial_agreement_id'=>$agreement?->id,'reference'=>$d['nonce'],'package_quote'=>json_encode($quote,JSON_THROW_ON_ERROR),'onboarding_details'=>json_encode($details,JSON_THROW_ON_ERROR),'customer_note'=>$d['note']??null,'status'=>'requested','created_at'=>now(),'updated_at'=>now()]);
   app(\App\Commercial\CustomerNotices::class)->operator($id,'order:'.$order,'New package request','Customer #'.$id.' submitted publishing order #'.$order.'.');
   if($self)return app(\App\Commercial\SelfServicePublisher::class)->prepare($account,$order,$quote,$details,$r->file('logo_upload'),$site,$written);
   return null;
  });}catch(\Throwable $e){app(\App\Editorial\PublisherBranding::class)->cleanup($site,$written);throw $e;}
  $r->session()->forget(['publisher_package_quote','publisher_package_nonce','publisher_package_agreement']);
  if($payment){
   try{return redirect()->away(app(\App\Billing\StripeCheckout::class)->session($payment,route('platform.customer.orders')));}
   catch(\Throwable){return redirect()->route('platform.customer.orders')->withErrors(['payment'=>'Checkout could not be confirmed. Your inactive setup is saved. Contact support to reconcile this payment attempt before starting another.']);}
  }
  return redirect()->route('platform.customer.orders')->with('notice','Package request submitted for review. No payment or provisioning has occurred.');
 }
 public function order(Request $r){
  if($r->input('order_type')==='publisher_package')return $this->packageOrder($r);
  $d=$r->validate(['note'=>'nullable|string|max:1000','nonce'=>'required|uuid','confirmed'=>'accepted']);$cart=$r->session()->get('customer_cart',[]);
  abort_unless($r->session()->get('customer_order_nonce')===$d['nonce']&&$cart,409,'Refresh the cart.');
  $id=$this->id();$quote=$r->session()->get('customer_order_quote');$promoQuote=$r->session()->get('customer_promotion_quote');$agreementQuote=$r->session()->get('customer_agreement_quote');$code=$r->session()->get('customer_promotion');$version=(int)$r->session()->get('customer_version',-1);DB::transaction(function()use($id,$cart,$d,$quote,$version,$promoQuote,$agreementQuote,$code){
   $account=CustomerAccount::lockForUpdate()->findOrFail($id);abort_unless($account->active&&\App\Commercial\CustomerSecurity::verified($account)&&$account->setup_hash===null&&$account->session_version===$version,403);
   if(DB::table('commercial_orders')->where('reference',$d['nonce'])->where('customer_account_id',$id)->exists())return;
   $products=DB::table('commercial_products')->whereIn('id',array_keys($cart))->where('active',true)->lockForUpdate()->get();
   abort_unless($products->count()===count($cart),409,'A product is no longer available.');
   abort_unless($quote===$this->quote($products,$cart),409,'The cart or pricing changed. Review the updated order.');
   $terms=app(\App\Commercial\CommercialTerms::class);$promotion=$terms->promotion($code,$id,true);abort_unless($terms->snapshot($promotion)===$promoQuote&&(!$code||$promotion),409,'Promotion changed. Review again or remove the code.');
   $agreement=$terms->latest();abort_unless($agreement?->id===$agreementQuote,409,'Agreement changed. Review again.');
   if(config('commercial.agreements_required')||$agreement)abort_unless($agreement&&DB::table('commercial_agreement_acceptances')->where('customer_account_id',$id)->where('commercial_agreement_id',$agreement->id)->exists(),422,'Accept the current agreement before ordering.');
   if($promotion)abort_unless($products->contains(fn($p)=>$terms->discount($p,$cart[$p->id],$promotion)>0),422,'No eligible item for this promotion.');
   $order=DB::table('commercial_orders')->insertGetId(['customer_account_id'=>$id,'commercial_agreement_id'=>$agreement?->id,'commercial_promotion_id'=>$promotion?->id,'promotion_code'=>$promotion?->code,'promotion_percent'=>$promotion?->percent,'reference'=>$d['nonce'],'customer_note'=>$d['note']??null,'status'=>'requested','created_at'=>now(),'updated_at'=>now()]);
   foreach($products as $p)DB::table('commercial_order_items')->insert(['commercial_order_id'=>$order,'commercial_product_id'=>$p->id,'name'=>$p->name,'kind'=>$p->kind,'interval'=>$p->interval,'unit_pence'=>$p->amount_pence,'quantity'=>$cart[$p->id],'discount_pence'=>$terms->discount($p,$cart[$p->id],$promotion),'created_at'=>now(),'updated_at'=>now()]);
   app(\App\Commercial\CustomerNotices::class)->operator($id,'order:'.$order,'New service order','Customer #'.$id.' submitted service order #'.$order.'.');
   if($promotion)DB::table('commercial_promotion_uses')->insert(['commercial_promotion_id'=>$promotion->id,'customer_account_id'=>$id,'commercial_order_id'=>$order,'created_at'=>now()]);
  });
  $r->session()->forget(['customer_cart','customer_order_nonce','customer_order_quote','customer_promotion','customer_promotion_quote','customer_agreement_quote','publisher_package_quote','publisher_package_nonce','publisher_package_agreement']);return back()->with('notice','Order request submitted. No payment or provisioning has occurred.');
 }
 public function tickets(){return view('customer.tickets',['tickets'=>DB::table('customer_tickets')->where('customer_account_id',$this->id())->latest('id')->paginate(25),'allocations'=>app(CustomerAccess::class)->allocations($this->id())->where('state','confirmed')->get(['id','label'])]);}
 public function ticket(Request $r,CustomerAccess $a){
  $d=$r->validate(['subject'=>'required|string|max:150','body'=>'required|string|max:5000','kind'=>'required|in:support,upgrade,downgrade,renew,cancel,backup,restore','allocation'=>'nullable|integer']);
  $id=$this->id();if(isset($d['allocation']))abort_unless($a->allocations($id)->where('id',$d['allocation'])->exists(),404);
  if(in_array($d['kind'],['upgrade','downgrade','renew','cancel'],true)&&!isset($d['allocation']))throw ValidationException::withMessages(['allocation'=>'Select the relevant VPS.']);
  $ticket=DB::transaction(function()use($d,$id){
   $ticket=DB::table('customer_tickets')->insertGetId(['customer_account_id'=>$id,'subject'=>$d['subject'],'kind'=>$d['kind'],'hosting_allocation_id'=>$d['allocation']??null,'status'=>'open','created_at'=>now(),'updated_at'=>now()]);
   DB::table('customer_ticket_messages')->insert(['customer_ticket_id'=>$ticket,'author'=>'customer','body'=>$d['body'],'created_at'=>now(),'updated_at'=>now()]);
   app(\App\Commercial\CustomerNotices::class)->operator($id,'ticket:'.$ticket,'New support request','Customer #'.$id.' opened ticket #'.$ticket.'. View the admin portal.');
   return $ticket;
  });return redirect()->route('platform.customer.ticket',['ticket'=>$ticket]);
 }
 public function showTicket(int $ticket){
  $t=DB::table('customer_tickets')->where('customer_account_id',$this->id())->where('id',$ticket)->first();abort_unless($t,404);
  return view('customer.ticket',['ticket'=>$t,'messages'=>DB::table('customer_ticket_messages')->where('customer_ticket_id',$ticket)->orderBy('id')->paginate(50)]);
 }
 public function reply(Request $r,int $ticket){
  $d=$r->validate(['body'=>'required|string|max:5000']);DB::transaction(function()use($ticket,$d){
   $t=DB::table('customer_tickets')->where('customer_account_id',$this->id())->where('id',$ticket)->lockForUpdate()->first();abort_unless($t,404);abort_if($t->status==='closed',409);
   DB::table('customer_ticket_messages')->insert(['customer_ticket_id'=>$ticket,'author'=>'customer','body'=>$d['body'],'created_at'=>now(),'updated_at'=>now()]);
   DB::table('customer_tickets')->where('id',$ticket)->update(['status'=>'open','updated_at'=>now()]);
  });return back();
 }
}
