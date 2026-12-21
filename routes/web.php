<?php
use App\Http\Controllers\NewsController;use App\Http\Controllers\NewsroomController;use App\Http\Controllers\LoginController;use Illuminate\Support\Facades\Route;
// Pending host proof is stateless and must not enter the normal tenant/session middleware.
Route::get(\App\Tenancy\PendingDomainProbe::PATH,\App\Http\Controllers\PendingDomainProbeController::class)->withoutMiddleware('web')->name('pending-domain.probe');
Route::get(\App\Tenancy\VerifiedWwwAlias::PATH,\App\Http\Controllers\WwwAliasProofController::class)->withoutMiddleware('web')->name('pending-domain.www-proof');
Route::get(\App\Tenancy\DomainRoutePreparation::PATH,\App\Http\Controllers\DomainRoutePreparationController::class)->withoutMiddleware('web')->name('pending-domain.cutover-proof');
Route::get('/',[NewsController::class,'home'])->name('home');
Route::get('/shorts',[NewsController::class,'shorts'])->name('shorts');
Route::get('/en/shorts',[NewsController::class,'shorts'])->name('shorts.en');
Route::get('/category/{category:slug}',[NewsController::class,'category'])->missing(fn(\Illuminate\Http\Request $request)=>app(\App\Services\CategoryRetirement::class)->missingUrl((string)$request->route('category'),false))->name('category');
Route::get('/news/{article:slug}',[NewsController::class,'show'])->name('article');
Route::get('/en',[NewsController::class,'home'])->name('home.en');
Route::get('/en/category/{category:slug}',[NewsController::class,'category'])->missing(fn(\Illuminate\Http\Request $request)=>app(\App\Services\CategoryRetirement::class)->missingUrl((string)$request->route('category'),true))->name('category.en');
Route::get('/en/search',[NewsController::class,'search'])->middleware('throttle:60,1')->name('search.en');
Route::get('/en/news/{article:slug}',[NewsController::class,'english'])->name('article.en');
Route::get('/news/{article:slug}/image',[NewsController::class,'image'])->name('article.image');
Route::get('/news/{article:slug}/share-image/{edition}.jpg',[NewsController::class,'shareImage'])->whereIn('edition',['ne','en'])->name('article.shareImage');
Route::get('/news/{article:slug}/audio',[NewsController::class,'audio'])->name('article.audio');
Route::get('/archives/{legacy}',[NewsController::class,'legacy'])->whereNumber('legacy')->name('legacy');
Route::get('/en/archives/{legacy}',[NewsController::class,'legacyTranslation'])->whereNumber('legacy')->name('legacy.en');
Route::get('/ne/archives/{legacy}',[NewsController::class,'legacyTranslation'])->whereNumber('legacy')->name('legacy.ne');
Route::get('/newsroom/customer-sign-in',[\App\Http\Controllers\PublisherOwnerSignInController::class,'start'])->middleware('throttle:10,1,publisher-sso-start:')->name('publisher.customer.sso.start');
Route::get('/newsroom/customer-sign-in/complete',[\App\Http\Controllers\PublisherOwnerSignInController::class,'complete'])->middleware('throttle:10,1,publisher-sso-complete:')->name('publisher.customer.sso.complete');
Route::middleware('guest')->group(function(){Route::get('/login',[LoginController::class,'form'])->name('login');Route::post('/login',[LoginController::class,'login'])->middleware('throttle:5,1,newsroom-login')->name('login.authenticate');});
Route::middleware(['auth','editor'])->group(function(){Route::get('/newsroom/change-password',[\App\Http\Controllers\PublisherPasswordController::class,'form'])->name('publisher.password.change');Route::post('/newsroom/change-password',[\App\Http\Controllers\PublisherPasswordController::class,'save'])->middleware('throttle:5,1')->name('publisher.password.save');});
Route::post('/logout',[LoginController::class,'logout'])->middleware('auth')->name('logout');
Route::prefix('newsroom')->name('admin.')->middleware(['auth','editor'])->group(function(){
 Route::get('/',[NewsroomController::class,'index'])->name('index');Route::get('/articles/create',[NewsroomController::class,'create'])->name('create');Route::post('/articles',[NewsroomController::class,'store'])->name('store');
 Route::get('/articles/{article}/preview',[NewsroomController::class,'preview'])->name('preview');
 Route::get('/articles/{article}/image',[NewsroomController::class,'previewImage'])->name('previewImage');
 Route::get('/articles/{article}/edit',[NewsroomController::class,'edit'])->name('edit');Route::put('/articles/{article}',[NewsroomController::class,'update'])->name('update');
 Route::post('/articles/{article}/ai/{kind}',[NewsroomController::class,'generate'])->whereIn('kind',['editor','summary','translation','audio','audio_en','categorise','seo','duplicate','factcheck','social','embedding','thumbnail'])->middleware('throttle:10,1')->name('generate');
 Route::post('/articles/{article}/outputs/{output}/apply',[NewsroomController::class,'applySuggestion'])->name('applySuggestion');
 Route::post('/articles/{article}/outputs/{output}/approve',[NewsroomController::class,'approve'])->name('approve');
 Route::post('/articles/{article}/outputs/{output}/revoke',[NewsroomController::class,'revoke'])->name('revoke');
 Route::get('/articles/{article}/outputs/{output}/thumbnail',[NewsroomController::class,'previewThumbnail'])->name('previewThumbnail');
 Route::get('/articles/{article}/outputs/{output}/audio',[NewsroomController::class,'previewAudio'])->name('previewAudio');
});

