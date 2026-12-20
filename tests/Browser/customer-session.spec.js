import {test,expect} from '@playwright/test';

test('customer inactivity warning clears on genuine scrolling, and revoked sessions cannot reopen',async({page})=>{
 const root='http://localhost:8000/platform-admin/customer';
 await page.clock.install();
 await page.goto(root+'/login');
 await page.locator('[name=email]').fill('ci-customer@example.test');
 await page.locator('[name=password]').fill('CI-customer-password-123');
 await page.getByRole('button',{name:'Sign in',exact:true}).click();
 await expect(page).toHaveURL(root);
 const idle=page.locator('meta[name="session-idle-remaining"]');
 await expect(idle).toHaveAttribute('content',/^\d+$/);
 const notice=page.locator('[data-session-notice]');
 // Simulate the server reporting the last minute without sleeping fourteen minutes in CI.
 // The POST triggered by a real wheel event still reaches the real authenticated endpoint.
 await page.route('**/platform-admin/customer/session/activity',async route=>{
  if(route.request().method()==='GET')return route.fulfill({status:204,headers:{'X-Session-Remaining':'59','Cache-Control':'private, no-store'}});
  return route.continue();
 });
 await page.clock.fastForward(841000);
 await expect(notice).toHaveAttribute('data-state','warning');
 await page.unroute('**/platform-admin/customer/session/activity');
 const activity=page.waitForResponse(r=>r.url().endsWith('/session/activity')&&r.request().method()==='POST');
 await page.mouse.wheel(0,400);
 expect((await activity).status()).toBe(204);
 await expect(notice).toHaveCount(0);
 // Revoke the session in another tab/context request while the original screen is still open.
 const csrf=await page.locator('meta[name="session-activity-token"]').getAttribute('content');
 const logout=await page.context().request.post(root+'/logout',{headers:{'X-CSRF-TOKEN':csrf},maxRedirects:0});
 expect(logout.status()).toBe(302);
 await page.clock.fastForward(901000);
 await expect(notice).toHaveAttribute('data-state','expired');
 await page.goto(root);
 await expect(page).toHaveURL(root+'/login');
 await expect(page.getByRole('heading',{name:'Customer sign in'})).toBeVisible();
 await expect(page.locator('meta[name="session-activity-url"]')).toHaveCount(0);
});
