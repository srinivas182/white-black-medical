import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]).toString();
const enter = async (page: Page, phone: string, name: string) => {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(name) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(name) }).click();
};
const link = (centre: string) => artisan('tinker', '--execute', `$c = App\\Centres\\Centre::where('name', '${centre}')->sole(); echo app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Messages\\CentreMessage::where('template', 'talk_outside')->latest()->first()->values['link']);`).match(/http\S+/)![0];
const about = async (page: Page, patient: string) => {
    await menu(page, 'Patients');
    await page.getByRole('button', { name: `Open the file of ${patient}` }).filter({ visible: true }).first().click();
    await page.getByRole('button', { name: 'Story and notes' }).click();
    await page.getByRole('button', { name: 'Ask a doctor' }).click();
    await expect(page.getByRole('heading', { name: `About ${patient}` })).toBeVisible();
};
const doctor = async (page: Page) => {
    await page.getByLabel('Name of the doctor').fill('Dr Zola Khoza');
    await page.getByLabel('Field', { exact: true }).fill('Skin');
    await page.getByLabel('Number at the HPCSA').fill('MP 0123456');
    await page.getByLabel('Mobile phone of the doctor').fill(number());
    await page.getByRole('button', { name: /^I looked up the number/ }).click();
};

test('a doctor asks a doctor elsewhere, with a signed yes, and uses the advice', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const phone = number();
    const centre = `Ask ${phone.slice(4)}`;
    artisan('demo:centre', phone, centre, '--talks');
    await enter(page, phone, centre);
    await menu(page, 'Ask others');
    await expect(page.getByRole('heading', { name: '1 question waits for you' })).toBeVisible();
    await looksRight(page, 'talks-board');

    await about(page, 'Sipho Khumalo');
    await page.getByRole('button', { name: /^A doctor elsewhere/ }).click();
    await page.getByRole('button', { name: 'Send the question' }).click();
    await expect(page.getByText('Write your question, with at least a few words.')).toBeVisible();
    await page.getByLabel('Question').fill('Red spot on the arm for three weeks. It grows slowly and does not itch. Would you cut it out here, or take a small piece first?');
    await doctor(page);
    await page.getByRole('checkbox', { name: /^Medicines/ }).uncheck();
    await page.getByRole('button', { name: 'The patient', exact: true }).click();
    await page.getByRole('button', { name: /^Signs here/ }).click();
    await page.getByRole('button', { name: 'Send the question' }).click();
    await expect(page.getByText('Please sign first.')).toBeVisible();
    const pad = page.getByTestId('sign-here');
    // The page has just moved to the first hint by itself.
    await page.waitForTimeout(300);
    await pad.evaluate((e) => e.scrollIntoView({ block: 'center' }));
    const b = (await pad.boundingBox())!;
    await page.mouse.move(b.x + b.width * 0.2, b.y + b.height * 0.6);
    await page.mouse.down();
    for (let i = 1; i <= 24; i++) await page.mouse.move(b.x + b.width * (0.2 + i * 0.022), b.y + b.height * (0.6 + Math.sin(i) * 0.25));
    await page.mouse.up();
    await looksRight(page, 'talks-ask');
    await page.getByRole('button', { name: 'Send the question' }).click();
    await expect(done(page)).toContainText('The question is on its way');
    await expect(page.getByRole('heading', { name: 'Waits for Dr Zola Khoza' })).toBeVisible();

    const far = await someone(browser);
    await far.goto(link(centre));
    await expect(far).toHaveURL(/\/advice$/);
    await looksRight(far, 'talks-door');
    await far.getByLabel('Your number at the HPCSA').fill('MP 0999999');
    await far.getByRole('button', { name: 'Send me a code' }).click();
    await expect(far.getByText('This number does not fit.', { exact: false })).toBeVisible();
    await far.getByLabel('Your number at the HPCSA').fill('mp0123456');
    await far.getByRole('button', { name: 'Send me a code' }).click();
    await far.getByLabel('Code').fill(await far.getByTestId('test-code').innerText());
    await far.getByRole('button', { name: 'Open the question' }).click();
    await expect(far.getByRole('heading', { name: 'Dr Naledi Mokoena asks for your advice' })).toBeVisible();
    await expect(far.getByText('Penicillin: rash')).toBeVisible();
    await expect(far.getByText('Metformin', { exact: false })).toHaveCount(0);
    await far.getByLabel('Ask back').fill('How large is it now?');
    await far.getByRole('button', { name: 'Send', exact: true }).click();
    // Sent: the box is empty again, and the words stand in the talk.
    await expect(far.getByLabel('Ask back')).toHaveValue('');
    await expect(far.getByText('How large is it now?')).toBeVisible();
    await far.getByLabel('Advice', { exact: true }).fill('Take a small piece first. Cut it out only when the result is there.');
    await far.getByRole('button', { name: 'Sign the advice' }).click();
    await expect(far.getByText('Read the four points and tick them.')).toBeVisible();
    await looksRight(far, 'talks-outside');
    await far.getByRole('checkbox', { name: 'I have read this' }).check();
    await far.getByRole('button', { name: 'Sign the advice' }).click();
    await expect(done(far)).toContainText('Your advice is signed');

    await expect(page.getByRole('heading', { name: 'Advice is here' })).toBeVisible({ timeout: 25_000 });
    await page.getByRole('button', { name: 'I do what was advised' }).scrollIntoViewIfNeeded();
    await looksRight(page, 'talks-talk');
    await page.getByRole('button', { name: 'I do what was advised' }).click();
    await page.getByRole('button', { name: 'Finish it' }).click();
    await expect(done(page)).toContainText('Finished');
    await far.reload();
    await expect(far.getByRole('heading', { name: 'Nothing is open here' })).toBeVisible();
    await page.getByRole('button', { name: 'Story of the patient' }).click();
    await expect(page.getByText('Take a small piece first.', { exact: false })).toBeVisible();
});

