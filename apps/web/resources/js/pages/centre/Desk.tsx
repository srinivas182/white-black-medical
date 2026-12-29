import { codeError, deskRules } from '@bwm/domain/desk';
import { ExternalLink, Hand, MonitorCheck, MonitorX, ShieldCheck, Timer, WifiOff } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import type { Owner } from '@/desk/box';
import { CentreShell } from '@/kit/CentreShell';
import { BarList } from '@/kit/charts';
import { List } from '@/kit/List';
import { cleanDesk, keepHelper, markDesk } from '@/kit/offline';
import type { CentreFrame } from '@/kit/page';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Field, Notice, Pill, type Message } from '@/kit/ui';

interface Props extends CentreFrame {
    taps: { id: string; what: string; words: string; byHand: boolean; at: string; came: string; by: string }[];
    numbers: { week: number; byHand: number; longest: number }; kinds: { name: string; value: number }[];
}
const long = (m: number) => (m < 60 ? `${m} min` : `${Math.floor(m / 60)} h ${m % 60} min`);
const works = (): boolean => typeof indexedDB !== 'undefined' && !!globalThis.crypto?.subtle && 'serviceWorker' in navigator;

function GetReady({ me, old, onDone }: { me: string; /** A code is here already, from the lists of the wards. */ old: boolean; onDone: (o: Owner) => void }) {
    const [code, setCode] = useState('');
    const [again, setAgain] = useState('');
    const [errors, setErrors] = useState<{ code?: string; again?: string }>({});
    const [state, setState] = useState<'' | 'busy' | string>('');
    const save = async (e: FormEvent) => {
        e.preventDefault();
        const wrong = old ? null : codeError(code);
        if (!old && (wrong || code !== again)) { setErrors(wrong ? { code: wrong } : { again: 'The two are not the same.' }); return; }
        setErrors({}); setState('busy');
        try {
            const got = await (await import('@/desk/line')).fetchPack();
            if (!('ok' in got) || got.ok.person.id !== me) { setState('ok' in got ? 'Another centre is open. Load this page again.' : got.text); return; }
            if (!(await keepHelper())) { setState('This browser could not keep the page. Look if the internet is good, and try again.'); return; }
            const box = await import('@/desk/box');
            const mine = old ? await box.deskToo(got.ok) : await box.makeReady(got.ok, code);
            markDesk(true);
            onDone(mine);
        } catch { setState('This browser keeps nothing. Is it a private window? Open a normal one.'); }
    };
    return (
        <form noValidate onSubmit={(e) => void save(e)} className="grid gap-4">
            {old ? <p>You have a code on this computer already, for the lists of the wards. The same code opens the desk.</p> : <><p>Choose a code that only you know. You type it when there is no internet. We never see it, and nobody can tell it to you again.</p>
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="Your code" unit={`at least ${deskRules.codeLeast} letters or numbers`} htmlFor="desk-code" error={errors.code}><input id="desk-code" type="password" autoComplete="new-password" value={code} onChange={(e) => { setCode(e.target.value); setErrors({}); }} /></Field>
                <Field label="The same code again" htmlFor="desk-again" error={errors.again}><input id="desk-again" type="password" autoComplete="new-password" value={again} onChange={(e) => { setAgain(e.target.value); setErrors({}); }} /></Field>
            </div></>}
            {state && state !== 'busy' && <p role="alert" className="font-semibold text-bad">{state}</p>}
            <Button type="submit" icon={MonitorCheck} className="min-h-14 justify-self-start max-sm:w-full" disabled={state === 'busy'}>{state === 'busy' ? 'One moment' : 'Get this computer ready'}</Button>
        </form>
    );
}

