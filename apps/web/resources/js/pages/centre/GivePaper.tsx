import { closedWords, dueTime, lineOrder, paperSlots, type GiveSheet } from '@bwm/domain/medicine-round';
import { allergyText } from '@bwm/domain/hospital-day';
import { orderWords } from '@bwm/domain/stay-medicines';
import { cssText } from '@bwm/domain/ward-paper';
import { router } from '@inertiajs/react';
import { ArrowLeft, Printer } from 'lucide-react';
import { at } from '@/kit/calls';
import { CentreShell } from '@/kit/CentreShell';
import { day } from '@/kit/money';
import type { CentreFrame } from '@/kit/page';
import { Button } from '@/kit/ui';
import { usePageCss } from '@/kit/wardpaper';

const cell = 'border border-ink px-2 py-2.5 text-left align-top';

/** To write on when there is no network. Typed in afterwards, with the real times. */
export default function GivePaper({ sheet: s, ...frame }: CentreFrame & { sheet: GiveSheet }) {
    usePageCss(`@page { size: A4; margin: 14mm 12mm 16mm; @bottom-left { content: ${cssText(`${s.patient.name}, born ${day(s.patient.birthDate)}, file ${s.patient.number}. As it was on ${at(s.at)}`)}; font: 9pt sans-serif; } @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 9pt sans-serif; } }`);
    return (
        <CentreShell at="beds" title="Paper for the medicine round" frame={frame}>
            <div className="mb-4 flex flex-wrap gap-2.5 print:hidden"><Button quiet icon={ArrowLeft} onClick={() => router.visit(`/centre/stays/${s.id}/give`)}>Give medicines</Button><Button icon={Printer} onClick={() => window.print()}>Print</Button></div>
            <article aria-label="Paper for the medicine round" className="rounded-3xl border border-line bg-white p-5 print:border-0 print:p-0">
                <header className="flex flex-wrap items-end justify-between gap-4 border-b-2 border-ink pb-3"><div className="min-w-0"><p className="break-words">{frame.centre.name}</p><h2 className="text-3xl break-words">{s.patient.name}</h2><p>Born {day(s.patient.birthDate)}, file {s.patient.number}. {s.place}</p></div><p className="font-head text-lg font-bold">As it was on {at(s.at)}</p></header>
                <p className="border-b border-line py-2.5 break-words"><b>Allergies:</b> {allergyText(s.allergies)}</p>
                {s.nothing && <p className="border-b border-line py-2.5 text-lg break-words"><b>NOTHING BY MOUTH.</b> {s.nothing.words}</p>}
                <p className="border-b border-line py-2.5">For the time without network, 12 hours at most. A doctor may have changed something since: ask. Type it in afterwards, with the time of each one.</p>
                {s.lines.length === 0 && <p className="py-6 text-lg">No signed medicine stands here.</p>}
                <ol>{lineOrder(s.lines).map((l, i) => { const slots = paperSlots(l); return <li key={l.id} className="break-inside-avoid border-b-2 border-ink py-3">
                    <h3 className="text-xl break-words">{i + 1}. {l.name} {l.strength}</h3><p className="text-lg break-words">{orderWords(l)}{l.spelled && ` (${l.spelled})`}</p>{l.words && <p className="break-words">{l.words}</p>}
                    {l.closed && <p className="font-bold">{closedWords[l.closed].title.toUpperCase()}</p>}{l.inTheWay.includes('allergy') && <p className="font-bold">SAME WORD IN THE ALLERGIES</p>}{l.two && <p className="font-bold">NEEDS A SECOND PERSON</p>}
                    <p>{l.last ? `Last given ${at(l.last.at)}` : 'Not given yet, as far as it is written'}{l.need && `. ${l.need.given} in the last 24 hours${l.need.next ? `, possible again at ${dueTime(l.need.next.replace(' ', 'T'), s.at)}` : ''}`}</p>
                    {(slots.length > 0 || l.need) && <div className="mt-2 overflow-x-auto"><table className="w-full border-collapse"><thead><tr>{['For', 'Given at', 'Or: why not', 'Name', 'Second name'].map((h) => <th key={h} scope="col" className={cell}>{h}</th>)}</tr></thead><tbody>{(l.need ? ['', '', ''] : slots.map((x) => `${dueTime(x.due, s.at)}${x.state === 'ready' ? ', prepared' : ''}`)).map((x, k) => <tr key={k} className="h-12"><td className={cell}>{x}</td><td className={cell} /><td className={cell} /><td className={cell} /><td className={cell} /></tr>)}</tbody></table></div>}
                </li>; })}</ol>
            </article>
        </CentreShell>
    );
}
