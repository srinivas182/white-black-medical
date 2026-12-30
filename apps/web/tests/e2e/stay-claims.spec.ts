import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('the claim of a stay: who answers for it, what does not fit, the codes, and which part was not paid', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, surgeon, clerk] = [number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', '--coming=', `--operations=${surgeon}`, '--theatre', '--theatre-stock=', '--stay-bill=', `--claims=${clerk}`, '--stay-claims']);
    await come(page, clerk, centre);
    await page.goto('/centre/stay-bills');
    await page.getByRole('button', { name: 'Claims of stays' }).click();
    await expect(page.getByRole('heading', { name: '2 claims of stays are not sent yet' })).toBeVisible();
    await looksRight(page, 'stayclaim-board');
    await page.getByRole('button', { name: /^Open the claim of Farai Moyo/ }).click();
    await expect(page.getByText('The stay was 2 days longer than the yes.')).toBeVisible();
    await expect(page.getByText('Something stays in the body, and no line of the bill is for it: Example: long nail')).toBeVisible();
    await looksRight(page, 'stayclaim-file');
    await page.getByRole('button', { name: 'Name this doctor' }).click();
    await expect(page.getByText('Choose a doctor.')).toBeVisible();
    await page.getByLabel('Doctor', { exact: true }).selectOption({ label: 'Dr Palesa Moloi, operated in this stay' });
    await page.getByRole('button', { name: 'Name this doctor' }).click();
    await expect(done(page)).toContainText('The claim waits on the page Claims of this doctor');

    // The surgeon confirms the codes. Nobody else can.
    const doctor = await someone(browser);
    await come(doctor, surgeon, centre);
    await doctor.goto('/centre/claims');
    await doctor.getByRole('button', { name: /Farai Moyo/ }).first().click();
    await doctor.getByLabel('Find a code').fill('cough, dry');
    await doctor.getByRole('button', { name: /^QX1\.0/ }).click();
    await doctor.getByRole('button', { name: 'I confirm these codes' }).click();
    await expect(done(doctor)).toContainText('The claim goes on with these codes');
    await looksRight(doctor, 'stayclaim-codes');

    await page.goto('/centre/stay-claims/codes');
    await expect(page.getByRole('heading', { name: /^1 of \d+ have no code$/ })).toBeVisible();
    await page.getByRole('textbox', { name: 'Syringe, one piece' }).fill('demo-77');
    await page.getByRole('button', { name: 'Save: Syringe, one piece' }).click();
    await expect(page.getByRole('heading', { name: 'Everything has a code' })).toBeVisible();
    await looksRight(page, 'stayclaim-setup');

    // Which part was not paid, and the paper that answers it.
    await page.goto('/centre/stay-claims');
    await page.getByRole('button', { name: /^Not all is paid/ }).click();
    await page.getByRole('button', { name: /^Open the claim of Elise Kruger/ }).click();
    await expect(page.getByText('DEMO: Send the batch numbers of what stays in the body.')).toBeVisible();
    await looksRight(page, 'stayclaim-answer');
    await page.getByRole('button', { name: 'Ask them again' }).click();
    await page.getByRole('button', { name: 'Write down what they ask' }).click();
    await page.getByLabel('What do they ask?').fill('Send the batch numbers');
    await page.getByRole('button', { name: 'What stays in the body, with batch numbers' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Papers about health wait for the person who treated');
    const path = new URL(page.url()).pathname;
    await doctor.goto(path);
    await expect(doctor.getByText('The program makes this paper from what is written down and signed.', { exact: false })).toBeVisible();
    await expect(doctor.getByRole('region', { name: 'The paper as it would leave' })).toContainText('Batch PL-70');
    await doctor.getByRole('checkbox', { name: 'I have looked. It is right, and not more than they ask' }).click();
    await looksRight(doctor, 'stayclaim-release');
    await doctor.getByRole('button', { name: 'Release it' }).click();
    await expect(done(doctor)).toContainText('It leaves only after a yes of the patient');
    await doctor.getByRole('button', { name: 'Read: What stays in the body, with batch numbers' }).click();
    await expect(doctor.getByText('Batch PL-70', { exact: false })).toBeVisible();
    await looksRight(doctor, 'stayclaim-paper');
});
