<?php
return ['default'=>'local','news_media'=>env('NEWS_MEDIA_DISK','local'),'news_backup_destination'=>env('NEWS_BACKUP_DESTINATION','auto'),'disks'=>[
 'news_objects'=>['driver'=>'s3','key'=>env('NEWS_S3_KEY'),'secret'=>env('NEWS_S3_SECRET'),'region'=>env('NEWS_S3_REGION','us-east-1'),'bucket'=>env('NEWS_S3_BUCKET'),'endpoint'=>env('NEWS_S3_ENDPOINT'),'use_path_style_endpoint'=>env('NEWS_S3_PATH_STYLE',false),'visibility'=>'private','throw'=>true],
 'news_backups'=>['driver'=>'s3','key'=>env('NEWS_BACKUP_S3_KEY',env('NEWS_S3_KEY')),'secret'=>env('NEWS_BACKUP_S3_SECRET',env('NEWS_S3_SECRET')),'region'=>env('NEWS_BACKUP_S3_REGION',env('NEWS_S3_REGION','us-east-1')),'bucket'=>env('NEWS_BACKUP_S3_BUCKET',env('NEWS_S3_BUCKET')),'endpoint'=>env('NEWS_BACKUP_S3_ENDPOINT',env('NEWS_S3_ENDPOINT')),'use_path_style_endpoint'=>env('NEWS_BACKUP_S3_PATH_STYLE',env('NEWS_S3_PATH_STYLE',false)),'visibility'=>'private','throw'=>true],
 'local'=>['driver'=>'local','root'=>storage_path('app/private'),'throw'=>true],
 'public'=>['driver'=>'local','root'=>storage_path('app/public'),'url'=>env('APP_URL').'/storage','visibility'=>'public','throw'=>true],
], 'links'=>[public_path('storage')=>storage_path('app/public')]];
