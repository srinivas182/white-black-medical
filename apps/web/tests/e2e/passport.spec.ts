import { expect, test } from '@playwright/test';
import { codeOf, done, looksRight, menu, number, paper, signIn } from './people';

test('one story over all centres, with own medicines, allergies and papers', async ({ page, browser }) => {
    test.setTimeout(240_000);
    const centre = `Passport ${number().slice(4)}`;
    const code = await codeOf(browser, centre, 'Sipho Khumalo');
    const phone = number();
    await signIn(page, phone);
    await page.getByLabel('First name').fill('Sipho');
    await page.getByLabel('Last name').fill('Khumalo');
    await page.getByLabel('Birth date').fill('1975-03-30');
    await page.getByRole('button', { name: 'Save this person' }).click();
    await expect(done(page)).toContainText('Sipho is added');

    await menu(page, 'Passport');
    await expect(page.getByText('Nothing here yet. Start with your medicines.')).toBeVisible();
    await looksRight(page, 'passport-start');
    await page.getByRole('button', { name: 'Add a medicine' }).click();
    await page.getByRole('button', { name: 'Save this medicine' }).click();
    await expect(page.getByRole('alert').filter({ hasText: /\S/ }).first()).toBeVisible();
    await page.getByLabel('Name on the box').fill('Metformin 500 mg');
    await page.getByLabel('How much, and when?').fill('1 in the morning');
    await page.getByLabel(/^Since/).fill('2024-05-01');
    await page.getByLabel('Who gave it?').fill('Dr Naidoo');
    await looksRight(page, 'passport-medicine');
    await page.getByRole('button', { name: 'Save this medicine' }).click();
    await expect(done(page)).toContainText('Written down');
    await page.getByRole('button', { name: 'Add an allergy' }).click();
    await page.getByLabel('What must you not get?').fill('Penicillin');
    await page.getByLabel('What happens then?').fill('Red skin');
    await page.getByRole('button', { name: 'Save this allergy' }).click();
    await expect(page.getByText('Red skin')).toBeVisible();

    await page.getByRole('button', { name: 'Add a paper' }).click();
    const photo = page.getByLabel('Photo of the paper');
    await photo.setInputFiles({ name: 'letter.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4') });
    await expect(page.getByText('We cannot take PDF files yet.', { exact: false })).toBeVisible();
    await photo.setInputFiles({ name: 'broken.jpg', mimeType: 'image/jpeg', buffer: Buffer.from('no picture') });
    await expect(page.getByText('This browser cannot open the photo.', { exact: false })).toBeVisible();
    await photo.setInputFiles(paper(test.info().outputPath('blood.jpg')));
    await expect(page.getByAltText('Your photo')).toBeVisible();
    await page.getByLabel('Short name').fill('Blood test');
    await page.getByLabel('Day on the paper').fill('2026-12-12');
    await looksRight(page, 'passport-paper');
    await page.getByRole('button', { name: 'Save this paper' }).click();
    await expect(done(page)).toContainText('safe');

    await page.getByRole('button', { name: 'I have a code from my centre' }).click();
    await page.getByLabel('Code', { exact: true }).fill(code);
    await page.getByRole('button', { name: 'Connect the file' }).click();
    await expect(done(page)).toContainText(`${centre} is connected`);
    await menu(page, 'Passport');
    await expect(page.getByRole('img', { name: /^Blood pressure over time/ })).toBeVisible();
    await expect(page.getByText(new RegExp(`Thandi Radebe.*${centre}|${centre}.*Thandi Radebe`)).first()).toBeVisible();
    await looksRight(page, 'passport');

    await page.getByRole('button', { name: /^Show all \d+ values: / }).first().click();
    await expect(page.getByText('Awake?').first()).toBeVisible();
    const link = page.getByRole('link', { name: 'Open Blood test' });
    const picture = await page.request.get((await link.getAttribute('href'))!);
    expect(picture.headers()['content-type']).toBe('image/jpeg');
    const stranger = await browser.newContext();
    expect((await stranger.request.get((await link.getAttribute('href'))!, { maxRedirects: 0 })).status()).toBe(302);
    await stranger.close();
    await page.getByRole('group', { name: 'Show' }).getByRole('button', { name: 'Papers' }).click();
    await page.getByRole('button', { name: 'Delete Blood test' }).click();
    await page.getByRole('button', { name: 'Yes, delete' }).click();
    await expect(done(page)).toContainText('Deleted');
    await page.getByRole('button', { name: 'Stopped taking Metformin 500 mg' }).click();
    await expect(done(page)).toContainText('stopped');

    // A new sign-in asks for the birth date.
    await page.context().clearCookies();
    await signIn(page, phone);
    await expect(page.getByRole('heading', { name: 'Is it really you?' })).toBeVisible();
    await page.goto('/me/passport');
    await page.getByLabel('Your birth date').fill('1975-03-31');
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page.getByText('This birth date does not fit.', { exact: false })).toBeVisible();
    await looksRight(page, 'door');
    await page.getByLabel('Your birth date').fill('1975-03-30');
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page.getByRole('heading', { name: 'Sipho', exact: true })).toBeVisible();
});
