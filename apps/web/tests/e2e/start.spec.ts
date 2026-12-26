import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

async function enter(page: Page, phone: string, centre: string | RegExp) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await expect(page.getByRole('navigation').first()).toBeVisible();
}

test('a new centre follows the guide and brings in its old list', async ({ page }) => {
    test.setTimeout(150_000);
    const owner = number();
    const centre = `Start ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--empty', '--start']);
    await enter(page, owner, centre);
    await expect(page.getByRole('heading', { name: 'The way to your first patient' })).toBeVisible();
    await looksRight(page, 'start-home');
    await press(page, 'Open the guide');
    await expect(page.getByRole('heading', { name: 'All steps' })).toBeVisible();
    await looksRight(page, 'start-guide');
    await press(page, 'Not now: SMS or WhatsApp');
    await expect(done(page)).toContainText('Left out');
    await press(page, 'Bring in a list: Bring in your patients');

    await expect(page.getByRole('heading', { name: 'Take your old list along' })).toBeVisible();
    await looksRight(page, 'import-start');
    await press(page, 'Read the list');
    await expect(page.getByRole('alert').filter({ hasText: 'Choose the list' })).toBeVisible();
    await page.getByLabel(/^File/).setInputFiles('tests/e2e/lists/old-patients.csv');
    await page.getByRole('checkbox', { name: /These are patients of this centre/ }).check();
    await press(page, 'Read the list');
    await expect(done(page)).toContainText('10 lines are read');
    await expect(page.getByLabel('DOB')).toHaveValue('birth_date');
    await expect(page.getByLabel('Diagnosis')).toHaveValue('');
    await looksRight(page, 'import-columns');
    await press(page, 'Check all lines');
    await expect(page.getByRole('heading', { name: '7 patients can be saved' })).toBeVisible();
    await looksRight(page, 'import-look');
    await press(page, 'Perhaps here already, 1');
    await press(page, 'Line 5 is somebody else');
    await looksRight(page, 'import-double');
    await press(page, 'Save 8 patients');
    await expect(page.getByRole('heading', { name: '8 patients are here now' })).toBeVisible();
    await looksRight(page, 'import-done');

    await press(page, 'Open patients');
    await page.getByRole('searchbox').fill('A002');
    await page.keyboard.press('Enter');
    await page.getByRole('button', { name: /Open the file of Pieter/ }).filter({ visible: true }).first().click();
    await expect(page.getByText('Old file number')).toBeVisible();

    await page.goto('/centre/import');
    await looksRight(page, 'import-lists');
    await press(page, 'Open the list old-patients.csv');
    await press(page, 'Take it back');
    await press(page, 'Yes, take back 8');
    await expect(done(page)).toContainText('8 files are taken back');
});

test('practice: apart, marked, and back again', async ({ page }) => {
    test.setTimeout(120_000);
    const owner = number();
    const centre = `Practise ${owner.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--start']);
    await enter(page, owner, centre);
    await menu(page, 'Practice');
    await looksRight(page, 'practice-door');
    await press(page, 'Go and practise');
    await expect(done(page)).toContainText('You practise now');
    await expect(page.getByRole('region', { name: 'Practice' })).toBeVisible();
    await press(page, 'Try: Register a patient');
    await page.getByLabel('First name').fill('Tumi');
    await page.getByLabel('Last name').fill('Example');
    await page.goto('/centre/patients');
    await expect(page.getByText('Sipho Example').filter({ visible: true }).first()).toBeVisible();
    await looksRight(page, 'practice-patients');
    await page.goto('/centre/practice');
    await looksRight(page, 'practice-inside');
    await press(page, 'Begin anew');
    await press(page, 'Yes, begin anew');
    await expect(done(page)).toContainText('Everything is new');
    await press(page, 'Leave practice');
    await expect(done(page)).toContainText('Back at your centre');
    await expect(page.getByRole('region', { name: 'Practice' })).toHaveCount(0);
});

test('HQ sees who stands still and writes a call down', async ({ page }) => {
    const owner = number();
    const hq = number();
    execFileSync('php', ['artisan', 'demo:centre', owner, `Board ${owner.slice(4)}`, '--empty', '--start']);
    execFileSync('php', ['artisan', 'hq:add', hq, 'Lindiwe Maseko', 'hq-onboarding-and-training']);
    await enter(page, hq, /^HQ/);
    await menu(page, 'New centres');
    await expect(page.getByText('Khayelitsha Day Clinic').first()).toBeVisible();
    await looksRight(page, 'hq-starts');
    await press(page, 'All new ones');
    const name = `Board ${owner.slice(4)}`;
    await press(page, `Write down a call with ${name}`);
    await page.getByLabel(/^What did you agree/).fill('They send the list on Monday');
    await press(page, 'Write it down');
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText('They send the list on Monday').first()).toBeVisible();
});
