import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { again, done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

const press = (page: Page, name: string | RegExp) => page.getByRole('button', { name, exact: true }).filter({ visible: true }).first().click();

test('a patient asks again, the doctor signs, and the medicine comes to the right hand', async ({ page: doctor, browser }) => {
    test.setTimeout(420_000);
    const [boss, me] = [number(), number()];
    const centre = `Again ${boss.slice(4)}`;
    execFileSync('php', ['artisan', 'demo:centre', boss, centre, `--repeats=${me}`]);

    // One is used up, of the other one the next pack is soon due.
    const home = await someone(browser);
    await signIn(home, me);
    await home.getByLabel('Your birth date').fill('1961-02-14');
    await press(home, 'Open');
    await expect(home.getByLabel('Your birth date')).toHaveCount(0);
    await home.goto('/me/scripts');
    await expect(home.getByText(/^The next one from/)).toBeVisible();
    await press(home, /^(Show the code|Code for the next time): Invental/);
    const script = (await home.getByText(/^[A-Z2-9]{5}-[A-Z2-9]{5}$/).textContent())!.trim();
    await press(home, 'Hide the code');
    await press(home, /^Ask for a new one: Exampril/);
    await press(home, 'Send it to my centre');
    await expect(home.getByText('Choose yes or no.')).toBeVisible();
    await press(home, 'Yes');
    await home.getByLabel('What has changed?').fill('I am a little dizzy in the morning');
    await looksRight(home, 'repeat-ask');
    await press(home, 'Send it to my centre');
    await expect(done(home)).toContainText('Your centre has it');
    await expect(home.getByRole('heading', { name: 'You have asked for a new one' })).toBeVisible();

    // The doctor sees who waits too long, and says yes only with a signature.
    await signIn(doctor, boss);
    await doctor.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(doctor);
    await doctor.getByRole('button', { name: new RegExp(centre) }).click();
    await menu(doctor, 'Repeats');
    await expect(doctor.getByRole('heading', { name: 'One patient waits too long' })).toBeVisible();
    await looksRight(doctor, 'repeat-board');
    await press(doctor, 'Themba Zulu should come first');
    await press(doctor, 'Ask to come first');
    await expect(doctor.getByText('Write why, in words that the patient understands.')).toBeVisible();
    await doctor.getByLabel(/^Why, and when/).fill('We want to see the rash. Come today');
    await press(doctor, 'Ask to come first');
    await expect(done(doctor)).toContainText('Answered');
    await press(doctor, 'Write a new prescription for Grace Mabena');
    await expect(doctor.getByText('I am a little dizzy in the morning', { exact: false })).toBeVisible();
    await expect(doctor.getByLabel('Name on the box')).toHaveValue('Exampril');
    await doctor.getByLabel('Repeats after the first time').selectOption('2');
    await doctor.getByLabel(/^Days between two times/).fill('28');
    await expect(doctor.getByText('28 tablets, given 3 times, 28 days between two times.')).toBeVisible();
    await looksRight(doctor, 'repeat-write');
    await press(doctor, 'Make the paper');
    await expect(doctor.getByRole('heading', { name: 'Print it and sign with your pen' })).toBeVisible();
    await home.goto('/me/scripts');
    await expect(home.getByText('There is a newer prescription for this.').first()).toBeVisible();

    // A pharmacy without an account makes the other one ready, and somebody brings it.
    const shop = await someone(browser);
    // Now and then this door stays closed on the computers of GitHub, and 480 tries here did not show why (January 2027). So it writes down what was asked.
    const asked: string[] = [];
    shop.on('request', (r) => { if (new URL(r.url()).pathname.startsWith('/rx')) asked.push(`> ${r.method()} ${new URL(r.url()).pathname.slice(0, 4)}`); });
    shop.on('response', (r) => { if (new URL(r.url()).pathname.startsWith('/rx')) asked.push(`< ${r.status()}`); });
    await shop.goto(`/rx/${script.replace('-', '')}`);
    await shop.getByLabel('Birth date of the patient').fill('1961-02-14');
    await press(shop, 'Open it');
    // Says what stands there instead, if it ever fails.
    await expect(shop.getByRole('main'), asked.join(' ')).toContainText('Not here now?', { timeout: 20_000 }).catch((e: Error) => { throw new Error(`${asked.join(' ')}\n${e.message}`); });
    await press(shop, 'Make it ready');
    await shop.getByLabel(/^Invental/).fill('28');
    await shop.getByLabel('Pharmacy and town').fill('Corner Pharmacy, Soweto');
    await shop.getByLabel('Phone for the patient').fill('011 555 0100');
    await shop.getByLabel('Your name').fill('Palesa Mokoena');
    await shop.getByLabel('Your number at the Pharmacy Council').fill('P 12345');
    await shop.getByRole('checkbox', { name: /^I have checked that this prescription is real/ }).check();
    await press(shop, 'It is ready');
    await expect(shop.getByText(/^The doctor wrote that the next one is due/)).toBeVisible();
    await shop.getByLabel(/^Remark/).fill('She travels tomorrow');
    await looksRight(shop, 'repeat-ready');
    await press(shop, 'It is ready');
    await expect(done(shop)).toContainText('Ready for the patient');
    await press(shop, 'Somebody brings it');
    await shop.getByLabel(/^Who brings it/).fill('Sipho Ndaba');
    await press(shop, 'Somebody of the pharmacy');
    await shop.getByRole('checkbox', { name: /^In the parcel/ }).check();
    await press(shop, 'It goes now');
    await expect(done(shop)).toContainText('On the way');
    await looksRight(shop, 'repeat-pharmacy');
    // On the paper for the outside stands no name.
    await shop.emulateMedia({ media: 'print' });
    await expect(shop.locator('#drop-label')).toBeVisible();
    await expect(shop.getByRole('heading', { name: 'Grace Mabena' })).toBeHidden();
    await shop.emulateMedia({ media: null });
    const label = (await shop.locator('#drop-label').getByText(/^[A-Z2-9]{5}-[A-Z2-9]{5}$/).textContent())!.trim();

    // Only the patient has the six numbers, and names who may take it.
    await again(home);
    await expect(home.getByRole('heading', { name: 'Sipho Ndaba brings it to you' })).toBeVisible();
    const six = (await home.getByText(/^\d{3} \d{3}$/).textContent())!.replace(' ', '');
    await press(home, 'Somebody else takes it');
    await home.getByLabel('Who may take it for you?').fill('Lindiwe Mabena');
    await press(home, 'Yes, this person may');
    await expect(home.getByText('Lindiwe Mabena may take it for you too.')).toBeVisible();
    await looksRight(home, 'repeat-code');

    // At the door.
    const sipho = await someone(browser);
    await sipho.goto(`/drop/${label.replace('-', '')}`);
    await expect(sipho.getByLabel('Code on the outside')).toHaveValue(label);
    await looksRight(sipho, 'repeat-open');
    await press(sipho, 'Open it');
    await press(sipho, 'Lindiwe Mabena');
    await sipho.getByLabel(/^Six numbers/).fill(six === '111111' ? '222222' : '111111');
    await sipho.getByRole('checkbox', { name: /^This person is older than 14/ }).check();
    await press(sipho, 'I hand it over');
    await expect(sipho.getByText(/^This is not the code/)).toBeVisible();
    await expect(sipho.getByText('Grace')).toHaveCount(0);
    await sipho.getByLabel(/^Six numbers/).fill(six);
    await looksRight(sipho, 'repeat-door');
    await press(sipho, 'I hand it over');
    await expect(sipho.getByRole('heading', { name: 'It is handed over' })).toBeVisible();
    await again(home);
    await expect(home.getByText('Lindiwe Mabena took it for you.')).toBeVisible();
    await menu(doctor, 'Repeats');
    await press(doctor, 'All of the last 30 days');
    await expect(doctor.getByText(/Lindiwe Mabena/).filter({ visible: true }).first()).toBeVisible();
});
