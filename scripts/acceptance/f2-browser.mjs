// Execute on an approved Playwright QA host against an isolated synthetic tenant.
// Credentials are read from the environment only; no auth state, headers or tokens are persisted.
import assert from 'node:assert/strict';
import { mkdir, writeFile } from 'node:fs/promises';
import { resolve } from 'node:path';

const required = name => {
  const value = process.env[name];
  if (!value?.trim()) throw new Error('Missing required environment variable: ' + name);
  return value.trim();
};
const optional = name => process.env[name]?.trim() ?? '';
const base = new URL(required('F2_QA_BASE_URL'));
assert.ok(['https:', 'http:'].includes(base.protocol));
assert.ok(base.protocol === 'https:' || ['localhost', '127.0.0.1'].includes(base.hostname));
assert.equal(required('F2_QA_SYNTHETIC_TENANT'), 'yes', 'Use an isolated synthetic QA tenant only');
const release = required('F2_QA_RELEASE_DIGEST');
const vendor = new URL(required('F2_QA_PRESKOOL_URL'));
assert.equal(vendor.protocol, 'https:');
assert.notEqual(vendor.origin, base.origin, 'Vendor reference must be independent');
const output = resolve(required('F2_QA_OUTPUT_DIR'));
const accounts = ['ADMIN', 'READER'].map(role => ({
  role,
  email: required('F2_QA_' + role + '_EMAIL'),
  password: required('F2_QA_' + role + '_PASSWORD'),
  mfa: optional('F2_QA_' + role + '_MFA'),
}));
const contextLabels = [
  ['School', 'F2_QA_TENANT_NAME'],
  ['Institution', 'F2_QA_INSTITUTION_NAME'],
  ['Campus', 'F2_QA_CAMPUS_NAME'],
  ['Academic session', 'F2_QA_SESSION_NAME'],
];
await mkdir(output, { recursive: true });
const playwrightModule = optional('F2_QA_PLAYWRIGHT_MODULE') || 'playwright';
const { chromium } = await import(playwrightModule);
const browser = await chromium.launch({ headless: true });
const evidence = [];
const viewport = [{ width: 1440, height: 900 }, { width: 390, height: 844 }];
const panel = page => page.locator('section.school-academic-card').filter({
  has: page.getByRole('heading', { name: 'Subjects & class offerings', exact: true }),
});
const examPanel = page => page.locator('section.school-academic-card').filter({
  has: page.getByRole('heading', { name: 'Create examination', exact: true }),
});

async function capture(page, name, role) {
  const dimensions = await page.evaluate(() => ({
    viewportWidth: window.innerWidth,
    documentWidth: document.documentElement.scrollWidth,
    documentHeight: document.documentElement.scrollHeight,
  }));
  assert.ok(dimensions.documentWidth <= dimensions.viewportWidth + 1,
    'Horizontal page overflow at ' + dimensions.viewportWidth + 'px (' + dimensions.documentWidth + 'px)');
  await page.screenshot({ path: resolve(output, name + '.png'), fullPage: true, animations: 'disabled' });
  evidence.push({ file: name + '.png', role, ...dimensions });
}

async function chooseOne(select, label, envName) {
  const options = await select.locator('option').evaluateAll(nodes =>
    nodes.filter(option => option.value).map(option => ({ value: option.value, label: option.textContent?.trim() ?? '' }))
  );
  assert.ok(options.length, 'No authorized choices returned for ' + label);
  const requested = optional(envName);
  const choice = requested
    ? options.find(option => option.label === requested)
    : options.length === 1 ? options[0] : null;
  assert.ok(choice, requested
    ? 'Authorized ' + label + ' option not found: ' + requested
    : 'Multiple ' + label + ' choices exist; set ' + envName + ' to select the synthetic QA context explicitly.');
  await select.selectOption(choice.value);
}

async function selectAuthorizedContext(page) {
  const picker = page.locator('.school-context-picker');
  if (!(await picker.count())) return;
  for (const [label, envName] of contextLabels) {
    const select = picker.getByLabel(label, { exact: true });
    await chooseOne(select, label, envName);
  }
  await picker.getByRole('button', { name: 'Open school workspace', exact: true }).click();
}

