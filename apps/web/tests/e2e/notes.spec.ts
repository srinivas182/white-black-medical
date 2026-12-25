import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

test('a doctor reads the story, writes, signs and corrects a note, and the patient reads it', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const centre = `Notes ${number().slice(4)}`;
    const phone = number();
    execFileSync('php', ['artisan', 'demo:centre', phone, centre]);
    await signIn(page, phone);
    const enter = () => page.getByRole('button', { name: new RegExp(centre) }).click();
    await enter();
    await setUpSecondStep(page);
    await enter();
    await menu(page, 'Patients');
    const file = () => page.getByRole('button', { name: 'Open the file of Sipho Khumalo' }).filter({ visible: true }).first().click();
    await file();
    await page.getByRole('button', { name: 'Show in the app of the patient' }).click();
    const code = await page.getByTestId('app-code').innerText();
    await page.getByRole('button', { name: 'Story and notes' }).click();
    await expect(page.getByRole('heading', { name: 'The story', exact: true })).toBeVisible();
    await expect(page.getByText('Allergies are not known here.')).toBeVisible();
    const write = page.getByRole('button', { name: 'Write a note' });
    if (await write.isVisible()) await write.click();
    await page.getByRole('button', { name: 'Sign the note' }).click();
    await expect(page.getByText('Write at least one part.')).toBeVisible();
    await page.getByLabel('Why the person came').fill('Cough for five days');
    await page.getByLabel('What I found').fill('Chest is clear.');
    await expect(page.getByText(/^Kept as a draft/)).toBeVisible();

    // The page is lost. The words are not.
    await menu(page, 'My day');
    await expect(page.getByRole('heading', { name: 'One note is not signed' })).toBeVisible();
    await page.getByRole('button', { name: /^Sipho Khumalo/ }).click();
    await expect(page.getByLabel('What I found')).toHaveValue('Chest is clear.');
    await page.getByLabel('What I think it is').fill('Common cold');
    await page.getByLabel('For the patient, in simple words').fill('Drink a lot. Come back if you get a fever.');
    await page.getByText('Who can read it, and which day').click();
    await looksRight(page, 'note-write');
    await page.getByRole('button', { name: 'Sign the note' }).click();
    await expect(done(page)).toContainText('Signed');
    await expect(page.getByText('Common cold')).toBeVisible();
    await page.getByLabel('Find in the story').fill('cold');
    await expect(page.getByRole('heading', { name: 'December 2026' }).or(page.getByRole('heading', { level: 3 })).first()).toBeVisible();
    await page.getByLabel('Find in the story').fill('');

    await page.getByRole('button', { name: /^Correct the note of/ }).click();
    await page.getByLabel('What I think it is').fill('Flu');
    await page.getByRole('button', { name: 'Sign the new version' }).click();
    await expect(page.getByText('Say what was wrong. It stands next to the old version.')).toBeVisible();
    await page.getByLabel('What was wrong?').fill('The test was positive');
    await page.getByRole('button', { name: 'Sign the new version' }).click();
    await expect(done(page)).toContainText('Corrected and signed');
    await page.getByRole('button', { name: 'Show the old version' }).click();
    await expect(page.getByText('Common cold')).toBeVisible();
    await looksRight(page, 'story');

    const patient = await someone(browser);
    await signIn(patient, number());
    await patient.getByLabel('First name').fill('Sipho');
    await patient.getByLabel('Last name').fill('Khumalo');
    await patient.getByLabel('Birth date').fill('1975-03-30');
    await patient.getByRole('button', { name: 'Save this person' }).click();
    await expect(done(patient)).toContainText('Sipho is added');
    await patient.goto('/me/visits?code');
    await patient.getByLabel('Code', { exact: true }).fill(code);
    await patient.getByRole('button', { name: 'Connect the file' }).click();
    await expect(done(patient)).toContainText('is connected');
    await menu(patient, 'Passport');
    await expect(patient.getByText('Drink a lot. Come back if you get a fever.')).toBeVisible();
    await expect(patient.getByText('Flu', { exact: true })).toHaveCount(0);
    await patient.getByRole('button', { name: 'Notes', exact: true }).click();
    await looksRight(patient, 'note-patient');

    await page.getByRole('button', { name: /^Open the note of .* for the patient$/ }).click();
    await expect(done(page)).toContainText('The patient can read it');
    await patient.reload();
    await expect(patient.getByText('Flu', { exact: true })).toBeVisible();
});