test('without the name, and a colleague who answers', async ({ page }) => {
    test.setTimeout(180_000);
    const phone = number();
    const centre = `Help ${phone.slice(4)}`;
    artisan('demo:centre', phone, centre, '--talks');
    await enter(page, phone, centre);
    await about(page, 'Sipho Khumalo');
    await page.getByRole('button', { name: /^Without the name/ }).click();
    await page.getByLabel('Question').fill('Mr Khumalo is a teacher and has a red spot on the arm since 3 May.');
    await doctor(page);
    await page.getByRole('button', { name: 'Send the question' }).click();
    await expect(page.getByText('Take this out: the name "Khumalo".')).toBeVisible();
    await page.getByLabel('Question').fill('A teacher has a red spot on the arm for three weeks. What would you do first?');
    await page.getByRole('button', { name: 'Send the question' }).click();
    await expect(page.getByText('Read it again. It may tell', { exact: false })).toBeVisible();
    await looksRight(page, 'talks-nameless');
    await page.getByRole('checkbox', { name: /^I read it again/ }).check();
    await page.getByRole('button', { name: 'Send the question' }).click();
    await expect(done(page)).toContainText('The question is on its way');
    await expect(page.getByRole('button', { name: 'Photo', exact: true })).toHaveCount(0);

    await menu(page, 'Ask others');
    await page.getByRole('button', { name: /^Open the question about Ayesha Patel/ }).first().click();
    await expect(page.getByRole('heading', { name: 'Thandi Radebe asks you' })).toBeVisible();
    await page.getByLabel('Advice', { exact: true }).fill('I come to the room now. Please open the dressing.');
    await looksRight(page, 'talks-asked');
    await page.getByRole('button', { name: 'Sign the advice' }).click();
    await expect(done(page)).toContainText('Signed');
    await expect(page.getByRole('heading', { name: 'You gave advice' })).toBeVisible();
});
