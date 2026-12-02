<?php
namespace App\Providers;
use Illuminate\Support\ServiceProvider;
class AppServiceProvider extends ServiceProvider { public function register(): void {$this->app->scoped(\App\Tenancy\CurrentSite::class,fn()=>new \App\Tenancy\CurrentSite); } public function boot(): void {} }
