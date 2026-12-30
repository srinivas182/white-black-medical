import { execFileSync } from 'node:child_process';
import { expect, test } from '@playwright/test';
import { done, looksRight, number, setUpSecondStep, signIn, someone } from './people';

test.beforeAll(() => { execFileSync('php', ['artisan', 'demo:own-starts', '--others'], { timeout: 60_000 }); });

test('a doctor begins alone, practises, sends the numbers, and HQ opens the practice', async ({ page, browser }) => {
    test.setTimeout(300_000);
    const [doctor, boss] = [number(), number()];
    const practice = `Khanya ${doctor.slice(4)}`;
    await page.goto('/join');
    await page.getByRole('button', { name: /GP|doctor/i }).first().click();
    await expect(page.getByText('You can begin today')).toBeVisible();
    await looksRight(page, 'own-join');
    await page.getByLabel('Name of the practice or centre').fill(practice);
    await page.getByLabel('Town or suburb').fill('Soweto');
    await page.getByLabel('Your name').fill('Dr Khanya Mbeki');
    await page.getByLabel('Your phone number').fill(doctor);
    await page.getByRole('button', { name: 'Send my request' }).click();
    await expect(page.getByRole('heading', { name: 'You can begin now' })).toBeVisible();

    await signIn(page, doctor);
    await page.getByRole('button', { name: 'Begin now' }).click();
    await setUpSecondStep(page);
    await page.getByRole('button', { name: 'Go on with your set-up' }).or(page.getByRole('button', { name: 'Begin now' })).click();
    await expect(page.getByRole('heading', { name: 'Your prices', exact: true }).first()).toBeVisible();
    await looksRight(page, 'own-begin');

    // Only the set-up is open.
    await page.goto('/centre/patients');
    await expect(page.getByText('This opens after our check')).toBeVisible();
    await page.goto('/centre/prices');
    await expect(page.getByText('You are setting up')).toBeVisible();
    await page.goto('/centre/begin');
    await page.getByRole('button', { name: 'Go and practise: Practise one visit' }).click();
    await expect(page.getByText('Practice. Nobody here is real')).toBeVisible();
    await page.getByRole('button', { name: 'Leave practice' }).click();
    await expect(done(page)).toContainText('Real patients come after our check');

    await page.getByRole('button', { name: 'Send my numbers' }).click();
    await expect(page.getByText('Type your number at the council, as it stands on your card.')).toBeVisible();
    await page.getByLabel('Your number at the council').fill('DEMO 0123456');
    await page.getByLabel('Practice number').fill('0141234');
    await page.getByLabel('These are my own numbers').check();
    await page.getByRole('button', { name: 'Send my numbers' }).click();
    await expect(done(page)).toContainText('A person of our team looks them up');
    await looksRight(page, 'own-sent');

    execFileSync('php', ['artisan', 'hq:add', boss, 'Naledi Mokoena', 'hq-super-admin']);
    const hq = await someone(browser);
    await signIn(hq, boss);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(hq);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await hq.goto('/hq/own-starts');
    await expect(hq.getByRole('heading', { name: 'How far they come' })).toBeVisible();
    await looksRight(hq, 'own-hq');
    await hq.getByRole('button', { name: `Open the request of ${practice}` }).filter({ visible: true }).first().click();
    for (const name of [/^Practice number is right/, /^Registered at the council/, /^It is really this person/, /^Agreement is signed/]) { await hq.getByRole('checkbox', { name }).click(); await expect(hq.getByRole('checkbox', { name })).toHaveAttribute('aria-checked', 'true'); }
    const here = hq.getByRole('checkbox', { name: /here/i });
    if (await here.count()) await here.first().check();
    await hq.getByRole('button', { name: 'Yes, open the centre' }).click();
    await expect(done(hq)).toContainText('is open');

    await page.goto('/centre/begin');
    await expect(page.getByRole('heading', { name: 'Register the first patient', exact: true }).first()).toBeVisible();
    await page.getByRole('button', { name: 'Yes, we stay' }).click();
    await expect(page.getByText('Read the price first, then tick the box.')).toBeVisible();
    await looksRight(page, 'own-free');
    await page.getByLabel('I have read the price').check();
    await page.getByRole('button', { name: 'Yes, we stay' }).click();
    await expect(done(page)).toContainText('The first invoice is for');
});
