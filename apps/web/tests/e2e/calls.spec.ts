import { execFileSync } from 'node:child_process';
import { expect, test, type Page } from '@playwright/test';
import { done, looksRight, menu, number, setUpSecondStep, signIn, someone } from './people';

// The browser plays a camera and a microphone. Everything after that is a real call between two browsers.
test.use({ launchOptions: { executablePath: process.env.CHROMIUM_PATH || undefined, args: ['--use-fake-device-for-media-stream', '--use-fake-ui-for-media-stream', '--allow-loopback-in-peer-connection'] } });

const php = (code: string) => execFileSync('php', ['artisan', 'tinker', '--execute', code]);
const moves = (page: Page, name: RegExp) => expect.poll(() => page.getByLabel(name).evaluate((v) => (v as HTMLVideoElement).videoWidth > 0 && (v as HTMLVideoElement).currentTime > 0).catch(() => false), { timeout: 25_000 }).toBe(true);
/** The sound really arrives: it is loud, not only connected. */
const hears = (page: Page, who = 0) => expect.poll(() => page.evaluate(async (n) => {
    const stream = document.querySelectorAll('audio')[n]?.srcObject as MediaStream | null;
    if (!stream?.getAudioTracks().length) return 0;
    const ears = new AudioContext();
    await ears.resume();
    const meter = ears.createAnalyser();
    ears.createMediaStreamSource(new MediaStream(stream.getAudioTracks())).connect(meter);
    const data = new Uint8Array(meter.fftSize);
    let most = 0;
    for (let i = 0; i < 24; i++) { await new Promise((r) => setTimeout(r, 100)); meter.getByteTimeDomainData(data); most = Math.max(most, ...data.map((x) => Math.abs(x - 128))); }
    await ears.close();
    return most;
}, who), { timeout: 25_000 }).toBeGreaterThan(3);

async function bothSides(page: Page, browser: Parameters<typeof someone>[0], phones: [string, string], centre: string, ...more: string[]) {
    const [owner, patient] = phones;
    execFileSync('php', ['artisan', 'demo:centre', owner, centre, `--call=${patient}`, ...more]);
    await signIn(page, patient);
    // The account knows this person already, so the door asks for the birth date.
    await page.getByLabel('Your birth date').fill('1991-04-17');
    await page.getByRole('button', { name: 'Open', exact: true }).click();
    await expect(page.getByLabel('Your birth date')).toHaveCount(0);
    await menu(page, 'Visits');
    await page.getByRole('button', { name: /^Open the visit of Zanele/ }).first().click();
    await page.getByRole('button', { name: 'Go to the online waiting room' }).click();
    await expect(page.getByRole('heading', { name: 'Read this first' })).toBeVisible();
    const desk = await someone(browser);
    await signIn(desk, owner);
    await desk.getByRole('button', { name: new RegExp(centre) }).click();
    await setUpSecondStep(desk);
    await desk.getByRole('button', { name: new RegExp(centre) }).click();
    return desk;
}
async function agree(page: Page, want: RegExp) {
    await page.getByRole('button', { name: want }).click();
    await page.getByLabel(/^Where are you now/).fill('12 Vilakazi Street, Soweto');
    await page.getByRole('checkbox', { name: /^I have read this/ }).check();
    await page.getByRole('button', { name: 'Go to the waiting room' }).click();
    await expect(page.getByRole('heading', { name: 'You are in the waiting room' })).toBeVisible();
}

