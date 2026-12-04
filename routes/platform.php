<?php
use App\Http\Controllers\{PlatformAuthController,PlatformController};
use App\Http\Middleware\RequirePlatformAdmin;
use Illuminate\Support\Facades\Route;
Route::prefix('platform-admin')->name('platform.')->group(function(){
 Route::get('/login',[PlatformAuthController::class,'form'])->name('login');
 Route::post('/login',[PlatformAuthController::class,'login'])->middleware('throttle:5,1,platform-login:')->name('authenticate');
 Route::get('/mfa',[\App\Http\Controllers\PlatformMfaController::class,'form'])->name('mfa.form');
 Route::post('/mfa',[\App\Http\Controllers\PlatformMfaController::class,'verify'])->middleware('throttle:5,1,platform-mfa:')->name('mfa.verify');
 Route::post('/logout',[PlatformAuthController::class,'logout'])->name('logout');
 Route::get('/remote-logo',[\App\Http\Controllers\RemoteOperationsController::class,'logo'])->middleware('throttle:20,1,remote-logo:')->name('remote.logo');
 Route::post('/remote-heartbeat',[\App\Http\Controllers\RemoteServerController::class,'heartbeat'])->middleware('throttle:120,1,remote-heartbeat:')->withoutMiddleware([\App\Http\Middleware\VerifyRecaptcha::class,\App\Http\Middleware\EnforcePublisherAccount::class])->name('remote.heartbeat');
 Route::middleware(RequirePlatformAdmin::class)->group(function(){
  Route::post('/session/activity',fn()=>response()->noContent(204,['Cache-Control'=>'private, no-store']))->middleware('throttle:6,1')->name('activity');
  Route::get('/',[PlatformController::class,'index'])->name('index');
  Route::post('/organisations/{organisation}/sites/{website}/relocate',[\App\Http\Controllers\RemoteOperationsController::class,'relocate'])->whereNumber('website')->middleware('throttle:5,1,remote-relocate:')->name('remote.relocate');
  Route::post('/remote-releases',[\App\Http\Controllers\RemoteOperationsController::class,'release'])->name('remote.release');
  Route::post('/remote-servers/{server}/release',[\App\Http\Controllers\RemoteOperationsController::class,'assign'])->name('remote.assignRelease');
  Route::post('/remote-servers/{server}/configuration',[\App\Http\Controllers\RemoteOperationsController::class,'configure'])->name('remote.configure');
  Route::get('/remote-servers',[\App\Http\Controllers\RemoteServerController::class,'index'])->name('remote.index');
  Route::post('/remote-servers',[\App\Http\Controllers\RemoteServerController::class,'create'])->middleware('throttle:10,1,remote-register:')->name('remote.create');
  Route::post('/remote-servers/{server}/rotate',[\App\Http\Controllers\RemoteServerController::class,'rotate'])->middleware('throttle:5,1,remote-rotate:')->name('remote.rotate');
  Route::post('/remote-servers/{server}/status',[\App\Http\Controllers\RemoteServerController::class,'status'])->middleware('throttle:10,1,remote-status:')->name('remote.status');
  Route::get('/server-storage',[\App\Http\Controllers\PlatformStorageController::class,'index'])->name('server.index');
  Route::get('/server-storage/status',[\App\Http\Controllers\PlatformStorageController::class,'status'])->middleware('throttle:30,1,platform-server-status:')->name('server.status');
  Route::post('/server-storage/{website}/inventory',[\App\Http\Controllers\PlatformStorageController::class,'inventory'])->whereNumber('website')->middleware('throttle:10,1,platform-storage-scan:')->name('server.inventory');
  Route::post('/server-storage/{website}/budget',[\App\Http\Controllers\PlatformStorageController::class,'budget'])->whereNumber('website')->middleware('throttle:20,1,platform-storage-budget:')->name('server.budget');
  Route::get('/organisations',[PlatformController::class,'organisations'])->name('organisations');
  Route::post('/organisations',[PlatformController::class,'createOrganisation'])->name('organisations.create');
  Route::get('/organisations/{organisation}',[PlatformController::class,'organisation'])->name('organisation');
  Route::post('/organisations/{organisation}/rename',[PlatformController::class,'renameOrganisation'])->name('organisation.rename');
  Route::post('/organisations/{organisation}/sites',[PlatformController::class,'addSite'])->name('sites.create');
  Route::post('/organisations/{organisation}/sites/{website}/verify',[PlatformController::class,'verifySite'])->whereNumber('website')->middleware('throttle:5,1')->name('sites.verify');
  Route::post('/organisations/{organisation}/sites/{website}/profile',[PlatformController::class,'editSite'])->whereNumber('website')->name('sites.profile');
  Route::post('/organisations/{organisation}/sites/{website}/branding',[PlatformController::class,'updateBranding'])->whereNumber('website')->name('sites.branding');
  Route::get('/organisations/{organisation}/sites/{website}/branding/logo',[PlatformController::class,'brandingLogo'])->whereNumber('website')->name('sites.brandingLogo');
  Route::post('/organisations/{organisation}/sites/{website}/domain',[PlatformController::class,'changeDomain'])->whereNumber('website')->middleware('throttle:5,1')->name('sites.domain');
  Route::post('/organisations/{organisation}/sites/{website}/status',[PlatformController::class,'siteStatus'])->whereNumber('website')->name('sites.status');
  Route::post('/organisations/{organisation}/sites/{website}/owner',[\App\Http\Controllers\PlatformOwnerController::class,'create'])->whereNumber('website')->middleware('throttle:10,1')->name('owners.create');
 Route::post('/organisations/{organisation}/sites/{website}/owners/{owner}/profile',[\App\Http\Controllers\PlatformOwnerController::class,'editProfile'])->whereNumber('website')->whereNumber('owner')->middleware('throttle:5,1')->name('owners.profile');
 Route::post('/organisations/{organisation}/sites/{website}/owners/{owner}',[\App\Http\Controllers\PlatformOwnerController::class,'manage'])->whereNumber('website')->whereNumber('owner')->middleware('throttle:10,1')->name('owners.manage');
 Route::post('/organisations/{organisation}/licence',[PlatformController::class,'licence'])->name('licence.update');
  Route::get('/plans',[PlatformController::class,'plans'])->name('plans');
  Route::post('/plans',[PlatformController::class,'createPlan'])->name('plans.create');
  Route::post('/plans/{plan}/status',[PlatformController::class,'planStatus'])->name('plans.status');
  Route::post('/plans/{plan}/prices',[PlatformController::class,'price'])->name('prices.save');
  Route::get('/orders',[\App\Http\Controllers\PlatformBillingController::class,'index'])->name('orders');
  Route::get('/audit',[PlatformController::class,'audits'])->name('audit');
 });
});

Route::prefix('platform-admin')->name('platform.')->group(function(){
 Route::get('/forgot-password',[\App\Http\Controllers\PasswordRecoveryController::class,'form'])->middleware('throttle:60,1,platform-recovery-form:')->name('password.request');
 Route::post('/forgot-password',[\App\Http\Controllers\PasswordRecoveryController::class,'requestLink'])->middleware('throttle:5,1,platform-recovery-email:')->name('password.email');
 Route::get('/reset-password/{token}',[\App\Http\Controllers\PasswordRecoveryController::class,'resetForm'])->middleware('throttle:60,1,platform-recovery-form:')->name('password.reset');
 Route::post('/reset-password',[\App\Http\Controllers\PasswordRecoveryController::class,'reset'])->middleware('throttle:5,1,platform-recovery-reset:')->name('password.update');
});
