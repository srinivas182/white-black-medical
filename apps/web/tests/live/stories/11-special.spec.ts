import { expect, test, type Page } from '@playwright/test';
import { birth, done, Guide, inDays, menu, no, press, robot } from './guide';

const first = (page: Page, name: RegExp) => page.getByRole('button', { name }).filter({ visible: true }).first().click();

test('11. everybody else who cares', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 11, title: 'Everybody else who cares', goal: 'Teeth, eyes, therapy, mothers, private talks, visits at home, emergencies, employers, the shelf, people and quality. Each with own screens, in the same program.',
        people: [['Dentist', '25'], ['Optometrist', '26'], ['Therapist', '27'], ['Midwife', '23'], ['Counsellor', '28'], ['Nurse', '22'], ['Community health worker', '29'], ['Sample collector', '31'], ['Paramedic', '24'], ['Owner who is also a doctor', '02'], ['Receptionist', '13'], ['Employer', '80'], ['Patient (Zanele Dube)', '71'], ['Call centre', '14'], ['Stock and dispensary', '18'], ['Human resources', '17'], ['Quality lead', '19'], ['Clinical associate', '21'], ['Practice manager', '12']],
        say: 'Every profession gets its own screens, and the patient still has one file. Private talks stay behind a lock that not even the owner can open.',
        ask: ['Which specialists work with you, or would you like to add?', 'Which of these would you show to a colleague first?'],
    });
    const centre = await g.fresh('centre');

    const dentist = await g.as('25', centre);
    await g.step(dentist, { who: 'Dentist', title: 'Write down a tooth', do: ['Open **Teeth** and **Johan Botha**.', 'Tap tooth **37** (lower left), **Decay**, **Biting side**, **Write it down**.'], see: '**Tooth 37 is written down.**' }, async () => {
        await menu(dentist, 'Teeth');
        await press(dentist, 'Open Johan Botha');
        const corner = dentist.getByRole('button', { name: /^Lower left/ });
        if (await corner.first().isVisible()) await corner.first().click();
        await first(dentist, /^Tooth 37,/);
        await press(dentist, 'Decay');
        await press(dentist, 'See: Biting side');
        await press(dentist, 'Write it down');
        await expect(done(dentist)).toContainText('Tooth 37 is written down');
    });
    await g.step(dentist, { who: 'Dentist', title: 'The wrong tooth', do: ['Tap **Done: Filling, tooth 26**. Type **16**, tick that you looked at the plan, tap **It is done**.', 'Then type **26** and tap it again.'], see: 'First: **The plan says 26.** Then: **It is done.**' }, async () => {
        await press(dentist, 'Done: Filling, tooth 26');
        await dentist.getByLabel('Type the number of the tooth you treated').fill('16');
        await dentist.getByLabel(/I looked at the plan/).check();
        await press(dentist, 'It is done');
        await no(dentist, 'The plan says 26');
        await dentist.getByLabel('Type the number of the tooth you treated').fill('26');
        await press(dentist, 'It is done');
        await expect(done(dentist)).toContainText('It is done');
    });
    const eyes = await g.as('26', centre);
    await g.step(eyes, { who: 'Optometrist', title: 'Glasses are ready', do: ['Open **Eyes** and **Johan Botha**. Tap **I measured them**, then **Ready to collect**.', 'It asks you to measure both lenses first. Tick it and tap again.'], see: '**Ready to collect.**' }, async () => {
        await menu(eyes, 'Eyes');
        await press(eyes, 'Open Johan Botha');
        await press(eyes, 'I measured them');
        await press(eyes, 'Ready to collect');
        await no(eyes, 'First measure both lenses');
        await eyes.getByLabel('I measured both lenses, and they fit').check();
        await press(eyes, 'Ready to collect');
        await expect(done(eyes)).toContainText('Ready to collect');
    });
    await g.step(eyes, { who: 'Optometrist', title: 'An eye test with a mistake', do: ['Open **Eyes**, **Ayesha Patel**, **New eye test**. Why: **Headache**.', 'Right eye: sphere **plus 2,5**. Left eye: sphere **minus 1,75**. Nose to pupil **31** for both. Tap **Save the test**.'], see: 'It asks: **One eye is plus and the other is minus.** Is this right? Change the right eye to minus and save.' }, async () => {
        await menu(eyes, 'Eyes');
        await press(eyes, 'Open Ayesha Patel');
        await press(eyes, 'New eye test');
        await eyes.getByLabel('Why does the patient come?').fill('Headache');
        for (const [eye, sign, size] of [['Right eye', 'plus', '2,5'], ['Left eye', 'minus', '1.75']] as const) {
            await eyes.getByLabel(`${eye}, Sphere`, { exact: true }).fill(size);
            await press(eyes, `${eye}, Sphere: ${sign}`);
            await eyes.getByLabel(`${eye}, Nose to pupil`).fill('31');
        }
        await press(eyes, 'Save the test');
        await expect(eyes.getByText(/One eye is plus and the other is minus/).first()).toBeVisible();
        await press(eyes, 'Right eye, Sphere: minus');
        await press(eyes, 'Save the test');
        await expect(done(eyes)).toContainText('The test is saved');
    });
    const therapy = await g.as('27', centre);
    await g.step(therapy, { who: 'Therapist', title: 'Pain at home', do: ['Open **Therapy** and **Lerato Khumalo**. She has written **pain 7** at home, and her exercises stopped.', 'Tap **I looked at it**, write what you did, tap **Open the exercises again**.'], see: '**The exercises are open again.**' }, async () => {
        await menu(therapy, 'Therapy');
        await press(therapy, 'Open Lerato Khumalo');
        await expect(therapy.getByRole('heading', { name: 'Pain 7 at home' })).toBeVisible();
        await press(therapy, 'I looked at it');
        await therapy.getByLabel('What did you do about it?').fill('Called her. Half as far for a week.');
        await press(therapy, 'Open the exercises again');
        await expect(done(therapy)).toContainText('The exercises are open again');
    });
    const midwife = await g.as('23', centre);
    await g.step(midwife, { who: 'Midwife', title: 'A baby needs a doctor today', do: ['Open **Mothers** and **Nandi Zulu**.', 'Tap **Something is done**, write who looks after the baby, tap **Take it off the list**.'], see: 'On top stood **a doctor has to look today**. Now: **Written down.**' }, async () => {
        await menu(midwife, 'Mothers');
        await press(midwife, 'Open Nandi Zulu');
        await expect(midwife.getByRole('heading', { name: /a doctor has to look today/ })).toBeVisible();
        await press(midwife, 'Something is done');
        await midwife.getByLabel(/What was done/).fill('Dr Mokoena has him now');
        await press(midwife, 'Take it off the list');
        await expect(done(midwife)).toContainText('Written down');
    });
    await g.step(midwife, { who: 'Midwife', title: 'Look at the mother', do: ['Tap **Look at Nandi, Day 3 to 6**. Tap **Fine** at each line and **Write it down**.'], see: '**Written down.** If one line is missing, it asks for it.' }, async () => {
        await press(midwife, 'Look at Nandi, Day 3 to 6');
        for (const b of await midwife.getByRole('button', { name: /: Fine$/ }).all()) await b.click();
        await press(midwife, 'Write it down');
        await expect(done(midwife)).toContainText('Written down');
    });
    const talk = await g.as('28', centre);
    await g.step(talk, { who: 'Counsellor', title: 'The extra lock', do: ['Open **Private talks** and **Palesa Mokoena**. A lock asks for a code.', 'Type **000000** first, then the code of the test, **123456**. Tap **Open the lock**.'], see: 'First: **The code is not right.** Then you see the notes. Nobody else can open them, also not the owner.' }, async () => {
        await menu(talk, 'Private talks');
        await press(talk, 'Open Palesa Mokoena');
        await talk.getByLabel('Code from the app').fill('000000');
        await press(talk, 'Open the lock');
        await no(talk, 'The code is not right');
        await talk.getByLabel('Code from the app').fill(robot);
        await press(talk, 'Open the lock');
        await expect(talk.getByRole('heading', { name: 'Notes', exact: true })).toBeVisible();
    });
    await g.step(talk, { who: 'Counsellor', title: 'Write, and lock again', do: ['Tap **Write down a talk**. Write a sentence, choose the day of the next contact, tap **Save behind the lock**.', 'Tap **Lock it now**.'], see: '**Locked.**' }, async () => {
        await press(talk, 'Write down a talk');
        await talk.getByLabel('What we talked about').fill('She slept two nights well.');
        await talk.getByLabel(/^Next contact/).fill(inDays(2));
        await press(talk, 'Save behind the lock');
        await expect(done(talk)).toContainText('Written down');
        await press(talk, 'Lock it now');
        await expect(done(talk)).toContainText('Locked');
    });
    const nurse = await g.as('22', centre);
    await g.step(nurse, { who: 'Nurse', title: 'A home needs the clinic', do: ['Open **Home visits**. Tap **Answer** at the home that needs the clinic.', 'Write what happens now and tap **Save the answer**.'], see: '**Written down.** The health worker at the door reads your answer.' }, async () => {
        await menu(nurse, 'Home visits');
        await first(nurse, /^Answer for/);
        await nurse.getByLabel(/What happens now/).fill('New tablets are ready, Sizwe brings them');
        await press(nurse, 'Save the answer');
        await expect(done(nurse)).toContainText('Written down');
    });
    await g.step(nurse, { who: 'Nurse', title: 'Something went wrong', do: ['Open **Patients** and the file of any patient. Tap **Something went wrong**.', 'Choose **Privacy**, **It happened, nobody was harmed**, write **A paper was given to another patient**, tap **Send the report**.'], see: '**Thank you for telling us.** The steps of the law stand there at once. Nobody is blamed.' }, async () => {
        await menu(nurse, 'Patients');
        await first(nurse, /^Open the file of/);
        await press(nurse, 'Something went wrong');
        await press(nurse, /^Privacy/);
        await press(nurse, 'It happened, nobody was harmed');
        await nurse.getByLabel('In your own words').fill('A paper was given to another patient.');
        await press(nurse, 'Send the report');
        await expect(done(nurse)).toContainText('Thank you for telling us');
    });
    const health = await g.as('29', centre, true);
    await g.step(health, { who: 'Community health worker', title: 'My round', do: ['Sign in on a phone and open **Home visits**.'], see: 'The homes of today, one after the other. Without names of illnesses, in case the phone gets lost.' }, async () => {
        await menu(health, 'Home visits');
        await expect(health.getByRole('heading', { level: 2 }).first()).toBeVisible();
    });
    const taker = await g.as('31', centre, true);
    await g.step(taker, { who: 'Sample collector', title: 'To the home of a patient', do: ['Sign in on a phone. Open **Tests**, then **Visits at home, bags on the way**.', 'Tap **I am on my way**, then **I am at the door**.'], see: '**Drive safely.** The address and what to know at the door. The name has to be said before a tube is filled.' }, async () => {
        await menu(taker, 'Tests');
        await taker.getByText('Visits at home, bags on the way').locator('xpath=../..').getByRole('button', { name: 'Open' }).click();
        await press(taker, 'I am on my way');
        await expect(done(taker)).toContainText('Drive safely');
        await press(taker, 'I am at the door');
        await expect(taker.getByRole('button', { name: 'Take the samples' }).first()).toBeVisible();
    });
    const crew = await g.as('24', centre);
    await g.step(crew, { who: 'Paramedic', title: 'One tap for each thing', do: ['Open **Emergencies**, **Begin a trip**. Tap **Call came in**, **We drive there**, **With the patient**.', 'Tap **What I did**, **Gave a shock**. That was a mistake: tap **Take it back** in the list.'], see: 'Every tap stands there with the time. What was taken back stays visible, with a line through it.' }, async () => {
        await menu(crew, 'Emergencies');
        await press(crew, 'Begin a trip');
        for (const tap of ['Call came in', 'We drive there', 'With the patient', 'What I did', 'Gave a shock']) await press(crew, tap);
        await expect(crew.getByRole('list', { name: 'Every tap' })).toContainText('Gave a shock');
        await crew.getByRole('listitem').filter({ hasText: 'Gave a shock' }).getByRole('button', { name: 'Take it back' }).click();
        await expect(crew.getByRole('listitem').filter({ hasText: 'Gave a shock' })).toContainText('taken back');
    });

    const desk = await g.as('13', centre);
    await g.step(desk, { who: 'Receptionist', title: 'A group from a company', do: ['Open **Employers**, **Open the next day**.', 'Look at the ID of the first person and tap **Musa Mabaso is here**.'], see: 'Who is here, and who still has to come.' }, async () => {
        await menu(desk, 'Employers');
        await press(desk, 'Open the next day');
        await press(desk, 'Musa Mabaso is here');
        await expect(desk.getByRole('button', { name: 'Musa Mabaso is here' })).toHaveCount(0);
    });
    const doctor = await g.as('02', centre);
    await g.step(doctor, { who: 'Owner and doctor', title: 'Fit for work, and no word about the illness', do: ['Open **Employers**, **Open the next day**. At **Musa Mabaso** tap **Write the paper**, **Fit, with limits**.', 'Write **No ladders, because of the epilepsy**, choose a day, tick that you examined the person, tap **Sign it**.'], see: 'Stopped: **These words tell something about the illness.**' }, async () => {
        await menu(doctor, 'Employers');
        await press(doctor, 'Open the next day');
        const musa = doctor.getByRole('listitem', { name: 'Musa Mabaso' });
        await musa.getByRole('button', { name: /^Write the paper/ }).click();
        await press(doctor, /^Fit, with limits/);
        await doctor.getByLabel(/^What must this person not do/).fill('No ladders, because of the epilepsy');
        await doctor.getByLabel(/^Until and with/).fill(inDays(60));
        await doctor.getByLabel(/^I examined this person/).check();
        await press(doctor, 'Sign it');
        await expect(doctor.getByText('These words tell something about the illness.', { exact: false }).first()).toBeVisible();
    });
    await g.step(doctor, { who: 'Owner and doctor', title: 'The worker says yes', do: ['Write **No ladders, no work above 2 metres** and sign. It says: **The employer sees nothing.**', 'Tick that the worker has read it, tap **Said it here**, **Write down the yes**.'], see: '**The employer can see it.** Only now, and only what the person may not do.' }, async () => {
        await doctor.getByLabel(/^What must this person not do/).fill('No ladders, no work above 2 metres');
        await press(doctor, 'Sign it');
        await expect(doctor.getByText('The employer sees nothing.')).toBeVisible();
        await doctor.getByLabel(/^The worker has read it/).check();
        await press(doctor, 'Said it here');
        await press(doctor, 'Write down the yes');
        await expect(doctor.getByText('The employer can see it.')).toBeVisible();
    });
    const boss = await g.as('80', /Demo Builders/);
    await g.step(boss, { who: 'Employer', title: 'What the employer sees', do: ['Open **Fit for work** and the paper of **Musa Mabaso**.'], see: '**This paper names no illness.**' }, async () => {
        await menu(boss, 'Fit for work');
        await press(boss, 'Open the paper of Musa Mabaso');
        await expect(boss.getByText('This paper names no illness.', { exact: false })).toBeVisible();
    });

    const worker = await g.as('71', undefined, true);
    await worker.goto('/me');
    await birth(worker, '1991-04-17');
    await g.step(worker, { who: 'Patient', title: 'I decide what my employer sees', do: ['Sign in on a phone as Zanele Dube, birth date **17 April 1991**. Open **Passport**, **Share with a doctor**, **Read them**.', 'Read the paper and tap **Yes, my employer may see it**.'], see: '**Your employer can see it now.** With **Stop it now** it is gone again.' }, async () => {
        await menu(worker, 'Passport');
        await press(worker, 'Share with a doctor');
        await press(worker, 'Read them');
        await press(worker, 'Yes, my employer may see it');
        await expect(done(worker)).toContainText('Your employer can see it now');
        await worker.reload();
        await press(worker, 'Stop it now');
        await expect(done(worker)).toBeVisible();
    });

    const calls = await g.as('14', centre);
    await g.step(calls, { who: 'Call centre', title: 'Who is calling?', do: ['Open **Calls**, **A call comes in**. Type **Sipho Khumalo**, **072 555 0100**, **Move or cancel a visit**.', 'At **A few words** write **His diabetes is worse** and tap **Go on with the call**.'], see: 'Stopped: **Leave out** what is about health. The call centre never sees a file.' }, async () => {
        await menu(calls, 'Calls');
        await press(calls, 'A call comes in');
        await calls.getByLabel('First and last name').fill('Sipho Khumalo');
        await calls.getByLabel('Number to call back').fill('072 555 0100');
        await press(calls, 'Move or cancel a visit');
        await calls.getByLabel(/^A few words/).fill('His diabetes is worse');
        await press(calls, 'Go on with the call');
        await no(calls, 'Leave out');
    });
    await g.step(calls, { who: 'Call centre', title: 'Check the person', do: ['Empty the words and go on. Type the birth date **29 March 1975** and file number **1**. Tap **Does it fit?**', 'Then type **30 March 1975** and tap it again.'], see: 'First: **This does not fit.** Then: **It fits**, and you see the visits, nothing else.' }, async () => {
        await calls.getByLabel(/^A few words/).fill('');
        await press(calls, 'Go on with the call');
        const check = async (day: string) => { await calls.getByLabel('Birth date').fill(day); await press(calls, 'File number'); await calls.getByLabel('File number').last().fill('1'); await press(calls, 'Does it fit?'); };
        await check('1975-03-29');
        await expect(calls.getByText('This does not fit').first()).toBeVisible();
        await calls.getByLabel('Birth date').fill('1975-03-30');
        await calls.getByLabel('File number').last().fill('1');
        await press(calls, 'Does it fit?');
        await expect(done(calls)).toContainText('It fits');
    });
    const shelf = await g.as('18', centre);
    await g.step(shelf, { who: 'Stock and dispensary', title: 'A batch is not safe', do: ['Open **Shelf**, **Pull back a batch**. Choose **Wound bandage 10 cm**, batch **B200**, write why.', 'Tap **Pull it back now**.'], see: '**Nobody can give it any more.** And it knows who already got it.' }, async () => {
        await menu(shelf, 'Shelf');
        await press(shelf, 'Pull back a batch');
        await shelf.getByLabel('What is it?').selectOption({ label: 'Wound bandage 10 cm' });
        await shelf.getByLabel('Batch number').fill('B200');
        await shelf.getByLabel('Why?').fill('Letter of the maker: not sterile');
        await press(shelf, 'Pull it back now');
        await expect(done(shelf)).toContainText('Nobody can give it any more');
    });
    await g.step(shelf, { who: 'Stock and dispensary', title: 'Tell the patients', do: ['Tap **Tell 4 patients now**.', 'Tap **I spoke with Sipho Khumalo**, write what you agreed, tap **Write it down**.'], see: '**4 messages are on the way**, and the list shows who was not reached. On the test system nothing is really sent.' }, async () => {
        await press(shelf, /^Tell \d+ patients now/);
        await expect(done(shelf)).toContainText('messages are on the way');
        await press(shelf, 'I spoke with Sipho Khumalo');
        await shelf.getByLabel('What did you agree?').fill('Feels well, brings it back today');
        await press(shelf, 'Write it down');
        await expect(shelf.getByText('Feels well, brings it back today', { exact: false }).first()).toBeVisible();
    });
    const people = await g.as('17', centre);
    await g.step(people, { who: 'Human resources', title: 'Somebody wants days off', do: ['Open **People**. Tap **Yes** at **Busisiwe Nkosi**, then **Say yes**.'], see: '**Written down.** If you say no, you have to write why.' }, async () => {
        await menu(people, 'People');
        await press(people, 'Yes for Busisiwe Nkosi');
        await press(people, 'Say yes');
        await expect(done(people)).toContainText('Written down');
    });
    await g.step(people, { who: 'Human resources', title: 'Who takes over?', do: ['Tap **Who takes over from Dr Pieter van Wyk?** Choose **Dr Naledi Mokoena** and give it to her.'], see: '**Everything has somebody.** No patient is forgotten when a doctor is away.' }, async () => {
        await menu(people, 'People');
        await people.getByRole('button', { name: 'Who takes over from Dr Pieter van Wyk?' }).filter({ visible: true }).last().click();
        await press(people, /^Dr Naledi Mokoena/);
        await press(people, /^Give \d+ to Dr Naledi Mokoena/);
        await expect(people.getByRole('heading', { name: 'Everything has somebody' })).toBeVisible();
    });
    const quality = await g.as('19', centre);
    await g.step(quality, { who: 'Quality lead', title: 'It is not done yet', do: ['Open **Quality**. Tap **Not yet** at **Ground floor: keep the way out free**.', 'Write what is still missing and tap **Send it back**.'], see: '**Back on the list.** Only the person who found it can close it.' }, async () => {
        await menu(quality, 'Quality');
        await press(quality, 'Not yet: Ground floor: keep the way out free');
        await quality.getByLabel('What is still missing?').fill('One chair is back');
        await press(quality, 'Send it back');
        await expect(done(quality)).toContainText('Back on the list');
    });
    const associate = await g.as('21', centre);
    await g.step(associate, { who: 'Clinical associate', title: 'Who did not come?', do: ['Open **Programmes** and tap **Call the first**.', 'Tap **Nobody answered**, then **Write it down**.'], see: '**Written down.** People with a long illness, mothers and babies are called before it is too late.' }, async () => {
        await menu(associate, 'Programmes');
        await press(associate, 'Call the first');
        await press(associate, 'Nobody answered');
        await press(associate, 'Write it down');
        await expect(done(associate)).toContainText('Written down');
    });
    const manager = await g.as('12', centre);
    await g.step(manager, { who: 'Practice manager', title: 'Cash goes to the bank', do: ['Open **Income**, **Safe and bank**. Type **500** and the number **DEP 40830** of the slip.', 'Tap **Write down the deposit**.'], see: 'What should be in the safe now, and who took the money to the bank.' }, async () => {
        await menu(manager, 'Income');
        await press(manager, 'Safe and bank');
        await expect(manager.getByText('Should be in the safe now')).toBeVisible();
        await manager.getByLabel('Amount').fill('500');
        await manager.getByLabel('Number on the deposit slip').fill('DEP 40830');
        await press(manager, 'Write down the deposit');
        await expect(done(manager)).toBeVisible();
    });
    await g.step(manager, { who: 'Practice manager', title: 'What was sent?', do: ['Open **Messages**.'], see: 'Every message to a patient, if it arrived, and what to do when it did not.' }, async () => {
        await menu(manager, 'Messages');
        await expect(manager.getByRole('heading', { level: 2 }).first()).toBeVisible();
    });
    await g.step(manager, { who: 'Practice manager', title: 'The numbers of the week', do: ['Open **Reports**.'], see: 'Waiting time, visits, money and what patients say. Each picture has a table behind it.' }, async () => {
        await menu(manager, 'Reports');
        await expect(manager.getByRole('heading', { level: 2 }).first()).toBeVisible();
    });
    g.end();
});
