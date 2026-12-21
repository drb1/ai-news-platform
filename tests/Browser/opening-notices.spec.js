import {test,expect} from '@playwright/test';

test('opening notices use separate image-only dialogs, linked images and individual dismissal',async({page,context})=>{
 const notices=[
  {id:2,version:1,rank:3,title:'Second notice',image:'/notice-fixture-wide.png',link:null,body:'Hidden message'},
  {id:3,version:1,rank:0,title:'Text-only notice',image:null,body:'No popup'},
  {id:4,version:1,rank:2,title:'Broken notice',image:'/notice-fixture-broken.png'},
  {id:1,version:1,rank:1,title:'First notice',image:'/notice-fixture-tall.png',link:'https://example.test/notice-destination',body:'Hidden first message',video:'https://example.test/video.mp4'}
 ];
 await context.route('**/website-notices',r=>r.fulfill({json:{notices}}));
 await context.route('**/notice-fixture-*.png',r=>{
  if(r.request().url().endsWith('broken.png'))return r.fulfill({status:404,body:'Missing image'});
  const tall=r.request().url().endsWith('tall.png'),small=r.request().url().endsWith('small.png'),width=small?200:tall?800:1200,height=small?240:tall?1000:400;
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
   return {d:d.toJSON(),i:i.toJSON(),b:b.toJSON(),naturalWidth:img.naturalWidth,naturalRatio:img.naturalWidth/img.naturalHeight,viewportWidth:innerWidth,viewportHeight:innerHeight};
  });
  expect(g.d.width).toBeCloseTo(g.i.width,0);
  expect(g.d.height).toBeCloseTo(g.i.height,0);
  expect(g.i.width/g.i.height).toBeCloseTo(g.naturalRatio,2);
  expect(g.i.width).toBeLessThanOrEqual(g.viewportWidth-11);
  expect(g.i.height).toBeLessThanOrEqual(g.viewportHeight-11);
  const expectedWidth=Math.min(Math.ceil(g.naturalWidth*1.15),g.viewportWidth-12,(g.viewportHeight-12)*g.naturalRatio);
  expect(Math.abs(g.i.width-expectedWidth)).toBeLessThanOrEqual(1.5);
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
 await expect.poll(()=>page.evaluate(()=>[1,2].map(id=>localStorage.getItem('opening-notices-dismissed-v2:'+id)))).toEqual(['1','1']);
 await Promise.all([page.waitForResponse('**/website-notices'),page.reload()]);
 await expect(opened).toHaveCount(0);

 // A different tab has a fresh session but must remember the article
 // dismissals on the home page, even after the existing notice is edited.
 notices[0].version=2;
 notices[3].version=2;
 notices.push({id:5,version:1,rank:4,title:'New notice',image:'/notice-fixture-small.png'});
 const home=await context.newPage();
 await home.goto('/en');
 const newNotice=home.locator('dialog.opening-notices[open]');
 await expect(newNotice).toHaveAttribute('data-notice-id','5');
 await expect(newNotice.locator('img')).toHaveAttribute('alt','New notice');
 await checkSize(newNotice);
 expect(await newNotice.locator('img').evaluate(img=>img.getBoundingClientRect().width)).toBeCloseTo(230,0);
 await newNotice.getByRole('button',{name:'Close notice'}).click();
 await expect.poll(()=>home.evaluate(()=>localStorage.getItem('opening-notices-dismissed-v2:5'))).toBe('1');

 // Navigating from the homepage to an article must not repeat that notice.
 // Capture image requests so suppression is verified after the API responds.
 const repeated=[];
 home.on('request',request=>{if(/notice-fixture-(tall|wide|small)\.png/.test(request.url()))repeated.push(request.url())});
 await Promise.all([home.waitForResponse('**/website-notices'),home.goto('/en/news/browser-test-article')]);
 await home.waitForLoadState('networkidle');
 await expect(newNotice).toHaveCount(0);
 expect(repeated).toEqual([]);
 await home.close();
});

test('previous session dismissals are migrated and simultaneous tabs sync on close',async({page,context})=>{
 await page.addInitScript(()=>sessionStorage.setItem('opening-notices-v1',JSON.stringify([location.host+':41:1'])));
 const notices=[
  {id:41,version:8,rank:1,title:'Previously dismissed',image:'/notice-fixture-legacy.png'},
  {id:42,version:1,rank:2,title:'Open in both tabs',image:'/notice-fixture-shared.png'}
 ];
 await context.route('**/website-notices',r=>r.fulfill({json:{notices}}));
 await context.route('**/notice-fixture-*.png',r=>r.fulfill({contentType:'image/svg+xml',body:'<svg xmlns="http://www.w3.org/2000/svg" width="200" height="240"><rect width="100%" height="100%" fill="#16443d"/></svg>'}));
 await page.goto('/en');
 const first=page.locator('dialog.opening-notices[open]');
 await expect(first).toHaveAttribute('data-notice-id','42');
 await expect.poll(()=>page.evaluate(()=>localStorage.getItem('opening-notices-dismissed-v2:41'))).toBe('1');
 const other=await context.newPage();
 await other.goto('/en/news/browser-test-article');
 const second=other.locator('dialog.opening-notices[open]');
 await expect(second).toHaveAttribute('data-notice-id','42');
 await second.getByRole('button',{name:'Close notice'}).click();
 await expect(second).toHaveCount(0);
 await expect(first).toHaveCount(0);
 await expect.poll(()=>page.evaluate(()=>localStorage.getItem('opening-notices-dismissed-v2:42'))).toBe('1');
 await other.close();
});
