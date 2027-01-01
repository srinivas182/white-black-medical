import { expect, test } from '@playwright/test';
import { done, Guide, inDays, menu, no, opened, press } from './guide';

test('2. the hospital makes it its own', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 2, title: 'The hospital makes it its own', goal: 'Logo, colours, wards, beds, rooms, prices and services from outside.',
        people: [['Owner of the new hospital', 'the phone number from story 1']],
        say: 'Your patients see your name and your colours, not ours. You set up wards and prices yourself, and the page tells you when something is wrong.',
        ask: ['Which wards do you have, and could you set them up alone?', 'Which services do you use today for SMS and card payments?'],
    });
    const { name, end } = await opened(g, 'Hospital');
    const me = await g.as(end, name);
    const who = 'Owner of the new hospital';

    await g.step(me, { who, title: 'Look at the steps', do: ['Sign in and open your hospital.', 'Tap **Open the guide** on **My day**.'], see: 'All steps to the first patient. Steps that you do later can be left out.' }, async () => {
        await press(me, 'Open the guide');
        await expect(me.getByRole('heading', { name: 'All steps' })).toBeVisible();
    });
    await g.step(me, { who, title: 'Address for bills', do: ['Open **Settings**, then **Address and discount limit**.', 'Type the address and tap **Save**.'], see: '**Saved.** The address stands on each bill and prescription.' }, async () => {
        await menu(me, 'Settings');
        await press(me, /^Address and discount limit/);
        await me.getByLabel('Address of the centre').fill('4 Vilakazi Street\nSoweto');
        await press(me, 'Save');
        await expect(done(me)).toContainText('Saved');
    });
    await g.step(me, { who, title: 'Your logo', do: ['Open **Settings**, then **Logo, name and colour**.', 'Choose a logo file: PNG or JPG.'], see: '**Your logo is there.** It also stands in the menu now.', also: ['Choose a Word or PDF file instead: the page says that this is not a picture it can use.'] }, async () => {
        await menu(me, 'Settings');
        await press(me, /^Logo, name and colour/);
        const file = me.getByLabel('Logo file');
        await file.setInputFiles({ name: 'logo.pdf', mimeType: 'application/pdf', buffer: Buffer.from('%PDF-1.4 no picture') });
        await expect(me.getByText('This file is not a picture we can use')).toBeVisible();
        await file.setInputFiles('resources/demo/sunrise.png');
        await expect(done(me)).toContainText('Your logo is there');
    });
    await g.step(me, { who, title: 'Your name and colour', do: ['Type the name that people see, and a short name for messages.', 'Try the light green **#38c08d** as your own colour.', 'Tap **Use the darker one**, then **Save my look**.'], see: 'The light colour is refused, because white words on it are hard to read. Then: **Your look is saved.**', look: me.getByTestId('look-preview') }, async () => {
        await me.getByLabel('Name that people see').fill('Khanya Hospital');
        await me.getByLabel(/^Name in messages/).fill('Khanya');
        await me.getByLabel(/^Or your own colour/).fill('#38c08d');
        await expect(me.getByText('White words on this colour are hard to read.')).toBeVisible();
        await press(me, 'Use the darker one');
        await press(me, 'Save my look');
        await expect(done(me)).toContainText('Your look is saved');
        await expect(me.getByTestId('look-preview')).toContainText('Khanya Hospital');
    });
    await g.step(me, { who, title: 'See it where others see it', do: ['On the same page tap **Television**, then **Bill**.'], see: 'The waiting room screen and a bill with your logo and colour.', look: me.getByTestId('look-preview') }, async () => {
        await press(me, 'Television');
        await press(me, 'Bill');
    });
    await g.step(me, { who, title: 'Your own words in messages', do: ['Open **Settings**, then **Own message texts**.', 'Change **Reminder** and save it.', 'Try a text with an illness, for example "your HIV test".'], see: 'A text with an illness is refused: others could read it on the phone. Your other text is saved.' }, async () => {
        await menu(me, 'Settings');
        await press(me, /^Own message texts/);
        await press(me, 'Change Bill with a link to pay');
        const box = me.getByLabel('Your words');
        await box.fill('Hello from {centre}. Your HIV test: bill {number} is {total}, open {open}. ');
        await press(me, 'Link to pay');
        await press(me, 'Save this text');
        await expect(me.getByText('"hiv" can tell others why the patient comes to you.')).toBeVisible();
        await box.fill('Hello from {centre}. Bill {number} is {total}, open {open}. Pay with one tap: ');
        await press(me, 'Link to pay');
        await press(me, 'Save this text');
        await expect(done(me)).toContainText('Your text is saved');
    });
    await g.step(me, { who, title: 'Add a ward', do: ['Open **Beds**, then **Wards and shifts**.', 'Tap **Add a ward**, type **Ward A**, tap **Save the ward**.', 'Type **1-8** at **Add beds** and tap **Add**.'], see: 'Ward A with 8 beds. Do the same for other wards, for example Children or Mothers.' }, async () => {
        await menu(me, 'Beds');
        await press(me, /^Wards and shifts|^Set up|^Add wards/);
        const more = me.getByRole('button', { name: 'Add a ward', exact: true });
        await expect(more.or(me.getByLabel('Name of the ward')).first()).toBeVisible();
        if (await more.isVisible()) await more.click();
        await me.getByLabel('Name of the ward').fill('Ward A');
        await press(me, 'Save the ward');
        await expect(done(me)).toContainText('The ward is there');
        await me.getByLabel('Add beds').first().fill('1-8');
        await press(me, 'Add beds to Ward A');
        await expect(done(me)).toContainText('8 beds are there');
    });
    await g.step(me, { who, title: 'Shifts', do: ['On the same page tap **Add a shift**.', 'Type **Day**, 07:00 to 19:00, tap **Save the shift**. Then **Night**, 19:00 to 07:00.'], see: 'Two shifts. They are the same for all wards.' }, async () => {
        for (const [n, a, b] of [['Day', '07:00', '19:00'], ['Night', '19:00', '07:00']] as const) {
            await press(me, 'Add a shift');
            await me.getByLabel('Name of the shift').fill(n);
            await me.getByLabel('Begins').fill(a);
            await me.getByLabel('Ends').fill(b);
            await press(me, 'Save the shift');
            await expect(me.getByText(n, { exact: false }).filter({ visible: true }).first()).toBeVisible();
            await expect(me.getByLabel('Name of the shift')).toHaveCount(0);
        }
    });
    await g.step(me, { who, title: 'Consulting rooms and hours', do: ['Open **Diary**, then **Hours and rooms**.', 'Type **Room 1** at **New room** and tap **Add**.'], see: 'The room is in the list. Only times inside the working hours can be booked.' }, async () => {
        await menu(me, 'Diary');
        await press(me, 'Hours and rooms');
        await me.getByLabel('New room').fill('Room 1');
        await press(me, 'Add');
        await expect(me.getByRole('button', { name: 'Take off Room 1' })).toBeVisible();
    });
    await g.step(me, { who, title: 'Prices', do: ['Open **Prices** and tap **Add my own**.', 'Type **Travel vaccine**, 15 minutes, tap **Add and set the price**.', 'Type **480** and tap **Save the price**.'], see: '**The price is saved.**', also: ['Type 2 minutes: refused, it needs 5 to 480.', 'Type 1,520 as price: the page asks you to write it clearly.'] }, async () => {
        await menu(me, 'Prices');
        await press(me, 'Add my own');
        await me.getByLabel('Name').fill('Travel vaccine');
        await me.getByLabel('Minutes').fill('2');
        await press(me, 'Add and set the price');
        await no(me, 'from 5 to 480');
        await me.getByLabel('Minutes').fill('15');
        await press(me, 'Add and set the price');
        await expect(done(me)).toContainText('Travel vaccine is added');
        await me.getByLabel('New price').fill('1,520');
        await press(me, 'Save the price');
        await no(me, '520,50');
        await me.getByLabel('New price').fill('480');
        await press(me, 'Save the price');
        await expect(done(me)).toContainText('The price is saved');
    });
    await g.step(me, { who, title: 'A new price from next month', do: ['Type **510** and a day in the next month at **From**.', 'Tap **Save the price**.'], see: 'Both prices stand there, the new one with the day when it starts.' }, async () => {
        await me.getByLabel('New price').fill('510');
        await me.getByLabel('From').fill(inDays(40));
        await press(me, 'Save the price');
        await expect(me.getByText('Starts')).toBeVisible();
    });
    await g.step(me, { who, title: 'Connect a service', do: ['Open **Integrations**.', 'At **SMS** tap **Connect**, choose **Test service**, type **right** and tap **Save**.', 'Tap **Test SMS**.'], see: '**The test is sent.** Never type real keys on the test system.', also: ['Type **wrong** instead: the test says what went wrong.'] }, async () => {
        await menu(me, 'Integrations');
        await press(me, 'Connect SMS');
        await press(me, 'Test service');
        await me.getByLabel(/Type anything/).fill('wrong');
        await press(me, 'Save');
        await expect(done(me)).toContainText('Test service is saved');
        await press(me, 'Test SMS');
        await no(me, 'did not work');
        await press(me, 'Change SMS');
        await me.getByLabel(/Type anything/).fill('right');
        await press(me, 'Save');
        await press(me, 'Test SMS');
        await expect(done(me)).toContainText('The test is sent');
    });
    await g.step(me, { who, title: 'Package and add-ons', do: ['Open **Settings**, then **Package and invoices**.'], see: 'What you have, what you can add, and the price of it.' }, async () => {
        await menu(me, 'Settings');
        await press(me, /^Package and invoices/);
        await expect(me.getByRole('heading', { level: 1 })).toContainText('Package');
    });
    g.end();
});