async function signIn(page, account) {
  await page.goto(new URL('/academics', base).href);
  const login = page.locator('.school-login-card').filter({ has: page.getByRole('heading', { name: 'Sign in to your school workspace' }) });
  await login.getByLabel('Email', { exact: true }).fill(account.email);
  await login.getByLabel('Password', { exact: true }).fill(account.password);
  if (account.mfa) await login.getByLabel(/Authenticator code/).fill(account.mfa);
  await login.getByRole('button', { name: 'Continue', exact: true }).click();
  await selectAuthorizedContext(page);
  await panel(page).waitFor({ state: 'visible', timeout: 30000 });
  await panel(page).getByText('Loading…', { exact: true }).waitFor({ state: 'hidden' });
}

async function createSubject(subjects, code, name) {
  const form = subjects.locator('form').filter({ has: subjects.getByRole('button', { name: 'Create subject', exact: true }) });
  await form.getByLabel('Code', { exact: true }).fill(code);
  await form.getByLabel('Name', { exact: true }).fill(name);
  await form.getByLabel('Type', { exact: true }).selectOption('theory');
  await form.getByRole('button', { name: 'Create subject', exact: true }).click();
  await subjects.getByRole('row').filter({ hasText: code }).first().waitFor({ state: 'visible', timeout: 15000 });
}

async function createOffering(subjects, code, name, credits) {
  const form = subjects.locator('form').filter({ has: subjects.getByRole('button', { name: 'Create offering', exact: true }) });
  const section = form.getByLabel('Section', { exact: true });
  await chooseOne(section, 'section', 'F2_QA_SECTION_NAME');
  const subject = form.getByLabel('Subject', { exact: true });
  const option = subject.locator('option').filter({ hasText: code }).first();
  const value = await option.getAttribute('value');
  assert.ok(value, 'Created subject is not available for the selected section: ' + code);
  await subject.selectOption(value);
  await form.getByLabel('Credits (optional)', { exact: true }).fill(String(credits));
  await form.getByRole('button', { name: 'Create offering', exact: true }).click();
  await subjects.getByText('Saved successfully.', { exact: true }).waitFor({ state: 'visible', timeout: 15000 });
  const row = subjects.getByRole('row').filter({ hasText: name }).last();
  await row.waitFor({ state: 'visible', timeout: 15000 });
}

async function createAdminJourney(page, suffix) {
  const subjects = panel(page);
  const firstCode = 'F2' + suffix + 'M';
  const secondCode = 'F2' + suffix + 'S';
  const disposableCode = 'F2' + suffix + 'D';
  const firstName = 'F2 QA ' + suffix + ' Mathematics';
  const secondName = 'F2 QA ' + suffix + ' Science';
  const disposableName = 'F2 QA ' + suffix + ' Disposable';

  await createSubject(subjects, firstCode, firstName);
  await createSubject(subjects, secondCode, secondName);
  await createSubject(subjects, disposableCode, disposableName);
  await createOffering(subjects, firstCode, firstName, 2);
  await createOffering(subjects, secondCode, secondName, 3);
  await createOffering(subjects, disposableCode, disposableName, 1);

  const firstRow = subjects.getByRole('row').filter({ hasText: firstName }).last();
  await firstRow.getByRole('button', { name: 'Edit', exact: true }).click();
  const edit = subjects.getByRole('form', { name: 'Edit subject offering' });
  await edit.getByLabel('Credits', { exact: true }).fill('2.5');
  await edit.getByRole('button', { name: 'Save changes', exact: true }).click();
  await subjects.getByText('Offering updated.', { exact: true }).waitFor();

  const disposableRow = subjects.getByRole('row').filter({ hasText: disposableName }).last();
  await disposableRow.getByRole('button', { name: 'Delete', exact: true }).click();
  const confirmation = subjects.getByRole('group', { name: 'Confirm offering deletion' });
  await confirmation.getByRole('button', { name: 'Confirm deletion', exact: true }).click();
  await subjects.getByText('Offering deleted.', { exact: true }).waitFor();

  return { firstCode, firstName, secondCode, secondName };
}

