document.querySelectorAll('[data-publisher-setup]').forEach(form=>{
 const one=s=>form.querySelector(s);
 const plan=one('[data-software-plan]'),period=one('[data-software-period]'),currency=one('[data-software-currency]'),hosting=one('[data-hosting-package]'),interval=one('[data-hosting-interval]'),remote=one('[data-remote-server]'),domain=one('[data-publisher-domain]');
 const prices=Array.from(form.querySelectorAll('[data-catalogue-price]')).map(x=>x.dataset);
 const money=(minor,code)=>new Intl.NumberFormat('en-GB',{style:'currency',currency:code,minimumFractionDigits:2,maximumFractionDigits:2}).format(minor/100);
 const set=(s,value)=>{one(s).textContent=value};
 const toggle=(s,visible)=>{const el=one(s);el.hidden=!visible;el.querySelectorAll('input,select').forEach(x=>x.disabled=!visible)};
 function update(){
  const managed=one('input[name="offer_type"]:checked')?.value==='managed_hosting';
  toggle('[data-hosting-fields]',managed);toggle('[data-remote-fields]',!managed);
  hosting.required=managed;remote.required=!managed;domain.required=!managed;
  Array.from(currency.options).forEach(o=>o.disabled=managed&&o.value!=='GBP');
  if(managed)currency.value='GBP';
  one('[data-price-hosting-row]').hidden=!managed;
  const row=prices.find(p=>p.plan===plan.value&&p.currency===currency.value&&p.period===period.value);
  const soft=period.value==='complimentary'?0:row?Number(row.amount):null;
  const host=managed&&hosting.value?Number(hosting.selectedOptions[0].dataset.price)*(interval.value==='annual'?12:1):managed?null:0;
  const softwareTerm=period.value==='monthly'?' / month':period.value==='annual'?' / year':period.value==='lifetime'?' once':'';
  const hostingTerm=interval.value==='annual'?' / year':' / month';
  set('[data-price-software]',!plan.value?'Choose a plan':soft===null?'Price not configured':money(soft,currency.value)+softwareTerm);
  set('[data-price-hosting]',host===null?'Choose hosting':money(host,'GBP')+hostingTerm);
  const ready=plan.value&&soft!==null&&host!==null;
  set('[data-price-total]',ready?money(soft+host,currency.value):'—');
  const recurring=[];
  if(ready&&['monthly','annual'].includes(period.value))recurring.push(money(soft,currency.value)+softwareTerm+' software');
  if(ready&&managed)recurring.push(money(host,'GBP')+hostingTerm+' hosting');
  set('[data-price-recurring]',ready?(recurring.length?recurring.join(' + '):'None'):'—');
  set('[data-price-message]',plan.value&&soft===null?'Set a catalogue price in Plans & pricing, or choose a different billing period.':'');
 }
 form.addEventListener('change',update);update();
});