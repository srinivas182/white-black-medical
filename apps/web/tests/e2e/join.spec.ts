import { execFileSync } from 'node:child_process';
import { randomInt } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { fits } from './checks';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

test('a practice asks to join, HQ checks and says yes to one and no to the other', async ({ browser }) => {
    test.setTimeout(150_000);
    const [hqPhone, good, bad] = [number(), number(), number()];
    const centre = `Khanya Practice ${randomInt(10_000, 99_999)}`;
    const other = `Quick Clinic ${randomInt(10_000, 99_999)}`;
    execFileSync('php', ['artisan', 'hq:add', hqPhone, 'Lindiwe Maseko']);

    const visitor = await someone(browser);
    for (const [name, phone] of [[centre, good], [other, bad]] as const) {
        await visitor.goto('/join');
        await visitor.getByRole('button', { name: 'Send my request' }).click();
        await expect(visitor.getByRole('alert').filter({ hasText: 'Choose what you are' })).toBeVisible();
        await visitor.getByRole('button', { name: 'Medical centre' }).click();
        await visitor.getByLabel('Name of the practice or centre').fill(name);
        await visitor.getByLabel('Town or suburb').fill('Soweto');
        await visitor.getByLabel('Practice number').fill('014 1234');
        await visitor.getByLabel('Your name').fill('Dr Khanya Mbeki');
        await visitor.getByLabel('Your phone number').fill(phone);
        if (name === centre) await looksRight(visitor, 'join');
        await visitor.getByRole('button', { name: 'Send my request' }).click();
        await expect(visitor.getByRole('heading', { name: 'We have your request' })).toBeVisible();
    }
    await looksRight(visitor, 'join-sent');

    const hq = await someone(browser);
    await signIn(hq, hqPhone);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await setUpSecondStep(hq);
    await hq.getByRole('button', { name: /^HQ/ }).click();
    await menu(hq, 'Requests');
    await hq.getByRole('button', { name: 'Show all' }).click();
    await expect(hq.getByRole('heading', { name: 'All requests' })).toBeVisible();
    await looksRight(hq, 'hq-requests');
    await hq.getByRole('button', { name: `Open the request of ${centre}` }).filter({ visible: true }).click();
    await expect(hq.getByRole('button', { name: '3 checks to do' })).toBeDisabled();
    for (const check of [/^Practice number is right/, /^It is really this person/, /^Agreement is signed/]) {
        await hq.getByRole('checkbox', { name: check }).click();
        await expect(hq.getByRole('checkbox', { name: check })).toBeChecked();
    }
    await looksRight(hq, 'hq-request');
    await hq.getByRole('button', { name: 'Yes, open the centre' }).click();
    await expect(done(hq)).toContainText(`${centre} is open`);
    await expect(hq.getByText('Sign in with this phone number within 7 days')).toBeVisible();
    await hq.getByRole('button', { name: 'Larger text' }).click();
    await fits(hq);

    await hq.getByRole('button', { name: 'All requests' }).click();
    await hq.getByRole('button', { name: 'Show all' }).click();
    await hq.getByRole('button', { name: `Open the request of ${other}` }).filter({ visible: true }).click();
    await hq.getByRole('button', { name: 'Say no' }).click();
    await hq.getByLabel('Reason').fill('The practice number is not in the register.');
    await hq.getByRole('button', { name: 'Send this no' }).click();
    await expect(done(hq)).toContainText('You said no');

    const refused = await someone(browser);
    await signIn(refused, bad);
    await expect(refused.getByText('The practice number is not in the register.')).toBeVisible();
    await looksRight(refused, 'join-refused');

    const owner = await someone(browser);
    await signIn(owner, good);
    await owner.getByRole('button', { name: centre }).click();
    await setUpSecondStep(owner);
    await owner.getByRole('button', { name: centre }).click();
    await expect(owner.getByRole('heading', { name: 'Set up your centre' })).toBeVisible();
    await looksRight(owner, 'centre-setup');
    await owner.getByRole('button', { name: 'Add your address for bills' }).click();
    await owner.getByLabel('Address of the centre').fill('4 Vilakazi Street\nSoweto');
    await owner.getByRole('button', { name: 'Save' }).click();
    await expect(done(owner)).toContainText('Saved');
    await menu(owner, 'My day');
    await expect(owner.getByText('Add your address for bills, done')).toBeVisible();
    await Promise.all([visitor, hq, refused, owner].map((p) => p.context().close()));
});