async function createTimetable(page, subjectName) {
  const tabs = page.getByRole('navigation', { name: 'Academic operations sections' });
  await tabs.getByRole('button', { name: 'Timetable', exact: true }).click();
  await page.getByRole('heading', { name: 'Create timetable entry', exact: true }).waitFor();
  const form = page.locator('form').filter({ has: page.getByRole('button', { name: 'Create timetable entry', exact: true }) });
  const offering = form.getByLabel('Subject offering', { exact: true });
  const choice = offering.locator('option').filter({ hasText: subjectName }).first();
  const offeringId = await choice.getAttribute('value');
  assert.ok(offeringId, 'Subject offering missing from timetable choices: ' + subjectName);
  await offering.selectOption(offeringId);
  const weekday = Number(required('F2_QA_TIMETABLE_WEEKDAY'));
  const startsAt = required('F2_QA_TIMETABLE_STARTS_AT');
  const endsAt = required('F2_QA_TIMETABLE_ENDS_AT');
  assert.ok(Number.isInteger(weekday) && weekday >= 1 && weekday <= 7);
  assert.match(startsAt, /^(?:[01]\d|2[0-3]):[0-5]\d$/);
  assert.match(endsAt, /^(?:[01]\d|2[0-3]):[0-5]\d$/);
  assert.ok(endsAt > startsAt, 'Choose a non-empty, unused timetable slot.');
  await form.getByLabel('Weekday', { exact: true }).selectOption(String(weekday));
  await form.getByLabel('Room', { exact: true }).fill('F2-QA');
  await form.getByLabel('Starts', { exact: true }).fill(startsAt);
  await form.getByLabel('Ends', { exact: true }).fill(endsAt);
  await form.getByRole('button', { name: 'Create timetable entry', exact: true }).click();
  await page.getByRole('row').filter({ hasText: subjectName }).first().waitFor({ state: 'visible', timeout: 15000 });
}

async function createExam(page, firstName, secondName, suffix) {
  await page.getByRole('navigation', { name: 'Academic operations sections' }).getByRole('button', { name: 'Examinations', exact: true }).click();
  const setup = examPanel(page);
  await setup.waitFor({ state: 'visible' });
  const form = setup.locator('form');
  const examName = 'F2 QA ' + suffix + ' Term';
  const examCode = 'F2-' + suffix + '-EXAM';
  const today = new Date();
  const startDate = new Date(today.getTime() + 86400000).toISOString().slice(0, 10);
  const endDate = new Date(today.getTime() + 8 * 86400000).toISOString().slice(0, 10);
  await form.getByLabel('Exam name', { exact: true }).fill(examName);
  await form.getByLabel('Exam code', { exact: true }).fill(examCode);
  await form.getByLabel('Start', { exact: true }).fill(startDate);
  await form.getByLabel('End', { exact: true }).fill(endDate);
  const select = form.getByLabel('Subject offerings', { exact: true });
  const ids = [];
  for (const name of [firstName, secondName]) {
    const option = select.locator('option').filter({ hasText: name }).first();
    const id = await option.getAttribute('value');
    assert.ok(id, 'Exam offering choice missing: ' + name);
    ids.push(id);
  }
  assert.notEqual(ids[0], ids[1], 'Exam assessments must use distinct offerings');
  await select.selectOption(ids);
  for (const [index, name] of [firstName, secondName].entries()) {
    const fieldset = form.locator('fieldset').filter({ hasText: name });
    await fieldset.getByLabel('Assessment title', { exact: true }).fill(name + ' Assessment');
    await fieldset.getByLabel('Maximum marks', { exact: true }).fill(index === 0 ? '100' : '75');
    await fieldset.getByLabel('Pass marks', { exact: true }).fill(index === 0 ? '40' : '30');
  }
  await form.getByRole('button', { name: 'Create exam', exact: true }).click();
  await page.getByText(examCode, { exact: false }).first().waitFor({ state: 'visible', timeout: 20000 });
}

