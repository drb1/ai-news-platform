import {test,expect} from '@playwright/test';
test('homepage section controls move the whole section and reindex submitted fields',async({page})=>{
 await page.goto('/login');
 await page.locator('input[name=email]').fill('ci-editor@example.test');
 await page.locator('input[name=password]').fill('CI-only-password-123');
 await page.locator('form').filter({has:page.locator('input[name=password]')}).getByRole('button',{name:'Sign in'}).click();
 await expect(page).toHaveURL(/\/newsroom\/?$/);
 await page.goto('/newsroom/design');
 const rows=page.locator('[data-sort-row]');
 await expect(rows).toHaveCount(8);
 await rows.nth(0).locator('input[name$="[title]"]').fill('First section');
 await rows.nth(1).locator('input[name$="[title]"]').fill('Second section');
 await rows.nth(1).getByRole('button',{name:'Move section up'}).click();
 await expect(rows.nth(0).locator('input[name="sections[0][title]"]')).toHaveValue('Second section');
 await expect(rows.nth(1).locator('input[name="sections[1][title]"]')).toHaveValue('First section');
 await expect(rows.nth(0).getByRole('button',{name:'Move section up'})).toBeDisabled();
});
