// Run on the supervisor's browser-enabled QA host with an installed Playwright.
// No credentials, traces, storage state or request headers are written to disk.
import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';

const required = name => {
  const value = process.env[name];
  if (!value) throw new Error('Missing required environment variable: ' + name);
  return value;
};
const base = new URL(required('F2_QA_BASE_URL'));
assert.ok(['https:', 'http:'].includes(base.protocol));
assert.ok(base.protocol === 'https:' || ['localhost', '127.0.0.1'].includes(base.hostname));
assert.equal(required('F2_QA_SYNTHETIC_TENANT'), 'yes', 'Use an isolated synthetic QA tenant only');
const release = required('F2_QA_RELEASE_DIGEST');
const accounts = ['ADMIN', 'READER'].map(role => ({
  role, email: required('F2_QA_' + role + '_EMAIL'),
  password: required('F2_QA_' + role + '_PASSWORD'),
  mfa: process.env['F2_QA_' + role + '_MFA'] ?? '',
}));
const subjectCode = required('F2_QA_SUBJECT_CODE');
const vendor = new URL(required('F2_QA_PRESKOOL_URL'));
assert.equal(vendor.protocol, 'https:');
assert.notEqual(vendor.origin, base.origin, 'Vendor reference must be independent');
const output = resolve(required('F2_QA_OUTPUT_DIR'));
await mkdir(output, { recursive: true });
const { chromium } = await import('playwright');
const browser = await chromium.launch({ headless: true });
const evidence = [];
const viewport = [{ width: 1440, height: 900 }, { width: 390, height: 844 }];
const panel = page => page.locator('section.school-academic-card').filter({
  has: page.getByRole('heading', { name: 'Subjects & class offerings', exact: true }),
});
async function capture(page, name) {
  await page.screenshot({ path: resolve(output, name + '.png'), fullPage: true, animations: 'disabled' });
  evidence.push(name + '.png');
}
async function signIn(page, account) {
  await page.goto(new URL('/academics', base).href);
  const login = page.locator('.school-login-card');
  await login.getByLabel('Email', { exact: true }).fill(account.email);
  await login.getByLabel('Password', { exact: true }).fill(account.password);
  if (account.mfa) await login.getByLabel(/Authenticator code/).fill(account.mfa);
  await login.getByRole('button', { name: 'Continue', exact: true }).click();
  // Require a single unambiguous context. Never silently choose a tenant.
  await panel(page).waitFor({ state: 'visible', timeout: 30000 });
  await panel(page).getByText('Loading…', { exact: true }).waitFor({ state: 'hidden' });
}
try {
  for (const account of accounts) {
    const context = await browser.newContext({ viewport: viewport[0] });
    try {
      const page = await context.newPage();
      await signIn(page, account);
      const subjects = panel(page);
      await subjects.getByRole('row').filter({ hasText: subjectCode }).first().waitFor();
      const canWrite = account.role === 'ADMIN';
      assert.equal(await subjects.getByRole('button', { name: 'Create subject', exact: true }).count(), canWrite ? 1 : 0);
      assert.equal(await subjects.getByRole('button', { name: 'Create offering', exact: true }).count(), canWrite ? 1 : 0);
      if (!canWrite) {
        assert.equal(await subjects.getByRole('button', { name: 'Edit', exact: true }).count(), 0);
        assert.equal(await subjects.getByRole('button', { name: 'Delete', exact: true }).count(), 0);
      }
      for (const size of viewport) {
        await page.setViewportSize(size);
        await capture(page, account.role.toLowerCase() + '-subjects-' + size.width);
      }
      const tabs = page.getByRole('navigation', { name: 'Academic operations sections' });
      await tabs.getByRole('button', { name: 'Timetable', exact: true }).click();
      await page.getByRole('heading', { name: 'Create timetable entry', exact: true }).waitFor();
      assert.equal(await page.getByRole('button', { name: 'Create timetable entry', exact: true }).isDisabled(), true);
      await capture(page, account.role.toLowerCase() + '-timetable-390');
      await tabs.getByRole('button', { name: 'Examinations', exact: true }).click();
      if (canWrite) {
        await page.getByRole('button', { name: 'Create exam', exact: true }).waitFor();
        assert.equal(await page.getByRole('button', { name: 'Create exam', exact: true }).isDisabled(), true);
      } else {
        await page.getByRole('heading', { name: 'Create examination', exact: true }).waitFor();
        assert.equal(await page.getByRole('button', { name: 'Create exam', exact: true }).count(), 0);
      }
      await capture(page, account.role.toLowerCase() + '-exams-390');
    } finally { await context.close(); }
  }
  const context = await browser.newContext();
  try {
    const page = await context.newPage();
    for (const name of ['class-subject.html', 'class-time-table.html', 'exam-types.html']) {
      for (const size of viewport) {
        await page.setViewportSize(size);
        const response = await page.goto(new URL(name, vendor.href.replace(/\/?$/, '/')).href);
        assert.ok(response?.ok(), 'Vendor reference unavailable: ' + name);
        await page.locator('body').waitFor();
        await capture(page, 'vendor-' + name.replace('.html', '') + '-' + size.width);
      }
    }
  } finally { await context.close(); }
  await writeFile(resolve(output, 'f2-evidence.json'), JSON.stringify({
    release, roleAssertions: 'PASS', captures: evidence,
    visualParity: 'REVIEW_REQUIRED', browserMutationJourney: 'NOT_RUN',
  }, null, 2));
} finally { await browser.close(); }
