import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

const php = (code: string) => execFileSync('php', ['artisan', 'tinker', '--execute', code]).toString().trim();

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('some days after going home: answers, a call, a thing, and the report to the next doctor', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, nurse, patient] = [number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', `--round=${doctor}`, `--nurse=${nurse}`, `--day=${patient}`, '--home', '--after']);
    const person = `App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${patient}'))->people()->sole()`;
    const name = php(`$p = ${person}; echo $p->first_name.' '.$p->last_name;`);

    // The patient answers. One answer worries: the page says "call" at once.
    await signIn(page, patient);
    await page.getByLabel('Your birth date').fill(php(`echo ${person}->birth_date;`).slice(0, 10));
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await page.getByRole('button', { name: 'My page for home' }).click();
    await expect(page.getByRole('heading', { name: 'How are you at home?' })).toBeVisible();
    await looksRight(page, 'after-mine');
    const q = (words: string) => page.getByRole('group', { name: new RegExp(words) });
    await q('do you feel worse').getByRole('button', { name: 'Yes' }).click();
    await q('all your medicines').getByRole('button', { name: 'Yes' }).click();
    await page.getByRole('button', { name: 'Send it' }).first().click();
    await expect(page.getByText('Please answer every question.').or(page.getByText('Choose one.')).first()).toBeVisible();
    await q('does somebody help').getByRole('button', { name: 'I do not know' }).click();
    await page.getByLabel(/^Do you want to tell us more/).fill('I am tired and hot');
    await page.getByRole('button', { name: 'Send it' }).first().click();
    await expect(page.getByRole('heading', { name: 'Please call now' })).toBeVisible();
    await expect(page.getByRole('link', { name: /10177/ }).first()).toBeVisible();
    // The report is read first, then the patient decides.
    await page.getByRole('button', { name: 'Read the report' }).click();
    await expect(page.getByText('Example: listen to the lung')).toBeVisible();
    await looksRight(page, 'after-mine-call');
    await page.getByRole('button', { name: 'Yes, this doctor may read it: Dr Example Naidoo' }).click();
    await expect(done(page)).toContainText('You said yes');

    // A doctor sees it on top, looks, and sends the report.
    const ward = await (await browser.newContext()).newPage();
    await come(ward, doctor, centre);
    await ward.goto('/centre/after-home');
    await expect(ward.getByRole('heading', { name: '2 answers worry' })).toBeVisible();
    await looksRight(ward, 'after-board');
    await ward.getByRole('button', { name: `Open: ${name}` }).click();
    await expect(ward.getByText('This worries. A doctor has to look now')).toBeVisible();
    await ward.getByRole('button', { name: 'I have looked at it' }).click();
    await ward.getByLabel('What happens now?').fill('Comes in today at three');
    await ward.getByRole('button', { name: 'I have looked at it' }).click();
    await expect(done(ward)).toContainText('Looked at');
    await ward.getByRole('button', { name: 'It is there: Example: walking frame' }).click();
    await expect(done(ward)).toContainText('Written down');
    await ward.getByRole('button', { name: 'Make the link and the code' }).click();
    const [link, code] = [await ward.getByTestId('next-link').innerText(), await ward.getByTestId('next-code').innerText()];
    await looksRight(ward, 'after-file');

    // The next doctor needs no account.
    const other = await (await browser.newContext()).newPage();
    await other.goto(new URL(link).pathname);
    await expect(other).toHaveURL(/\/next$/);
    await other.getByLabel('Code').fill('WRONG-12345');
    await other.getByRole('button', { name: 'Open it' }).click();
    await expect(other.getByText('The code does not fit to this link')).toBeVisible();
    await other.getByLabel('Code').fill(code);
    await other.getByRole('button', { name: 'Open it' }).click();
    await expect(other.getByRole('heading', { name })).toBeVisible();
    await looksRight(other, 'after-next');
    await other.getByRole('button', { name: 'I have read it, and I go on with the care' }).click();
    await expect(done(other)).toContainText('The hospital sees that you have it');
    await ward.reload();
    await expect(ward.getByText(/Dr Example Naidoo has read it and goes on with the care/)).toBeVisible();

    // Days and questions, and a quiet line when somebody has died.
    await ward.goto('/centre/after-home/rules');
    await ward.getByRole('button', { name: 'Change it' }).click();
    await looksRight(ward, 'after-rules');
    const desk = await (await browser.newContext()).newPage();
    await come(desk, owner, centre);
    const id = await ward.evaluate(() => 0).then(() => php(`echo App\\Booking\\CareLink::query()->where('person_id', ${person}->id)->sole()->patient_id;`));
    await desk.goto(`/centre/patients/${id}`);
    await desk.getByRole('button', { name: 'This patient has died' }).click();
    await desk.getByLabel('Who told you?').fill('Her daughter, by phone');
    await desk.getByRole('button', { name: new RegExp(`It is ${name}`) }).or(desk.getByRole('checkbox', { name: new RegExp(`It is ${name}`) })).click();
    await desk.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(desk)).toContainText('Nothing is sent to this phone any more');
    await looksRight(desk, 'after-died');
    await ward.goto('/centre/after-home');
    await ward.getByRole('button', { name: 'Everybody' }).click();
    await expect(ward.getByRole('button', { name: `Open: ${name}` })).toHaveCount(0);
});