/** The words of a message as the person gets them. */
const link = (centre: string, template: string) => execFileSync('php', ['artisan', 'tinker', '--execute', `$c = App\\Centres\\Centre::where('name', '${centre}')->sole(); echo app(App\\Tenancy\\CentreContext::class)->run($c->id, fn () => App\\Messages\\CentreMessage::where('template', '${template}')->latest()->first()->values['link']);`]).toString().match(/http\S+/)![0];
/** The doctor asks, the patient says yes, and somebody translates from another place. */
async function interpreter(desk: Page, page: Page, browser: Parameters<typeof someone>[0], centre: string) {
    await desk.getByRole('button', { name: 'Ask an interpreter' }).click();
    await desk.getByRole('button', { name: /^An interpreter/ }).click();
    await desk.getByLabel('Name of the interpreter').fill('Lindiwe Zulu');
    await desk.getByLabel('Language').fill('isiZulu');
    await desk.getByLabel('Mobile phone').fill(number());
    await desk.getByRole('button', { name: 'Ask the patient first' }).click();
    await expect(desk.getByText('Tick that this person is 18 or older', { exact: false }).first()).toBeVisible();
    await desk.getByRole('checkbox', { name: 'This person is 18 or older' }).check();
    await desk.getByRole('button', { name: 'Ask the patient first' }).click();
    await expect(page.getByRole('heading', { name: 'May Lindiwe Zulu translate for you?' })).toBeVisible({ timeout: 15_000 });
    await looksRight(page, 'interpreter-yes');
    await page.getByRole('button', { name: 'Yes, that is fine' }).click();
    await expect(page.getByText('Will be here soon.', { exact: false })).toBeVisible();
    const third = await someone(browser);
    await third.goto(link(centre, 'interpreter_asked'));
    await expect(third).toHaveURL(/\/call$/);
    await third.getByRole('button', { name: 'Go on' }).click();
    await expect(third.getByText('Read the four points and tick the box.')).toBeVisible();
    await looksRight(third, 'interpreter-promise');
    await third.getByRole('checkbox', { name: 'I promise all four' }).check();
    await third.getByRole('button', { name: 'Go on' }).click();
    await third.getByRole('button', { name: 'Start talking' }).click();
    // Each of the three hears both others.
    for (const p of [desk, page, third]) { await expect(p.getByTestId('third')).toBeVisible({ timeout: 25_000 }); await hears(p, 0); await hears(p, 1); }
    return third;
}

