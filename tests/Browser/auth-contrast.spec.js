import {test,expect} from '@playwright/test';
for(const mode of ['light','dark']){
 test('public authentication form text contrast in '+mode,async({page})=>{
  await page.addInitScript(m=>localStorage.setItem('news-theme-choice-v2',m),mode);
  for(const path of ['/login','/forgot-password','/reset-password/example-token','/reader/login']){
   await page.goto(path);
   const card=page.locator('.auth-card');
   await expect(card).toBeVisible();
   await expect(page.locator('html')).toHaveAttribute('data-reader-theme',mode);
   const result=await card.evaluate(el=>{
    const rgb=v=>v.match(/[\d.]+/g).slice(0,3).map(Number);
    const lum=v=>rgb(v).map(x=>x/255).map(x=>x<=.04045?x/12.92:Math.pow((x+.055)/1.055,2.4)).reduce((s,x,i)=>s+x*[.2126,.7152,.0722][i],0);
    const contrast=(f,b)=>{const a=lum(f),c=lum(b);return (Math.max(a,c)+.05)/(Math.min(a,c)+.05)};
    const bg=getComputedStyle(el).backgroundColor;
    return {scheme:getComputedStyle(el).colorScheme,ratios:[...el.querySelectorAll('h1,label,a,p,button,input:not([type=hidden])')].filter(x=>x.getClientRects().length).map(x=>{const s=getComputedStyle(x);return {tag:x.tagName,ratio:contrast(s.color,x.matches('input,button')?s.backgroundColor:bg)}})};
   });
   expect(result.scheme).toBe(mode);
   for(const x of result.ratios)expect(x.ratio,x.tag+' contrast').toBeGreaterThanOrEqual(4.5);
  }
 });
}
