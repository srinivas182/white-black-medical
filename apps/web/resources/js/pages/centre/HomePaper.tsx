import type { HomeFile, HomeKind } from '@bwm/domain/going-home';
import { lineWords } from '@bwm/domain/stay-medicines';
import { Head, router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { PaperHead } from '@/kit/employers';
import { kindLook, kindOrder, when } from '@/kit/gohome';
import { ownStyle, type OwnLook } from '@/kit/look';
import { day } from '@/kit/money';
import { Button } from '@/kit/ui';

const first: HomeKind[] = ['now', 'call', 'home'];

/** The page in large letters. The warning signs stand on top, with the numbers beside them. */
export default function HomePaper({ file: f, lang: wish, emergency, paper }: { file: HomeFile; lang: string; emergency: { title: string; number: string }[]; paper: { centre: string; look: OwnLook; address: string | null } }) {
    const p = f.paper!;
    const lang = p.texts[wish] ? wish : 'en';
    const x = p.texts[lang]!;
    const contacts = p.lines.filter((l) => l.kind === 'contact');
    const box = 'mt-3 break-inside-avoid rounded-2xl border-[3px] p-4';
    const part = (k: HomeKind) => { const mine = p.lines.filter((l) => l.kind === k); const Icon = kindLook[k].icon; return mine.length > 0 && (
                <section key={k} className={`${box} ${k === 'now' ? 'border-bad' : k === 'call' ? 'border-ink' : 'border-line'}`}><h2 className="flex items-center gap-3 text-2xl"><Icon size={28} aria-hidden className="shrink-0" />{x[`title.${k}`]}</h2>
                    <ul className="mt-2 grid list-disc gap-1.5 pl-7">{mine.map((l) => <li key={l.key} className="break-words">{l.day && <b>{when(l)}: </b>}{x[l.key]}{l.phone && <b className="num block text-3xl">{l.phone}</b>}</li>)}</ul>
                    {k === 'now' && <p className="mt-3 flex flex-wrap gap-x-8 gap-y-1">{emergency.map((e) => <span key={e.number} lang="en">{e.title}: <b className="num text-3xl">{e.number}</b></span>)}</p>}
                    {k === 'call' && contacts.length > 0 && <p className="num mt-3 text-3xl font-bold">{contacts.map((c) => c.phone).join(' / ')}</p>}
                </section>);
    };
    return (
        <main className="mx-auto max-w-[52rem] p-4 text-xl leading-relaxed sm:p-8 print:max-w-none print:p-0" style={ownStyle(paper.look.colour)}>
            <Head title="Page for home" />
            <div className="mb-6 flex flex-wrap gap-2.5 text-base print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/going-home/${f.stay}`)}>Back</Button><Button icon={Printer} className="max-sm:flex-1" onClick={() => window.print()}>Print or save as PDF</Button>{p.langs.length > 1 && p.langs.map((l) => <Button key={l.key} quiet={l.key !== lang} aria-pressed={l.key === lang} onClick={() => router.visit(`/centre/going-home/${f.stay}/paper?lang=${l.key}`)}>{l.title}</Button>)}</div>
            <header className="border-b-2 border-ink pb-4"><PaperHead look={paper.look} centre={paper.centre} address={paper.address} /><h1 className="mt-4 text-4xl break-words">{f.patient.name}</h1><p>Born {day(f.patient.birthDate)}, file {f.patient.number}</p></header>
            <div lang={lang}>{first.map(part)}</div>
            <section className={`${box} border-line`}><h2 className="text-2xl">Medicines at home</h2>{f.medicines?.old && <p className="mt-2 font-bold">Something changed after this list was written. Ask before you go which list counts.</p>}{f.medicines ? <ul className="mt-2 grid gap-2">{f.medicines.lines.map((l, i) => <li key={i} className="border-b border-line pb-2 break-words last:border-0"><b>{l.name}</b>: {l.state === 'stopped' ? lineWords('stopped') : l.how}<span className="block text-lg">{l.for}</span></li>)}</ul> : <p className="mt-2 font-bold">Ask before you go which medicines you take at home.</p>}</section>
            <div lang={lang}>{kindOrder.filter((k) => !first.includes(k)).map(part)}</div>
            <section className={`${box} border-line`}><h2 className="text-2xl">My questions</h2>{[1, 2, 3].map((i) => <p key={i} aria-hidden className="mt-9 border-t border-ink" />)}</section>
            <p className="mt-6 text-base">Signed by {p.signed!.by}, {day(p.signed!.at.slice(0, 10))}. Show this page to every doctor and nurse who sees you.</p>
        </main>
    );
}