test('an online visit: yes, waiting room, video, weak line, chat with a photo, note, and the end', async ({ page, browser }, info) => {
    test.skip(info.project.name === 'laptop', 'A call is heavy work for the test computer, and this size looks like the large one');
    test.setTimeout(240_000);
    const [owner, patient] = [number(), number()];
    const centre = `Online ${owner.slice(4)}`;
    const desk = await bothSides(page, browser, [owner, patient], centre);
    await page.getByRole('button', { name: 'Go to the waiting room' }).click();
    await expect(page.getByText('Read the points and tick the box.').first()).toBeVisible();
    await page.getByRole('button', { name: /^Video/ }).click();
    await page.getByRole('button', { name: 'Try camera and microphone' }).click();
    await moves(page, /^Your own picture/);
    await looksRight(page, 'call-agree');
    await agree(page, /^Video/);
    await looksRight(page, 'call-waiting');

    await menu(desk, 'Online');
    await expect(desk.getByRole('heading', { name: 'Zanele Dube waits for you' })).toBeVisible();
    await looksRight(desk, 'call-list');
    await desk.getByRole('button', { name: 'Open the room', exact: true }).click();
    await desk.getByRole('button', { name: 'Let Zanele in' }).click();
    await expect(page.getByRole('heading', { name: 'Dr Naledi Mokoena is ready for you' })).toBeVisible({ timeout: 15_000 });
    await desk.getByRole('button', { name: 'Start the video' }).click();
    await page.getByRole('button', { name: 'Start the video' }).click();
    await moves(page, /^Picture of Dr Naledi Mokoena/);
    await moves(desk, /^Picture of Zanele Dube/);
    await hears(page);
    await hears(desk);
    // A prescription next to the call. The line stays open.
    await desk.getByRole('button', { name: 'Write a prescription' }).click();
    await desk.getByLabel('Qualification').fill('MBChB');
    await desk.getByLabel('Number at the HPCSA').fill('MP 0123456');
    await desk.getByRole('button', { name: 'Save my numbers' }).click();
    await expect(desk.getByLabel('Name on the box')).toBeVisible();
    await looksRight(desk, 'call-script');
    await moves(desk, /^Picture of Zanele Dube/);
    await desk.getByRole('button', { name: 'Back', exact: true }).click();

    await page.getByLabel('Your message').fill('My arm itches since Monday.');
    await page.getByLabel('Choose a photo').setInputFiles('resources/demo/sunrise.png');
    await expect(page.getByText('Good to see? Then send it.')).toBeVisible();
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(desk.getByText('My arm itches since Monday.')).toBeVisible({ timeout: 15_000 });
    await desk.getByLabel('Your message').fill('Thank you, I see it.');
    await desk.getByRole('button', { name: 'Send', exact: true }).click();
    await desk.getByLabel('Why the person came').fill('Itching arm for four days');
    await expect(desk.getByText(/^Kept as a draft/)).toBeVisible();
    await looksRight(desk, 'call-room');
    await expect(page.getByText('Thank you, I see it.')).toBeVisible({ timeout: 15_000 });
    await looksRight(page, 'call-talking');

    // A weak line takes the pictures away. The voice stays, and the call was never cut by the chat.
    await page.getByRole('button', { name: 'Play a weak line' }).click();
    await expect(page.getByText('We turned the pictures off')).toBeVisible({ timeout: 25_000 });
    await expect(page.getByLabel(/^Picture of/)).toHaveCount(0);
    await expect(desk.getByLabel(/^Picture of/)).toHaveCount(0, { timeout: 20_000 });
    await hears(page);
    await hears(desk);
    await looksRight(page, 'call-weak');
    await page.getByRole('button', { name: 'Make the line good again' }).click();
    await page.getByRole('button', { name: 'Picture on again' }).click({ timeout: 25_000 });
    await moves(desk, /^Picture of Zanele Dube/);

    await desk.getByRole('button', { name: 'Finish the visit' }).click();
    await desk.getByRole('button', { name: /^Online was enough/ }).click();
    await desk.getByRole('button', { name: 'Yes, finish' }).click();
    await expect(desk.getByText('Say how you know who this is.').first()).toBeVisible();
    await desk.getByRole('button', { name: 'I know this person' }).click();
    await looksRight(desk, 'call-finish');
    await desk.getByRole('button', { name: 'Yes, finish' }).click();
    await expect(done(desk)).toContainText('The visit is finished');
    await expect(page.getByRole('heading', { name: 'The visit is finished' })).toBeVisible({ timeout: 15_000 });
    await expect(page.getByRole('button', { name: 'Start the video' })).toHaveCount(0);
    await desk.getByRole('button', { name: 'Read and sign the note' }).click();
    await expect(desk.getByLabel('Why the person came')).toHaveValue('Itching arm for four days');
    await desk.getByRole('button', { name: 'Sign the note' }).click();
    await expect(done(desk)).toContainText('Signed');
});

test('an online visit only in writing', async ({ page, browser }) => {
    test.setTimeout(150_000);
    const owner = number();
    const desk = await bothSides(page, browser, [owner, number()], `Writes ${owner.slice(4)}`);
    await agree(page, /^Only write/);
    await menu(desk, 'Online');
    await desk.getByRole('button', { name: 'Open the room', exact: true }).click();
    await desk.getByRole('button', { name: 'Let Zanele in' }).click();
    await expect(page.getByRole('heading', { name: 'Dr Naledi Mokoena is in the chat' })).toBeVisible({ timeout: 15_000 });
    await expect(desk.getByText('Wants to write only.')).toBeVisible();
    await expect(desk.getByRole('button', { name: /^Start/ })).toHaveCount(0);
    await page.getByLabel('Your message').fill('Is this tablet safe with my other one?');
    await page.getByRole('button', { name: 'Send', exact: true }).click();
    await expect(desk.getByText('Is this tablet safe', { exact: false })).toBeVisible({ timeout: 15_000 });
});

