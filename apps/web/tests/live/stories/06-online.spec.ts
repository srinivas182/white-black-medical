import { expect, test, type Page } from '@playwright/test';
import { birth, done, findFile, Guide, menu, press } from './guide';

const moves = (page: Page, name: RegExp) => expect.poll(() => page.getByLabel(name).evaluate((v) => (v as HTMLVideoElement).videoWidth > 0 && (v as HTMLVideoElement).currentTime > 0).catch(() => false), { timeout: 40_000 }).toBe(true);

test('6. care from home', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 6, title: 'Care from home', goal: 'A video visit with chat and photo, the health passport, and sharing it only with a yes.',
        people: [['Patient (Zanele Dube)', '71'], ['Owner who is also a doctor', '02'], ['A doctor outside', 'no sign-in']],
        say: 'The patient decides who reads the health passport, for how long, and stops it with one tap. A video visit works on a weak line too: first the picture goes, the voice stays.',
        ask: ['Which visits could be online for you?', 'How do you get the story of a patient from another practice today?'],
    });
    const centre = await g.fresh('centre');
    const doctor = await g.as('02', centre);
    await g.step(doctor, { who: 'Doctor', title: 'Say when you are online', do: ['Open **Online**, then **My hours**.', 'Tap **Add a time on Tuesday**, write **17:00** to **21:00**, tap **Save my online hours**.'], see: '**Your online hours are saved.**', also: ['Write an end before the start: the page says which day is wrong.'] }, async () => {
        await menu(doctor, 'Online');
        await press(doctor, 'My hours');
        await press(doctor, 'Add a time on Tuesday');
        const line = doctor.getByLabel(/^Tuesday, from, line/).last();
        await line.fill('17:00');
        await doctor.getByLabel(/^Tuesday, to, line/).last().fill('16:00');
        await press(doctor, 'Save my online hours');
        await expect(doctor.getByRole('alert').filter({ hasText: 'Tuesday' }).or(doctor.getByText(/Tuesday.*(before|after|end)/i)).first()).toBeVisible();
        await doctor.getByLabel(/^Tuesday, to, line/).last().fill('21:00');
        await press(doctor, 'Save my online hours');
        await expect(done(doctor)).toContainText('Your online hours are saved');
    });
    const home = await g.as('71', undefined, true);
    await home.goto('/me');
    await birth(home, '1991-04-17');
    await g.step(home, { who: 'Patient', title: 'Go to the online waiting room', do: ['Sign in as the patient, birth date **17 April 1991**.', 'Open **Visits** and the online visit of Zanele. Tap **Go to the online waiting room**.'], see: '**Read this first:** what online care can do, and when to call an ambulance.' }, async () => {
        await menu(home, 'Visits');
        const go = home.getByRole('button', { name: 'Go to the online waiting room' });
        const all = home.getByRole('button', { name: /^Open the visit of Zanele/ });
        await expect(all.first()).toBeVisible();
        for (let i = 0, n = await all.count(); i < n; i++) {
            await all.nth(i).click();
            await expect(home.getByRole('button', { name: 'All visits' })).toBeVisible();
            if (await go.isVisible()) break;
            await menu(home, 'Visits');
        }
        await go.click();
        await expect(home.getByRole('heading', { name: 'Read this first' })).toBeVisible();
    });
    await g.step(home, { who: 'Patient', title: 'Try the camera', do: ['Choose **Video** and tap **Try camera and microphone**. Allow it in the browser.'], see: 'Your own picture moves.' }, async () => {
        await press(home, /^Video/);
        await press(home, 'Try camera and microphone');
        await moves(home, /^Your own picture/);
    });
    await g.step(home, { who: 'Patient', title: 'Wait for the doctor', do: ['Write where you are now. Tick that you have read it.', 'Tap **Go to the waiting room**.'], see: '**You are in the waiting room.** The address helps when an ambulance is needed.' }, async () => {
        await home.getByLabel(/^Where are you now/).fill('12 Vilakazi Street, Soweto');
        await home.getByRole('checkbox', { name: /^I have read this/ }).check();
        await press(home, 'Go to the waiting room');
        await expect(home.getByRole('heading', { name: 'You are in the waiting room' })).toBeVisible();
    });
    await g.step(doctor, { who: 'Doctor', title: 'Let the patient in', do: ['Open **Online**: **Zanele Dube waits for you**.', 'Tap **Open the room**, then **Let Zanele in**. Both tap **Start the video**.'], see: 'Both see and hear each other. Use two phones, or a phone and a computer.' }, async () => {
        await menu(doctor, 'Online');
        await expect(doctor.getByRole('heading', { name: 'Zanele Dube waits for you' })).toBeVisible();
        await press(doctor, 'Open the room');
        await press(doctor, 'Let Zanele in');
        await press(doctor, 'Start the video');
        await home.getByRole('button', { name: 'Start the video' }).click();
        await moves(home, /^Picture of Dr Naledi Mokoena/);
        await moves(doctor, /^Picture of Zanele Dube/);
    });
    await g.step(home, { who: 'Patient', title: 'Write, and send a photo', do: ['Type **My arm itches since Monday.**', 'Choose a photo, look at it, and tap **Send**.'], see: 'The doctor sees words and photo at once.' }, async () => {
        await home.getByLabel('Your message').fill('My arm itches since Monday.');
        await home.getByLabel('Choose a photo').setInputFiles('resources/demo/sunrise.png');
        await expect(home.getByText('Good to see? Then send it.')).toBeVisible();
        await press(home, 'Send');
        await expect(doctor.getByText('My arm itches since Monday.')).toBeVisible({ timeout: 20_000 });
    });
    await g.step(home, { who: 'Patient', title: 'A weak line', do: ['Tap **Play a weak line**. This button is only on a test system.'], see: '**We turned the pictures off.** The voice goes on.' }, async () => {
        await press(home, 'Play a weak line');
        await expect(home.getByText('We turned the pictures off')).toBeVisible({ timeout: 40_000 });
        await press(home, 'Make the line good again');
    });
    await g.step(doctor, { who: 'Doctor', title: 'Finish the visit', do: ['Write the note beside the video: **Itching arm for four days**.', 'Tap **Finish the visit**, **Online was enough**, say how you know the person, and tap **Yes, finish**.'], see: '**The visit is finished.** The note waits for your signature.' }, async () => {
        await doctor.getByLabel('Why the person came').fill('Itching arm for four days');
        await expect(doctor.getByText(/^Kept as a draft/)).toBeVisible();
        await press(doctor, 'Finish the visit');
        await press(doctor, /^Online was enough/);
        await press(doctor, 'I know this person');
        await press(doctor, 'Yes, finish');
        await expect(done(doctor)).toContainText('The visit is finished');
    });

    await g.step(home, { who: 'Patient', title: 'Fill the health passport', do: ['Open **Passport**, tap **Add a medicine**: Metformin 500 mg, 1 in the morning.', 'Tap **Add an allergy**: Penicillin, red skin.'], see: 'Both stand in the passport. They belong to the patient, not to a centre.' }, async () => {
        await home.goto('/me');
        await menu(home, 'Passport');
        await press(home, 'Add a medicine');
        await home.getByLabel('Name on the box').fill('Metformin 500 mg');
        await home.getByLabel('How much, and when?').fill('1 in the morning');
        await press(home, 'Save this medicine');
        await expect(done(home)).toContainText('Written down');
        await press(home, 'Add an allergy');
        await home.getByLabel('What must you not get?').fill('Penicillin');
        await home.getByLabel('What happens then?').fill('Red skin');
        await press(home, 'Save this allergy');
        await expect(home.getByText('Red skin').first()).toBeVisible();
    });
    let code = '';
    await g.step(home, { who: 'Patient', title: 'Share it for one day', do: ['Tap **Share with a doctor**, then **Share my passport**.', 'Take out **Papers**, choose **1 day**, tap **Make the code**.'], see: 'A code. Who has no code sees nothing.', look: home.getByTestId('share-code') }, async () => {
        await press(home, 'Share with a doctor');
        await press(home, 'Share my passport');
        await home.getByRole('checkbox', { name: 'Papers' }).click();
        await press(home, '1 day');
        await press(home, 'Make the code');
        code = await home.getByTestId('share-code').innerText();
    });
    await g.step(doctor, { who: 'Doctor', title: 'Open the passport', do: ['Open the file of Zanele Dube and tap **Health passport**.', 'Type the code, tap **I looked at the ID**, then **Open the passport**.'], see: 'Medicines and allergies are there. It says **Not shared: Papers.**', also: ['Type a wrong code: **This code does not fit.**'] }, async () => {
        await findFile(doctor, 'Zanele Dube');
        await press(doctor, 'Health passport');
        await doctor.getByLabel('Code of the patient').fill('1111 2222');
        await press(doctor, /^I looked at the ID/);
        await press(doctor, 'Open the passport');
        await expect(doctor.getByText('This code does not fit.', { exact: false })).toBeVisible();
        await doctor.getByLabel('Code of the patient').fill(code);
        await press(doctor, /^I looked at the ID/);
        await press(doctor, 'Open the passport');
        await expect(done(doctor)).toContainText('The passport is open');
        await expect(doctor.getByText('Penicillin').first()).toBeVisible();
    });
    await g.step(home, { who: 'Patient', title: 'Stop it', do: ['Load the page of sharing again. It says who opened it.', 'Tap **Stop it now**.'], see: '**It is stopped.** At the next tap of the doctor the passport is closed.' }, async () => {
        await home.reload();
        await expect(home.getByText('Dr Naledi Mokoena opened it.', { exact: false }).first()).toBeVisible();
        await press(home, 'Stop it now');
        await expect(done(home)).toContainText('It is stopped');
        await doctor.reload();
        await expect(doctor.getByText('Closed. Only the patient can open it.', { exact: false })).toBeVisible();
    });
    await g.step(home, { who: 'Patient', title: 'Say yes or no to each use', do: ['Open **Privacy**. Answer the questions, for example **No** to news and offers.'], see: 'Each answer stands there and can be changed at any time. **To read** and **Sign out everywhere else** are here too.' }, async () => {
        await menu(home, 'Privacy');
        await home.getByRole('button', { name: 'No to News and offers' }).first().click();
        await expect(home.getByRole('button', { name: 'No to News and offers' }).first()).toHaveAttribute('aria-pressed', 'true');
    });
    await g.step(doctor, { who: 'Doctor', title: 'Ask a doctor elsewhere, without the name', do: ['Open the file of Sipho Khumalo, **Story and notes**, **Ask a doctor**, **Without the name**.', 'Write **Mr Khumalo has a red spot** and the name, number and phone of the other doctor. Tap **Send the question**.'], see: '**Take this out: the name "Khumalo".** Nothing was sent.' }, async () => {
        await findFile(doctor, 'Sipho Khumalo');
        await press(doctor, /^Story and notes/);
        await press(doctor, 'Ask a doctor');
        await press(doctor, /^Without the name/);
        await doctor.getByLabel('Question').fill('Mr Khumalo is a teacher and has a red spot on the arm.');
        await doctor.getByLabel('Name of the doctor').fill('Dr Zola Khoza');
        await doctor.getByLabel('Field', { exact: true }).fill('Skin');
        await doctor.getByLabel('Number at the HPCSA').fill('MP 0123456');
        await doctor.getByLabel('Mobile phone of the doctor').fill('082 555 9099');
        await press(doctor, /^I looked up the number/);
        await press(doctor, 'Send the question');
        await expect(doctor.getByText('Take this out: the name "Khumalo".')).toBeVisible();
    });
    await g.step(doctor, { who: 'Doctor', title: 'Send the question', do: ['Write **A teacher has a red spot on the arm for three weeks. What would you do first?**', 'Tick that you read it again and tap **Send the question**.'], see: '**The question is on its way.** The other doctor answers with a link and a code.' }, async () => {
        await doctor.getByLabel('Question').fill('A teacher has a red spot on the arm for three weeks. What would you do first?');
        await press(doctor, 'Send the question');
        await doctor.getByRole('checkbox', { name: /^I read it again/ }).check();
        await press(doctor, 'Send the question');
        await expect(done(doctor)).toContainText('The question is on its way');
    });
    g.end();
});
