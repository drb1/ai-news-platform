<?php
use App\Http\Controllers\DesignController;
use Illuminate\Support\Facades\Route;
Route::get('/branding/logo',[DesignController::class,'logo'])->name('design.logo');
Route::prefix('newsroom/design')->name('design.')->middleware(['auth','editor'])->group(function(){
 Route::get('/',[DesignController::class,'index'])->name('index');
 Route::post('/draft',[DesignController::class,'save'])->name('save');
 Route::post('/publish',[DesignController::class,'publish'])->name('publish');
 Route::post('/reset',[DesignController::class,'reset'])->name('reset');
 Route::get('/preview',[DesignController::class,'preview'])->name('preview');
 Route::get('/logo',[DesignController::class,'draftLogo'])->name('draftLogo');
});