test('an interpreter joins, only with a yes and a promise, and goes out again', async ({ page, browser }, info) => {
    test.skip(['laptop', 'small-phone'].includes(info.project.name), 'Three calls at once are heavy work for the test computer');
    test.setTimeout(240_000);
    const owner = number();
    const centre = `Tolk ${owner.slice(4)}`;
    const desk = await bothSides(page, browser, [owner, number()], centre, '--talks');
    await agree(page, /^Voice/);
    await menu(desk, 'Online');
    await desk.getByRole('button', { name: 'Open the room', exact: true }).click();
    await desk.getByRole('button', { name: 'Let Zanele in' }).click();
    await desk.getByRole('button', { name: 'Start talking' }).click();
    await page.getByRole('button', { name: 'Start talking' }).click({ timeout: 20_000 });
    await hears(page);
    const third = await interpreter(desk, page, browser, centre);
    await looksRight(third, 'interpreter-talks');
    await looksRight(desk, 'interpreter-room');
    await page.getByRole('button', { name: 'Send out' }).click();
    await expect(third.getByText('The call has ended.')).toBeVisible({ timeout: 15_000 });
    await expect(desk.getByTestId('third')).toHaveCount(0, { timeout: 15_000 });
    await hears(page);
    await third.reload();
    await expect(third.getByRole('heading', { name: 'This call is not open' })).toBeVisible();
});

test('the same call through a real LiveKit server, locked from end to end', async ({ page, browser }, info) => {
    test.skip(!process.env.LIVEKIT_URL || info.project.name !== 'computer', 'Only where a LiveKit server runs, as in our checks on GitHub');
    test.setTimeout(180_000);
    const owner = number();
    const centre = `LiveKit ${owner.slice(4)}`;
    const desk = await bothSides(page, browser, [owner, number()], centre, '--talks');
    php(`$c = App\\Centres\\Centre::where('name', '${centre}')->sole(); app(App\\Tenancy\\CentreContext::class)->run($c->id, function () { $k = App\\Connections\\CentreConnection::where('kind', 'call')->sole(); $k->update(['service' => 'livekit', 'keys' => ['url' => '${process.env.LIVEKIT_URL}', 'api_key' => 'devkey', 'api_secret' => 'secret'], 'test_ok' => null]); app(App\\Connections\\Connections::class)->test($k, null) || throw new Exception($k->test_note); });`);
    await agree(page, /^Video/);
    await menu(desk, 'Online');
    await desk.getByRole('button', { name: 'Open the room', exact: true }).click();
    await desk.getByRole('button', { name: 'Let Zanele in' }).click();
    await desk.getByRole('button', { name: 'Start the video' }).click();
    await page.getByRole('button', { name: 'Start the video' }).click({ timeout: 20_000 });
    await moves(page, /^Picture of Dr Naledi Mokoena/);
    await moves(desk, /^Picture of Zanele Dube/);
    await hears(page);
    await hears(desk);
    const third = await interpreter(desk, page, browser, centre);
    await moves(desk, /^Picture of Zanele Dube/);
    // The interpreter hears both and sees nobody.
    expect(await third.evaluate(() => [...document.querySelectorAll('video')].filter((v) => v.videoWidth > 0).length)).toBe(0);
    await desk.getByRole('button', { name: 'Interpreter goes out' }).click();
    await expect(third.getByText('The call has ended.')).toBeVisible({ timeout: 15_000 });
    await hears(desk);
    await page.getByRole('button', { name: 'Turn my picture off' }).click();
    await expect(desk.getByLabel(/^Picture of/)).toHaveCount(0, { timeout: 15_000 });
    await page.getByRole('button', { name: 'Turn my picture on' }).click();
    await moves(desk, /^Picture of Zanele Dube/);
    await desk.getByRole('button', { name: 'Finish the visit' }).click();
    await desk.getByRole('button', { name: /^Online was enough/ }).click();
    await desk.getByRole('button', { name: 'I know this person' }).click();
    await desk.getByRole('button', { name: 'Yes, finish' }).click();
    await expect(page.getByRole('heading', { name: 'The visit is finished' })).toBeVisible({ timeout: 15_000 });
});
