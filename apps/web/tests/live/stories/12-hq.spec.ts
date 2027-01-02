import { expect, test } from '@playwright/test';
import { done, Guide, menu, no, pick, press, stamp } from './guide';

test('12. head office', async ({ browser }) => {
    const g = new Guide(browser, {
        n: 12, title: 'Head office', goal: 'HQ sells packages, helps centres and keeps the system safe. It never sees a patient.',
        people: [['HQ super admin', '01'], ['Onboarding and training', '05'], ['Support', '06'], ['Owner of the centre', '02'], ['Finance', '09'], ['Sales', '04'], ['Partner', '83'], ['Agent', '84'], ['Country manager', '03'], ['Compliance and privacy', '10'], ['Data analyst', '11']],
        say: 'We sell the program and keep it running. We cannot open a file, and we look into a centre only for one hour, only after a yes, and the centre can stop it at any moment.',
        ask: ['What must a company prove to you before you trust it with health data?', 'How fast do you expect an answer when the front desk stands still?'],
    });
    const centre = await g.fresh('centre');
    const boss = await g.as('01', /HQ/);
    await g.step(boss, { who: 'HQ super admin', title: 'The packages', do: ['Open **Packages**.'], see: 'What each package costs and what it holds. HQ can change both, and the website shows it at once.', also: ['Look at **Add-ons**: what a centre can buy on top.'] }, async () => {
        await menu(boss, 'Packages');
        await expect(boss.getByRole('heading', { name: 'Add-ons', exact: true })).toBeVisible();
    });
    await g.step(boss, { who: 'HQ super admin', title: 'A package that does not fit', do: ['Open **Centres** and the newest **Sunrise Medical Centre**.', 'Choose **Solo GP** at **Change the package** and tap **Yes, the centre has agreed**.'], see: 'Refused: **Some people of this centre have roles that are not in this package.** Nobody loses the work by a wrong tap.' }, async () => {
        await menu(boss, 'Centres');
        const find = boss.getByRole('searchbox').or(boss.getByLabel(/^Find|^Name/)).first();
        if (await find.isVisible()) { await find.fill(centre); await find.press('Enter'); }
        await press(boss, `Open ${centre}`);
        await boss.getByLabel('Change the package').selectOption({ label: 'Solo GP' });
        await press(boss, 'Yes, the centre has agreed');
        await no(boss, 'roles that are not in this package');
    });
    await g.step(boss, { who: 'HQ super admin', title: 'When do we bill?', do: ['On the same page type **12** at **Number of beds**, choose the first month with an invoice, tap **Save**.'], see: '**Saved.** The price of the next month is counted at once.' }, async () => {
        await boss.getByLabel('Number of beds').fill('12');
        await boss.getByLabel('First month with an invoice').selectOption({ index: 1 });
        await press(boss, 'Save');
        await expect(done(boss)).toContainText('Saved');
    });
    const first = await g.as('05', /HQ/);
    await g.step(first, { who: 'Onboarding and training', title: 'How far are the new centres?', do: ['Open **First steps**.'], see: 'Which centres stand still, and at which step. HQ calls them before they give up.' }, async () => {
        await menu(first, 'First steps');
        await expect(first.getByRole('heading', { level: 2 }).first()).toBeVisible();
    });

    const owner = await g.as('02', centre);
    await g.step(owner, { who: 'Owner of the centre', title: 'Ask a person', do: ['Tap **Ask me** and type **wrong invoice**: it answers from the handbook. Then tap **Ask a person**.', 'Choose **Messages to patients**, write the question, tap **We cannot work** and **Send**.'], see: '**Your question is sent**, with a number.' }, async () => {
        await press(owner, /^Ask me/);
        const box = owner.getByRole('dialog', { name: 'Ask me' });
        await box.getByLabel('Type your question').fill('wrong invoice');
        await expect(box.getByRole('button', { name: 'There is a mistake on a bill' })).toBeVisible();
        await box.getByRole('button', { name: 'Ask a person' }).click();
        await owner.getByLabel('What is it about?').selectOption({ label: 'Messages to patients' });
        await owner.getByLabel('Your question').fill('Our reminders do not arrive since Monday. We changed nothing.');
        await press(owner, /^We cannot work/);
        await press(owner, 'Send');
        await expect(done(owner)).toContainText('is sent');
    });
    const nr = /Question (\d+)/.exec(await owner.getByRole('heading', { name: /^Question \d+/ }).first().innerText())![1]!;
    const help = await g.as('06', /HQ/);
    await g.step(help, { who: 'Support', title: 'Ask to look inside', do: ['Open **Help** and the question. Tick **Settings and connections** and **Team and roles**.', 'Write why, and tap **Ask the centre**.'], see: '**The centre is asked.** Support cannot just look.' }, async () => {
        await menu(help, 'Help');
        await press(help, `Open question ${nr}`);
        for (const part of ['Settings and connections', 'Team and roles']) await help.getByRole('checkbox', { name: part }).click();
        await help.getByLabel('Why? The centre reads this').fill('To see why no message leaves your centre.');
        await press(help, 'Ask the centre');
        await expect(done(help)).toContainText('The centre is asked');
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'Say yes, but not to everything', do: ['Open **My day**. HQ asks to look inside. Tap **Answer**.', 'Take the tick away at **Team and roles**. Tap **Yes, for 1 hour**.'], see: '**HQ can look now.** Patients are never on this list.' }, async () => {
        await menu(owner, 'My day');
        await press(owner, 'Answer');
        await owner.getByRole('checkbox', { name: 'Team and roles' }).click();
        await press(owner, 'Yes, for 1 hour');
        await expect(done(owner)).toContainText('HQ can look now');
    });
    await g.step(help, { who: 'Support', title: 'Look, and only there', do: ['Open the page again and tap **Settings and connections**.'], see: '**You are inside a centre until**, with the time. **Team and roles** is not there.' }, async () => {
        await help.reload();
        await expect(help.getByRole('button', { name: 'Team and roles' })).toHaveCount(0);
        await press(help, 'Settings and connections');
        await expect(help.getByText('You are inside a centre until', { exact: false })).toBeVisible();
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'Stop it', do: ['Open **Activity**: there stands what HQ looked at. Tap **Stop it now**.'], see: '**It is stopped.** Support sees nothing from this second on.' }, async () => {
        await menu(owner, 'Activity');
        await expect(owner.getByText(/looked at: Settings and connections/).first()).toBeVisible();
        await press(owner, 'Stop it now');
        await expect(done(owner)).toContainText('It is stopped');
    });
    await g.step(help, { who: 'Support', title: 'Answer', do: ['Open **Help** and the question. Write the answer and tap **Send the answer**.'], see: '**The question is answered.** The owner reads it under **Ask me**.' }, async () => {
        await menu(help, 'Help');
        await press(help, `Open question ${nr}`);
        await help.getByLabel('Your answer').fill('No SMS service is connected.\nOpen Integrations and choose one. Then tap Test.');
        await press(help, 'Send the answer');
        await expect(done(help)).toContainText(`Question ${nr} is answered`);
    });

    const books = await g.as('09', /HQ/);
    await g.step(books, { who: 'Finance at HQ', title: 'Our own money', do: ['Open **Invoices**, then **Money check**.'], see: 'Invoices without a hole in the numbers, what is late, and a file for the tax report. Only money for packages, never money of patients.' }, async () => {
        await menu(books, 'Invoices');
        await press(books, 'Money check');
        await expect(books.getByRole('heading', { name: 'For the tax report' })).toBeVisible();
    });
    const partner = await g.as('83', 'Bright Path');
    let link = '';
    await g.step(partner, { who: 'Partner', title: 'My link', do: ['Sign in as the partner. Look at **Your link**, your centres and your target.'], see: 'A partner sees how far each centre is, and never what stands in it.' }, async () => {
        link = await partner.getByText(/\/join\?by=/).first().innerText();
        expect(link).toContain('/join?by=');
    });
    const guest = await g.page(true);
    await g.step(guest, { who: 'New centre', title: 'Come through the link', do: ['Open the link of the partner on a phone.'], see: 'It says who **told you about us**, and that this partner gets a fee. Honest from the first page.' }, async () => {
        await guest.goto(`/${link.slice(link.indexOf('join?by='))}`);
        await expect(guest.getByText(/told you about us/)).toBeVisible();
    });
    const agent = await g.as('84', 'Agents');
    let own = '';
    await g.step(agent, { who: 'Agent', title: 'My link and who opened it', do: ['Sign in as the agent. Look at **Your link** and **Where they found it**.', 'Tap **Copy the link**.'], see: 'How many people opened the link, and where it stood. Only numbers, never who it was.', also: ['Open **My team**: the part for each level. Nobody earns because somebody joined.', 'Open **Money**: each line is an invoice that a centre has really paid.'] }, async () => {
        own = await agent.getByText(/\/a\/[A-Z0-9]+\?w=link/).first().innerText();
        await expect(agent.getByText('Where they found it')).toBeVisible();
    });
    await g.step(agent, { who: 'Agent', title: 'Share a post', do: ['Open **Posts** and choose **Nurses**. Look at **Challenges**, **Solutions** and **Tips**.', 'Tap a picture, then choose **Status or story**.'], see: '20 different pictures for nurses, most of them with photos of real people. Each one carries your own link, so you see later which post people opened.', also: ['On a phone tap **Share picture and words** and choose the app. On a computer tap **WhatsApp**: the words and the link stand ready.', 'Tap **LinkedIn**: your whole post stands in the window. Press **Post**.', 'Tap **Facebook**: the picture, the headline and your link stand in the window. Press **Post**.'] }, async () => {
        await menu(agent, 'Posts');
        await pick(agent, 'Nurses');
        await press(agent, 'Tips');
        await expect(agent.getByTestId('post')).toHaveCount(6);
        await press(agent, 'All');
        await agent.getByTestId('post').first().getByRole('button', { name: /^Share: / }).click();
        await press(agent, 'Status or story');
        await expect(agent.getByRole('dialog').getByRole('img', { name: /^Picture with the words/ })).toBeVisible();
        await expect(agent.getByRole('dialog').getByRole('button', { name: 'Save the picture' })).toBeEnabled();
    });
    await g.step(owner, { who: 'Owner of the centre', title: 'Everybody can share and earn', do: ['Go back to the page of your centre. Tap **Share and earn** in the menu, on a phone behind **More**.', 'The first time: read the five rules and tap **I say yes to the rules. Give me my link**.', 'Tap a picture.'], see: 'The posts for your own kind of work come first, and each one carries your own link. **Back to** brings you to your work again.', also: ['Try it as a nurse, a receptionist, a laboratory, a vendor and a patient. Each of them has it.', 'HQ does not have it: HQ decides about the percentages.'] }, async () => {
        await g.open(owner, centre);
        await owner.getByRole('link', { name: 'Share and earn' }).filter({ visible: true }).first().click();
        const yes = owner.getByRole('button', { name: 'I say yes to the rules. Give me my link' });
        await expect(yes.or(owner.getByRole('heading', { name: 'Tap a picture, and share it' }))).toBeVisible();
        if (await yes.isVisible()) await yes.click();
        await expect(owner.getByRole('heading', { name: 'Tap a picture, and share it' })).toBeVisible();
        await owner.getByTestId('post').first().getByRole('button', { name: /^Share: / }).click();
        await expect(owner.getByRole('dialog').getByRole('link', { name: 'WhatsApp' })).toHaveAttribute('href', /%2Fa%2F/);
    });
    const reader = await g.page(true);
    await g.step(reader, { who: 'New centre', title: 'Come through an agent', do: ['Open the link of the agent on a phone. You see the website.', 'Tap **Join**.'], see: 'It says who **told you about us**, and that this person gets a commission. With one tap the centre leaves this person out.' }, async () => {
        await reader.goto(own.slice(own.indexOf('/a/')));
        await reader.goto('/join');
        await expect(reader.getByText(/told you about us/)).toBeVisible();
    });
    const seller = await g.as('04', /HQ/);
    await g.step(seller, { who: 'Sales at HQ', title: 'Look after the agents', do: ['Open **Agents**. Read the plan, and open one agent.'], see: 'The percentages for each level, who wrote them and who agreed. Levels 6 to 10 are locked.', also: ['Tap **Write a plan** and change a percentage. It counts only when a second person of HQ has agreed.'] }, async () => {
        await menu(seller, 'Agents');
        await expect(seller.getByText('Commission plan')).toBeVisible();
    });
    const post = `Only to look at ${stamp()}`;
    await g.step(seller, { who: 'Sales at HQ', title: 'Write a post and choose its photo', do: ['In **Agents** tap **Share and Earn library**, then **Write a post**.', 'Tap **Show all photos** and choose one. The picture beside it changes at once.', 'Type a headline, a text, a question and a hashtag. Tap **Ask for a second look**.'], see: '**It waits for a second person.** No agent sees it before somebody else of HQ has agreed.', also: ['Choose **Drawing** in place of a photo.', 'Tap **Take it back** afterwards, so the library stays clean.'] }, async () => {
        await press(seller, 'Share and Earn library');
        await press(seller, 'Write a post');
        await press(seller, 'Show all photos');
        await press(seller, 'A nurse with a stethoscope smiles');
        await seller.getByRole('textbox', { name: 'Headline' }).fill(post);
        await seller.getByRole('textbox', { name: 'Text', exact: true }).fill('This post is only a test.');
        await seller.getByRole('textbox', { name: 'Question at the end' }).fill('Do you see the photo?');
        await seller.getByRole('textbox', { name: 'Hashtag' }).fill('#OnlyATest');
        await press(seller, 'Ask for a second look');
        await expect(done(seller)).toContainText('It waits for a second person');
    });
    const mine = seller.getByTestId('waiting').filter({ has: seller.getByRole('img', { name: post }) });
    await mine.getByRole('button', { name: 'Take it back' }).click();
    await expect(mine).toHaveCount(0);
    // A number out of the block that we made up, another one each time.
    const caller = `0825558${String(Math.floor(Math.random() * 1000)).padStart(3, '0')}`;
    const asked = `Asking Clinic ${stamp()}`;
    const curious = await g.page(true);
    await g.step(curious, { who: 'Visitor', title: 'Book a talk', do: ['Open the website on a phone. Tap **Ask me**, then **Book a talk**.', 'Choose a day and a time, type a name, a phone number and the name of the place. Tap **Book this time**.'], see: '**We call you on** that day and time. Nobody else can take this time.' }, async () => {
        await curious.goto('/');
        await press(curious, 'Ask me');
        const box = curious.getByRole('dialog', { name: 'Ask me' });
        await box.getByRole('button', { name: 'Book a talk' }).click();
        await box.getByRole('button', { name: /^(Mon|Tue|Wed|Thu|Fri|Sat|Sun)/ }).first().click();
        // The newest free time, so the next test finds free ones too.
        await box.getByRole('group', { name: 'Free times' }).getByRole('button').last().click();
        await box.getByLabel('Your name').fill('Dr Anele Zulu');
        await box.getByLabel('Phone number').fill(caller);
        await box.getByLabel('What are you?').selectOption({ label: 'A medical centre' });
        await box.getByLabel('Name of your place').fill(asked);
        await box.getByRole('button', { name: 'Book this time' }).click();
        await expect(box.getByText(/^We call you on/)).toBeVisible();
    });
    await g.step(seller, { who: 'Sales at HQ', title: 'From the question to the order', do: ['Open **Leads**. The new one stands at the top with the time of the talk. Open it.', 'Write down what you talked about, and tap **Write it down**.', 'Tap **They said yes: make the order**, type the town, tap **Make the order**.'], see: '**The order is made.** It stands under **Requests**, and the same checks as in story 1 open the centre.', also: ['Tap **Not now** at another one. You have to write why.', 'Change **When we can call**: the website offers the new times.'] }, async () => {
        await menu(seller, 'Leads');
        await seller.getByTestId('lead').filter({ hasText: asked }).getByRole('button').click();
        await seller.getByLabel('What did you talk about?').fill('We looked at the diary with made-up patients. They want to begin.');
        await press(seller, 'Write it down');
        await expect(done(seller)).toContainText('Written down');
        await press(seller, 'They said yes: make the order');
        await seller.getByLabel('Town').fill('Springs');
        await press(seller, 'Make the order');
        await expect(done(seller)).toContainText('The order is made');
    });
    await g.step(seller, { who: 'Sales at HQ', title: 'What could nobody answer?', do: ['Open **Questions**.'], see: 'Questions that **Ask me** could not answer, without who asked. Write an answer once, a second person agrees, and everybody gets it.' }, async () => {
        await menu(seller, 'Questions');
        await expect(seller.getByText('Asked, and nobody knew')).toBeVisible();
    });
    const country = await g.as('03', /HQ/);
    await g.step(country, { who: 'Country manager', title: 'Is a country ready?', do: ['Open **Countries** and **South Africa**.'], see: 'Every rule of the country with who checked it. What nobody has checked stays open, in red letters.' }, async () => {
        await menu(country, 'Countries');
        await press(country, 'Open South Africa');
        await expect(country.getByRole('heading', { level: 2 }).first()).toBeVisible();
    });
    const safe = await g.as('10', /HQ/);
    const title = `Test ${stamp()}: a laptop is gone`;
    const card = safe.getByRole('article').filter({ hasText: title });
    await g.step(safe, { who: 'Compliance and privacy', title: 'Write down a breach', do: ['Open **Protection** and tap **Write down a breach**.', 'Title **A laptop is gone**, write what happened, choose **Our own data**, tap **Write it down**.'], see: '**The breach is written down**, with the steps of the law and the time that is left.' }, async () => {
        await menu(safe, 'Protection');
        await press(safe, 'Write down a breach');
        await safe.getByLabel('Title').fill(title);
        await safe.getByLabel('What happened?').fill('Made-up example: a laptop of support was stolen from a car. The disk was locked.');
        await press(safe, /^Our own data/);
        await press(safe, 'Write it down');
        await expect(done(safe)).toContainText('The breach is written down');
    });
    await g.step(safe, { who: 'Compliance and privacy', title: 'The first step', do: ['Tap **Write down: Stop it**, write **All sessions of this person ended**, tap **Save the step**.'], see: '**The step is done.** It says how many are still to go.', look: card }, async () => {
        const show = card.getByRole('button', { name: /^Show the steps/ });
        if (await show.isVisible()) await show.click();
        await card.getByRole('button', { name: 'Write down: Stop it' }).click();
        await card.getByLabel('What was done?').fill('All sessions of this person ended.');
        await card.getByRole('button', { name: 'Save the step' }).click();
        await expect(done(safe)).toContainText('The step is done');
    });
    const numbers = await g.as('11', /HQ/);
    await g.step(numbers, { who: 'Data analyst', title: 'Numbers, never names', do: ['Open **Trends**.'], see: 'Only sums, and nothing at all when too few centres stand behind a number.' }, async () => {
        await menu(numbers, 'Trends');
        await expect(numbers.getByRole('heading', { level: 2 }).first()).toBeVisible();
    });
    await g.step(boss, { who: 'HQ super admin', title: 'Who is called at night?', do: ['Open **On call**.'], see: 'Who is on call, what the program looks at each minute, and what was slow or broken.' }, async () => {
        await menu(boss, 'On call');
        await expect(boss.getByRole('heading', { name: 'Who is on call' })).toBeVisible();
    });
    await g.step(boss, { who: 'HQ super admin', title: 'May we open?', do: ['Open **Launch**.'], see: 'The list of everything that has to be true before real patients come. Nobody can jump over it.' }, async () => {
        await menu(boss, 'Launch');
        await expect(boss.getByRole('heading', { level: 2 }).first()).toBeVisible();
    });
    const sales = await g.as('04', /HQ/);
    await g.step(sales, { who: 'Sales', title: 'Change the website', do: ['Open **Website**. Change the **Small line** and tap **Save the draft**.', 'Tap **Ask for a second look**.'], see: '**A second person can look now.** Nobody can change the website alone.' }, async () => {
        await menu(sales, 'Website');
        await expect(sales.getByLabel('Small line')).toBeVisible();
        // Our own one of an earlier run goes away. Nobody else's does.
        const ours = await sales.getByLabel('Small line').inputValue() === 'For every clinic in South Africa';
        for (const name of ['Take it back', 'Throw the draft away']) if (ours && await sales.getByRole('button', { name }).count()) { await press(sales, name); await expect(sales.getByRole('button', { name })).toHaveCount(0); }
        if (await sales.getByRole('button', { name: /^(Take it back|Throw the draft away)$/ }).count()) throw new Error('Somebody works on the website. Their draft stays as it is.');
        await sales.getByLabel('Small line').fill('For every clinic in South Africa');
        await press(sales, 'Save the draft');
        await expect(done(sales)).toContainText('Saved');
        await press(sales, 'Ask for a second look');
        await expect(done(sales)).toContainText('A second person can look now');
    });
    await g.step(country, { who: 'Country manager', title: 'The second look', do: ['Open **Website**. Read it. Write **Please say it shorter** and tap **Send it back**.'], see: 'The draft goes back with your words. With **Put it online** the whole world would see it.' }, async () => {
        await menu(country, 'Website');
        await expect(country.getByRole('button', { name: 'Put it online' })).toBeVisible();
        await country.getByLabel('Or say what should change').fill('Please say it shorter');
        await press(country, 'Send it back');
        await expect(done(country)).toBeVisible();
    });
    await sales.reload();
    await press(sales, 'Throw the draft away');
    await expect(done(sales)).toBeVisible();
    const piece = `Test ${stamp()}: a calm Monday`;
    await g.step(sales, { who: 'Sales', title: 'Write a piece of news', do: ['Open **Website** and tap **Write news**, then **Write a new piece**.', 'Headline **A calm Monday**, short text **Three things to do on Friday**, and a few sentences as the piece. At **Online from** choose today.', 'Tap **Save the draft**, then **Ask for a second look**.'], see: '**A second person can look now.** The plan shows the next two weeks, and which days are empty.', also: ['Begin with one of our 14 drafts instead. Read each word before you use it.'] }, async () => {
        await menu(sales, 'Website');
        await press(sales, 'Write news');
        await press(sales, 'Write a new piece');
        await sales.getByLabel('Headline').fill(piece);
        await sales.getByLabel('Short text for the list').fill('Three things to do on Friday.');
        await sales.getByLabel('The piece').fill('Most trouble of a Monday begins on a Friday afternoon, and it can be avoided.\n\n## On Friday\n- Call who comes first\n- Fill the printer');
        await sales.getByLabel('Online from').fill(new Date(Date.now() + 2 * 3_600_000).toISOString().slice(0, 10));
        await press(sales, 'Save the draft');
        await expect(done(sales)).toContainText('Saved');
        await press(sales, 'Ask for a second look');
        await expect(done(sales)).toContainText('A second person can look now');
    });
    await g.step(country, { who: 'Country manager', title: 'Agree, and read it outside', do: ['Open **Website**, **Write news**, and open the piece.', 'Read it and tap **Yes, I agree**.', 'Open **blackandwhitemedical.com/news** in a private window.'], see: 'The piece stands on top of the news, with buttons to share it.', also: ['Tap **Take it off the website** afterwards, so the news stay clean.'] }, async () => {
        await menu(country, 'Website');
        await press(country, 'Write news');
        await country.getByRole('button', { name: `Open ${piece}` }).click();
        await press(country, 'Yes, I agree');
        await expect(done(country)).toContainText('Agreed');
        const reader = await g.page();
        await reader.goto('/news');
        await expect(reader.getByRole('link', { name: new RegExp(piece) })).toBeVisible();
        await reader.context().close();
    });
    await press(country, 'Take it off the website');
    await expect(done(country)).toContainText('You can change it again');
    await sales.reload();
    await press(sales, 'Throw the draft away');
    await expect(done(sales)).toBeVisible();
    g.end();
});
