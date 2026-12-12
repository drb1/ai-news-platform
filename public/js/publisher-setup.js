document.querySelectorAll('[data-publisher-setup]').forEach(form=>{
 const one=s=>form.querySelector(s);
 const plan=one('[data-software-plan]'),period=one('[data-software-period]'),currency=one('[data-software-currency]'),hosting=one('[data-hosting-package]'),interval=one('[data-hosting-interval]'),remote=one('[data-remote-server]'),domain=one('[data-publisher-domain]');
 const customPrice=one('[data-custom-price]'),customHostPrice=one('[data-custom-hosting-price]');
 const prices=Array.from(form.querySelectorAll('[data-catalogue-price]')).map(x=>x.dataset);
 const money=(minor,code)=>new Intl.NumberFormat('en-GB',{style:'currency',currency:code,minimumFractionDigits:2,maximumFractionDigits:2}).format(minor/100);
 const set=(s,value)=>{one(s).textContent=value};
 const toggle=(s,visible)=>{const el=one(s);el.hidden=!visible;el.querySelectorAll('input,select').forEach(x=>x.disabled=!visible)};
 function update(){
  const managed=one('input[name="offer_type"]:checked')?.value==='managed_hosting';
  toggle('[data-hosting-fields]',managed);toggle('[data-remote-fields]',!managed);
  const custom=plan.value==='custom',customHost=managed&&hosting.value==='custom';
  toggle('[data-custom-plan]',custom);toggle('[data-custom-hosting]',customHost);
  form.querySelectorAll('[data-custom-required]').forEach(x=>x.required=custom);
  toggle('[data-custom-price-label]',custom&&period.value!=='complimentary');customPrice.required=custom&&period.value!=='complimentary';customHostPrice.required=customHost;
  hosting.required=managed;remote.required=!managed;domain.required=!managed;
  Array.from(currency.options).forEach(o=>o.disabled=managed&&o.value!=='GBP');
  if(managed)currency.value='GBP';
  one('[data-price-hosting-row]').hidden=!managed;
  const row=prices.find(p=>p.plan===plan.value&&p.currency===currency.value&&p.period===period.value);
  const minor=(input)=>input.value!==''&&input.validity.valid?Math.round(Number(input.value)*100):null;
  const soft=period.value==='complimentary'?0:custom?minor(customPrice):row?Number(row.amount):null;
  const hostMonthly=customHost?minor(customHostPrice):managed&&hosting.value?Number(hosting.selectedOptions[0].dataset.price):managed?null:0;
  const host=hostMonthly===null?null:hostMonthly*(interval.value==='annual'?12:1);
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
  if(form.hasAttribute('data-approved-package')){[plan,period,currency,hosting,interval,one('select[name="ai_service"]'),...form.querySelectorAll('input[name="offer_type"]')].forEach(el=>{if(el)el.disabled=true});}
  set('[data-price-message]',plan.value&&soft===null?(custom?'Enter the agreed software price.':'Set a catalogue price in Plans & pricing, or choose a different billing period.'):'');
 }
 form.addEventListener('change',update);form.addEventListener('input',e=>{if(e.target===customPrice||e.target===customHostPrice)update()});update();
});