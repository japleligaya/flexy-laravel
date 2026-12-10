const { randomBytes } = require('node:crypto');
const { test, expect } = require('@playwright/test');

test.skip(process.env.PAYROLL_QA_ISOLATED !== '1', 'Requires the isolated synthetic SQLite runner');

test('administrator creates, links, resets and changes account status', async ({ page }, testInfo) => {
  const email = `account-${randomBytes(5).toString('hex')}@example.test`;
  const password = randomBytes(16).toString('hex');
  const replacement = randomBytes(16).toString('hex');

  await page.goto('/login');
  await page.getByLabel('Email address').fill(process.env.PAYROLL_QA_EMAIL);
  await page.locator('input[name="password"]').fill(process.env.PAYROLL_QA_PASSWORD);
  await page.locator('form[data-login-form] button[type="submit"]').click();
  await page.waitForURL('**/app');
  await page.goto('/users');
  await expect(page.getByRole('heading', { name: 'User Management' })).toBeVisible();
  expect(await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth)).toBeLessThanOrEqual(2);
  await page.getByRole('link', { name: 'Create account' }).click();
  await page.getByLabel('Name', { exact: true }).fill('Synthetic test account');
  await page.getByLabel('Sign-in email').fill(email);
  await page.getByLabel('Role', { exact: true }).selectOption('hr');
  await page.getByLabel('Employee link').selectOption({
    label: testInfo.project.name === 'mobile-chromium' ? 'Nov22 Hire QA (M2)' : 'Full Monthly QA (M1)',
  });
  await page.getByLabel('New password').fill(password);
  await page.getByLabel('Confirm password').fill(password);
  await page.getByRole('button', { name: 'Create account' }).click();
  await expect(page.getByRole('status')).toContainText('Account created.');

  await page.getByRole('link', { name: `Manage ${email}` }).click();
  await page.getByLabel('Role', { exact: true }).selectOption('employee');
  await page.getByLabel('Reason for access change').fill('Switch to employee self-service.');
  await page.getByRole('button', { name: 'Save access' }).click();
  await expect(page.getByRole('status')).toContainText('Role / payslip link updated.');
  await expect(page.getByLabel('Role', { exact: true })).toHaveValue('employee');

  await page.getByLabel('New password').fill(replacement);
  await page.getByLabel('Confirm password').fill(replacement);
  await page.getByLabel('Reason for reset').fill('Synthetic recovery demonstration.');
  await page.getByRole('button', { name: 'Reset password' }).click();
  await expect(page.getByRole('status')).toContainText('Password reset.');

  await page.getByLabel('Reason for status change').fill('Synthetic deactivation demonstration.');
  await page.getByRole('button', { name: 'Deactivate account' }).click();
  await expect(page.getByRole('status')).toContainText('Account deactivated.');
  await page.getByLabel('Reason for status change').fill('Synthetic reactivation demonstration.');
  await page.getByRole('button', { name: 'Activate account' }).click();
  await expect(page.getByRole('status')).toContainText('Account activated.');
});
