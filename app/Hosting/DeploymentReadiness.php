<?php
namespace App\Hosting;

use App\Tenancy\PlatformDomains;

/** Configuration-only preflight: no writes, external requests or secret output. */
final class DeploymentReadiness{
 public function check(bool $launch=false):array{
  $errors=[];$warnings=[];
  $require=function(bool $ok,string $message)use(&$errors){if(!$ok)$errors[]=$message;};
  $warn=function(bool $ok,string $message)use(&$warnings){if(!$ok)$warnings[]=$message;};
  $require(!config('remote.mode'),'Central installation required.');
  $require(app()->environment('production')&&!config('app.debug'),'Set APP_ENV=production and APP_DEBUG=false.');
  $require(config('lnn.deployment_role')===($launch?'production':'staging'),'Set DEPLOYMENT_ROLE to the selected staging or launch mode.');
  $key=(string)config('app.key');$decoded=str_starts_with($key,'base64:')?base64_decode(substr($key,7),true):false;
  $require(is_string($decoded)&&strlen($decoded)===32&&$decoded!==str_repeat("\0",32),'Set a persistent non-fixture 32-byte APP_KEY. Preserve existing data keys.');
  $public=PlatformDomains::publicHost();$admin=strtolower((string)config('lnn.platform_host'));$base=PlatformDomains::baseDomain();
  $require(PlatformDomains::validHost($public)&&PlatformDomains::validHost($admin)&&$public!==$admin&&($base===''||(PlatformDomains::validHost($base)&&$base!==$public&&$base!==$admin)),'Configure distinct valid platform public/admin hosts and optional publisher base domain.');
  $url=parse_url((string)config('app.url'));
  $require(is_array($url)&&($url['scheme']??null)==='https'&&($url['host']??null)===$public&&!isset($url['user'])&&!isset($url['pass'])&&!isset($url['query'])&&!isset($url['fragment'])&&in_array($url['path']??'',['','/'],true),'Set APP_URL to the HTTPS public platform origin.');
  $require(config('lnn.force_https')===true,'Set FORCE_HTTPS=true behind the HTTPS reverse proxy.');
  $proxies=config('lnn.trusted_proxies',[]);
  $validProxy=function($value):bool{
   if(!is_string($value))return false;
   $parts=explode('/',$value);$ip=$parts[0];
   if(count($parts)>2||!filter_var($ip,FILTER_VALIDATE_IP))return false;
   return count($parts)===1||(ctype_digit($parts[1])&&(int)$parts[1]>0&&(int)$parts[1]<=(str_contains($ip,':')?128:32));
  };
  $require(is_array($proxies)&&count($proxies)>0&&count(array_filter($proxies,$validProxy))===count($proxies),'Configure verified reverse proxy IP addresses or restricted CIDRs in TRUSTED_PROXIES.');
  $require(config('database.default')==='pgsql','Use PostgreSQL for central hosting.');
  $require(config('session.driver')==='database'&&config('session.secure')===true&&config('session.encrypt')===true&&config('session.http_only')===true&&!config('session.domain'),'Use encrypted database sessions, secure HTTP-only cookies and host-only cookie scope.');
  $require(in_array(config('session.same_site'),['lax','strict'],true),'Use SameSite lax or strict.');
  $require(config('queue.default')==='database','Use the database queue.');
  $require(in_array(config('cache.default'),['file','redis','database'],true),'Use a persistent cache.');
  $require(!config('lnn.demo_ai_enabled')&&!config('billing.test_enabled')&&!config('billing.allow_test_ai'),'Disable demo AI and legacy sandbox credits.');
  $sign=base64_decode((string)config('remote.secret_key'),true);
  $require(is_string($sign)&&strlen($sign)===SODIUM_CRYPTO_SIGN_SECRETKEYBYTES&&$sign!==str_repeat("\0",SODIUM_CRYPTO_SIGN_SECRETKEYBYTES),'Configure a central Ed25519 signing secret for remote publisher leases.');
  $require(!config('remote.token')&&!config('remote.control_url')&&!config('remote.domain'),'Remove remote enrolment credentials from central configuration.');
  $require(!config('hosting.allow_provision'),'Keep provider purchases disabled until separately approved and tested.');
  $test=(bool)config('hosting.stripe_test_enabled');$live=(bool)config('hosting.stripe_live_enabled');
  $require(!($test&&$live),'Stripe test and live modes must not both be enabled.');
  $require($launch?!$test:!$live,'Do not enable live Stripe on staging or test Stripe on production launch.');
  $require(!config('hosting.autopay_test_enabled')||($test&&!$launch),'Test autopay requires staging test checkout.');
  $require(!config('hosting.autopay_live_enabled')||($live&&$launch),'Live autopay requires production live checkout.');
  if($test||$live)$require(app(HostingPayments::class)->mode()===($test?'test':'live'),'Enabled Stripe checkout requires matching key and webhook configuration.');
  $mail=!in_array(config('mail.default'),[null,'','log','array','failover'],true)&&filter_var(config('mail.from.address'),FILTER_VALIDATE_EMAIL);
  $captcha=config('reader.captcha_enabled')&&config('reader.captcha_site_key')&&config('reader.captcha_secret');
  $mfa=config('lnn.platform_mfa_required')!==false;
  if($launch){$require((bool)$mail,'Configure real transactional email.');$require((bool)$captcha,'Configure platform reCAPTCHA before public launch.');$require($mfa,'Require platform administrator MFA before public launch.');}
  else{$warn((bool)$mail,'Transactional mail still needs configuration and delivery verification.');$warn((bool)$captcha,'Configure CAPTCHA before public exposure.');$warn($mfa,'Platform MFA disabled; restrict staging access.');}
  $warn((bool)config('filesystems.disks.news_backups.bucket'),'Configure independently protected off-site backup storage and verify restoration.');
  $warn((bool)config('hosting.alerts_enabled')&&filter_var(config('hosting.alert_email'),FILTER_VALIDATE_EMAIL)!==false,'Configure and test operational alert delivery.');
  $warn((bool)config('hosting.backup_monitor_enabled'),'Enable backup monitoring after successful off-site recovery rehearsal.');
  if(config('commercial.non_vat_invoices_enabled'))$require((bool)config('commercial.legal_name')&&(bool)config('commercial.legal_address')&&filter_var(config('commercial.contact_email'),FILTER_VALIDATE_EMAIL)!==false,'Configure verified supplier details before issuing non-VAT invoices.');
  if(config('commercial.registration_enabled')||config('commercial.notifications_enabled'))$require((bool)$mail,'Customer registration and notifications require transactional mail.');
  return ['mode'=>$launch?'launch':'staging','errors'=>$errors,'warnings'=>$warnings,'passed'=>!$errors];
 }
}
