const { test, expect } = require('@playwright/test');
const { randomBytes } = require('node:crypto');

test.skip(process.env.PAYROLL_QA_ISOLATED !== '1', 'Requires the isolated synthetic SQLite runner');

async function login(page, email, password, destination) {
  await page.goto('/login');
  await page.getByLabel('Email address').fill(email);
  await page.locator('input[name="password"]').fill(password);
  await page.locator('form[data-login-form] button[type="submit"]').click();
  await page.waitForURL(destination);
}

async function expectFitsViewport(page) {
  await expect.poll(() => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth))
    .toBeLessThanOrEqual(2);
}

test('attendance summaries and payroll audit are usable on the current viewport', async ({ page }) => {
  await login(page, process.env.PAYROLL_QA_EMAIL, process.env.PAYROLL_QA_PASSWORD, '**/app');
  await page.goto('/attendance/summary');
  await expect(page.getByRole('heading', { name: 'Attendance summary' })).toBeVisible();
  await page.getByLabel('Work starts at').fill('09:00');
  await page.getByLabel('Grace minutes').fill('10');
  await page.getByRole('button', { name: 'Save rule' }).click();
  await expect(page.getByRole('status')).toContainText('Attendance reporting rule saved');
  await page.getByLabel('From', { exact: true }).fill('2026-11-01');
  await page.getByLabel('To', { exact: true }).fill('2026-11-30');
  await page.getByLabel('Record filter').selectOption('untimed');
  await page.getByRole('button', { name: 'Apply filters' }).click();
  await expect(page.getByRole('cell', { name: 'Daily Worker QA' }).first()).toBeVisible();
  await expectFitsViewport(page);

  await page.goto('/employee-summary');
  await expect(page.getByRole('heading', { name: 'Employee summary' })).toBeVisible();
  await expectFitsViewport(page);
  await page.goto('/payroll-audit/1');
  await expect(page.getByRole('heading', { name: 'Payroll audit report' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Discrepancy summary' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Audit history' })).toBeVisible();
  await expectFitsViewport(page);
});

test('administrator allocates leave and a linked employee requests it', async ({ page, browser }, testInfo) => {
  const mobile = testInfo.project.name === 'mobile-chromium';
  const employee = mobile ? 'Nov22 Hire QA (M2)' : 'Full Monthly QA (M1)';
  const run = randomBytes(4).toString('hex');
  const name = `Annual QA ${run}`;
  const email = `leave-${run}@example.test`;
  const password = randomBytes(12).toString('hex');
  const year = new Date().getUTCFullYear();

  await login(page, process.env.PAYROLL_QA_EMAIL, process.env.PAYROLL_QA_PASSWORD, '**/app');
  await page.goto('/users/create');
  await page.getByLabel('Name', { exact: true }).fill(`Leave QA ${run}`);
  await page.getByLabel('Sign-in email').fill(email);
  await page.getByLabel('Employee link').selectOption({ label: employee });
  await page.getByLabel('New password').fill(password);
  await page.getByLabel('Confirm password').fill(password);
  await page.getByRole('button', { name: 'Create account' }).click();
  await page.waitForURL('**/users');

  await page.goto('/leave/setup');
  await page.getByLabel('Type name', { exact: true }).first().fill(name);
  await page.getByLabel('Chargeable days').first().selectOption('calendar');
  await page.getByRole('button', { name: 'Create leave type' }).click();
  await expect(page.getByRole('status')).toContainText('Leave type saved');
  await page.getByLabel('Employee', { exact: true }).selectOption({ label: employee });
  await page.getByLabel('Leave type', { exact: true }).selectOption({ label: name });
  await page.getByLabel('Days', { exact: true }).fill('3');
  await page.getByRole('button', { name: 'Save entitlement' }).click();
  await expect(page.getByRole('status')).toContainText('Employee entitlement saved');
  await expectFitsViewport(page);

  const ownerContext = await browser.newContext({ baseURL: new URL(page.url()).origin, viewport: page.viewportSize() });
  try {
    const owner = await ownerContext.newPage();
    await login(owner, email, password, '**/my-payslips');
    await owner.goto('/leave');
    await expect(owner.getByRole('heading', { name: 'My leave' })).toBeVisible();
    await owner.getByLabel('Leave type', { exact: true }).selectOption({ label: name });
    await owner.getByLabel('Start date').fill(`${year}-12-15`);
    await owner.getByLabel('End date').fill(`${year}-12-16`);
    await owner.getByLabel('Reason', { exact: true }).fill('Synthetic leave request');
    await owner.getByRole('button', { name: 'Submit request' }).click();
    await expect(owner.getByRole('status')).toContainText('Leave request submitted');
    await expectFitsViewport(owner);

    await page.goto('/leave');
    const request = page.locator('article').filter({ has: page.getByRole('heading', { name: new RegExp(name) }) });
    await request.getByLabel('Reason for decision').fill('Approved in the isolated QA test');
    await request.getByRole('button', { name: 'Approve', exact: true }).click();
    await expect(page.getByRole('status')).toContainText('Leave status updated');
    await owner.reload();
    await expect(owner.getByRole('heading', { name: `${name} · Approved` })).toBeVisible();
    const balance = owner.getByRole('row').filter({ hasText: name });
    await expect(balance.getByRole('cell').last()).toHaveText('1');
  } finally {
    await ownerContext.close();
  }
});
