(() => {
 const root = document.querySelector('[data-bulk-dashboard]');
 if (!root) return;
 const rows = root.querySelector('[data-bulk-rows]');
 const table = root.querySelector('[data-bulk-table]');
 const message = root.querySelector('[data-bulk-message]');
 const filter = root.querySelector('[data-bulk-filter]');
 let busy = false;
 const cell = (row, value) => {
  const td = document.createElement('td');
  td.textContent = String(value ?? '—');
  row.append(td);
  return td;
 };
 const refresh = async () => {
  if (busy || document.hidden) return;
  busy = true;
  try {
   const res = await fetch(root.dataset.statusUrl, {headers:{Accept:'application/json'}, credentials:'same-origin',cache:'no-store'});
   if (!res.ok) throw new Error('status unavailable');
   const data = await res.json();
   const fragment = document.createDocumentFragment();
   for (const run of data.runs) {
    const mode=filter?.value??'all';
    if(mode==='audit'&&!run.audit||mode==='issues'&&!((run.held??0)+(run.quarantined??0)+(run.review??0)+(run.missing_media??0))||mode==='completed'&&run.status!=='completed'||mode==='blocked'&&!['blocked','interrupted'].includes(run.status))continue;
    const row = document.createElement('tr');
    cell(row, run.source_id + ' / ' + (run.round ?? 1) + (run.audit?' · preflight':run.resilient?' · resilient':' · strict'));
    const state = cell(row, run.status);
    if (run.error) state.append(document.createTextNode(' · ' + run.error.replaceAll('_',' ')));
    const progress = cell(row, '');
    const total = Number(run.total ?? 0);
    const done = Math.max(0, Number(run.processed ?? 0));
    if (total > 0) {
     const bar = document.createElement('progress');
     bar.max = total; bar.value = Math.min(done,total); bar.style.width='100%';
     bar.setAttribute('aria-label', 'Migration progress');
     progress.append(bar,document.createTextNode(done+' / '+total));
    } else progress.textContent = 'ID '+(run.after ?? 0)+' / '+(run.through ?? 0);
    cell(row,run.imported);cell(row,run.skipped);cell(row,run.review);cell(row,run.held??0);cell(row,run.quarantined??0);cell(row,run.missing_media??0);cell(row,run.retries);
    const td=cell(row,'');
    const link=document.createElement('a');link.href=run.report_url;link.textContent='CSV';td.append(link);
    fragment.append(row);
   }
   rows.replaceChildren(fragment);
   table.hidden = !rows.children.length;
   message.textContent = data.runs.length ? 'Status updated.' : 'No server-side migrations recorded yet.';
  } catch (_) { message.textContent='Migration status is temporarily unavailable. Reconnecting…'; }
  finally {busy=false;}
 };
 filter?.addEventListener('change',refresh);
 refresh();
 window.setInterval(refresh,5000);
 document.addEventListener('visibilitychange',refresh);
})();
