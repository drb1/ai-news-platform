@if(\App\Tenancy\CustomDomains::enabled()&&!$site->remote_server_id)
@php($connection=\App\Models\CustomDomainConnection::where('website_id',$site->id)->first())
@if($connection||($site->active&&\App\Tenancy\PlatformDomains::managed($site->domain)))
<details open>
<summary>Automatic custom domain</summary>
@if($connection)
<p><strong>{{ $connection->hostname }}</strong> · {{ match($connection->status){'waiting_txt'=>'Waiting for ownership TXT record','waiting_dns'=>'Waiting for DNS routing','waiting_tls'=>'Waiting for verified HTTPS','active'=>'Active',default=>'Pending'} }}</p>
<p>Current canonical hostname: <code>{{ $site->domain }}</code>. Original managed hostname: <code>{{ $connection->previous_host }}</code>.</p>
<table><thead><tr><th>Type</th><th>Record name</th><th>Value</th></tr></thead><tbody>
<tr><td>TXT</td><td><code>_news-platform.{{ $connection->hostname }}</code></td><td><code>news-platform={{ $connection->token }}</code></td></tr>
<tr><td>A</td><td><code>{{ $connection->hostname }}</code></td><td><code>{{ config('custom-domains.ipv4') }}</code></td></tr>
@if($connection->www_host)<tr><td>CNAME</td><td><code>{{ $connection->www_host }}</code></td><td><code>{{ $connection->hostname }}</code></td></tr>@endif
</tbody></table>
<p>Use DNS-only records and remove conflicting A or AAAA records for these hostnames. Keep mail records unchanged. The host reconciler provisions HTTPS and switches the canonical hostname only after successful certificate and routing probes. Refresh this page for status.</p>
<p>Last DNS check: {{ $connection->checked_at ? $connection->checked_at->format('Y-m-d H:i:s').' UTC' : 'Not checked' }}. TLS verified: {{ $connection->tls_verified_at ? $connection->tls_verified_at->format('Y-m-d H:i:s').' UTC' : 'Not yet verified' }}.</p>
<p class="muted">Once active, the original managed hostname and optional www hostname redirect to the custom domain. Indexing stays disabled until acceptance. Review OAuth callbacks, CAPTCHA allowed domains and email links before launch.</p>
<form method="post" action="{{ route('platform.sites.customDomain.remove',[$organisation,$site->id],false) }}">@csrf
<label class="check"><input type="checkbox" name="confirm" value="1" required> Cancel the request or restore the original managed hostname and remove the custom route</label><button class="secondary">Remove custom domain</button></form>
@else
<p>Connect a custom hostname without deactivating this website. Requires the one-time host routing reconciler. After updating the domain's DNS, the system automatically provisions a route and HTTPS.</p>
<form method="post" action="{{ route('platform.sites.customDomain',[$organisation,$site->id],false) }}">@csrf
<label>Custom canonical hostname<input name="hostname" maxlength="253" placeholder="example.com" required></label>
<label class="check"><input type="checkbox" name="www" value="1" checked> Also connect www and redirect to the canonical hostname</label>
<label class="check"><input type="checkbox" name="confirm" value="1" required> I control this domain and approve automatic canonical cutover when HTTPS is verified.</label>
<button>Connect custom domain</button></form>
@endif
</details>
@endif
@endif