require __DIR__.'/platform.php';

require __DIR__.'/billing.php';

require __DIR__.'/editorial.php';

require __DIR__.'/design.php';
Route::get('/search',[NewsController::class,'search'])->middleware('throttle:60,1')->name('search');

Route::post('/metrics/ad/{advertisement}/impression',[\App\Http\Controllers\MetricsController::class,'impression'])->middleware('throttle:60,1')->name('metrics.impression');
Route::post('/metrics/ad/{advertisement}/click',[\App\Http\Controllers\MetricsController::class,'recordClick'])->middleware('throttle:60,1')->name('metrics.click.record');
Route::get('/metrics/ad/{advertisement}/click',[\App\Http\Controllers\MetricsController::class,'click'])->middleware('throttle:60,1')->name('metrics.click');

Route::middleware(['auth','editor'])->prefix('newsroom')->group(function(){
 Route::get('/website-management',[\App\Http\Controllers\PublisherToolsController::class,'management'])->name('publisher.management');
 Route::get('/publisher-profile',[\App\Http\Controllers\PublisherToolsController::class,'profile'])->name('publisher.profile');
 Route::post('/publisher-profile',[\App\Http\Controllers\PublisherToolsController::class,'saveProfile'])->name('publisher.profile.save');
 Route::get('/shorts',[\App\Http\Controllers\PublisherToolsController::class,'shorts'])->name('publisher.shorts');
 Route::post('/shorts',[\App\Http\Controllers\PublisherToolsController::class,'saveShort'])->name('publisher.shorts.save');
 Route::get('/shorts/{article}/edit',[NewsroomController::class,'editShort'])->name('publisher.shorts.edit');
});
foreach(['about','team','contact','privacy','terms'] as $page){
 Route::get('/'.$page,[\App\Http\Controllers\PublisherToolsController::class,'page'])->defaults('page',$page)->name($page);
 Route::get('/en/'.$page,[\App\Http\Controllers\PublisherToolsController::class,'page'])->defaults('page',$page)->name($page.'.en');
}
Route::get('/sitemap.xml',[\App\Http\Controllers\SitemapController::class,'index'])->name('sitemap');
Route::get('/sitemap-{page}.xml',[\App\Http\Controllers\SitemapController::class,'articles'])->whereNumber('page')->name('sitemap.articles');
Route::get('/news-sitemap.xml',[\App\Http\Controllers\SitemapController::class,'news'])->name('sitemap.news');

Route::get('/news/{article:slug}/inline-image/{asset}',[NewsController::class,'inlineImage'])->whereNumber('asset')->name('article.inlineImage');

Route::get('/reader/login',[\App\Http\Controllers\ReaderAuthController::class,'form'])->name('reader.login');
Route::post('/reader/auth/{provider}',[\App\Http\Controllers\ReaderAuthController::class,'start'])->whereIn('provider',['google','facebook'])->middleware('throttle:5,1')->name('reader.auth');
Route::get('/reader/auth/{provider}/callback',[\App\Http\Controllers\ReaderAuthController::class,'callback'])->whereIn('provider',['google','facebook'])->middleware('throttle:10,1')->name('reader.callback');
Route::post('/reader/logout',[\App\Http\Controllers\ReaderAuthController::class,'logout'])->name('reader.logout');

