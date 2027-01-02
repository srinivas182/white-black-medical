import { expect, test } from '@playwright/test';
import { done, Guide, menu, number, press, stamp, tidy } from './guide';

test('1. a hospital finds us and joins', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 1, title: 'A hospital finds us and joins', goal: 'From the first look at the website to an open hospital.',
        people: [['Visitor', 'no sign-in'], ['Sales at HQ', '04'], ['Onboarding at HQ', '05'], ['Owner of the new hospital', 'any phone number that is not in the list, for example 082 555 0090']],
        say: 'You see the price before you talk to anybody. You ask to join in two minutes, and you can begin to set up while we check your practice number.',
        ask: ['Was anything missing on the website before you would ask to join?', 'Is the price easy to understand?'],
    });
    const name = `New Hospital ${stamp()}`;
    const bad = `Quick Clinic ${stamp()}`;
    // Another pair of numbers each time: a number whose request still waits cannot ask twice.
    const first = 86 + 2 * (Math.floor(Date.now() / 60_000) % 7);
    const [mine, other] = [String(first), String(first + 1)];
    const checks = [/^Practice number is right/, /^It is really this person/, /^Agreement is signed/];
    await g.fresh('hospital');
    await tidy(g);
    const visitor = await g.page();

    await g.step(visitor, { who: 'Visitor', title: 'Look at the website', do: ['Open **blackandwhitemedical.com**.', 'Read down to the prices.'], see: 'What we do, for whom, and what it costs. No sign-in is needed.' }, async () => {
        await visitor.goto('/');
        await expect(visitor.getByRole('heading', { level: 1 })).toBeVisible();
    });
    await g.step(visitor, { who: 'Visitor', title: 'The page for your own kind of place', do: ['At the top tap **Who it is for**, then **For hospitals**. On a phone it stands behind the three lines.', 'Read what gets easier.'], see: 'The trouble of today beside the answer, and a day with it, hour by hour.', also: ['**Prices**, **Switch to us**, **Safety** and **News** have a page of their own too.'] }, async () => {
        for (const path of ['/prices', '/switch', '/safety', '/news', '/agents', '/for/hospitals']) {
            await visitor.goto(path);
            await expect(visitor.getByRole('heading', { level: 1 })).toBeVisible();
        }
    });
    await g.step(visitor, { who: 'Visitor', title: 'Count the price of a hospital', do: ['Go back to the first page. At the prices tap **Hospital**.', 'Tap **More** to add beds.'], see: 'The sum changes at once. The list shows what is in the package.', look: visitor.getByTestId('total') }, async () => {
        await visitor.goto('/');
        await visitor.getByRole('radio', { name: 'Hospital' }).click();
        const before = await visitor.getByTestId('total').innerText();
        await visitor.getByRole('button', { name: 'More', exact: true }).click();
        await expect(visitor.getByTestId('total')).not.toHaveText(before);
    });
    await g.step(visitor, { who: 'Visitor', title: 'Ask a question', do: ['Scroll down to the questions.', 'Tap **Do my patients pay for it?**'], see: 'The answer opens: patients use it free.', look: visitor.getByText('No. Patients use it free.') }, async () => {
        await visitor.getByText('Do my patients pay for it?').click();
        await expect(visitor.getByText('No. Patients use it free.')).toBeVisible();
    });
    await g.step(visitor, { who: 'Visitor', title: 'Ask me on the website', do: ['Tap **Ask me** in the corner and type **can I bring my patients over**.', 'Tap **What do I pay?**, choose **A hospital** and type **40** beds.'], see: 'An answer at once, and the price for exactly this place.', also: ['Type a question that nobody can answer. Then it offers a call.'] }, async () => {
        await press(visitor, 'Ask me');
        const box = visitor.getByRole('dialog', { name: 'Ask me' });
        await box.getByLabel('Type your question').fill('can I bring my patients over');
        await expect(box.getByRole('button', { name: 'What do I pay?' })).toBeVisible();
        await box.getByRole('button', { name: 'What do I pay?' }).click();
        await box.getByRole('button', { name: 'A hospital', exact: true }).click();
        await box.getByLabel('How many beds do you have?').fill('40');
        await expect(box.getByTestId('ask-total')).toContainText('a month');
    });
    await visitor.getByRole('dialog', { name: 'Ask me' }).getByRole('button', { name: 'Close' }).click();
    await g.step(visitor, { who: 'Visitor', title: 'Send the form empty', do: ['Tap **Begin with this** at the prices.', 'Tap **Send my request** without typing anything.'], see: 'The page says what is missing. Nothing is sent.' }, async () => {
        await visitor.getByRole('link', { name: 'Begin with this' }).click();
        await expect(visitor.getByRole('button', { name: 'Hospital', exact: true })).toHaveAttribute('aria-pressed', 'true');
        await press(visitor, 'Send my request');
        await expect(visitor.getByRole('alert').filter({ hasText: /\S/ }).first()).toBeVisible();
    });
    const fill = async (centre: string, phone: string, kind: string) => {
        await visitor.getByRole('button', { name: kind, exact: true }).click();
        await visitor.getByLabel('Name of the practice or centre').fill(centre);
        await visitor.getByLabel('Town or suburb').fill('Soweto');
        await visitor.getByLabel('Practice number').fill('014 1234');
        await visitor.getByLabel('Your name').fill('Dr Khanya Mbeki');
        await visitor.getByLabel('Your phone number').fill(phone);
    };
    await g.step(visitor, { who: 'Visitor', title: 'Ask to join', do: ['Type a name for your hospital, the town, a practice number, your name and your phone number.', 'Tap **Send my request**.'], see: '**We have your request.**', also: ['Write down the phone number. It will be the owner.'] }, async () => {
        await fill(name, number(mine), 'Hospital');
        await press(visitor, 'Send my request');
        await expect(visitor.getByRole('heading', { name: 'We have your request' })).toBeVisible();
    });
    await visitor.goto('/join');
    await fill(bad, number(other), 'Medical centre');
    await press(visitor, 'Send my request');
    await expect(visitor.getByRole('heading', { name: 'We have your request' })).toBeVisible();

    const hq = await g.as('04', /^HQ/);
    await g.step(hq, { who: 'Sales at HQ', title: 'Find the request', do: ['Sign in as Sales and choose **HQ**.', 'Open **Requests**, then tap **Show all**.'], see: 'Your hospital stands in the list with its town and package.' }, async () => {
        await menu(hq, 'Requests');
        await press(hq, 'Show all');
        await expect(hq.getByRole('button', { name: `Open the request of ${name}` }).filter({ visible: true })).toBeVisible();
    });
    await g.step(hq, { who: 'Sales at HQ', title: 'Do the checks', do: ['Open the request of your hospital.', 'Tick the three checks: practice number, person, agreement.'], see: 'The ticks are saved. Sales has no button to open the hospital: **another person decides.**', look: hq.getByRole('heading', { name: 'Who decides?' }) }, async () => {
        await hq.getByRole('button', { name: `Open the request of ${name}` }).filter({ visible: true }).click();
        for (const check of checks) {
            await hq.getByRole('checkbox', { name: check }).click();
            await expect(hq.getByRole('checkbox', { name: check })).toBeChecked();
        }
        await expect(hq.getByRole('button', { name: 'Yes, open the centre' })).toHaveCount(0);
    });
    const boss = await g.as('05', /^HQ/);
    await g.step(boss, { who: 'Onboarding at HQ', title: 'Say yes', do: ['Sign in as Onboarding, choose **HQ**, open **Requests** and your hospital.', 'Tap **Yes, open the centre**.'], see: '**Your hospital is open.** The owner gets a message and has 7 days to sign in.' }, async () => {
        await menu(boss, 'Requests');
        await press(boss, 'Show all');
        await boss.getByRole('button', { name: `Open the request of ${name}` }).filter({ visible: true }).click();
        await press(boss, 'Yes, open the centre');
        await expect(done(boss)).toContainText(`${name} is open`);
    });
    await g.step(boss, { who: 'Onboarding at HQ', title: 'Say no to another one', do: ['Ask to join a second time with another phone number and another name.', 'At HQ open that request and tap **Say no**.', 'Type the reason and tap **Send this no**.'], see: '**You said no.** The person reads the reason after signing in.' }, async () => {
        await press(boss, 'All requests');
        await press(boss, 'Show all');
        await boss.getByRole('button', { name: `Open the request of ${bad}` }).filter({ visible: true }).click();
        await press(boss, 'Say no');
        await boss.getByLabel('Reason').fill('The practice number is not in the register.');
        await press(boss, 'Send this no');
        await expect(done(boss)).toContainText('You said no');
    });
    const refused = await g.as(other);
    await g.step(refused, { who: 'The person who got a no', title: 'Read the reason', do: ['Sign in with the second phone number.'], see: 'The reason, in plain words, and the button **Ask again**.' }, async () => {
        await expect(refused.getByText('The practice number is not in the register.').first()).toBeVisible();
    });
    const owner = await g.as(mine);
    await g.step(owner, { who: 'Owner of the new hospital', title: 'Come in for the first time', do: ['Sign in with the phone number of the owner.', 'Tap the name of your hospital.'], see: '**The way to your first patient:** a list of steps shows the way to the first patient.' }, async () => {
        await g.open(owner, name);
        await expect(owner.getByRole('heading', { name: 'The way to your first patient' })).toBeVisible();
    });
    g.end();
});
