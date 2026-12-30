import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn } from './people';

async function come(page: Page, phone: string, centre: string) {
    await signIn(page, phone);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: new RegExp(centre) }).click();
}

test('somebody goes home: the page is written, signed, said back, read at home, and a question is answered', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [owner, doctor, nurse, patient] = [number(), number(), number(), number()];
    const centre = `Hillside ${owner.slice(5)}`;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, '--beds=', `--round=${doctor}`, `--nurse=${nurse}`, `--day=${patient}`, '--home']);

    // The patient reads it, says it back, and asks.
    await signIn(page, patient);
    const born = page.getByLabel('Your birth date');
    await born.fill(execFileSync('php', ['artisan', 'tinker', '--execute', `echo App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${patient}'))->people()->sole()->birth_date;`]).toString().trim().slice(0, 10));
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await page.getByRole('button', { name: 'My page for home' }).click();
    await expect(page.getByRole('heading', { name: 'Call an ambulance at once if' })).toBeVisible();
    await expect(page.getByRole('link', { name: /10177/ })).toHaveAttribute('href', 'tel:10177');
    await expect(page.getByRole('link', { name: /0142/ })).toHaveAttribute('href', 'tel:0115550142');
    await expect(page.getByText('Exampillin (made up)')).toBeVisible();
    await looksRight(page, 'home-mine');
    await page.getByRole('button', { name: 'isiZulu' }).click();
    await expect(page.getByRole('heading', { name: '[no translation, only a picture of one] Call an ambulance at once if' })).toBeVisible();
    await page.getByRole('button', { name: 'English' }).click();
    await page.getByRole('button', { name: 'Bigger letters' }).click();
    await looksRight(page, 'home-mine-big');
    await page.getByRole('button', { name: 'Say it: What to do at home' }).click();
    await page.getByLabel(/^What will you do at home/).fill('I walk three times a day and rest when I am tired');
    await page.getByRole('button', { name: 'Send it' }).click();
    await expect(done(page)).toContainText('talks with you about it');
    await page.getByLabel(/^Your question/).fill('May I go to church on Sunday?');
    await page.getByRole('button', { name: 'Ask the hospital' }).click();
    await expect(done(page)).toContainText('Your question is there');
    await page.getByRole('button', { name: 'I have read it' }).click();
    await expect(page.getByText('You have read it. Language: English')).toBeVisible();

    // The ward sees who waits, answers, and listens.
    const ward = await (await browser.newContext()).newPage();
    await come(ward, nurse, centre);
    await ward.goto('/centre/going-home');
    await expect(ward.getByRole('heading', { name: '2 people have a question' })).toBeVisible();
    await looksRight(ward, 'home-board');
    const name = execFileSync('php', ['artisan', 'tinker', '--execute', `$p = App\\Identity\\Account::forPhone(App\\Identity\\Phone::from('${patient}'))->people()->sole(); echo $p->first_name.' '.$p->last_name;`]).toString().trim();
    await ward.getByRole('button', { name: `Open: ${name}` }).click();
    await ward.getByRole('button', { name: 'Answer: May I go to church on Sunday?' }).click();
    await ward.getByLabel(/^Your answer/).fill('Yes, when you feel well. Sit down when you are tired.');
    await ward.getByRole('button', { name: 'Send the answer' }).click();
    await expect(done(ward)).toContainText('Answered');
    await ward.getByRole('button', { name: 'Hear it again: What to do at home' }).click();
    await expect(ward.getByLabel(/^What did this person say/)).toHaveValue('I walk three times a day and rest when I am tired');
    await looksRight(ward, 'home-hear');
    await ward.getByRole('button', { name: 'Yes, it is right' }).click();
    await ward.getByRole('button', { name: 'Write it down' }).click();
    await expect(done(ward)).toContainText('Written down');
    await ward.getByRole('button', { name: 'Print it in large letters' }).click();
    await expect(ward.getByRole('button', { name: 'Print or save as PDF' })).toBeVisible();
    await looksRight(ward, 'home-paper');
    await ward.getByRole('button', { name: 'Back', exact: true }).click();

    // A new page for somebody else, begun with the sheet of the hospital.
    await ward.goto('/centre/going-home');
    await ward.getByRole('button', { name: 'Something is open' }).click();
    const row = ward.getByRole('row').or(ward.getByRole('listitem')).filter({ hasText: 'Most likely' }).first();
    await row.getByRole('button', { name: /^Open: / }).click();
    await ward.getByRole('button', { name: 'Write the page' }).click();
    await ward.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(ward.getByText('Write whom the patient calls, with a phone number.')).toBeVisible();
    await ward.getByLabel(/^Begin with a sheet/).selectOption({ index: 1 });
    await ward.getByRole('button', { name: 'One more line: Whom you call' }).click();
    const whom = ward.getByRole('group', { name: 'Whom you call, line 1' });
    await whom.getByLabel('Line 1', { exact: true }).fill('Ward B, day and night');
    await whom.getByLabel('Phone number').fill('011 555 0199');
    await ward.getByRole('button', { name: 'One more line: What you do at home' }).click();
    const more = ward.getByRole('group', { name: 'What you do at home, line 4' });
    await more.getByLabel('Line 4', { exact: true }).fill('Take the bandage off after two days and then keep the place dry and look at it each morning when you wash');
    await expect(more.getByText(/^A long sentence, \d+ words/)).toBeVisible();
    await looksRight(ward, 'home-write');
    await ward.getByRole('button', { name: 'Save for the signature' }).click();
    await expect(done(ward)).toContainText('Saved for the signature');
    await expect(ward.getByText('A doctor has to sign it. Ask for it early', { exact: false })).toBeVisible();
    const at = new URL(ward.url()).pathname;

    // The doctor signs it.
    const ofDoctor = await (await browser.newContext()).newPage();
    await come(ofDoctor, doctor, centre);
    await ofDoctor.goto(at);
    await ofDoctor.getByRole('button', { name: 'Sign it' }).click();
    await expect(ofDoctor.getByText('Read every line first, and tick it.')).toBeVisible();
    await ofDoctor.getByText('I have read every line, and it is right for this patient').click();
    await ofDoctor.getByRole('button', { name: 'Sign it' }).click();
    await expect(done(ofDoctor)).toContainText('Signed');
    await looksRight(ofDoctor, 'home-signed');
    await ofDoctor.goto('/centre/going-home/sheets');
    await expect(ofDoctor.getByRole('heading', { name: '1 of 2 can be used' })).toBeVisible();
    await looksRight(ofDoctor, 'home-sheets');

    await page.reload();
    await expect(page.getByText('Yes, when you feel well.', { exact: false })).toBeVisible();
    await expect(page.getByText('has heard it. It is clear.', { exact: false }).first()).toBeVisible();
});