Route::post('/news/{article}/comments',[\App\Http\Controllers\ReaderCommunityController::class,'comment'])->middleware('throttle:reader-comments')->name('reader.comment');
Route::post('/news/{article}/comments/{comment}/reaction',[\App\Http\Controllers\ReaderCommunityController::class,'react'])->middleware('throttle:reader-reactions')->name('reader.reaction');
Route::post('/news/{article}/share',[\App\Http\Controllers\ReaderCommunityController::class,'share'])->middleware('throttle:20,1')->name('reader.share');
Route::post('/reader/interests',[\App\Http\Controllers\ReaderCommunityController::class,'interests'])->middleware('throttle:10,1')->name('reader.interests');
Route::middleware(['auth','editor'])->prefix('newsroom')->group(function(){
 Route::get('/comments',[\App\Http\Controllers\ReaderCommunityController::class,'moderate'])->name('reader.moderate');
 Route::post('/comments/{comment}/screen',[\App\Http\Controllers\ReaderCommunityController::class,'screen'])->middleware('throttle:10,1')->name('reader.screen');
 Route::post('/comments/{comment}',[\App\Http\Controllers\ReaderCommunityController::class,'decide'])->name('reader.decide');
});

// Activity-only session refresh; no background polling and no changes to article data.
Route::match(['get','post'],'/newsroom/session/activity',fn(\Illuminate\Http\Request $r)=>app(\App\Commercial\CustomerSession::class)->activityResponse($r))->middleware(['auth','editor','throttle:30,1,newsroom-activity:'])->name('admin.activity');
Route::post('/reader/session/activity',function(){abort_unless(auth('reader')->check(),401);return response()->noContent(204,['Cache-Control'=>'private, no-store']);})->middleware('throttle:6,1,reader-activity:')->name('reader.activity');

Route::prefix('newsroom')->name('admin.')->middleware(['auth','editor'])->group(function(){Route::get('/articles/{article}/revisions',[\App\Http\Controllers\RevisionController::class,'index'])->name('revisions');Route::post('/articles/{article}/revisions/{revision}/restore',[\App\Http\Controllers\RevisionController::class,'restore'])->name('restoreRevision');});

Route::prefix('newsroom')->middleware(['auth','editor'])->group(function(){Route::get('/ai-automation',[\App\Http\Controllers\AiAutomationController::class,'index'])->name('admin.automation');Route::post('/ai-automation',[\App\Http\Controllers\AiAutomationController::class,'save'])->name('admin.automation.save');Route::get('/integrations',[\App\Http\Controllers\PublisherSettingsController::class,'index'])->name('publisher.integrations');Route::post('/integrations',[\App\Http\Controllers\PublisherSettingsController::class,'save'])->name('publisher.integrations.save');Route::get('/monitoring',[\App\Http\Controllers\PublisherSettingsController::class,'monitoring'])->name('publisher.monitoring');});

Route::get('/newsroom/articles/{article}/ai-status/{usage}',function(\App\Models\Article $article,\App\Models\AiUsage $usage,\App\Editorial\Access $access){$access->requirePublisher();abort_unless($usage->article_id===$article->id,404);return response()->json(['status'=>$usage->status,'error'=>$usage->error_code])->header('Cache-Control','private, no-store');})->middleware(['auth','editor','throttle:30,1'])->name('admin.aiStatus');

Route::get('/newsroom/articles/{article}/ai-jobs',[NewsroomController::class,'aiJobs'])->middleware(['auth','editor','throttle:30,1'])->name('admin.aiJobs');

Route::prefix('newsroom')->middleware(['auth','editor','throttle:30,1'])->group(function(){
 Route::post('/editor/upload',[\App\Http\Controllers\EditorRecoveryController::class,'upload'])->name('admin.editorUpload');
 Route::get('/editor/autosave',[\App\Http\Controllers\EditorRecoveryController::class,'recover'])->name('admin.autosave');
 Route::post('/editor/autosave',[\App\Http\Controllers\EditorRecoveryController::class,'save'])->name('admin.autosave.save');
 Route::delete('/editor/autosave',[\App\Http\Controllers\EditorRecoveryController::class,'discard'])->name('admin.autosave.discard');
});

Route::prefix('')->name('')->group(function(){
 Route::get('/forgot-password',[\App\Http\Controllers\PasswordRecoveryController::class,'form'])->middleware('throttle:60,1,recovery-form')->name('password.request');
 Route::post('/forgot-password',[\App\Http\Controllers\PasswordRecoveryController::class,'requestLink'])->middleware('throttle:5,1,recovery-email')->name('password.email');
 Route::get('/reset-password/{token}',[\App\Http\Controllers\PasswordRecoveryController::class,'resetForm'])->middleware('throttle:60,1,recovery-form')->name('password.reset');
 Route::post('/reset-password',[\App\Http\Controllers\PasswordRecoveryController::class,'reset'])->middleware('throttle:5,1,recovery-reset')->name('password.update');
});

