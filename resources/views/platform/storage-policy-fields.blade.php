@php
    $policy=\App\Hosting\StoragePolicy::decode($storagePolicy??null);
@endphp
<label>Storage type<select name="storage_type">
@foreach(['legacy'=>'Legacy combined warning','local'=>'Local only','cloud'=>'Cloud only','hybrid'=>'Hybrid'] as $type=>$label)
<option value="{{ $type }}" @selected(($policy['type']??'legacy')===$type)>{{ $label }}</option>
@endforeach
</select></label>
<label>Local original media allowance (GiB)<input type="number" name="local_allowance_gib" min="0" max="100000" value="{{ $policy['local_gib']??0 }}"></label>
<label>Cloud original media allowance (GiB)<input type="number" name="cloud_allowance_gib" min="0" max="100000" value="{{ $policy['cloud_gib']??0 }}"></label>
<label>Enforcement<select name="enforce_storage"><option value="0" @selected(empty($policy['hard']))>Advisory allowances</option><option value="1" @selected(!empty($policy['hard']))>Block uploads exceeding allowances</option></select></label>
<label>Additional local price (pence/GiB/month, optional)<input type="number" name="extra_local_pence" min="0" max="10000000" value="{{ $policy['extra_local_pence']??'' }}"></label>
<label>Additional cloud price (pence/GiB/month, optional)<input type="number" name="extra_cloud_pence" min="0" max="10000000" value="{{ $policy['extra_cloud_pence']??'' }}"></label>
<p class="muted">Zero means the destination is excluded. Cloud-only packages require a connected bucket before uploading. Prices for additional capacity are recorded for manual quotes; no automatic overage collection. Usage warnings appear at 80%, 90% and 100%.</p>
