import { expect, test, type Page } from '@playwright/test';
import { birth, done, Guide, menu, no, press } from './guide';

const sign = async (page: Page) => {
    const pad = page.getByTestId('sign-here');
    await page.waitForTimeout(300);
    await pad.evaluate((e) => e.scrollIntoView({ block: 'center' }));
    const box = (await pad.boundingBox())!;
    await page.mouse.move(box.x + 30, box.y + 60);
    await page.mouse.down();
    for (let i = 1; i < 14; i++) await page.mouse.move(box.x + 30 + i * 14, box.y + (i % 2 ? 25 : 70));
    await page.mouse.up();
};

test('8. an operation, and the way home', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 8, title: 'An operation, and the way home', goal: 'The right person, the right side, nothing left behind, and a patient who knows what to do at home.',
        people: [['Admissions clerk', '41'], ['Patient (Nomvula Sibiya)', '73'], ['Surgeon', '48'], ['Theatre manager', '47'], ['Theatre nurse', '49'], ['Anaesthetist', '50'], ['Discharge coordinator', '53'], ['Patient (Precious Mahlangu)', '75'], ['Ward doctor', '45']],
        say: 'Left and right are compared three times. A wrong count stops the operation. And at home the patient answers a few questions, so nobody who feels worse is forgotten.',
        ask: ['How do you make sure that it is the right side?', 'How many patients call in the first days at home, and why?'],
    });
    const place = await g.fresh('hospital');
    const clerk = await g.as('41', place);
    await g.step(clerk, { who: 'Admissions clerk', title: 'Who is this?', do: ['Open **Beds**, **Taking in**, **Next 7 days**, and **Hendrik Smit**.', 'Tap **What was prepared**, **This person is here**, **No band yet: look who this is**.', 'Tick that the name was said, type the birth date **19 March 1951**, tap **It fits, make the band**.'], see: 'Refused: **This is not the birth date in the file.** No band is made for the wrong person.' }, async () => {
        await menu(clerk, 'Beds');
        await press(clerk, 'Taking in');
        await press(clerk, 'Next 7 days');
        await press(clerk, 'Open: Hendrik Smit');
        await press(clerk, 'What was prepared');
        await press(clerk, 'This person is here');
        await press(clerk, 'No band yet: look who this is');
        await clerk.getByRole('checkbox', { name: 'The name was said' }).check();
        await clerk.getByLabel('Birth date, as it was said').fill('1951-03-19');
        await press(clerk, 'It fits, make the band');
        await no(clerk, 'This is not the birth date in the file');
    });
    await g.step(clerk, { who: 'Admissions clerk', title: 'Make the band', do: ['Type **9 March 1951** and tap **It fits, make the band**.'], see: 'The band for the arm, ready to print.', look: clerk.getByRole('region', { name: 'Band' }) }, async () => {
        await clerk.getByRole('checkbox', { name: 'The name was said' }).check();
        await clerk.getByLabel('Birth date, as it was said').fill('1951-03-09');
        await press(clerk, 'It fits, make the band');
        await expect(clerk.getByRole('region', { name: 'Band' })).toContainText('Hendrik Smit');
    });
    await g.step(clerk, { who: 'Admissions clerk', title: 'Keep a ring safe', do: ['Go back and tap **Keep something**.', 'Write **Ring, yellow metal**, where you put it, and who saw it with you. Tap **We keep it**.'], see: '**The things are on the list.** The patient gets a paper.', also: ['Leave out who saw it: the page asks for a second person.'] }, async () => {
        await press(clerk, 'Back');
        await press(clerk, 'Keep something');
        await clerk.getByLabel(/^What is it/).fill('Ring, yellow metal');
        await clerk.getByLabel('Where do you put it?').fill('Safe of the desk, bag 7');
        await press(clerk, 'We keep it');
        await expect(clerk.getByText('Choose who saw it with you.')).toBeVisible();
        await clerk.getByLabel('Who saw it with you?').selectOption({ index: 2 });
        await press(clerk, 'We keep it');
        await expect(done(clerk)).toContainText('The things are on the list');
    });

    const home = await g.as('73', undefined, true);
    await home.goto('/me');
    await birth(home, '1983-02-25');
    await g.step(home, { who: 'Patient', title: 'Before the operation, at home', do: ['Sign in as Nomvula Sibiya, birth date **25 February 1983**.', 'At **My hospital** tap the button, then **Before the operation**. Read until when to eat and drink, and tap **I know until when I may eat and drink**.'], see: '**Good, you know the times.**' }, async () => {
        await press(home, /^My hospital: /);
        await home.getByRole('button', { name: /^Before the operation/ }).first().click();
        await press(home, 'I know until when I may eat and drink');
        await expect(done(home)).toContainText('Good, you know the times');
    });
    await g.step(home, { who: 'Patient', title: 'Answer the questions', do: ['Answer with **No**, **I do not know**, **No**. Write who takes you home.', 'Tap **Send my answers**.'], see: '**The hospital can read it now.** Whoever does not know something is called by a person.' }, async () => {
        for (const [question, answer] of [[/sleep for an operation/, 'No'], [/problem with it/, 'I do not know'], [/loose teeth/, 'No']] as const) await home.getByRole('group', { name: question }).getByRole('button', { name: new RegExp(`: ${answer}$`) }).click();
        await home.getByLabel('Example: who takes you home?').fill('My daughter');
        await press(home, 'Send my answers');
        await expect(done(home)).toContainText('The hospital can read it now');
    });

    const surgeon = await g.as('48', place);
    const row = async (page: Page, what: RegExp) => { await menu(page, 'Theatre'); await page.getByRole('row', { name: what }).or(page.getByRole('listitem').filter({ hasText: what })).getByRole('button', { name: /^Open/ }).first().click(); };
    await g.step(surgeon, { who: 'Surgeon', title: 'Write down the yes', do: ['Open **Theatre** and the operation at the shoulder. Tap **Write down the yes**.', 'Tick that you have talked with this person. Choose **The patient**. Let the person sign on the screen.', 'Tap **Write down the yes**.'], see: '**The yes is written down.**' }, async () => {
        await row(surgeon, /shoulder/);
        await press(surgeon, 'Write down the yes');
        await surgeon.getByRole('checkbox', { name: /have talked with this person/ }).click();
        await press(surgeon, 'Who says yes: The patient');
        await sign(surgeon);
        await press(surgeon, 'Write down the yes');
        await expect(done(surgeon)).toContainText('The yes is written down');
    });
    await g.step(surgeon, { who: 'Surgeon', title: 'The wrong side', do: ['Tap **Write down the mark**. Choose **Right** and **Awake: Yes**, write where the mark is.', 'Tap **Write it down**.'], see: '**Stop. The operation is planned for "Left".**' }, async () => {
        await press(surgeon, 'Write down the mark');
        await press(surgeon, 'Marked side: Right');
        await surgeon.getByLabel('Where is the mark?').fill('Example: an arrow');
        await press(surgeon, 'Awake: Yes');
        await press(surgeon, 'Write it down');
        await expect(surgeon.getByText(/Stop. The operation is planned for "Left"/)).toBeVisible();
    });
    await g.step(surgeon, { who: 'Surgeon', title: 'The check before sleep', do: ['Choose **Left** and write it down.', 'Tap **Begin the check: Before sleep**. Read each line aloud and tap **Yes**.', 'Write who took part and tap **Finish**.'], see: '**The check is done.**', also: ['Tap **No** at one line: it says that something is wrong, and the check has to be read again.'] }, async () => {
        await press(surgeon, 'Marked side: Left');
        await press(surgeon, 'Write it down');
        await expect(done(surgeon)).toContainText('The mark fits what is planned');
        await press(surgeon, 'Begin the check: Before sleep');
        await press(surgeon, 'Yes');
        await press(surgeon, 'Yes');
        await press(surgeon, 'No');
        await surgeon.getByLabel(/^What is wrong/).fill('Example: a hose is loose');
        await surgeon.getByLabel(/^Who took part/).fill('Dr Moloi, Dr Pillay');
        await press(surgeon, 'Finish: before sleep');
        await expect(surgeon.getByText('Written down, and something is wrong').first()).toBeVisible();
        await press(surgeon, 'Read it again: Before sleep');
        for (let i = 0; i < 3; i++) await press(surgeon, 'Yes');
        await surgeon.getByLabel(/^Who took part/).fill('Dr Moloi, Dr Pillay');
        await press(surgeon, 'Finish: before sleep');
        await expect(done(surgeon)).toContainText('The check is done');
    });
    const nurse = await g.as('49', place);
    await g.step(nurse, { who: 'Theatre nurse', title: 'One swab is missing', do: ['Open **Theatre** and the operation at the hip, then **Count and samples**, **Count now**.', 'Choose **before the skin is closed**. Type swabs **29**, needles **6**, clamps **12**, and who counts with you.'], see: '**Stop. The count is wrong.** 30 were put in, 29 counted. The surgeon sees it on the page of the operation.' }, async () => {
        await row(nurse, /at the hip/);
        await press(nurse, /^Count and samples/);
        await press(nurse, 'Count now');
        await press(nurse, 'Which count: Example: before the skin is closed');
        for (const [n, v] of [['swabs', '29'], ['needles', '6'], ['clamps', '12']] as const) await nurse.getByRole('textbox', { name: `Example: ${n}` }).fill(v);
        await nurse.getByLabel('Who does it aloud with you?').selectOption({ index: 1 });
        await press(nurse, 'We have counted');
        await expect(nurse.getByRole('heading', { name: 'Stop. The count is wrong' })).toBeVisible();
    });
    await g.step(nurse, { who: 'Theatre nurse', title: 'Count again', do: ['Tap **Count again** and type **30**, **6**, **12**.'], see: 'The numbers fit. The page still says: no count proves that nothing was left behind.' }, async () => {
        await press(nurse, 'Count again');
        for (const [n, v] of [['swabs', '30'], ['needles', '6'], ['clamps', '12']] as const) await nurse.getByRole('textbox', { name: `Example: ${n}` }).fill(v);
        await nurse.getByLabel('Who does it aloud with you?').selectOption({ index: 1 });
        await press(nurse, 'We have counted');
        await expect(done(nurse)).toContainText('No count proves that nothing was left behind');
    });
    const manager = await g.as('47', place);
    await g.step(manager, { who: 'Theatre manager', title: 'An emergency has no room', do: ['Open **Theatre**, then **Plan of the rooms**. Tap **Plan** at the emergency.', 'Choose **Theatre 1**, 09:30, 90 minutes, tap **Put it into the plan**.'], see: '**This does not fit**, with the reason. You can put it in all the same, but only with your words.' }, async () => {
        await menu(manager, 'Theatre');
        await press(manager, 'Plan of the rooms');
        await manager.getByRole('button', { name: /^Plan (?!of the rooms)/ }).first().click();
        await press(manager, 'Room: Theatre 1');
        await manager.getByLabel('Begins').fill('09:30');
        await manager.getByLabel('Minutes in the room').fill('90');
        await press(manager, 'Put it into the plan');
        await expect(manager.getByText('This does not fit')).toBeVisible();
        await manager.getByLabel(/Does it have to be then all the same/).fill('Example: it gets worse by the hour');
        await press(manager, 'Put it in all the same');
        await expect(done(manager)).toContainText('It stands in the plan');
    });
    const sleep = await g.as('50', place);
    await g.step(sleep, { who: 'Anaesthetist', title: 'Nobody leaves recovery too early', do: ['Open **Theatre**, **Sleep and recovery**, and the open recovery.', 'Tap **Take the score**, choose one answer at each line, tap **Write down the score**.'], see: 'Before the score there is no button to leave. Now: **Enough points.**' }, async () => {
        await menu(sleep, 'Theatre');
        await press(sleep, 'Sleep and recovery');
        await sleep.getByRole('button', { name: /^Open recovery: / }).first().click();
        await expect(sleep.getByRole('button', { name: 'Leaves recovery' })).toHaveCount(0);
        await press(sleep, 'Take the score');
        for (const choice of [/Yes \(3\)$/, /Alone \(3\)$/, /Little or none \(2\)$/]) await sleep.getByRole('button', { name: choice }).click();
        await press(sleep, 'Write down the score');
        await expect(done(sleep)).toContainText('Enough points');
    });
    await g.step(sleep, { who: 'Anaesthetist', title: 'To the ward', do: ['Tap **Leaves recovery**, choose **To the ward**, write who takes over and what they have to know.'], see: '**Left recovery, with the score.**' }, async () => {
        await press(sleep, 'Leaves recovery');
        await sleep.getByRole('button', { name: /To the ward$/ }).click();
        await sleep.getByLabel(/^Who takes over there\?/).fill('Sister Moloi');
        await sleep.getByLabel(/^What does the next place have to know\?/).fill('Look at the hand each hour');
        await press(sleep, 'Leaves recovery');
        await expect(done(sleep)).toContainText('Left recovery, with the score');
    });

    const leave = await g.as('53', place);
    await g.step(leave, { who: 'Discharge coordinator', title: 'What holds people back?', do: ['Open **Leaving**.', 'Tap **Solved** at **Waits for medicines**.'], see: '**Solved.** Everybody sees who may go, and why somebody is still here.' }, async () => {
        await menu(leave, 'Leaving');
        await leave.getByRole('button', { name: /^Solved for .*: Waits for medicines/ }).first().click();
        await expect(done(leave)).toContainText('Solved');
    });
    const precious = await g.as('75', undefined, true);
    await precious.goto('/me');
    await birth(precious, '1996-03-03');
    await g.step(precious, { who: 'Patient', title: 'The page for home', do: ['Sign in as Precious Mahlangu, birth date **3 March 1996**.', 'At **My hospital** tap the button, then **My page for home**.'], see: 'When to call an ambulance, what to take, what to do, and whom to call. In large letters if you like.' }, async () => {
        await press(precious, /^My hospital: /);
        await precious.getByRole('button', { name: /^My page for home/ }).first().click();
        await expect(precious.getByRole('heading', { name: 'Call an ambulance at once if' })).toBeVisible();
    });
    await g.step(precious, { who: 'Patient', title: 'How are you at home?', do: ['Answer the three questions: **Yes**, **Yes**, **I do not know**. Write **I am tired and hot**. Tap **Send it**.'], see: '**Please call now**, with the numbers. The answer also goes to the hospital at once.' }, async () => {
        const q = (words: string) => precious.getByRole('group', { name: new RegExp(words) });
        await q('do you feel worse').getByRole('button', { name: 'Yes' }).click();
        await q('all your medicines').getByRole('button', { name: 'Yes' }).click();
        await q('does somebody help').getByRole('button', { name: 'I do not know' }).click();
        await precious.getByLabel(/^Do you want to tell us more/).fill('I am tired and hot');
        await press(precious, 'Send it');
        await expect(precious.getByRole('heading', { name: 'Please call now' })).toBeVisible();
    });
    await g.step(precious, { who: 'Patient', title: 'Ask a question', do: ['Go down to **Your questions**. Write **May I go to church on Sunday?** and tap **Ask the hospital**.'], see: '**Your question is there.**', also: ['Tap **Bigger letters**.', 'Tap **Yes, this doctor may read it** at the report for your next doctor.'] }, async () => {
        await precious.getByLabel(/^Your question/).fill('May I go to church on Sunday?');
        await press(precious, 'Ask the hospital');
        await expect(done(precious)).toContainText('Your question is there');
        await press(precious, 'Yes, this doctor may read it: Dr Example Naidoo');
        await expect(done(precious)).toContainText('You said yes');
        await press(precious, 'Bigger letters');
    });
    const doctor = await g.as('45', place);
    await g.step(doctor, { who: 'Ward doctor', title: 'Answer', do: ['Open **Going home** and the page of Precious Mahlangu.', 'Tap **Answer** at the question, write it, tap **Send the answer**.'], see: '**Answered.** It stands on the phone of the patient.' }, async () => {
        await menu(doctor, 'Going home');
        await press(doctor, 'Open: Precious Mahlangu');
        await press(doctor, 'Answer: May I go to church on Sunday?');
        await doctor.getByLabel(/^Your answer/).fill('Yes, when you feel well. Sit down when you are tired.');
        await press(doctor, 'Send the answer');
        await expect(done(doctor)).toContainText('Answered');
    });
    await g.step(doctor, { who: 'Ward doctor', title: 'An answer that worries', do: ['On the same page tap **Things and next doctor**.', 'Tap **I have looked at it**, write what happens now, and tap it again.'], see: '**Looked at.** Nobody who feels worse at home is forgotten.' }, async () => {
        await press(doctor, 'Things and next doctor');
        await press(doctor, 'I have looked at it');
        await doctor.getByLabel('What happens now?').fill('Comes in today at three');
        await press(doctor, 'I have looked at it');
        await expect(done(doctor)).toContainText('Looked at');
    });
    g.end();
});