Route::post('/newsletter/subscribe',[\App\Http\Controllers\NewsletterController::class,'subscribe'])->middleware('throttle:3,1')->name('newsletter.subscribe');
Route::get('/newsletter/confirm/{token}',[\App\Http\Controllers\NewsletterController::class,'confirmForm'])->where('token','[a-f0-9]{64}')->name('newsletter.confirm');
Route::post('/newsletter/confirm/{token}',[\App\Http\Controllers\NewsletterController::class,'confirm'])->where('token','[a-f0-9]{64}')->middleware('throttle:10,1')->name('newsletter.confirm.submit');
Route::get('/newsletter/unsubscribe/{token}',[\App\Http\Controllers\NewsletterController::class,'unsubscribeForm'])->where('token','[a-f0-9]{64}')->name('newsletter.unsubscribe');
Route::post('/newsletter/unsubscribe/{token}',[\App\Http\Controllers\NewsletterController::class,'unsubscribe'])->where('token','[a-f0-9]{64}')->middleware('throttle:10,1')->name('newsletter.unsubscribe.submit');
Route::middleware(['auth','editor'])->prefix('newsroom')->group(function(){Route::get('/reader-settings',[\App\Http\Controllers\NewsletterController::class,'index'])->name('publisher.readerSettings');Route::post('/reader-settings',[\App\Http\Controllers\NewsletterController::class,'settings'])->name('publisher.readerSettings.save');});
Route::get('/robots.txt',function(){
 $site=app(\App\Tenancy\CurrentSite::class)->get();
 $allow=app()->environment('production')&&config('lnn.deployment_role')==='production'&&$site->search_indexing;
 $rules=$allow?"User-agent: *\nDisallow: /newsroom/\nDisallow: /platform-admin/\nDisallow: /reader/\nDisallow: /newsletter/\nDisallow: /login\nDisallow: /forgot-password\nDisallow: /reset-password/\nSitemap: ".route('sitemap')."\n":"User-agent: *\nDisallow: /\n";
 // Permit link-preview requests for public articles without enabling search
 // indexing on a pre-launch or intentionally non-indexed publisher.
 if(!$allow){
  $rules.="\n";
  foreach(['facebookexternalhit','Facebot','Twitterbot','LinkedInBot','WhatsApp','TelegramBot','Discordbot','Slackbot-LinkExpanding','Pinterestbot'] as $bot)$rules.="User-agent: ".$bot."\n";
  $rules.="Disallow: /\nAllow: /news/\nAllow: /en/news/\nAllow: /archives/\nAllow: /en/archives/\nAllow: /ne/archives/\n";
 }
 return response($rules,200,['Content-Type'=>'text/plain; charset=UTF-8']);
})->name('robots');

Route::prefix('newsroom')->name('admin.')->middleware(['auth','editor'])->group(function(){Route::get('/articles/{article}/translations/{output}/edit',[\App\Http\Controllers\TranslationEditController::class,'edit'])->name('translationEdit');Route::post('/articles/{article}/translations/{output}/edit',[\App\Http\Controllers\TranslationEditController::class,'save'])->name('translationSave');});


Route::prefix('newsroom/wordpress-import')->name('publisher.wordpress.')->middleware(['auth','editor'])->group(function(){
 Route::get('/',[\App\Http\Controllers\WordPressImportController::class,'index'])->name('index');
 Route::post('/preview',[\App\Http\Controllers\WordPressImportController::class,'preview'])->middleware('throttle:5,1,wordpress-preview:')->name('preview');
 Route::get('/recovery',[\App\Http\Controllers\MigrationRecoveryController::class,'index'])->name('recovery');
 Route::post('/recovery/approve',[\App\Http\Controllers\MigrationRecoveryController::class,'approve'])->middleware('throttle:10,1')->name('recoveryApprove');
 Route::post('/recovery/placeholder',[\App\Http\Controllers\MigrationRecoveryController::class,'placeholder'])->name('recoveryPlaceholder');
 Route::get('/recovery/report',[\App\Http\Controllers\MigrationRecoveryController::class,'report'])->name('recoveryReport');
 Route::get('/bulk/status',[\App\Http\Controllers\WordPressImportController::class,'bulkStatus'])->middleware('throttle:60,1')->name('bulkStatus');
 Route::get('/bulk/{key}/report',[\App\Http\Controllers\WordPressImportController::class,'bulkReport'])->where('key','[a-f0-9]{64}')->name('bulkReport');
 Route::get('/{migration}/report',[\App\Http\Controllers\WordPressImportController::class,'report'])->whereNumber('migration')->name('report');
 Route::get('/{migration}',[\App\Http\Controllers\WordPressImportController::class,'show'])->whereNumber('migration')->name('show');
 Route::post('/{migration}/advance',[\App\Http\Controllers\WordPressImportController::class,'advance'])->whereNumber('migration')->middleware('throttle:120,1,wordpress-advance:')->name('advance');
 Route::post('/{migration}/cancel',[\App\Http\Controllers\WordPressImportController::class,'cancel'])->whereNumber('migration')->name('cancel');
});

