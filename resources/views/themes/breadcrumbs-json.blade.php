@php
    $items=[];
    foreach($crumbs as $i=>$crumb)$items[]=['@type'=>'ListItem','position'=>$i+1,'name'=>$crumb['name'],'item'=>$crumb['url']];
@endphp
<script type="application/ld+json">{!! json_encode(['@context'=>'https://schema.org','@type'=>'BreadcrumbList','itemListElement'=>$items],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT|JSON_THROW_ON_ERROR) !!}</script>