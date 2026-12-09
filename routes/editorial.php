<?php
use App\Http\Controllers\EditorialController;
use Illuminate\Support\Facades\Route;
Route::get('/advertisements/{advertisement}/image',[EditorialController::class,'adImage'])->name('advertisement.image');
Route::prefix('newsroom')->name('editorial.')->middleware(['auth','editor'])->group(function(){
 Route::get('/categories',[EditorialController::class,'categories'])->name('categories');
 Route::post('/categories',[EditorialController::class,'saveCategory'])->name('categories.create');
 Route::post('/categories/{category}',[EditorialController::class,'saveCategory'])->name('categories.update');
 Route::get('/media',[EditorialController::class,'media'])->name('media');
 Route::post('/media',[EditorialController::class,'upload'])->middleware('throttle:20,1')->name('media.upload');
 Route::post('/media/{asset}/details',[EditorialController::class,'updateMedia'])->name('media.update');
 Route::get('/media/{asset}/download',[EditorialController::class,'downloadMedia'])->name('media.download');
 Route::get('/media/{asset}/image',[EditorialController::class,'mediaImage'])->name('media.image');
 Route::get('/analytics',[\App\Http\Controllers\PublisherAnalyticsController::class,'index'])->name('analytics');
 Route::get('/analytics/campaigns.csv',[\App\Http\Controllers\PublisherAnalyticsController::class,'export'])->middleware('throttle:10,1')->name('analytics.export');
 Route::get('/advertisements',[EditorialController::class,'ads'])->name('ads');
 Route::get('/advertisements/create',[EditorialController::class,'adForm'])->name('ads.new');
 Route::get('/advertisements/media',[EditorialController::class,'adMedia'])->middleware('throttle:60,1')->name('ads.media');
 Route::get('/advertisements/{ad}/edit',[EditorialController::class,'adForm'])->whereNumber('ad')->name('ads.edit');
 Route::post('/advertisements',[EditorialController::class,'saveAd'])->name('ads.create');
 Route::post('/advertisements/{ad}',[EditorialController::class,'saveAd'])->name('ads.update');
 Route::post('/advertisements/{ad}/status',[EditorialController::class,'toggleAd'])->name('ads.status');
 Route::get('/staff',[EditorialController::class,'staff'])->name('staff');
 Route::post('/staff',[EditorialController::class,'addStaff'])->middleware('throttle:10,1')->name('staff.create');
 Route::post('/staff/{member}',[EditorialController::class,'staffRole'])->whereNumber('member')->name('staff.role');
});