try {
  const suffix = Date.now().toString(36).toUpperCase().slice(-7);
  const adminContext = await browser.newContext({ viewport: viewport[0] });
  try {
    const page = await adminContext.newPage();
    await signIn(page, accounts[0]);
    const journey = await createAdminJourney(page, suffix);
    for (const size of viewport) {
      await page.setViewportSize(size);
      await capture(page, 'admin-subject-offerings-' + size.width, 'ADMIN');
    }
    await createTimetable(page, journey.firstName);
    await page.setViewportSize(viewport[0]);
    await capture(page, 'admin-timetable-' + viewport[0].width, 'ADMIN');
    await createExam(page, journey.firstName, journey.secondName, suffix);
    for (const size of viewport) {
      await page.setViewportSize(size);
      await capture(page, 'admin-examinations-' + size.width, 'ADMIN');
    }
    evidence.push({ role: 'ADMIN', mutations: 'subject_create_offering_create_update_delete_timetable_create_exam_create' });
    process.env.F2_QA_SUBJECT_CODE = journey.firstCode;
  } finally { await adminContext.close(); }

  const readerContext = await browser.newContext({ viewport: viewport[0] });
  try {
    const page = await readerContext.newPage();
    await signIn(page, accounts[1]);
    const subjects = panel(page);
    await subjects.getByRole('row').filter({ hasText: process.env.F2_QA_SUBJECT_CODE }).first().waitFor({ state: 'visible' });
    assert.equal(await subjects.getByRole('button', { name: 'Create subject', exact: true }).count(), 0);
    assert.equal(await subjects.getByRole('button', { name: 'Create offering', exact: true }).count(), 0);
    assert.equal(await subjects.getByRole('button', { name: 'Edit', exact: true }).count(), 0);
    assert.equal(await subjects.getByRole('button', { name: 'Delete', exact: true }).count(), 0);
    for (const size of viewport) {
      await page.setViewportSize(size);
      await capture(page, 'reader-subject-offerings-' + size.width, 'READER');
    }
    const tabs = page.getByRole('navigation', { name: 'Academic operations sections' });
    await tabs.getByRole('button', { name: 'Timetable', exact: true }).click();
    await page.getByRole('heading', { name: 'Create timetable entry', exact: true }).waitFor();
    assert.equal(await page.getByRole('button', { name: 'Create timetable entry', exact: true }).count(), 0);
    await capture(page, 'reader-timetable-390', 'READER');
    await tabs.getByRole('button', { name: 'Examinations', exact: true }).click();
    await page.getByRole('heading', { name: 'Create examination', exact: true }).waitFor();
    assert.equal(await page.getByRole('button', { name: 'Create exam', exact: true }).count(), 0);
    await capture(page, 'reader-examinations-390', 'READER');
    evidence.push({ role: 'READER', authorization: 'read_only_controls_absent' });
  } finally { await readerContext.close(); }

  const vendorContext = await browser.newContext();
  try {
    const page = await vendorContext.newPage();
    for (const name of ['class-subject.html', 'class-time-table.html', 'exam-types.html']) {
      for (const size of viewport) {
        await page.setViewportSize(size);
        const response = await page.goto(new URL(name, vendor.href.replace(/\/?$/, '/')).href);
        assert.ok(response?.ok(), 'Vendor reference unavailable: ' + name);
        await page.locator('body').waitFor();
        await capture(page, 'preskool-' + name.replace('.html', '') + '-' + size.width, 'PRESKOOL');
      }
    }
  } finally { await vendorContext.close(); }

  await writeFile(resolve(output, 'f2-evidence.json'), JSON.stringify({
    release, tenantKind: 'synthetic', captures: evidence,
    visualParity: 'CAPTURED_REVIEW_REQUIRED',
    authenticatedRoleJourney: 'EXECUTED',
    reviewerDecision: 'PENDING_HUMAN_COMPARISON',
  }, null, 2));
} finally {
  await browser.close();
}