/** Gets one computer ready for a day without internet, and shows what was done without it. */
export default function Desk({ taps, numbers: n, kinds, ...frame }: Props) {
    // Null: no desk here. Another use of the same code can be here all the same.
    const [mine, setMine] = useState<Owner | null | undefined>(undefined);
    const [old, setOld] = useState(false);
    const [told, setTold] = useState<Message | null>(null);
    const [lost, setLost] = useState(0);
    useEffect(() => { if (!works()) { setMine(null); return; } void import('@/desk/box').then((b) => b.owner(frame.me.id)).then((o) => { setOld(!!o); setMine(o && o.desk !== false ? o : null); }).catch(() => setMine(null)); }, [frame.me.id]);
    const off = async () => {
        const left = await cleanDesk(frame.me.id);
        setLost(left);
        if (left) setTold({ kind: 'stopped', title: 'Not yet', text: `${left === 1 ? 'One thing waits' : `${left} things wait`} on this computer. Open the desk, and it is sent.` });
        else { setOld(false); setMine(null); setTold({ kind: 'done', title: 'Taken off', text: 'Nothing of the desk is on this computer any more.' }); }
    };
    const away = async () => {
        const [box, line] = await Promise.all([import('@/desk/box'), import('@/desk/line')]);
        if (await box.throwAway(frame.me.id, (key) => line.sendLost(frame.me.id, key))) { markDesk((await box.owners()).length > 0); setLost(0); setOld(false); setMine(null); setTold({ kind: 'done', title: 'Taken off', text: 'It is in the list that something was thrown away. Write it down from your papers now.' }); } else setTold({ kind: 'failed', title: 'This did not work', text: 'Look if the internet is there, and try again.' });
    };
    return (
        <CentreShell at="desk" title="Without internet" frame={frame}>
            <Notice message={told} />
            <section className="hero flex flex-wrap items-center gap-4 rounded-3xl p-5 lg:p-7">
                <div className="min-w-60 flex-1"><h2 className="text-3xl">{mine ? 'This computer is ready' : 'Go on when the internet is gone'}</h2><p className="mt-1 text-lg">{mine ? 'When the line breaks, open the desk and type your code.' : 'Arrivals, people without appointment and cash. It is sent by itself when the line is back.'}</p></div>
                {mine && <Button icon={ExternalLink} className="min-h-14 max-sm:w-full" onClick={() => window.location.assign('/desk')}>Open the desk</Button>}
            </section>
            <Tiles tiles={[
                { area: mine ? 'money' : 'control', icon: mine ? MonitorCheck : MonitorX, value: mine === undefined ? '...' : mine ? 'Ready' : 'Not yet', label: 'This computer', note: 'For you, in this browser' },
                { area: 'support', icon: WifiOff, value: String(n.week), label: 'Done without internet', note: 'Last 7 days' },
                { area: 'day', icon: Timer, value: n.week ? long(n.longest) : 'None', label: 'Longest wait to send', note: 'Last 7 days' },
                { area: 'store', icon: Hand, value: String(n.byHand), label: 'Solved by hand', note: 'Did not fit any more' },
            ]} />
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card title={mine ? 'Ready until the end of the day' : 'Get this computer ready'} note={mine ? `Your papers from here carry the letters ${mine.tag}` : 'Once for each person and computer'}>
                    {mine === null && works() && <GetReady me={frame.me.id} old={old} onDone={(o) => { setMine(o); setTold({ kind: 'done', title: 'This computer is ready', text: 'Open the desk once now and try your code. Save the page as a bookmark.' }); }} />}
                    {mine === null && !works() && <p>This browser is too old for it, or it is a private window. Use a new Chrome, Edge, Firefox or Safari.</p>}
                    {mine && <><p>While you work with internet, the list of today is renewed every {deskRules.minutes} minutes. Put <b>{typeof window === 'undefined' ? '' : window.location.host}/desk</b> in your bookmarks: without internet you type it in, or tap it.</p><Button quiet icon={MonitorX} className="mt-4" onClick={() => void off()}>Take it off this computer</Button>{lost > 0 && <div className="mt-4 rounded-2xl bg-[#fde7ea] p-4"><p><b>Did you lose your code?</b> Then nobody can read what waits here, not even we. Take your papers and write it down again.</p><Button quiet className="mt-3" onClick={() => void away()}>Throw it away, I have my papers</Button></div>}</>}
                </Card>
                <Card title="What lies on this computer" action={<ShieldCheck size={26} aria-hidden className="shrink-0 text-k" />}>
                    <ul className="grid list-disc gap-1.5 pl-5"><li>Only today: names, file numbers, times, doctor and service.</li><li>Never ID numbers, phone numbers of the list, notes, illnesses or medical aids.</li><li>Locked with your code. It goes when you sign out, and at the end of the day.</li><li>A stolen computer is still a danger. Turn on the lock of the whole disk (BitLocker or FileVault).</li></ul>
                </Card>
            </div>
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-[1.4fr_1fr]">
                <Card title="What came in later" note="Nobody can change these lines">
                    <List rows={taps} id={(t) => t.id} caption="Done without internet" empty="Nothing yet. The internet was there for everything." columns={[
                        { title: 'What', cell: (t) => <span><b className="font-head text-lg">{t.what}</b><span className="block break-words text-mute">{t.words}</span></span> },
                        { title: 'Happened', cell: (t) => <span>{t.at}<span className="block text-mute">Sent {t.came}</span></span> },
                        { title: 'By', cell: (t) => <span className="break-words">{t.by}</span> },
                        { title: 'State', cell: (t) => <Pill area={t.byHand ? 'store' : 'money'}>{t.byHand ? 'By hand' : 'Arrived'}</Pill> },
                    ]} />
                </Card>
                <Card title="What it was" note="Last 7 days">{kinds.length ? <BarList rows={kinds} /> : <p>Nothing in these days.</p>}</Card>
            </div>
        </CentreShell>
    );
}
