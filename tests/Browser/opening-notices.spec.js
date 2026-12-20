import {test,expect} from '@playwright/test';

test('opening notices use separate image-only dialogs, linked images and individual dismissal',async({page,context})=>{
 const notices=[
  {id:2,version:1,rank:3,title:'Second notice',image:'/notice-fixture-wide.png',link:null,body:'Hidden message'},
  {id:3,version:1,rank:0,title:'Text-only notice',image:null,body:'No popup'},
  {id:4,version:1,rank:2,title:'Broken notice',image:'/notice-fixture-broken.png'},
  {id:1,version:1,rank:1,title:'First notice',image:'/notice-fixture-tall.png',link:'https://example.test/notice-destination',body:'Hidden first message',video:'https://example.test/video.mp4'}
 ];
 await page.route('**/website-notices',r=>r.fulfill({json:{notices}}));
 await page.route('**/notice-fixture-*.png',r=>{
  if(r.request().url().endsWith('broken.png'))return r.fulfill({status:404,body:'Missing image'});
  const tall=r.request().url().endsWith('tall.png'),width=tall?800:1200,height=tall?1000:400;
  return r.fulfill({contentType:'image/svg+xml',body:`<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}"><rect width="100%" height="100%" fill="#16443d"/></svg>`});
 });
 await context.route('https://example.test/notice-destination',r=>r.fulfill({contentType:'text/plain',body:'Destination'}));
 await page.goto('/en/news/browser-test-article');
 const opened=page.locator('dialog.opening-notices[open]');
 const first=opened.filter({has:page.locator('img[alt="First notice"]')});
 await expect(first).toBeVisible();
 await expect(opened).toHaveCount(1);
 await expect(first).toHaveAttribute('data-notice-id','1');
 await expect(first).toHaveAccessibleName('First notice');
 await expect(first.locator('button')).toHaveCount(1);
 await expect(first.getByRole('button',{name:'Close notice'})).toBeVisible();
 await expect(first.locator('h2,p,video,[data-notice-next],[data-notice-count]')).toHaveCount(0);
 const link=first.locator('a');
 await expect(link).toHaveAttribute('href','https://example.test/notice-destination');
 await expect(link).toHaveAttribute('target','_blank');
 await expect(link).toHaveAttribute('rel','noopener noreferrer');
 const checkSize=async(dialog)=>{
  const g=await dialog.evaluate(el=>{
   const d=el.getBoundingClientRect(),i=el.querySelector('img').getBoundingClientRect(),b=el.querySelector('button').getBoundingClientRect();
   const img=el.querySelector('img');
   return {d:d.toJSON(),i:i.toJSON(),b:b.toJSON(),naturalRatio:img.naturalWidth/img.naturalHeight,viewportWidth:innerWidth,viewportHeight:innerHeight};
  });
  expect(g.d.width).toBeCloseTo(g.i.width,0);
  expect(g.d.height).toBeCloseTo(g.i.height,0);
  expect(g.i.width/g.i.height).toBeCloseTo(g.naturalRatio,2);
  expect(g.i.width).toBeLessThanOrEqual(g.viewportWidth-23);
  expect(g.i.height).toBeLessThanOrEqual(g.viewportHeight-23);
  expect(g.b.right).toBeLessThanOrEqual(g.d.right);
  expect(g.b.top).toBeGreaterThanOrEqual(g.d.top);
 };
 await checkSize(first);
 const [popup]=await Promise.all([page.waitForEvent('popup'),link.click()]);
 await popup.waitForLoadState();
 expect(popup.url()).toBe('https://example.test/notice-destination');
 await popup.close();
 await expect(first).toBeVisible();
 await first.getByRole('button',{name:'Close notice'}).click();

 const second=opened.filter({has:page.locator('img[alt="Second notice"]')});
 await expect(second).toBeVisible();
 await expect(page.locator('dialog.opening-notices[data-notice-id="1"]')).toHaveCount(0);
 await expect(page.locator('dialog.opening-notices')).toHaveCount(1);
 await expect(second).toHaveAttribute('data-notice-id','2');
 await expect(second.locator('a,h2,p,video')).toHaveCount(0);
 await expect(second.locator('button')).toHaveCount(1);
 await checkSize(second);
 await page.keyboard.press('Escape');
 await expect(opened).toHaveCount(0);
 await expect.poll(()=>page.evaluate(()=>JSON.parse(sessionStorage.getItem('opening-notices-v1')||'[]'))).toEqual(['127.0.0.1:8000:1:1','127.0.0.1:8000:2:1']);
 await Promise.all([page.waitForResponse('**/website-notices'),page.reload()]);
 await expect(opened).toHaveCount(0);
});
