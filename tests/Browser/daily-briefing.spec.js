import {test,expect} from '@playwright/test';
for(const path of ['/','/en']){
 test('Daily Briefing headline remains readable on desktop and mobile '+path,async({page})=>{
  for(const width of [375,768,1280]){
   await page.setViewportSize({width,height:900});await page.goto(path);
   const briefing=page.locator('.daily-briefing');
   await expect(briefing).toBeVisible();
   const headline=briefing.locator('.briefing-lead h1');
   await expect(headline).toBeVisible();
   await page.evaluate(()=>document.fonts.ready);
   const fit=await headline.evaluate(el=>el.scrollWidth<=el.clientWidth+1&&el.scrollHeight<=el.clientHeight+1&&el.getBoundingClientRect().right<=window.innerWidth+1);
   expect(fit).toBe(true);
  }
 });
}
