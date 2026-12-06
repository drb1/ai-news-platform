<?php
return [
 'defaults'=>['guard'=>'web','passwords'=>'users'],
 'guards'=>['web'=>['driver'=>'session','provider'=>'users'],'platform'=>['driver'=>'session','provider'=>'users'],'reader'=>['driver'=>'session','provider'=>'readers'],'customer'=>['driver'=>'session','provider'=>'customers']],
 'providers'=>['users'=>['driver'=>'eloquent','model'=>App\Models\User::class],'readers'=>['driver'=>'eloquent','model'=>App\Models\ReaderAccount::class],'customers'=>['driver'=>'eloquent','model'=>App\Models\CustomerAccount::class]],
 'passwords'=>['users'=>['provider'=>'users','table'=>'password_reset_tokens','expire'=>60,'throttle'=>60]],
 'password_timeout'=>10800,
];
