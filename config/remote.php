<?php
return [
 'mode'=>env('REMOTE_INSTALLATION_MODE',false),
 'control_url'=>env('REMOTE_CONTROL_URL',''),
 'token'=>env('REMOTE_INSTALLATION_TOKEN',''),
 'domain'=>env('REMOTE_PUBLISHER_DOMAIN',''),
 'public_key'=>env('REMOTE_SIGNING_PUBLIC_KEY',''),
 'secret_key'=>env('REMOTE_SIGNING_SECRET_KEY',''),
 'version'=>env('NEWS_RELEASE_VERSION','unknown'),
 'image_repository'=>env('REMOTE_IMAGE_REPOSITORY','ghcr.io/drb1/ai-news-platform'),
];
