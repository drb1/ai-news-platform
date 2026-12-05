<label>Label <input name="label" maxlength="120" value="{{ $a->label ?? '' }}" required></label>
<label>Type <select name="kind"><option value="central" @selected(($a->kind ?? '')==='central')>Our platform / internal server</option><option value="resale" @selected(($a->kind ?? 'resale')==='resale')>Independent managed / resale VPS</option></select></label>
<label>vCPU <input type="number" name="cpu" min="1" value="{{ $a->cpu ?? 2 }}" required></label>
<label>RAM (MiB) <input type="number" name="ram_mib" min="512" value="{{ $a->ram_mib ?? 4096 }}" required></label>
<label>Disk (GiB) <input type="number" name="disk_gib" min="1" value="{{ $a->disk_gib ?? 50 }}" required></label>
<label>IPv4 addresses <input type="number" name="ipv4" min="0" value="{{ $a->ipv4 ?? 1 }}" required></label>
<label>State <select name="state"><option value="reserved" @selected(($a->state ?? '')==='reserved')>Reserved only</option><option value="confirmed" @selected(($a->state ?? '')==='confirmed')>Manually verified at provider</option></select></label>
<label>Provider VPS reference <input name="provider_reference" maxlength="150" value="{{ $a->provider_reference ?? '' }}"></label>
<label>Remote installation (optional) <select name="remote_server_id"><option value="">Not associated with a publisher</option>
@foreach($servers as $server)
<option value="{{ $server->id }}" @selected(($a->remote_server_id ?? null)==$server->id)>{{ $server->name }}</option>
@endforeach
</select></label>
<label>Monthly retail price (GBP pence; 0 for internal) <input type="number" name="monthly_price_pence" min="0" value="{{ $a->monthly_price_pence ?? 0 }}" required></label>
