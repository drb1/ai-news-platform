@php
    $policy=\App\Hosting\StoragePolicy::decode($storagePolicy??null);
@endphp
@if($policy)
<p>{{ ucfirst($policy['type']) }} storage · Local {{ $policy['local_gib'] }} GiB · Cloud {{ $policy['cloud_gib'] }} GiB · {{ $policy['hard']?'Hard allowances':'Advisory allowances' }}</p>
<p>Additional local: {{ $policy['extra_local_pence']===null?'Not set':'£'.number_format($policy['extra_local_pence']/100,2).'/GiB/month' }} · Cloud: {{ $policy['extra_cloud_pence']===null?'Not set':'£'.number_format($policy['extra_cloud_pence']/100,2).'/GiB/month' }}</p>
@endif
