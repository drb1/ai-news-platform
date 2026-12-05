<label>Pool name <input name="name" maxlength="120" value="{{ $p->name ?? '' }}" required></label>
<label>Provider <input name="provider" maxlength="100" value="{{ $p->provider ?? '' }}" required></label>
<label>vCPU <input type="number" name="cpu" min="1" value="{{ $p->cpu ?? 8 }}" required></label>
<label>RAM (MiB) <input type="number" name="ram_mib" min="512" value="{{ $p->ram_mib ?? 16384 }}" required></label>
<label>Disk (GiB) <input type="number" name="disk_gib" min="1" value="{{ $p->disk_gib ?? 200 }}" required></label>
<label>IPv4 addresses <input type="number" name="ipv4" min="0" value="{{ $p->ipv4 ?? 2 }}" required></label>
<label>Monthly supplier cost (GBP pence) <input type="number" name="monthly_cost_pence" min="0" value="{{ $p->monthly_cost_pence ?? 699 }}" required></label>
