<?php
use App\Http\Controllers\{UniversalCmsController as Workspace,UniversalWebsiteController as PublicSite};
use Illuminate\Support\Facades\Route;
Route::prefix('newsroom/website')->name('cms.')->middleware(['auth','editor'])->group(function(){
 Route::get('/',[Workspace::class,'index'])->name('index');
 Route::get('/create/{type}',[Workspace::class,'create'])->name('create');
 Route::post('/entries',[Workspace::class,'save'])->middleware('throttle:30,1')->name('store');
 Route::get('/entries/{entry}',[Workspace::class,'edit'])->whereNumber('entry')->name('edit');
 Route::put('/entries/{entry}',[Workspace::class,'save'])->whereNumber('entry')->middleware('throttle:30,1')->name('save');
 Route::post('/entries/{entry}/translate',[Workspace::class,'translate'])->whereNumber('entry')->middleware('throttle:3,1')->name('translate');
 Route::post('/ai-draft',[Workspace::class,'aiDraft'])->middleware('throttle:3,1')->name('ai.draft');
 Route::post('/settings',[Workspace::class,'settings'])->name('settings');
 Route::get('/enquiries',[Workspace::class,'enquiries'])->name('enquiries');
 Route::post('/enquiries/{enquiry}',[Workspace::class,'enquiryStatus'])->whereNumber('enquiry')->name('enquiry.status');
});
Route::get('/ne',[PublicSite::class,'home'])->defaults('locale','ne')->name('cms.public.ne');
Route::get('/site/{locale}',[PublicSite::class,'home'])->where('locale',\App\Cms\ContentLanguage::PATTERN)->name('cms.public.home');
Route::get('/site/{locale}/{type}',[PublicSite::class,'collection'])->where('locale',\App\Cms\ContentLanguage::PATTERN)->name('cms.public.collection');
Route::get('/site/{locale}/{type}/{slug}',[PublicSite::class,'entry'])->where('locale',\App\Cms\ContentLanguage::PATTERN)->name('cms.public.entry');
Route::get('/site-image/{entry}/{asset}',[PublicSite::class,'image'])->whereNumber(['entry','asset'])->name('cms.public.image');
Route::post('/site-enquiry',[PublicSite::class,'contact'])->middleware('throttle:5,1')->name('cms.public.contact');
