import {test,expect} from '@playwright/test';

for (const mode of ['light','dark']) {
 test('newsroom sign-in heading stays on one line in '+mode+' mode',async({page})=>{
  await page.addInitScript(mode=>localStorage.setItem('news-theme-choice-v2',mode),mode);
  await page.goto('/login');
  await expect(page.locator('html')).toHaveAttribute('data-reader-theme',mode);
  const title=page.locator('.login h1');
  await expect(title).toHaveText('Newsroom sign-in');
  await page.evaluate(()=>document.fonts.ready);
  const metrics=await title.evaluate(el=>{
   const range=document.createRange();range.selectNodeContents(el);
   const rect=range.getBoundingClientRect(),box=el.getBoundingClientRect();
   return {lines:range.getClientRects().length,size:parseFloat(getComputedStyle(el).fontSize),fits:rect.width<=box.width+1};
  });
  expect(metrics.lines).toBe(1);
  expect(metrics.size).toBeLessThanOrEqual(28);
  expect(metrics.fits).toBe(true);
 });
}

test('light-mode masthead and navigation hover remain visible',async({page,isMobile})=>{
 test.skip(isMobile,'Hover requires a mouse');
 await page.addInitScript(()=>localStorage.setItem('news-theme-choice-v2','light'));
 await page.goto('/login');
 const header=page.locator('.center-brand');
 const before=await header.evaluate(el=>getComputedStyle(el).color);
 await header.hover();
 await expect.poll(()=>header.evaluate(el=>getComputedStyle(el).color)).not.toBe(before);
 const expected=await page.evaluate(()=>{
  const el=document.createElement('span');el.style.color='var(--accent-text)';document.body.appendChild(el);
  const color=getComputedStyle(el).color;el.remove();return color;
 });
 await expect(header).toHaveCSS('color',expected);
 const search=page.locator('.site-search>summary');
 if(await search.isVisible()){
  await search.hover();await expect(search).toHaveCSS('color',expected);
 }
});
