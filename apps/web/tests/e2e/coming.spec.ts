import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

const artisan = (...words: string[]) => execFileSync('php', ['artisan', ...words]);

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('a patient prepares at home for a stay, says no to one paper, and the hospital sees it', async ({ page, browser }) => {
    test.setTimeout(180_000);
    const [desk, patient] = [number(), number()];
    const centre = `Hillside ${desk.slice(5)}`;
    artisan('demo:centre', number(), centre, `--beds=${desk}`, `--coming=${patient}`);

    const home = await someone(browser);
    await signIn(home, patient);
    await home.getByLabel('Your birth date').fill('1983-02-25');
    await home.getByRole('button', { name: 'Open' }).click();
    await home.getByRole('region', { name: 'Your stay' }).getByRole('button', { name: 'Open it' }).click();
    await expect(home.getByRole('heading', { name: 'In 3 days, Nomvula goes to hospital' })).toBeVisible();
    await expect(home.getByText('This is an estimate, not a promise.', { exact: false })).toBeVisible();
    await looksRight(home, 'my-stay');
    await home.getByRole('button', { name: 'Send it to the hospital' }).click();
    await expect(home.getByText('Write whom the hospital can call.')).toBeVisible();
    await home.getByLabel(/^Medicines that you take/).fill('Made-up tablet A, 1 in the morning');
    await home.getByLabel('Whom can the hospital call?').fill('Thandi Invented');
    await home.getByLabel('Phone of this person').fill('082 111 2222');
    await home.getByRole('button', { name: 'Send it to the hospital' }).click();
    await expect(done(home)).toContainText('The hospital can read it now');
    await home.getByRole('button', { name: 'Yes: Rules of our house' }).click();
    await expect(done(home)).toContainText('You said yes');
    await home.getByRole('button', { name: 'No: Who may know that you are here' }).click();
    await expect(done(home)).toContainText('You said no');
    await expect(home.getByRole('heading', { name: 'Nomvula is ready' })).toBeVisible();
    await home.getByRole('checkbox', { name: 'Your medical aid card' }).check();
    await expect(home.getByText('2 of 6')).toBeVisible();
    await looksRight(home, 'my-stay-ready');

    await come(page, desk, centre);
    await page.goto('/centre/beds');
    await page.getByRole('button', { name: 'Who comes' }).click();
    await expect(page.getByRole('heading', { name: '1 person comes today' })).toHaveCount(0);
    await looksRight(page, 'coming');
    await page.getByRole('button', { name: 'Said no', exact: true }).click();
    await page.getByRole('button', { name: 'Open: Nomvula Sibiya' }).click();
    await expect(page.getByText('Thandi Invented')).toBeVisible();
    await expect(page.getByText('Made-up tablet A, 1 in the morning')).toBeVisible();
    await looksRight(page, 'coming-file');
    await page.getByRole('button', { name: 'Another day' }).click();
    await page.getByLabel('Be there at').fill('09:15');
    await page.getByRole('button', { name: 'Change the day' }).click();
    await expect(done(page)).toContainText('The day is changed');
    await expect(page.getByText(/, 09:15$/)).toBeVisible();
    await home.reload();
    await expect(home.getByText(/09:15/).first()).toBeVisible();

    // The person of today has come, and waits for a bed.
    await page.goto('/centre/beds/coming');
    await page.getByRole('button', { name: 'Open: Hendrik Smit' }).click();
    await page.getByRole('button', { name: 'This person is here' }).click();
    await expect(done(page)).toBeVisible();
    await expect(page.getByRole('button', { name: 'Prepared at home' })).toBeVisible();
});

test('the hospital plans a stay and writes its own papers', async ({ page }) => {
    test.setTimeout(150_000);
    const desk = number();
    const centre = `Hillside ${desk.slice(5)}`;
    artisan('demo:centre', number(), centre, `--beds=${desk}`, '--coming=');
    await come(page, desk, centre);
    await page.goto('/centre/beds/coming/new');
    await page.getByLabel('Name, phone, ID or file number').fill('Goldberg');
    await page.getByRole('button', { name: 'Find' }).click();
    await page.getByRole('button', { name: 'This one: Miriam Goldberg' }).click();
    await page.getByRole('button', { name: 'Plan this stay' }).click();
    await expect(page.getByText('Choose the day.')).toBeVisible();
    const day = new Date(Date.now() + 20 * 86_400_000).toISOString().slice(0, 10);
    await page.getByLabel('Day', { exact: true }).fill(day);
    await page.getByLabel(/^Nights/).fill('2');
    await page.getByLabel(/^Why does this person come/).fill('Made-up reason for a test');
    await looksRight(page, 'coming-new');
    await page.getByRole('button', { name: 'Plan this stay' }).click();
    await expect(done(page)).toContainText('It is planned');
    await expect(page.getByText('Nobody has written it yet.', { exact: false })).toBeVisible();

    await page.goto('/centre/beds/papers');
    await page.getByRole('button', { name: 'New words: Rules of our house' }).click();
    await page.getByLabel(/^The words/).fill('Other made-up words.');
    await page.getByRole('button', { name: 'Save the paper' }).click();
    await expect(done(page)).toBeVisible();
    await page.getByLabel('Add something').fill('A book');
    await page.getByRole('button', { name: 'Add', exact: true }).click();
    await expect(page.getByRole('button', { name: 'Take off: A book' })).toBeVisible();
    await looksRight(page, 'coming-papers');
});
