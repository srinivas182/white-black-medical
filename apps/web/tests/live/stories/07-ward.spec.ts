import { expect, test, type Page } from '@playwright/test';
import { birth, done, Guide, menu, press } from './guide';

test('7. an emergency, and days on the ward', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 7, title: 'An emergency, and days on the ward', goal: 'Ambulance, first hour, a bed, tasks by the hour, the round, medicines and the wishes of the patient.',
        people: [['Ward manager', '44'], ['Owner of the hospital', '40'], ['Control room of the ambulances', '81'], ['Ambulance crew', '82'], ['Emergency doctor', '46'], ['Bed manager', '42'], ['Ward nurse', '43'], ['Ward doctor', '45'], ['Hospital pharmacist', '51'], ['Kitchen and porter', '54'], ['Patient (Maria van Zyl)', '74']],
        say: 'From the ambulance to the bed everybody sees the same patient. A nurse sees what is late, the doctor gets a clear call, and a medicine that does not fit an allergy is stopped.',
        ask: ['How do you find a free bed at night?', 'How does a nurse call a doctor today, and what gets lost?'],
    });
    const place = await g.fresh('hospital');
    const boss = await g.as('40', place);
    const beds = async (page: Page, part: string) => { await menu(page, 'Beds'); await press(page, part); };

    await g.step(boss, { who: 'Owner', title: 'Ask for an ambulance', do: ['Open **Ambulances** and tap **Ask for an ambulance**.', 'Type the town, where the patient goes, **Advanced life support**, **Oxygen**, the name **Thabiso Khoza** and what the crew has to know.', 'Tap **Send the request**. Read the line about danger, tick it, and send again.'], see: '**The request has gone out.** The name is hidden until a service says yes.' }, async () => {
        await menu(boss, 'Ambulances');
        await press(boss, 'Ask for an ambulance');
        await boss.getByLabel(/^Area or town where the patient goes/).fill('Johannesburg');
        await boss.getByLabel(/^Where does the patient go/).fill('Big Demo Hospital, 100 Example Road, emergency door');
        await boss.getByRole('button', { name: /^Advanced life support/ }).click();
        await boss.getByRole('checkbox', { name: 'Oxygen' }).click();
        await boss.getByRole('textbox', { name: /^Patient/ }).fill('Thabiso Khoza');
        await boss.getByLabel(/^What does the crew have to know/).fill('Made-up example: fell from a ladder, his leg hurts.');
        await press(boss, 'Send the request');
        await expect(boss.getByText('Read this, and tick it.')).toBeVisible();
        await boss.getByRole('checkbox', { name: /^Nobody is in danger now/ }).click();
        await press(boss, 'Send the request');
        await expect(done(boss)).toContainText('The request has gone out');
    });
    const room = await g.as('81', /Your ambulance service/);
    let trip = '';
    await g.step(room, { who: 'Control room', title: 'Say yes', do: ['Sign in as the control room and open **Your ambulance service**.', 'Open the newest request, type **14** minutes and tap **Yes, we come**.'], see: '**It is yours.** Only now the name of the patient stands there.' }, async () => {
        await expect(room.getByText('Thabiso')).toBeHidden();
        const answer = room.getByRole('button', { name: /^Answer number \d+/ }).last();
        trip = /\d+/.exec((await answer.getAttribute('aria-label')) ?? (await answer.innerText()))?.[0] ?? '18';
        await answer.click();
        await room.getByLabel(/^In how many minutes/).fill('14');
        await press(room, 'Yes, we come');
        await expect(done(room)).toContainText('It is yours');
    });
    const car = await g.as('82', /Your ambulance service/, true);
    await g.step(car, { who: 'Ambulance crew', title: 'Drive and hand over', do: ['Open the trip and tap each step: **We are on the way**, **We are at the door**, **We leave with the patient**, **We have arrived**.', 'Type who has taken over and tap **Handed over**.'], see: 'The trip **is closed now**. Open it again: nothing about the patient stands there any more.' }, async () => {
        await car.getByRole('button', { name: new RegExp(`^Open number ${trip}`) }).first().click();
        for (const step of ['We are on the way', 'We are at the door', 'We leave with the patient', 'We have arrived']) await car.getByRole('button', { name: step }).click();
        await car.getByLabel(/^Who has taken over/).fill('Dr Made Up');
        await car.getByLabel(/^Work/).fill('Doctor');
        await press(car, 'Handed over');
        await expect(done(car)).toContainText('is closed now');
    });

    const first = await g.as('46', place);
    await g.step(first, { who: 'Emergency doctor', title: 'Somebody without a name', do: ['Open **First hour** and tap **Somebody has come**.', 'Write why, tap **By car**, then **Start the clock**.'], see: '**The clock runs** for an **Unknown person**. Care begins before the paperwork, and nobody asks for money.' }, async () => {
        await menu(first, 'First hour');
        await press(first, 'Somebody has come');
        await first.getByLabel(/^Why does the person come/).fill('Made-up example: found in the street, does not answer');
        await press(first, 'By car');
        await press(first, 'Start the clock');
        await expect(done(first)).toContainText('The clock runs');
    });
    await g.step(first, { who: 'Emergency doctor', title: 'Open a set, and measure', do: ['Tap **Open the set Example: a fall or an accident**.', 'At **All numbers** tap **Measure**, type pulse **95** and save. Tap **Done** at **Keep warm**.'], see: 'Each line has a time and a name. What is late turns red.' }, async () => {
        await press(first, 'Open the set Example: a fall or an accident');
        await expect(done(first)).toContainText('The set is open');
        await first.getByRole('button', { name: /^Measure: All numbers/ }).click();
        await first.getByRole('textbox', { name: /^Pulse/ }).fill('95');
        await press(first, 'Save the numbers');
        await expect(done(first)).toContainText('The numbers stand in the list');
        await press(first, 'Done: Keep warm');
    });
    await g.step(first, { who: 'Emergency doctor', title: 'Hand over', do: ['Tap **Hand over** and fill in the five lines. Leave one out first.', 'Choose **To another place**, type **Ward A** and tap **Ask a colleague to take over**.'], see: 'With a line missing: **Fill this in. If nobody knows it, write that.** Then: **It waits for a colleague.**' }, async () => {
        await press(first, 'Hand over');
        await first.getByLabel(/^Who and why/).fill('Unknown man, about 60, fell off a ladder');
        await first.getByLabel(/^What happened until now/).fill('Came by car, one set is open');
        await first.getByLabel(/^How the person is now/).fill('Awake, talks, pulse 95');
        await first.getByLabel(/^What waits/).fill('Pictures of the left hip');
        await press(first, 'To another place');
        await first.getByLabel(/^To which place/).fill('Ward A');
        await press(first, 'Ask a colleague to take over');
        await expect(first.getByText('Fill this in. If nobody knows it, write that.')).toBeVisible();
        await first.getByLabel(/^What was given/).fill('Nothing');
        await press(first, 'Ask a colleague to take over');
        await expect(done(first)).toContainText('It waits for a colleague');
    });

    const manager = await g.as('42', place);
    await g.step(manager, { who: 'Bed manager', title: 'The board of the beds', do: ['Open **Beds**.'], see: 'Free, in use, to clean, closed. No names, because others can see the screen. **Show names** shows them for a moment.' }, async () => {
        await menu(manager, 'Beds');
        await expect(manager.getByRole('button', { name: /^Bed \w+: free$/ }).first()).toBeVisible();
    });
    await g.step(manager, { who: 'Bed manager', title: 'Give a bed', do: ['At somebody who waits tap **Give a bed**.', 'Choose a free bed under **Fits** and tap **Give**.'], see: 'The patient has a bed. The ward sees it at once.' }, async () => {
        await manager.getByRole('button', { name: /^Give a bed: stay/ }).first().click();
        await manager.getByRole('region', { name: 'Fits', exact: true }).getByRole('button').first().click();
        await manager.getByRole('button', { name: /^Give (Ward|Mothers|Child)/ }).first().click();
        await expect(done(manager)).toBeVisible();
    });

    const nurse = await g.as('43', place);
    await g.step(nurse, { who: 'Ward nurse', title: 'Tasks by the hour', do: ['Open **Beds**, then **Tasks by the hour**.', 'Tap **Done** at the first task. At the next one tap **Not now**, write why, choose **In 2 hours**, tap **Move it**.'], see: '**Moved**, with your reason. Nothing disappears without a word.' }, async () => {
        await beds(nurse, 'Tasks by the hour');
        await nurse.getByRole('button', { name: /^Done: / }).first().click();
        await expect(done(nurse)).toContainText('Done');
        await nurse.getByRole('button', { name: /^Not now: / }).first().click();
        await nurse.getByLabel(/^In your own words/).fill('Is at the X-ray');
        await press(nurse, 'In 2 hours');
        await press(nurse, 'Move it');
        await expect(done(nurse)).toContainText('Moved');
    });
    await g.step(nurse, { who: 'Ward nurse', title: 'Call a doctor', do: ['On top it says **Call a doctor for** a patient who gets worse. Tap **Call a doctor**.', 'The numbers stand there already. Choose **Dr Lindiwe Khumalo**, write **Please come and look**, tap **Call now**.'], see: '**The doctor is called.** The clock runs until somebody comes.' }, async () => {
        await nurse.locator('section.hero').getByRole('button', { name: 'Call a doctor' }).click();
        await nurse.getByRole('button', { name: /^Dr Lindiwe Khumalo/ }).first().click();
        await nurse.getByLabel(/^What do you need\?/).fill('Please come and look');
        await press(nurse, 'Call now');
        await expect(done(nurse)).toContainText('The doctor is called');
    });
    const doctor = await g.as('45', place);
    await g.step(doctor, { who: 'Ward doctor', title: 'Answer the call', do: ['Open **Beds**, then **Round and calls**.', 'Tap **I come to** at the first call.'], see: '**The ward knows that you come.**' }, async () => {
        await beds(doctor, 'Round and calls');
        await doctor.getByRole('button', { name: /^I come to/ }).first().click();
        await expect(done(doctor)).toContainText('The ward knows that you come');
    });
    await g.step(doctor, { who: 'Ward doctor', title: 'Order on the round', do: ['Tap **Go on with the round**, then **Order** and the set **first day on the ward**.', 'Tick **Weigh the patient**. Tap **Write a task** and type **Give 5 mg now**. Tap **Order with my name**.'], see: 'Refused: **this looks like a medicine.** Medicines have their own page with checks. Write **Walk with her to the window** instead.' }, async () => {
        await press(doctor, 'Go on with the round');
        await press(doctor, 'Order');
        await press(doctor, 'Made-up example: first day on the ward');
        await doctor.getByRole('checkbox', { name: /^Weigh the patient/ }).click();
        await press(doctor, 'Write a task');
        await doctor.locator('#own-0').fill('Give 5 mg now');
        await press(doctor, 'Order with my name');
        await expect(doctor.getByRole('alert').first()).toContainText('looks like a medicine');
        await doctor.locator('#own-0').fill('Walk with her to the window');
        await press(doctor, 'Order with my name');
        await expect(done(doctor)).toContainText('Ordered');
    });
    const pharmacist = await g.as('51', place);
    await g.step(pharmacist, { who: 'Hospital pharmacist', title: 'Medicine and allergy do not fit', do: ['Open **Beds**, then **Medicines**. On top: **the same word in medicine and allergy**.', 'Open that patient, tap **Ask about Samplofen**, **Ask to stop it**, write why, and tap **Send it to the doctor**.'], see: '**The doctor sees it.** The pharmacist asks, the doctor decides.' }, async () => {
        await beds(pharmacist, 'Medicines');
        await expect(pharmacist.getByRole('heading', { name: /the same word in medicine and allergy/ })).toBeVisible();
        const ask = pharmacist.getByRole('button', { name: 'Ask about Samplofen' });
        const open = pharmacist.getByRole('button', { name: /^Open the medicines of/ });
        await expect(open.first()).toBeVisible();
        for (let i = 0, n = await open.count(); i < n; i++) {
            await open.nth(i).click();
            await pharmacist.waitForURL(/stays/);
            await pharmacist.waitForLoadState('networkidle');
            if (await ask.count()) break;
            await beds(pharmacist, 'Medicines');
        }
        await ask.first().click();
        await press(pharmacist, 'Ask to stop it');
        await pharmacist.getByLabel('For the doctor').fill('The patient gets a rash from it');
        await press(pharmacist, 'Send it to the doctor');
        await expect(done(pharmacist)).toContainText('The doctor sees it');
    });
    await g.step(nurse, { who: 'Ward nurse', title: 'Give the medicines', do: ['Open **Beds**, then **Medicine round**.', 'Medicines that need two people wait for a second nurse. Tap **Everybody** to see all.'], see: 'What is given at which hour, what is late, and who has to look twice.' }, async () => {
        await beds(nurse, 'Medicine round');
        await expect(nurse.getByRole('heading', { name: 'By the hour' })).toBeVisible();
    });

    const patient = await g.as('74', undefined, true);
    await patient.goto('/me');
    await birth(patient, '1955-10-08');
    await g.step(patient, { who: 'Patient', title: 'My day in hospital', do: ['Sign in as Maria van Zyl with the birth date **8 October 1955**.', 'At **My hospital** tap the button, then **My day in hospital**. Tap **I have pain**.'], see: '**Press the bell now.** The app says clearly that it is not the bell.' }, async () => {
        await press(patient, /^My hospital: /);
        await press(patient, 'My day in hospital');
        await expect(patient.getByText('This is not the bell.')).toBeVisible();
        await press(patient, 'I have pain');
        await expect(patient.getByText('Press the bell now.')).toBeVisible();
        await press(patient, 'Back');
    });
    await g.step(patient, { who: 'Patient', title: 'Ask for water, and ask the doctor', do: ['Tap **Water**, write **With ice, please**, tap **Tell the ward**.', 'Type **Can my children visit on Sunday?** and tap **Ask the doctor**.'], see: '**The ward sees it now**, and **Your question is there.**' }, async () => {
        await press(patient, 'Water');
        await patient.getByLabel(/^Do you want to say more/).fill('With ice, please');
        await press(patient, 'Tell the ward');
        await expect(done(patient)).toContainText('The ward sees it now');
        await patient.getByLabel(/^Your question/).fill('Can my children visit on Sunday?');
        await press(patient, 'Ask the doctor');
        await expect(done(patient)).toContainText('Your question is there');
    });
    await g.step(nurse, { who: 'Ward nurse', title: 'See the wish', do: ['Open **Beds**, then **Wishes and questions**.', 'Tap **I come** at **Water**.'], see: '**The patient knows that you come.**' }, async () => {
        await beds(nurse, 'Wishes and questions');
        await nurse.getByRole('button', { name: /^I come: Water/ }).first().click();
        await expect(done(nurse)).toContainText('The patient knows that you come');
    });
    const porter = await g.as('54', place);
    await g.step(porter, { who: 'Porter', title: 'Take the right patient', do: ['Open **Jobs** and tap **I do it** at **Take a patient to the X-ray**.', 'Tap **We go now** at once. Then ask the name, tick the box, and tap it again.'], see: 'Without the question nobody goes: **Ask for the name and the birth date, and look at the band.**' }, async () => {
        await menu(porter, 'Jobs');
        await porter.getByRole('button', { name: /^I do it: Take a patient.*X-ray/ }).first().click();
        await expect(done(porter)).toContainText('It is yours');
        const mine = porter.getByRole('listitem', { name: /^Take a patient/ }).first();
        await mine.getByRole('button', { name: 'We go now' }).click();
        await expect(mine.getByText('Ask for the name and the birth date, and look at the band.', { exact: false })).toBeVisible();
        await mine.getByLabel('I asked for the name').check();
        await mine.getByRole('button', { name: 'We go now' }).click();
        await expect(done(porter)).toContainText('Now you can go');
    });
    const lead = await g.as('44', place);
    await g.step(lead, { who: 'Ward manager', title: 'Somebody is missing tonight', do: ['Open **Beds**, **The ward now**, **Show the next shifts**, and tap **Who can come** at a shift.', 'Tap **Says no** at **David Naidoo** and **Says yes** at **Anna Fourie**.'], see: '**Planned.** You ask, they decide, and nobody has to say why not.' }, async () => {
        await menu(lead, 'Beds');
        await press(lead, 'The ward now');
        await press(lead, /^Show the next shifts/);
        await press(lead, /^Who can come: /);
        await press(lead, 'Says no: David Naidoo');
        await expect(done(lead)).toContainText('Nobody has to say why');
        await press(lead, 'Says yes: Anna Fourie');
        await expect(done(lead)).toContainText('Planned');
    });
    g.end();
});