Route::get('/news-placeholder.webp',[\App\Http\Controllers\MigrationRecoveryController::class,'placeholderImage'])->name('article.placeholder');

Route::prefix('newsroom/wordpress-import/transfer')->name('publisher.wordpress.')->middleware(['auth','editor'])->group(function(){
 Route::get('/',[\App\Http\Controllers\WordPressTransferController::class,'index'])->name('transfer');
 Route::get('/plugin',[\App\Http\Controllers\WordPressTransferController::class,'plugin'])->name('transferPlugin');
 Route::post('/',[\App\Http\Controllers\WordPressTransferController::class,'create'])->middleware('throttle:wordpress-transfer-create')->name('transferCreate');
 Route::get('/{transfer}',[\App\Http\Controllers\WordPressTransferController::class,'show'])->whereNumber('transfer')->name('transferShow');
 Route::get('/{transfer}/progress',[\App\Http\Controllers\WordPressTransferController::class,'progress'])->whereNumber('transfer')->middleware('throttle:wordpress-transfer-progress')->name('transferProgress');
 Route::get('/{transfer}/report',[\App\Http\Controllers\WordPressTransferController::class,'report'])->whereNumber('transfer')->name('transferReport');
 Route::post('/{transfer}/rotate',[\App\Http\Controllers\WordPressTransferController::class,'rotate'])->whereNumber('transfer')->middleware('throttle:wordpress-transfer-rotate')->name('transferRotate');
 Route::post('/{transfer}/approve',[\App\Http\Controllers\WordPressTransferController::class,'approve'])->whereNumber('transfer')->middleware('throttle:wordpress-transfer-approve')->name('transferApprove');
 Route::post('/{transfer}/revoke',[\App\Http\Controllers\WordPressTransferController::class,'revoke'])->whereNumber('transfer')->middleware('throttle:wordpress-transfer-revoke')->name('transferRevoke');
 Route::post('/{transfer}/release',[\App\Http\Controllers\WordPressTransferController::class,'release'])->whereNumber('transfer')->middleware('throttle:wordpress-transfer-release')->name('transferRelease');
});
Route::post('/migration/wordpress/receive',[\App\Http\Controllers\WordPressTransferController::class,'receive'])->middleware('throttle:240,1,wordpress-transfer:')->withoutMiddleware([\App\Http\Middleware\VerifyRecaptcha::class,\App\Http\Middleware\EnforcePublisherAccount::class])->name('publisher.wordpress.receive');

Route::get('/apply',[\App\Http\Controllers\PublisherEnquiryController::class,'form'])->middleware('throttle:60,1,publisher-enquiry-form:')->name('platform.apply');
Route::post('/apply',[\App\Http\Controllers\PublisherEnquiryController::class,'submit'])->middleware('throttle:5,1,publisher-enquiry:')->name('platform.apply.submit');

Route::prefix('newsroom')->middleware(['auth','editor'])->group(function(){
 Route::get('/storage',[\App\Http\Controllers\PublisherStorageConfigurationController::class,'ownerShow'])->name('publisher.storage.index');
 Route::post('/storage',[\App\Http\Controllers\PublisherStorageConfigurationController::class,'ownerSave'])->middleware('throttle:5,1')->name('publisher.storage.save');
 Route::post('/storage/select',[\App\Http\Controllers\PublisherStorageConfigurationController::class,'ownerSelect'])->middleware('throttle:10,1')->name('publisher.storage.select');
 Route::get('/cdn',[\App\Http\Controllers\PublisherCdnSettingsController::class,'index'])->name('publisher.cdn.index');
 Route::post('/cdn',[\App\Http\Controllers\PublisherCdnSettingsController::class,'save'])->middleware('throttle:5,1')->name('publisher.cdn.save');
});

require __DIR__.'/cms.php';
