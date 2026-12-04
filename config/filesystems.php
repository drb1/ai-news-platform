<?php
return ['default'=>'local','news_media'=>env('NEWS_MEDIA_DISK','local'),'disks'=>[
 'news_objects'=>['driver'=>'s3','key'=>env('NEWS_S3_KEY'),'secret'=>env('NEWS_S3_SECRET'),'region'=>env('NEWS_S3_REGION','us-east-1'),'bucket'=>env('NEWS_S3_BUCKET'),'endpoint'=>env('NEWS_S3_ENDPOINT'),'use_path_style_endpoint'=>env('NEWS_S3_PATH_STYLE',false),'visibility'=>'private','throw'=>true],
 'local'=>['driver'=>'local','root'=>storage_path('app/private'),'throw'=>true],
 'public'=>['driver'=>'local','root'=>storage_path('app/public'),'url'=>env('APP_URL').'/storage','visibility'=>'public','throw'=>true],
], 'links'=>[public_path('storage')=>storage_path('app/public')]];
