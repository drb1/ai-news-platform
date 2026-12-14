<?php
namespace App\Http\Controllers;
use App\Models\{Organisation,Website,Licence,Plan,PlanPrice,PlatformAudit,Category};
use App\Tenancy\{CurrentSite,PlatformDomains};
use App\Models\User;
use App\Editorial\{OwnerAccounts,PublisherBranding};
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB,Auth};
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
class PlatformController {
 private const FEATURES=['cms','ai.editor','ai.summary','ai.translation','ai.audio','ai.categorise','ai.seo','ai.duplicate','ai.factcheck','ai.social','ai.embedding','ai.moderation'];
 private function audit(string $action,$model,array $details=[]):void{
  PlatformAudit::create(['user_id'=>Auth::guard('platform')->id(),'action'=>$action,'subject_type'=>class_basename($model),'subject_id'=>$model->id,'details'=>$details]);
 }
 public function index(){
  $sites=Website::query()->toBase()->selectRaw('COUNT(*) AS total, COUNT(CASE WHEN active = ? THEN 1 END) AS active_sites',[true])->first();
  return view('platform.index',[
   'counts'=>['organisations'=>Organisation::count(),'websites'=>(int)$sites->total,'active_sites'=>(int)$sites->active_sites,'licences'=>Licence::where('status','active')->where('starts_at','<=',now())->where(fn($q)=>$q->where('ends_at','>',now())->orWhere(fn($q)=>$q->whereNull('ends_at')->whereIn('kind',['lifetime','complimentary'])))->count()],
   'kinds'=>Licence::select('kind',DB::raw('count(*) as total'))->groupBy('kind')->get(),
   'usage'=>DB::table('ai_usages')->where('created_at','>=',now()->startOfMonth())->select('kind','status',DB::raw('count(*) as total'))->groupBy('kind','status')->get(),
   'audits'=>PlatformAudit::with('actor')->latest('id')->limit(12)->get(),
  ]);
 }
 public function organisations(Request $r){
  $filters=$r->validate(['q'=>'nullable|string|max:100','package_order'=>'nullable|integer|min:1']);$q=trim($filters['q']??'');
  $packageOrder=null;$packageQuote=null;$packageDetails=[];
  if(isset($filters['package_order'])){
   abort_if(config('remote.mode'),404);
   $packageOrder=DB::table('commercial_orders')->where('id',$filters['package_order'])->where('status','approved')->whereNotNull('package_quote')->whereNull('provisioned_organisation_id')->first();abort_unless($packageOrder,404);
   $packageQuote=json_decode($packageOrder->package_quote,true,512,JSON_THROW_ON_ERROR);
   $packageDetails=json_decode($packageOrder->onboarding_details??'{}',true,512,JSON_THROW_ON_ERROR);
  }
  return view('platform.organisations',['packageOrder'=>$packageOrder,'packageQuote'=>$packageQuote,'packageDetails'=>$packageDetails,'organisations'=>Organisation::with('licence.plan')->withCount('websites')->when($q!=='',fn($b)=>$b->where(fn($b)=>$b->where('name','like','%'.$q.'%')->orWhere('slug','like','%'.$q.'%')))->orderBy('name')->orderBy('id')->paginate(25)->withQueryString(),'plans'=>Plan::where('active',true)->orderBy('name')->get(),'customFeatures'=>self::FEATURES,'offerPrices'=>PlanPrice::whereIn('plan_id',Plan::where('active',true)->select('id'))->orderBy('currency')->get(),'hostingPackages'=>config('remote.mode')?collect():DB::table('hosting_packages')->where('active',true)->orderBy('price_pence')->get(),'remoteServers'=>config('remote.mode')?collect():\App\Models\RemoteServer::where('enabled',true)->whereDoesntHave('website')->orderBy('name')->get(),'q'=>$q]);
 }
 private function domainRules(?Website $site=null):array{
  return ['required','string','max:253','regex:/^(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?$/D',Rule::unique('websites','domain')->ignore($site?->id),Rule::notIn(PlatformDomains::reservedHosts())];
 }
 private function newSite(Organisation $org,string $name,string $domain):Website{
  return app(\App\Commercial\PublisherProvisioning::class)->newSite($org,$name,$domain);
 }
 public function createOrganisation(Request $r){
  if(config('remote.mode'))throw ValidationException::withMessages(['name'=>'This dedicated installation already has a centrally assigned publisher.']);
  // The guided form composes a software licence and optional managed hosting.
  // Legacy API clients retain the previous manual-grant workflow.
  $offer=null;$custom=null;$customHosting=null;
  $orderInput=$r->validate(['package_order_id'=>'nullable|integer|min:1','package_confirmed'=>[Rule::excludeIf(!$r->filled('package_order_id')),'required','accepted'],'package_payment_note'=>'required_with:package_order_id|nullable|string|max:1000']);
  $orderId=$orderInput['package_order_id']??null;
  if($orderId){
   $order=DB::table('commercial_orders')->where('id',$orderId)->where('status','approved')->whereNotNull('package_quote')->whereNull('provisioned_organisation_id')->first();abort_unless($order,409,'Order is not available for provisioning.');
   $approved=json_decode($order->package_quote,true,512,JSON_THROW_ON_ERROR);
   // Authoritative selection comes from the approved order, not from submitted hidden fields.
   $r->merge(['plan_id'=>$approved['plan_id'],'offer_type'=>$approved['hosting']?'managed_hosting':'software_only','software_period'=>$approved['software_period'],'software_currency'=>$approved['currency'],'hosting_package_id'=>$approved['hosting']['id']??null,'hosting_billing_interval'=>$approved['hosting']['interval']??null,'ai_service'=>$approved['included_ai_daily']!==null?'gateway':'disabled']);
  }
  if($r->exists('offer_type')){
   $offer=$r->validate([
    'name'=>'required|string|max:255','offer_type'=>'required|in:software_only,managed_hosting',
    'software_period'=>'required|in:monthly,annual,lifetime,complimentary',
    'software_currency'=>'required|in:GBP,NPR,USD,AUD,EUR',
    'hosting_package_id'=>'nullable|required_if:offer_type,managed_hosting|prohibited_unless:offer_type,managed_hosting',
    'hosting_billing_interval'=>'nullable|required_if:offer_type,managed_hosting|prohibited_unless:offer_type,managed_hosting|in:monthly,annual',
    'hosting_start_on'=>'nullable|prohibited_unless:offer_type,managed_hosting|date_format:Y-m-d|after_or_equal:today',
    'remote_server_id'=>'nullable|required_if:offer_type,software_only|prohibited_unless:offer_type,software_only|integer|exists:remote_servers,id',
    'domain'=>'nullable|required_if:offer_type,software_only|string|max:253',
    'slug'=>'nullable|string|max:100'
   ]);
   if($offer['offer_type']==='managed_hosting'&&$offer['software_currency']!=='GBP')throw ValidationException::withMessages(['software_currency'=>'Managed hosting is billed in GBP. Select GBP for this combined offer.']);
   if(!$r->filled('slug')){
    $slug=substr(Str::slug($offer['name']),0,50);
    $r->merge(['slug'=>$slug!==''?rtrim($slug,'-'):'publisher-'.Str::lower(Str::random(10))]);
   }
   if($r->input('plan_id')==='custom'){
    $custom=$r->validate(['custom_name'=>'required|string|max:150','custom_website_limit'=>'required|integer|min:1|max:1000','custom_editor_limit'=>'required|integer|min:1|max:10000','custom_features'=>'required|array|min:1','custom_features.*'=>['distinct',Rule::in(self::FEATURES)],'custom_software_price'=>['nullable','required_unless:software_period,complimentary','prohibited_if:software_period,complimentary','regex:/^[0-9]{1,7}(?:\.[0-9]{1,2})?$/D']]);
    if(!in_array('cms',$custom['custom_features'],true))throw ValidationException::withMessages(['custom_features'=>'News CMS is required.']);
    if($offer['offer_type']==='software_only'&&(int)$custom['custom_website_limit']!==1)throw ValidationException::withMessages(['custom_website_limit'=>'A dedicated installation supports one website.']);
    $custom['amount_minor']=$this->minorAmount((string)($custom['custom_software_price']??'0'));
    if($offer['software_period']!=='complimentary'&&$custom['amount_minor']===0)throw ValidationException::withMessages(['custom_software_price'=>'Enter the agreed positive price or choose a complimentary licence.']);
   }
   if($offer['offer_type']==='managed_hosting'){
    if($offer['hosting_package_id']==='custom'){
     $customHosting=$r->validate(['custom_hosting_price'=>['required','regex:/^[0-9]{1,5}(?:\.[0-9]{1,2})?$/D'],'custom_storage_warning'=>'nullable|integer|min:1|max:100000']+\App\Hosting\StoragePolicy::rules());
     $customHosting['amount_minor']=$this->minorAmount((string)$customHosting['custom_hosting_price']);
    }else $r->validate(['hosting_package_id'=>'required|integer|exists:hosting_packages,id']);
   }
   $period=$offer['software_period'];
   $r->merge(['kind'=>in_array($period,['monthly','annual'],true)?'subscription':$period,
    'ends_at'=>$period==='monthly'?now()->addMonthNoOverflow()->toDateString():($period==='annual'?now()->addYearNoOverflow()->toDateString():null)]);
  }
  if($orderId){
   $orderCustomer=\App\Models\CustomerAccount::findOrFail($order->customer_account_id);
   if($r->filled('owner_email')&&strtolower(trim((string)$r->input('owner_email')))!==strtolower($orderCustomer->email))throw ValidationException::withMessages(['owner_email'=>'Use the approved customer email for this publisher.']);
   $r->merge(['owner_email'=>$orderCustomer->email,'owner_name'=>$r->input('owner_name')?:$orderCustomer->name]);
  }elseif($r->filled('owner_email')){
   $r->merge(['owner_email'=>strtolower(trim((string)$r->input('owner_email')))]);
  }
  $ownerRules=OwnerAccounts::rules();
  // Reuse of an existing owner is checked against its verified commercial ownership in the transaction.
  if(!$r->filled('remote_server_id'))$ownerRules['owner_email']=str_replace('|unique:users,email','',$ownerRules['owner_email']);
  $r->merge(['domain'=>PlatformDomains::domainFor((string)$r->input('domain'),(string)$r->input('slug'))]);
  $d=$r->validate(['website_type'=>['sometimes','string',Rule::in(array_keys(\App\Cms\WebsiteTypes::LABELS))],'name'=>'required|string|max:255','slug'=>'required|alpha_dash:ascii|max:100|unique:organisations,slug','domain'=>$this->domainRules(),'plan_id'=>$custom?['required',Rule::in(['custom'])]:['required',Rule::exists('plans','id')->where('active',true)],'remote_server_id'=>'nullable|integer|exists:remote_servers,id','media_storage_mode'=>'nullable|in:default,local','ai_service'=>'nullable|in:disabled,byok,gateway','daily_units'=>'nullable|integer|min:0|max:100000','monthly_units'=>'nullable|integer|min:0|max:1000000','kind'=>'required|in:subscription,lifetime,complimentary','ends_at'=>'nullable|required_if:kind,subscription|prohibited_unless:kind,subscription|date|after:today',...$ownerRules,...PublisherBranding::rules()]);
  $brand=app(PublisherBranding::class);$site=null;$written=null;
  try{$org=DB::transaction(function()use($d,$r,$brand,$offer,$custom,$customHosting,$orderId,$orderInput,&$site,&$written){
   $linkedOrder=null;
   if($orderId){
    $candidate=DB::table('commercial_orders')->where('id',$orderId)->first();abort_unless($candidate,404);
    $customer=\App\Models\CustomerAccount::lockForUpdate()->findOrFail($candidate->customer_account_id);abort_unless($customer->active&&\App\Commercial\CustomerSecurity::verified($customer),409);
    $linkedOrder=DB::table('commercial_orders')->where('id',$orderId)->lockForUpdate()->first();
    abort_unless($linkedOrder&&$linkedOrder->status==='approved'&&$linkedOrder->package_quote&&!$linkedOrder->provisioned_organisation_id,409,'Order already provisioned or not approved.');
    $snapshot=json_decode($linkedOrder->package_quote,true,512,JSON_THROW_ON_ERROR);
    $fresh=\App\Commercial\PublisherPackageQuote::refresh($snapshot,true);
    abort_unless($fresh==$snapshot&&(int)$d['plan_id']===$fresh['plan_id']&&$offer['software_period']===$fresh['software_period']&&$offer['software_currency']===$fresh['currency']&&($offer['hosting_package_id']??null)==($fresh['hosting']['id']??null)&&($offer['hosting_billing_interval']??null)===($fresh['hosting']['interval']??null),409,'Approved package changed. Request a new quote.');
   }
   $remote=null;if(!empty($d['remote_server_id'])){
    $remote=\App\Models\RemoteServer::lockForUpdate()->findOrFail($d['remote_server_id']);
    if(!$remote->enabled||$remote->website()->exists())throw ValidationException::withMessages(['remote_server_id'=>'Choose an enabled, unassigned server.']);
    if(!empty($d['owner_email'])&&($d['password_setup']??'email')==='manual')throw ValidationException::withMessages(['password_setup'=>'Remote owners use email setup; passwords are never sent to a remote installation.']);
   }
   // Custom plans are private, non-catalogue entitlements, assigned only here.
   $plan=$custom?Plan::create(['code'=>'private-custom-'.Str::lower(Str::random(24)),'name'=>$custom['custom_name'],'features'=>$custom['custom_features'],'website_limit'=>$custom['custom_website_limit'],'editor_limit'=>$custom['custom_editor_limit'],'active'=>false]):Plan::where('active',true)->lockForUpdate()->findOrFail($d['plan_id']);
   $quote=null;$package=null;
   if($offer){
    $price=($custom||$offer['software_period']==='complimentary')?null:PlanPrice::where('plan_id',$plan->id)->where('currency',$offer['software_currency'])->where('period',$offer['software_period'])->first();
    if(!$custom&&$offer['software_period']!=='complimentary'&&!$price)throw ValidationException::withMessages(['software_period'=>'No catalogue price exists for this plan, currency and period. Configure the price in Plans & pricing first.']);
    if($offer['offer_type']==='managed_hosting'){
     $package=$customHosting?(object)['id'=>null,'name'=>'Custom hosting','price_pence'=>$customHosting['amount_minor'],'storage_warning_gib'=>$customHosting['custom_storage_warning']??null,'storage_policy'=>\App\Hosting\StoragePolicy::encode($customHosting)]:DB::table('hosting_packages')->where('id',$offer['hosting_package_id'])->where('active',true)->lockForUpdate()->first();
     if(!$package)throw ValidationException::withMessages(['hosting_package_id'=>'Choose an available hosting package.']);
    }
    $quote=['type'=>$offer['offer_type'],'plan_id'=>$plan->id,'plan_name'=>$plan->name,'currency'=>$offer['software_currency'],'software_period'=>$offer['software_period'],'software_amount_minor'=>$custom?$custom['amount_minor']:(int)($price?->amount_minor??0),'custom_plan'=>(bool)$custom,
     'hosting_package_id'=>$package?->id,'hosting_package_name'=>$package?->name,'hosting_monthly_pence'=>$package?(int)$package->price_pence:0,'hosting_interval'=>$package?$offer['hosting_billing_interval']:null,
     'hosting_first_period_pence'=>$package?(int)$package->price_pence*($offer['hosting_billing_interval']==='annual'?12:1):0,'hosting_start_on'=>$package?($offer['hosting_start_on']??null):null,'recorded_at'=>now()->toIso8601String()];
   }
   if(\App\Billing\IncludedAiAllowance::managed($plan)){
    if($d['kind']==='lifetime')throw ValidationException::withMessages(['kind'=>'Managed AI requires a time-limited or complimentary agreement; lifetime software is separate.']);
    if(($d['ai_service']??'disabled')!=='gateway')throw ValidationException::withMessages(['ai_service'=>'Select central AI service for this managed AI plan.']);
    if(empty($d['daily_units'])||empty($d['monthly_units']))throw ValidationException::withMessages(['daily_units'=>'Configure positive daily and monthly gateway safety limits.']);
   }
   [$org,$lic,$site]=app(\App\Commercial\PublisherProvisioning::class)->create($d,$plan,$remote,$quote,$package,$offer,$r->hasFile('logo_upload'));
   if($quote)$this->audit('organisation.offer_assigned',$org,$quote+['website_id'=>$site->id]);
   $brand->apply($site,$d,$r->file('logo_upload'),Auth::guard('platform')->id(),$written);
   if($remote){$desired=array_filter(array_intersect_key($d,array_flip(['owner_name','owner_email','primary_color','secondary_color'])),fn($v)=>$v!==null&&$v!=='');
    if($written)$desired['logo_sha256']=app(CurrentSite::class)->run($site,fn()=>\App\Editorial\MediaObjects::withFile($written,fn($path)=>hash_file('sha256',$path)));
    if($desired)$remote->update(['desired_config'=>$desired,'operation_revision'=>1]);
   }elseif(!empty($d['owner_email'])){
    $ownerAccounts=app(\App\Commercial\PublisherCustomerAccounts::class);
    $customerAccount=$ownerAccounts->assign($site,$d['owner_name'],$d['owner_email'],$linkedOrder?$customer:null);
    $owner=$ownerAccounts->createOwner($site,$d,$customerAccount);
    app(OwnerAccounts::class)->audit('owner.created',$site,$owner);
   }
   if($remote&&!empty($d['owner_email']))app(\App\Commercial\PublisherCustomerAccounts::class)->assign($site,$d['owner_name'],$d['owner_email'],$linkedOrder?$customer:null);
   if($custom)$this->audit('plan.custom_assigned',$plan,['organisation_id'=>$org->id,'features'=>$plan->features,'website_limit'=>$plan->website_limit,'editor_limit'=>$plan->editor_limit]);
   $this->audit('organisation.created',$org,['licence_id'=>$lic->id,'website_id'=>$site->id,'kind'=>$lic->kind,'plan_id'=>$plan->id,'initial_owner_id'=>$owner->id??null,'remote_server_id'=>$remote?->id]);
   if($linkedOrder){
    if(!DB::table('customer_organisations')->where('organisation_id',$org->id)->exists())DB::table('customer_organisations')->insert(['customer_account_id'=>$linkedOrder->customer_account_id,'organisation_id'=>$org->id]);
    DB::table('commercial_orders')->where('id',$linkedOrder->id)->update(['provisioned_organisation_id'=>$org->id,'updated_at'=>now()]);
    $this->audit('organisation.package_provisioned',$org,['order_id'=>$linkedOrder->id,'website_id'=>$site->id,'operator_confirmation'=>$orderInput['package_payment_note']]);
   }
   return $org;
  });}catch(\Throwable $e){$brand->cleanup($site,$written);throw $e;}
  return redirect()->route('platform.organisation',$org)->with('notice',!empty($d['remote_server_id'])?'Remote publisher registered. Initialize the assigned installation, configure its DNS/TLS and owner locally.':($offer?'Publisher created with the selected software and hosting terms. No payment was collected. Follow the setup checklist before launch.':'Publisher created. Configure DNS and TLS before activation. Manage the owner account below. The owner can verify their customer email and use the customer dashboard; direct newsroom setup remains available. AI access follows the selected mode; dedicated buckets can be verified on the publisher detail page.'));
 }
 public function requestWwwAlias(Request $request,Organisation $organisation,int $website){
  $site=$organisation->websites()->whereNull('remote_server_id')->findOrFail($website);
  abort_if(config('remote.mode'),404);
  $request->validate(['confirm'=>'accepted']);
  try{
   $alias=app(\App\Tenancy\VerifiedWwwAlias::class)->request($site->id);
  }catch(\RuntimeException $e){
   return back()->withErrors(['www_alias'=>'Unable to prepare www alias. Verify the active external cutover and hostname availability.']);
  }
  $this->audit('website.www_alias_requested',$site,['hostname'=>$alias->hostname,'alias_id'=>$alias->id]);
  return back()->with('notice','WWW alias reserved. Configure DNS and ask the platform operator to verify HTTPS.');
 }
 public function organisation(Organisation $organisation){
  return view('platform.organisation',['organisation'=>$organisation->load(['licence.plan','websites.members','websites.remoteServer']),'linkedCustomer'=>\App\Models\CustomerAccount::find(DB::table('customer_organisations')->where('organisation_id',$organisation->id)->value('customer_account_id')),'wwwAliases'=>DB::table('publisher_domain_aliases')->whereIn('website_id',$organisation->websites->pluck('id'))->whereNotNull('www_state')->get()->keyBy('website_id'),'activeCutovers'=>DB::table('publisher_domain_aliases')->whereIn('website_id',$organisation->websites->pluck('id'))->whereNotNull('cutover_id')->get(['website_id','canonical_hostname'])->keyBy('website_id'),'domainOperations'=>DB::table('publisher_domain_operations')->whereIn('website_id',$organisation->websites->pluck('id'))->get()->keyBy('website_id'),'pendingDomains'=>DB::table('pending_publisher_domains')->whereIn('website_id',$organisation->websites->pluck('id'))->get()->keyBy('website_id'),'domainOrigin'=>\App\Tenancy\ExternalDomainReadiness::validOrigin((string)config('custom-domain-management.origin_ipv4'))?config('custom-domain-management.origin_ipv4'):null,'hostingContracts'=>DB::table('hosting_contracts')->whereIn('publisher_site_id',$organisation->websites->pluck('id'))->get()->keyBy('publisher_site_id'),'relocationServers'=>config('remote.mode')?collect():\App\Models\RemoteServer::where('enabled',true)->whereDoesntHave('website')->orderBy('name')->get(),'usage'=>DB::table('ai_usages')->join('websites','websites.id','=','ai_usages.website_id')->where('websites.organisation_id',$organisation->id)->where('ai_usages.created_at','>=',now()->startOfMonth())->select('kind','status',DB::raw('count(*) as total'))->groupBy('kind','status')->get()]);
 }
 public function domainOperation(Request $r,Organisation $organisation,int $website){
  abort_if(config('remote.mode'),404);
  $site=$organisation->websites()->whereNull('remote_server_id')->findOrFail($website);
  $data=$r->validate(['action'=>'required|in:activate,rollback,release,www_connect,www_disconnect,www_release,dismiss,indexing_enable,indexing_disable','target_id'=>'required|string|max:36','hostname'=>'nullable|string|max:253','confirm_hostname'=>'nullable|string|max:253','confirm'=>'accepted']);
  $service=app(\App\Tenancy\PublisherDomainOperations::class);
  if($data['action']==='dismiss'){
   $service->dismiss($site->id,(int)\Illuminate\Support\Facades\Auth::guard('platform')->id(),$data['target_id']);
   return back()->with('notice','Domain operation dismissed. Review actual website state before requesting another operation.');
  }
  if(!isset($data['hostname'],$data['confirm_hostname'])||$data['hostname']!==$data['confirm_hostname'])throw ValidationException::withMessages(['domain_operation'=>'Enter the exact hostname to confirm.']);
  if(in_array($data['action'],['indexing_enable','indexing_disable'],true)){
   $service->indexing($site->id,(int)\Illuminate\Support\Facades\Auth::guard('platform')->id(),$data['hostname'],$data['action']==='indexing_enable');
   return back()->with('notice','Publisher search indexing setting updated.');
  }
  $service->request($site->id,(int)\Illuminate\Support\Facades\Auth::guard('platform')->id(),$data['action'],$data['target_id'],$data['hostname']);
  return back()->with('notice','Domain operation queued. Refresh this page to review its status; the existing server worker will perform the verified operation.');
 }
 public function preparePendingDomain(Request $r,Organisation $organisation,int $website){
  abort_if(config('remote.mode'),404);
  $site=$organisation->websites()->whereNull('remote_server_id')->findOrFail($website);
  $data=$r->validate(['hostname'=>'required|string|max:238','confirm'=>'accepted','auto_connect'=>'sometimes|accepted']);
  if(!$site->active||!$site->domain_verified_at||!PlatformDomains::managed($site->domain))throw ValidationException::withMessages(['hostname'=>'Start with an active, verified, platform-managed website.']);
  if(!empty($data['auto_connect'])){
   app(\App\Tenancy\PublisherDomainOperations::class)->connect($site->id,(int)\Illuminate\Support\Facades\Auth::guard('platform')->id(),'platform',$data['hostname']);
   return redirect()->route('platform.organisation',$organisation)->with('notice','Domain connection requested. Configure DNS; publication is automatic after verification.');
  }
  $pending=app(\App\Tenancy\PendingPublisherDomains::class)->request($site->id,$data['hostname']);
  $this->audit('website.pending_domain_requested',$site,['hostname'=>$pending->hostname,'request_id'=>$pending->id]);
  return redirect()->route('platform.organisation',$organisation)->with('notice','Domain prepared. Configure the DNS records below; the current website remains active.');
 }
 public function verifyPendingDomain(Organisation $organisation,int $website){
  abort_if(config('remote.mode'),404);
  $site=$organisation->websites()->whereNull('remote_server_id')->where('active',true)->findOrFail($website);
  $ok=app(\App\Tenancy\PendingPublisherDomains::class)->verify($site->id);
  $this->audit('website.pending_domain_verified',$site,['verified'=>$ok]);
  return redirect()->route('platform.organisation',$organisation)->with('notice',$ok?'TXT ownership verified. HTTPS provisioning is handled by the central host.':'TXT verification is not yet successful.');
 }
 public function cancelPendingDomain(Request $r,Organisation $organisation,int $website){
  abort_if(config('remote.mode'),404);
  $site=$organisation->websites()->whereNull('remote_server_id')->findOrFail($website);
  $data=$r->validate(['request_id'=>'required|integer|min:1','confirm'=>'accepted']);
  try{
   app(\App\Tenancy\PublisherDomainOperations::class)->cancelConnection($site->id,(int)\Illuminate\Support\Facades\Auth::guard('platform')->id(),'platform',(int)$data['request_id']);
  }catch(ValidationException $e){throw ValidationException::withMessages(['hostname'=>'The pending request changed, started, or needs review. Reload before cancelling.']);}
  $this->audit('website.pending_domain_cancelled',$site,['request_id'=>(int)$data['request_id']]);
  return redirect()->route('platform.organisation',$organisation)->with('notice','Pending domain cancelled. The current website is unchanged.');
 }
 public function renameOrganisation(Request $r,Organisation $organisation){
  $d=$r->validate(['name'=>'required|string|max:255']);
  DB::transaction(function()use($organisation,$d){$org=Organisation::lockForUpdate()->findOrFail($organisation->id);$old=$org->name;$org->update($d);$this->audit('organisation.renamed',$org,['from'=>$old,'to'=>$org->name]);});
  return redirect()->route('platform.organisation',$organisation)->with('notice','Organisation updated.');
 }
 public function editSite(Request $r,Organisation $organisation,int $website){
  $d=$r->validate(['name'=>'required|string|max:150','tagline'=>'nullable|string|max:255','legal_name'=>'nullable|string|max:255','registration_number'=>'nullable|string|max:100','contact_email'=>'nullable|email|max:254','contact_phone'=>'nullable|string|max:60','contact_address'=>'nullable|string|max:1000']);
  DB::transaction(function()use($organisation,$website,$d){$site=$organisation->websites()->lockForUpdate()->findOrFail($website);$before=$site->only(['name','tagline']);$profile=collect($d)->except(['name','tagline'])->all();$site->update(collect($d)->only(['name','tagline'])->all()+['publisher_profile'=>array_replace($site->publisher_profile??[],$profile)]);$this->audit('website.profile_updated',$site,['before'=>$before,'after'=>$site->only(['name','tagline']),'profile_fields'=>array_keys($profile)]);});
  return redirect()->route('platform.organisation',$organisation)->with('notice','Website information updated. Published branding remains controlled by the website design.');
 }
 public function changeDomain(Request $r,Organisation $organisation,int $website){
  $site=$organisation->websites()->findOrFail($website);
  $r->merge(['domain'=>PlatformDomains::domainFor((string)$r->input('domain'),$organisation->slug)]);
  $d=$r->validate(['domain'=>$this->domainRules($site),'confirm_domain_change'=>'accepted']);
  DB::transaction(function()use($organisation,$website,$d){
   $org=Organisation::lockForUpdate()->findOrFail($organisation->id);
   $site=$org->websites()->lockForUpdate()->findOrFail($website);
   if($site->domain===$d['domain'])return;
   if($site->remote_server_id||config('remote.mode'))throw ValidationException::withMessages(['domain'=>'Remote domain changes require coordinated re-registration.']);
   if($site->active)throw ValidationException::withMessages(['domain'=>'Deactivate this website before changing its domain.']);
   $old=$site->domain;
   $site->update(['domain'=>$d['domain'],'active'=>false,'domain_token'=>bin2hex(random_bytes(24)),'domain_verified_at'=>PlatformDomains::managed($d['domain'])?now():null]);
   $this->audit('website.domain_changed',$site,['from'=>$old,'to'=>$site->domain]);
  });
  return redirect()->route('platform.organisation',$organisation)->with('notice','Domain saved. Verify DNS and configure TLS before reactivating. Update OAuth callbacks and any external integrations.');
 }
 public function addSite(Request $r,Organisation $organisation){
  if(config('remote.mode')||$organisation->websites()->whereNotNull('remote_server_id')->exists())throw ValidationException::withMessages(['domain'=>'A dedicated remote installation supports one publisher website.']);
  $r->merge(['domain'=>PlatformDomains::domainFor((string)$r->input('domain'),Str::slug((string)$r->input('name')))]);
  $d=$r->validate(['name'=>'required|string|max:255','domain'=>$this->domainRules(),...PublisherBranding::rules()]);
  $brand=app(PublisherBranding::class);$site=null;$written=null;
  try{DB::transaction(function()use($organisation,$d,$r,$brand,&$site,&$written){
   $org=Organisation::lockForUpdate()->findOrFail($organisation->id);$lic=$org->licence()->with('plan')->lockForUpdate()->firstOrFail();
   if(!$lic->isActive()||$org->websites()->count()>=$lic->plan->website_limit)throw ValidationException::withMessages(['domain'=>'Licence inactive or website limit reached.']);
   $site=$this->newSite($org,$d['name'],$d['domain']);$brand->apply($site,$d,$r->file('logo_upload'),Auth::guard('platform')->id(),$written);$this->audit('website.created',$site,['organisation_id'=>$org->id,'domain'=>$site->domain]);
  });}catch(\Throwable $e){$brand->cleanup($site,$written);throw $e;}
  return redirect()->route('platform.organisation',$organisation)->with('notice','Website created inactive. Verify the domain before activation.');
 }
 public function updateBranding(Request $r,Organisation $organisation,int $website){
  $site=$organisation->websites()->findOrFail($website);
  $data=$r->validate(PublisherBranding::rules()+['branding_revision'=>'required|integer|min:0']);
  $brand=app(PublisherBranding::class);$written=null;
  try{DB::transaction(function()use($site,$data,$r,$brand,&$written){
   Website::lockForUpdate()->findOrFail($site->id);
   $revision=app(CurrentSite::class)->run($site,fn()=>\App\Models\WebsiteDesign::first()?->revision??0);
   abort_if($revision!==(int)$data['branding_revision'],409,'Branding changed; reload before saving.');
   $brand->apply($site,$data,$r->file('logo_upload'),Auth::guard('platform')->id(),$written);
   $this->audit('website.branding_updated',$site,['primary_color'=>$data['primary_color']??null,'secondary_color'=>$data['secondary_color']??null,'logo_replaced'=>$r->hasFile('logo_upload'),'logo_removed'=>$r->boolean('remove_logo')]);
  });}catch(\Throwable $e){$brand->cleanup($site,$written);throw $e;}
  return redirect()->route('platform.organisation',$organisation)->with('notice','Branding published to the website and newsroom.');
 }
 public function brandingLogo(Organisation $organisation,int $website){
  $site=$organisation->websites()->findOrFail($website);
  return app(CurrentSite::class)->run($site,function(){
   $design=app(\App\Themes\Design::class);$asset=$design->logo(array_replace($design->defaults(),$design->record()?->published??[]));
   abort_unless($asset,404);
   return \App\Editorial\MediaObjects::response($asset->path,['Cache-Control'=>'private, no-store','X-Content-Type-Options'=>'nosniff']);
  });
 }
 public function verifySite(Organisation $organisation,int $website){$site=$organisation->websites()->findOrFail($website);$verified=app(\App\Editorial\DomainVerification::class)->verify($site);$this->audit('website.dns_verification',$site,['verified'=>$verified]);return redirect()->route('platform.organisation',$organisation)->with('notice',$verified?'DNS ownership verified. Configure TLS before activation.':'TXT record not found or not propagated yet.');}
 public function siteStatus(Request $r,Organisation $organisation,int $website){
  $d=$r->validate(['active'=>'required|boolean','verified'=>'required_if:active,1|accepted_if:active,1']);
  DB::transaction(function()use($organisation,$website,$d){
   $org=Organisation::lockForUpdate()->findOrFail($organisation->id);$site=$org->websites()->lockForUpdate()->findOrFail($website);
   if($site->remote_server_id)throw ValidationException::withMessages(['active'=>'Activate this website on its assigned remote installation.']);
   if($d['active']&&\App\Models\BillingOrder::where('organisation_id',$org->id)->where('purpose','publisher_package')->exists()&&!\App\Models\BillingOrder::where('organisation_id',$org->id)->where('purpose','publisher_package')->where('status','paid')->exists())throw ValidationException::withMessages(['active'=>'Reconcile the combined checkout before activation.']);
   if($d['active']&&!$org->licence()->firstOrFail()->isActive())throw ValidationException::withMessages(['active'=>'Activate a valid licence first.']);
   if($d['active']&&!$site->domain_verified_at)throw ValidationException::withMessages(['active'=>'Verify DNS ownership first.']);
   $site->update(['active'=>(bool)$d['active']]);$this->audit('website.status',$site,['active'=>$site->active,'ownership_attested'=>(bool)$d['active']]);
  });
  $notice='Website status updated.';
  if($d['active']){$site=$organisation->websites()->findOrFail($website);foreach($site->members()->wherePivot('role','owner')->where('password_setup_pending',true)->get() as $owner){$accounts=app(OwnerAccounts::class);$sent=$accounts->sendSetup($site,$owner);$accounts->audit($sent?'owner.setup_email_sent':'owner.setup_email_unavailable',$site,$owner);$notice.=$sent?' Owner setup email sent.':' Owner setup email pending; configure SMTP and resend from owner management.';}}
  return redirect()->route('platform.organisation',$organisation)->with('notice',$notice);
 }
 public function licence(Request $r,Organisation $organisation){
  $lic=$organisation->licence()->firstOrFail();
  $rules=['status'=>'required|in:active,suspended','reason'=>'required|string|max:500','hosting_until'=>'nullable|date','updates_until'=>'nullable|date'];
  $rules['ends_at']=$lic->kind==='subscription'?'required|date':'prohibited';
  $d=$r->validate($rules);
  DB::transaction(function()use($organisation,$d){
   $lic=$organisation->licence()->lockForUpdate()->firstOrFail();
   if($d['status']==='active'&&\App\Models\BillingOrder::where('organisation_id',$organisation->id)->where('purpose','publisher_package')->exists()&&!\App\Models\BillingOrder::where('organisation_id',$organisation->id)->where('purpose','publisher_package')->where('status','paid')->exists())throw ValidationException::withMessages(['status'=>'Reconcile combined checkout before activating the licence.']);
   $old=$lic->only(['status','ends_at','hosting_until','updates_until']);
   $changes=['status'=>$d['status'],'hosting_until'=>$d['hosting_until']??null,'updates_until'=>$d['updates_until']??null];
   if($lic->kind==='subscription')$changes['ends_at']=$d['ends_at'];
   $lic->update($changes);
   $this->audit('licence.updated',$lic,['before'=>$old,'after'=>$lic->only(array_keys($old)),'reason'=>$d['reason']]);
  });
  return redirect()->route('platform.organisation',$organisation)->with('notice','Licence updated. Hosting and update dates are recorded only; separate enforcement is pending.');
 }
 private function minorAmount(string $value):int{
  [$whole,$fraction]=array_pad(explode('.',$value,2),2,'');
  return (int)$whole*100+(int)str_pad($fraction,2,'0');
 }
 public function plans(){
  $plans=Plan::withCount(['licences','billingOrders'])->orderByDesc('active')->orderBy('name')->orderByDesc('id')->paginate(20);
  return view('platform.plans',['plans'=>$plans,'prices'=>PlanPrice::whereIn('plan_id',$plans->pluck('id'))->orderBy('plan_id')->orderBy('currency')->get(),'features'=>self::FEATURES]);
 }
 public function createPlan(Request $r){
  $d=$r->validate(['code'=>'required|alpha_dash:ascii|max:80|unique:plans,code','name'=>'required|string|max:255','features'=>'required|array|min:1','features.*'=>['distinct',Rule::in(self::FEATURES)],'website_limit'=>'required|integer|min:1|max:1000','editor_limit'=>'required|integer|min:1|max:10000']+\App\Billing\IncludedAiAllowance::rules());
  $d=\App\Billing\IncludedAiAllowance::normalise($d);
  if(!in_array('cms',$d['features'],true))throw ValidationException::withMessages(['features'=>'CMS access is required.']);
  DB::transaction(function()use($d){$plan=Plan::create($d);$this->audit('plan.created',$plan,$d);});
  return back()->with('notice','Plan created. Existing licence terms were not changed.');
 }
 public function editPlan(Request $r,Plan $plan){
  abort_if(config('remote.mode')||str_starts_with($plan->code,'private-custom-'),403);
  $d=$r->validate(['name'=>'required|string|max:255','features'=>'required|array|min:1','features.*'=>['distinct',Rule::in(self::FEATURES)],'website_limit'=>'required|integer|min:1|max:1000','editor_limit'=>'required|integer|min:1|max:10000']+\App\Billing\IncludedAiAllowance::rules());
  $d=\App\Billing\IncludedAiAllowance::normalise($d);
  if(!in_array('cms',$d['features'],true))throw ValidationException::withMessages(['features'=>'CMS access is required.']);
  $revised=DB::transaction(function()use($plan,$d){
   $p=Plan::lockForUpdate()->findOrFail($plan->id);
   if(!array_key_exists('included_ai_daily',$d))$d['included_ai_daily']=$p->included_ai_daily;
   \App\Billing\IncludedAiAllowance::validateFeatures($d['included_ai_daily'],$d['features']);
   if(!$p->licences()->exists()&&!$p->billingOrders()->exists()){
    $before=$p->only(array_keys($d));$p->update($d);
    if(\App\Billing\IncludedAiAllowance::managed($p))PlanPrice::where('plan_id',$p->id)->where('period','lifetime')->delete();
    $this->audit('plan.updated',$p,['before'=>$before,'after'=>$d]);
    return false;
   }
   // Existing licences and order records reference immutable plan entitlements.
   $code=substr($p->code,0,59).'-'.Str::lower(Str::random(12));
   $next=Plan::create($d+['code'=>$code,'active'=>$p->active]);
   foreach(PlanPrice::where('plan_id',$p->id)->when(\App\Billing\IncludedAiAllowance::managed($next),fn($q)=>$q->where('period','!=','lifetime'))->get() as $price)PlanPrice::create(['plan_id'=>$next->id,'currency'=>$price->currency,'period'=>$price->period,'amount_minor'=>$price->amount_minor]);
   $p->update(['active'=>false]);
   $this->audit('plan.revised',$next,['previous_plan_id'=>$p->id,'previous_code'=>$p->code,'previous_plan_retired'=>true,'features'=>$next->features,'website_limit'=>$next->website_limit,'editor_limit'=>$next->editor_limit]);
   return true;
  },3);
  return redirect()->route('platform.plans')->with('notice',$revised?'New plan version saved for future customers. Existing licences and orders keep their original plan.':'Plan updated.');
 }
 public function planStatus(Request $r,Plan $plan){
  abort_if(str_starts_with($plan->code,'private-custom-'),403);
  $d=$r->validate(['active'=>'required|boolean']);
  DB::transaction(function()use($plan,$d){$p=Plan::lockForUpdate()->findOrFail($plan->id);$p->update(['active'=>(bool)$d['active']]);$this->audit('plan.status',$p,['active'=>$p->active]);});
  return back()->with('notice','Plan availability updated; existing licences retain their entitlements.');
 }
 public function price(Request $r,Plan $plan){
  abort_if(str_starts_with($plan->code,'private-custom-'),403);
  if($r->exists('amount_major')){
   $r->validate(['amount_major'=>'required|string|regex:/^[0-9]{1,8}(?:\.[0-9]{1,2})?$/D']);
   [$whole,$fraction]=array_pad(explode('.',$r->input('amount_major'),2),2,'');
   $r->merge(['amount_minor'=>(int)$whole*100+(int)str_pad($fraction,2,'0')]);
  }
  $d=$r->validate(['currency'=>['required',Rule::in(['GBP','NPR','USD','AUD','EUR'])],'period'=>'required|in:monthly,annual,lifetime','amount_minor'=>'required|integer|min:0|max:1000000000']);
  DB::transaction(function()use($plan,$d){
   $locked=Plan::lockForUpdate()->findOrFail($plan->id);
   if($d['period']==='lifetime'&&\App\Billing\IncludedAiAllowance::managed($locked))throw ValidationException::withMessages(['period'=>'Managed AI cannot be sold as a lifetime entitlement.']);
   $key=['plan_id'=>$plan->id,'currency'=>$d['currency'],'period'=>$d['period']];
   $old=PlanPrice::where($key)->first()?->amount_minor;
   $price=PlanPrice::updateOrCreate($key,['amount_minor'=>$d['amount_minor']]);
   $this->audit('price.saved',$price,['previous_amount_minor'=>$old,'amount_minor'=>$price->amount_minor,'currency'=>$price->currency,'period'=>$price->period]);
  });
  return back()->with('notice','Catalogue price saved. No payment collected.');
 }
 public function audits(){return view('platform.audits',['audits'=>PlatformAudit::with('actor')->latest('id')->paginate(30)]);}
}
