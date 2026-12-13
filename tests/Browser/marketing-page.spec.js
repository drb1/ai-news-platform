import {test,expect} from '@playwright/test';

test('marketing page has working regional pricing, enquiry and responsive navigation',async({page})=>{
  await page.emulateMedia({reducedMotion:'reduce'});
  await page.goto('http://marketing.localhost:8000/');
  await expect(page.getByRole('heading',{level:1})).toContainText('One newsroom.');
  const pricing=page.locator('[data-pricing]');
  const starter=pricing.locator('[data-managed-tier="starter"]');
  await expect(starter.locator('[data-price-market="GBP"][data-price-period="monthly"]')).toBeVisible();
  await expect(starter.locator('[data-price-market="GBP"][data-price-period="annual"]')).toBeHidden();
  await pricing.getByText('Annual',{exact:true}).click();
  await pricing.getByText('Nepal · NPR',{exact:true}).click();
  await expect(starter.locator('[data-price-market="NPR"][data-price-period="annual"]')).toBeVisible();
  await expect(starter.locator('[data-price-market="NPR"][data-price-period="annual"]')).toContainText('NPR 9,995.00 billed annually');
  await expect(starter.locator('[data-price-market="GBP"][data-price-period="annual"]')).toBeHidden();
  await expect(starter.locator('[data-plan-link]')).toHaveAttribute('href',/bundle=starter&.*period=annual&.*market=NPR/);
  const viewport=page.viewportSize();
  if(viewport.width<=850){
    const menu=page.getByRole('button',{name:'Menu'});
    await expect(menu).toBeVisible();
    await menu.click();
    await expect(page.locator('#market-navigation')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(page.locator('#market-navigation')).toBeHidden();
  }
  await expect.poll(()=>page.evaluate(()=>document.documentElement.scrollWidth<=window.innerWidth+1)).toBe(true);
  await starter.locator('[data-plan-link]').click();
  await expect(page.getByText('Starter · NPR 9,995.00 / year')).toBeVisible();
  await expect(page.locator('textarea[name="message"]')).toHaveValue('Interested in managed publishing: Starter / NPR / annual');
});

test('marketing page remains usable without JavaScript',async({browser})=>{
  const context=await browser.newContext({javaScriptEnabled:false,viewport:{width:390,height:844}});
  try{
    const page=await context.newPage();
    await page.goto('http://marketing.localhost:8000/');
    await expect(page.getByRole('heading',{level:1})).toBeVisible();
    await expect(page.locator('#market-navigation')).toBeVisible();
    const starter=page.locator('[data-managed-tier="starter"]');
    await expect(starter.locator('[data-price-market="GBP"][data-price-period="monthly"]')).toBeVisible();
    await expect(starter.locator('[data-price-market="NPR"][data-price-period="annual"]')).toBeVisible();
    await expect(starter.locator('[data-plan-link]')).toBeVisible();
  }finally{await context.close();}
});
