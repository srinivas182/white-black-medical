import { newKey } from '@bwm/domain/bill';
import { listAge, type WardPack } from '@bwm/domain/ward-paper';
import { ArrowLeft, Lock, Printer, Wifi, WifiOff } from 'lucide-react';
import { useEffect, useState } from 'react';
import { Button, Card, Notice, Pill } from '@/kit/ui';
import { Numbers, WardPaper } from '@/kit/wardpaper';
import { savePrint, sheetsOf, type Owner } from './box';
import { fetchWards, sendPrints } from './line';
import { unseal } from './lock';
import { small } from './parts';

/** The lists of the wards, as the server last gave them. Here they can only be read and printed: writing goes on paper. */
export function WardDesk({ me, code, onLock, onBack }: { me: Owner; code: CryptoKey; onLock: () => void; onBack?: () => void }) {
    const [pack, setPack] = useState<WardPack | null | undefined>(undefined);
    const [line, setLine] = useState(false);
    const [now, setNow] = useState(() => Date.now() + me.skew);
    const [print, setPrint] = useState('');
    useEffect(() => { void (async () => { const kept = await sheetsOf(me.id); setPack(kept ? await unseal<WardPack>(code, kept.sealed) : null); })().catch(() => setPack(null)); }, [me.id, code]);
    useEffect(() => {
        const look = async () => { setNow(Date.now() + me.skew); const got = await fetchWards(); setLine('ok' in got); if ('ok' in got && got.ok.person.id === me.id) await sendPrints(me.id); };
        void look().catch(() => null);
        const timer = setInterval(() => void look().catch(() => null), 30_000);
        return () => clearInterval(timer);
    }, [me]);
    // The paper comes on the screen first. A printer that is asked too early prints the page before.
    useEffect(() => {
        const s = pack?.wards.find((w) => w.id === print);
        if (!s) return;
        void savePrint({ key: newKey(), person: me.id, ward: s.id, people: s.rows.length, at: new Date(Date.now() + me.skew).toISOString() });
        const timer = setTimeout(() => window.print(), 100);
        return () => clearTimeout(timer);
    }, [print, pack, me]);
    const over = !!pack && now > Date.parse(pack.until);
    const sheet = over ? undefined : pack?.wards.find((w) => w.id === print);
    if (sheet && pack) return <main data-area="centres" className="mx-auto max-w-[56rem] p-4 sm:p-8 print:max-w-none print:p-0"><div className="mb-6 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => setPrint('')}>Back</Button><Button icon={Printer} onClick={() => window.print()}>Print again</Button></div><WardPaper s={sheet} centre={pack.centre.name} by={me.name} numbers={pack.numbers} age={listAge(sheet.at, now).words} /></main>;
    const age = pack ? listAge(pack.now, now) : null;
    return (
        <main data-area="centres" className="mx-auto w-full max-w-[56rem] p-4 pb-16 lg:p-8">
            <header className="mb-4 flex flex-wrap items-center gap-3"><h1 className="min-w-48 flex-1 text-[1.65rem] lg:text-[2rem]"><span className="block font-sans text-base font-normal break-words text-mute">{me.centre}, {me.name}</span>The lists of the wards</h1><span role="status"><Pill area={line ? 'money' : 'day'} icon={line ? Wifi : WifiOff}>{line ? 'Internet is there' : 'No internet'}</Pill></span>{onBack && <Button quiet className={small} onClick={onBack}>The desk</Button>}<Button quiet icon={Lock} className={small} onClick={onLock}>Lock</Button></header>
            {line && <Notice message={{ kind: 'done', title: 'The internet is there', text: 'You wrote on paper? Type it in under Beds, Without network. There you also find a fresh list.' }} />}
            {pack === undefined && <p className="text-xl">One moment</p>}
            {(pack === null || over) && <Card title="No list lies here any more"><p>It was too old, or you signed out. Write down by hand who lies where, and call with the numbers of the card on the wall.</p></Card>}
            {pack && !over && <>
                <section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">Print the list of your ward</h2><p className="mt-1 text-lg">Then write on paper, each line with time and name.</p>{age && <p className={`mt-1 ${age.old ? 'font-semibold text-[#8a1734]' : ''}`}>This list is {age.words}.{age.old && ' Look at each bed: somebody may have moved.'}</p>}</section>
                {pack.wards.length === 0 ? <Card title="You work on no ward now" className="mt-4"><p>So there is no list for you here.</p></Card> : <ul className="mt-4 grid gap-3" aria-label="Wards">{pack.wards.map((w) => <li key={w.id} className="flex flex-wrap items-center justify-between gap-3 rounded-3xl border-2 border-line p-4"><div className="min-w-0"><b className="font-head text-xl break-words">{w.name}</b><p className="text-mute">{w.rows.length} {w.rows.length === 1 ? 'patient' : 'patients'}</p></div><Button icon={Printer} className="min-h-14" aria-label={`Print the list of ${w.name}`} onClick={() => setPrint(w.id)}>Print</Button></li>)}</ul>}
                <Card title="Phone numbers" className="mt-4"><Numbers list={pack.numbers} /></Card>
            </>}
        </main>
    );
}
