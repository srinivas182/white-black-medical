import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

test('an inspector reads the chosen lists and one file, writes a finding, and sees the repair', async ({ page: owner, browser }) => {
    test.setTimeout(420_000);
    const [boss, mother] = [number(), number()];
    const centre = `Insp ${boss.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', boss, centre, `--letters=${mother}`, '--shelf', '--inspectors']);
    await signIn(owner, boss);
    await owner.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(owner);
    await owner.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(owner, 'Safety');
    await press(owner, 'Inspections');
    await expect(owner.getByRole('heading', { name: 'Findings that are not closed' })).toBeVisible();
    await looksRight(owner, 'inspect-board');

    // Card first, then who and what.
    await press(owner, 'An inspector comes');
    await press(owner, 'Office of Health Standards Compliance');
    await expect(owner.getByText('National Health Act, section 82')).toBeVisible();
    await looksRight(owner, 'inspect-new');
    await press(owner, 'All inspections');

    // The file: read exactly this, then release it.
    await press(owner, /^Patient 1, inspection/);
    await expect(owner.getByText('[name] feels well and takes the tablets')).toBeVisible();
    await owner.getByRole('checkbox', { name: /^I have read all of it/ }).check();
    await looksRight(owner, 'inspect-release');
    await press(owner, 'Release it');
    await expect(done(owner)).toContainText('eleased');
    await press(owner, 'Close the page now');
    await expect(owner.getByText('Closed', { exact: true }).first()).toBeVisible();
    await press(owner, 'Open a page for the inspector');
    const box = owner.getByRole('region', { name: 'Link and code' });
    const link = (await box.getByText(/\/inspector\/[0-9a-f]{40}/).textContent())!.trim();
    const code = (await box.getByText(/^[A-Z0-9]{5}-[A-Z0-9]{5}$/).textContent())!.trim();

    const inspector = await someone(browser);
    await inspector.goto(new URL(link).pathname);
    await inspector.getByLabel('Code').fill('WRONG-WRONG');
    await press(inspector, 'Open it');
    await expect(inspector.getByRole('heading', { name: 'Your inspection' })).toBeVisible();
    await inspector.getByLabel('Code').fill(code);
    await looksRight(inspector, 'inspect-door');
    await press(inspector, 'Open it');
    await expect(inspector.getByRole('heading', { name: 'What you found' })).toBeVisible();
    await press(inspector, 'Licences and registrations');
    await expect(inspector.getByText('DEMO F 12').filter({ visible: true })).toBeVisible();
    await looksRight(inspector, 'inspect-list');
    await press(inspector, 'Back');
    await press(inspector, 'Patient 1');
    await expect(inspector.getByRole('heading', { name: 'Patient 1, woman, born in 1991' })).toBeVisible();
    await expect(inspector.getByText('Zanele')).toHaveCount(0);
    await looksRight(inspector, 'inspect-file');
    await press(inspector, 'Back');
    await press(inspector, 'Write a finding');
    await inspector.getByRole('group', { name: 'What is it about?' }).getByRole('button', { name: /^Machines/ }).click();
    await inspector.getByLabel(/^What is not right/).fill('The cable of the monitor is broken.');
    await press(inspector, 'Write it down');
    await expect(done(inspector)).toBeVisible();
    await looksRight(inspector, 'inspect-page');

    // The centre says who repairs it, and what was done.
    await owner.reload();
    await press(owner, 'Who repairs finding 2');
    await owner.getByLabel('Who repairs it?').selectOption({ index: 1 });
    await press(owner, 'Save');
    await expect(done(owner)).toBeVisible();
    await press(owner, 'Finding 2 is repaired');
    await owner.getByLabel('What was done, and where can one see it?').fill('New cable. Photo in the office.');
    await press(owner, 'It is repaired');
    await expect(owner.getByText('What was done:')).toBeVisible();
    await looksRight(owner, 'inspect-visit');
    await inspector.reload();
    await press(inspector, 'It is fine');
    await expect(inspector.getByRole('listitem', { name: 'Finding 2' }).getByText('Closed')).toBeVisible();

    // The answer on paper, and stop at once.
    await owner.reload();
    await press(owner, 'The answer on paper');
    await expect(owner.getByRole('heading', { name: /^Our answer to the inspection/ })).toBeVisible();
    await looksRight(owner, 'inspect-answer');
    await press(owner, 'Back');
    await press(owner, 'Close the page now');
    await expect(owner.getByRole('button', { name: 'Open a page for the inspector' })).toBeVisible();
    await inspector.reload();
    await expect(inspector.getByLabel('Code')).toBeVisible();

    // The patient sees who could read it.
    const patient = await someone(browser);
    await signIn(patient, mother);
    await patient.getByLabel('Your birth date').fill('1991-04-17');
    await press(patient, 'Open');
    await expect(patient.getByLabel('Your birth date')).toHaveCount(0);
    await patient.goto('/me/systems');
    await expect(patient.getByRole('heading', { name: 'Inspectors' })).toBeVisible();
    await expect(patient.getByText(/^Read on/)).toBeVisible();
    await looksRight(patient, 'inspect-patient');
});
