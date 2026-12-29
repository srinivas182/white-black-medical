import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('the desk looks who somebody is, prints the band, and keeps a ring', async ({ page }) => {
    test.setTimeout(180_000);
    const desk = number();
    const centre = `Hillside ${desk.slice(5)}`;
    artisan('demo:centre', number(), centre, `--beds=${desk}`, '--coming=');
    await come(page, desk, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Taking in' }).click();
    await expect(page.getByRole('heading', { name: /people have no sure band/ })).toBeVisible();
    await looksRight(page, 'admissions');

    // Hendrik comes today. Before he is here, there is no band.
    await page.getByRole('button', { name: 'Next 7 days' }).click();
    await page.getByRole('button', { name: 'Open: Hendrik Smit' }).click();
    await expect(page.getByText('When the person is here, look who it is')).toBeVisible();
    await page.getByRole('button', { name: 'What was prepared' }).click();
    await page.getByRole('button', { name: 'This person is here' }).click();
    await page.getByRole('button', { name: 'No band yet: look who this is' }).click();
    await page.getByRole('checkbox', { name: 'The name was said' }).check();
    await page.getByLabel('Birth date, as it was said').fill('1951-03-19');
    await page.getByRole('button', { name: 'It fits, make the band' }).click();
    await expect(page.getByRole('alert').first()).toContainText('This is not the birth date in the file');
    await page.getByRole('checkbox', { name: 'The name was said' }).check();
    await page.getByLabel('Birth date, as it was said').fill('1951-03-09');
    await page.getByRole('button', { name: 'It fits, make the band' }).click();
    await expect(page.getByRole('heading', { name: 'The band' })).toBeVisible();
    const band = page.getByRole('region', { name: 'Band' });
    await expect(band).toContainText('Hendrik Smit');
    const code = (await band.locator('.num').innerText()).replace(/\D/g, '');
    expect(code).toHaveLength(10);
    await looksRight(page, 'band');
    // On paper: one strip that fits a wrist, on one page, and nothing else.
    const size = page.viewportSize()!;
    await page.setViewportSize({ width: 1060, height: 760 });
    await page.emulateMedia({ media: 'print' });
    const strip = (await band.boundingBox())!;
    expect(strip.height).toBeLessThan(97);
    expect(strip.width).toBeLessThan(950);
    expect(await band.evaluate((e) => e.scrollHeight <= e.clientHeight + 1)).toBe(true);
    await expect(page.getByRole('heading', { name: 'The band' })).toBeHidden();
    if (process.env.SHOTS) await page.screenshot({ path: `${process.env.SHOTS}/band-print-${test.info().project.name}.png` });
    await page.emulateMedia({ media: null });
    await page.setViewportSize(size);
    await page.getByRole('button', { name: 'Back', exact: true }).click();

    await page.getByRole('button', { name: 'Keep something' }).click();
    await page.getByLabel(/^What is it/).fill('Ring, yellow metal\nWatch, silver, scratch on the glass');
    await page.getByLabel('Where do you put it?').fill('Safe of the desk, bag 7');
    await page.getByRole('button', { name: 'We keep it' }).click();
    await expect(page.getByText('Choose who saw it with you.')).toBeVisible();
    await page.getByLabel('Who saw it with you?').selectOption({ label: 'Sister Grace Moloi' });
    await page.getByRole('button', { name: 'We keep it' }).click();
    await expect(done(page)).toContainText('The things are on the list');
    await looksRight(page, 'admission');
    await page.getByRole('button', { name: 'Give things back' }).click();
    await page.getByRole('checkbox', { name: 'Ring, yellow metal' }).check();
    await page.getByLabel('Who saw it with you?').selectOption('patient');
    await page.getByRole('button', { name: 'It went back' }).click();
    await expect(done(page)).toContainText('It went back');
    await page.getByRole('button', { name: 'Paper for the patient' }).click();
    await expect(page.getByRole('heading', { name: 'What we keep for you' })).toBeVisible();
    await looksRight(page, 'admission-paper');

    // Any scanner types the code.
    await page.goto('/centre/beds/admissions');
    await page.getByLabel(/^Scan a band/).fill(code);
    await page.keyboard.press('Enter');
    await expect(page.getByRole('heading', { name: 'Hendrik Smit' })).toBeVisible();
});

test('a manager writes what the medical aid said, takes a deposit and gives a part back', async ({ page }) => {
    test.setTimeout(150_000);
    const [owner, desk] = [number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    artisan('demo:centre', owner, centre, `--beds=${desk}`, '--coming=');
    artisan('tinker', '--execute', `$c = App\\Centres\\Centre::query()->where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Centres\\StaffMember::query()->get()->first(fn ($m) => $m->name === 'Zodwa Mthembu')->update(['roles' => ['practice-manager']]));`);
    await come(page, desk, centre);
    await page.goto('/centre/beds/admissions');
    await page.getByRole('button', { name: 'Next 7 days' }).click();
    await page.getByRole('button', { name: 'Open: Miriam Goldberg' }).click();
    await page.getByRole('button', { name: 'Write what they said' }).click();
    await page.getByRole('button', { name: 'Yes, for a part' }).click();
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(page.getByRole('alert').first()).toContainText('Write the number, or who said it');
    await page.getByLabel(/^Their number/).fill('TEST-99');
    await page.getByLabel(/^For how many days/).fill('3');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Written down');
    await expect(page.getByText('Said yes for a part').first()).toBeVisible();
    await page.getByRole('button', { name: 'Ask for a deposit' }).click();
    await page.getByLabel(/^How much do you ask/).fill('2000');
    await page.getByRole('button', { name: 'Ask for it' }).click();
    await expect(page.getByText('That is no reason to send anybody away.')).toBeVisible();
    await page.getByRole('button', { name: 'A deposit has come' }).click();
    await page.getByRole('button', { name: 'Cash', exact: true }).click();
    await page.getByLabel('How much?').fill('1500');
    await page.getByRole('button', { name: 'It has come' }).click();
    await expect(done(page)).toContainText('The deposit is written down');
    await page.getByRole('button', { name: 'Give it back' }).click();
    await page.getByRole('button', { name: /^Cash, up to/ }).click();
    await page.getByLabel('How much?').fill('500');
    await page.getByLabel('Why does it go back?').fill('Asked too much');
    await page.getByRole('button', { name: 'It goes back' }).click();
    await expect(done(page)).toContainText('Now give the money back the way it came');
    await looksRight(page, 'admission-money');

    // For somebody without the app, a person of the hospital writes.
    await page.getByRole('button', { name: 'What was prepared' }).click();
    await page.getByRole('button', { name: 'Write it for the patient' }).click();
    await page.getByLabel(/^Who tells you/).fill('The patient, by phone');
    await page.getByLabel('Whom can we call?').fill('Somebody Invented');
    await page.getByLabel('Phone of this person').fill('082 111 2222');
    await page.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(page)).toContainText('Medicines and allergies are still open');
    await page.getByRole('button', { name: 'Write an answer: Rules of our house' }).click();
    await page.getByLabel(/^Who says it/).fill('The patient, by phone');
    await page.getByRole('button', { name: 'Said yes' }).click();
    await expect(done(page)).toContainText('A yes is written down');
});
