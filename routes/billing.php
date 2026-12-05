<?php
use App\Http\Controllers\PublisherBillingController;
use App\Http\Middleware\RequirePublisherOwner;
use Illuminate\Support\Facades\Route;
Route::prefix('newsroom/billing')->name('billing.')->middleware(['auth',RequirePublisherOwner::class])->group(function(){
 Route::get('/',[PublisherBillingController::class,'index'])->name('index');
 Route::post('/credentials',[PublisherBillingController::class,'credentials'])->middleware('throttle:10,1')->name('credentials');
 Route::post('/speech/test',[PublisherBillingController::class,'testSpeech'])->middleware('throttle:5,1')->name('speech.test');
 Route::post('/recurring/{order}/cancel',[PublisherBillingController::class,'cancelRecurring'])->middleware('throttle:5,1')->name('recurring.cancel');
 Route::post('/checkout',[PublisherBillingController::class,'checkout'])->middleware('throttle:5,1')->name('checkout');
});
Route::post('/platform-admin/stripe/webhook',[PublisherBillingController::class,'webhook'])->name('billing.webhook');
