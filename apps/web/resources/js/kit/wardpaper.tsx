import { allergyFrom, cssText, paperRules, type CardNumber, type Sheet } from '@bwm/domain/ward-paper';
import { dues, urgencies } from '@bwm/domain/ward-round';
import { useEffect } from 'react';
import { day } from './money';

/** Rules for the printed page. Our own content policy lets no style element in, a style sheet made by the program is fine. */
export function usePageCss(css: string) {
    useEffect(() => {
        const sheet = new CSSStyleSheet();
        sheet.replaceSync(css);
        document.adoptedStyleSheets = [...document.adoptedStyleSheets, sheet];
        return () => { document.adoptedStyleSheets = document.adoptedStyleSheets.filter((x) => x !== sheet); };
    }, [css]);
}

const Box = () => <span aria-hidden className="inline-block size-5 shrink-0 rounded border-2 border-ink align-middle" />;
/** Room to write: time, what, name. */
const Lines = ({ n }: { n: number }) => <div className="mt-2">{Array.from({ length: n }, (_, i) => <div key={i} className="grid h-9 grid-cols-[4.5rem_1fr_9rem] gap-3">{[0, 1, 2].map((k) => <span key={k} className="border-b border-ink" />)}</div>)}</div>;
export const Numbers = ({ list, big }: { list: CardNumber[]; big?: boolean }) => list.length === 0 ? <p>No number is written down yet.</p> : <ul className={big ? '' : 'grid gap-x-8 sm:grid-cols-2 print:grid-cols-2'}>{list.map((n, i) => <li key={n.id || `next-${i}`} className={`flex flex-wrap items-baseline justify-between gap-x-4 border-b border-line ${big ? 'py-3 text-xl' : 'py-1.5'}`}><span className="min-w-0 break-words">{n.title}</span><a href={`tel:${n.phone.replace(/[^\d+*#]/g, '')}`} className={`num inline-flex min-h-11 min-w-11 items-center font-bold print:min-h-0 ${big ? 'text-3xl' : 'text-lg'}`}>{n.phone}</a></li>)}</ul>;

/**
 * The list of one ward. The same paper with network, and from the locked list of a computer.
 * It never says "no allergies": an empty place only means that nobody wrote something down.
 */
export function WardPaper({ s, centre, by, numbers, age }: { s: Sheet; centre: string; by: string; numbers: CardNumber[]; /** How old the list is, when it comes from the computer. */ age?: string }) {
    const made = `${day(s.shown.slice(0, 10))}, ${s.shown.slice(11)}`;
    // Loose pages have to find their way back: ward, time and number on each of them.
    usePageCss(`@page { size: A4; margin: 14mm 12mm 16mm; @bottom-left { content: ${cssText(`${s.name}, as it was on ${made}. Names of patients: keep it with you`)}; font: 9pt sans-serif; } @bottom-right { content: "Page " counter(page) " of " counter(pages); font: 9pt sans-serif; } }`);
    return (
        <article aria-label={`List of ${s.name}`}>
            <header className="flex flex-wrap items-end justify-between gap-4 border-b-2 border-ink pb-3"><div><p className="break-words">{centre}</p><h1 className="text-3xl break-words">{s.name}</h1></div><div className="sm:text-right print:text-right"><p className="font-head text-lg font-bold">As it was on {made}</p><p>{s.rows.length} {s.rows.length === 1 ? 'patient' : 'patients'}{age && `, ${age}`}</p></div></header>
            <p className="border-b border-line py-2.5"><b>Write each line with time and name.</b> No medicines stand here: use the medicine paper of your hospital. Somebody is in danger? The emergency call of your hospital, not this paper.</p>
            {s.rows.length === 0 && <p className="py-6 text-lg">Nobody has a bed here.</p>}
            {s.rows.map((r) => (
                <section key={r.id} aria-label={r.name} className="grid break-inside-avoid grid-cols-[3.5rem_1fr] gap-x-3 border-b-2 border-ink py-3">
                    <p className="text-center"><span className="block text-sm">Bed</span><b className="num text-2xl break-words">{r.bed}</b></p>
                    <div className="min-w-0">
                        <h2 className="text-xl break-words">{r.name}</h2>
                        <p>Born {day(r.born)}, file {r.file}, day {r.day}{r.ready ? ', may go home' : r.likely ? `, home about ${day(r.likely)}` : ''}</p>
                        {r.why && <p className="break-words"><b>Here because:</b> {r.why}</p>}
                        <p className="mt-1 rounded-lg border-2 border-ink px-2 py-1 break-words"><b>Allergies:</b> {r.allergies.length ? r.allergies.map((a) => `${a.words} (${allergyFrom[a.from]}, ${day(a.day)})`).join('; ') : <b>nobody wrote anything down. Ask the patient.</b>}</p>
                        {r.calls.map((c, i) => <p key={i} className="mt-1 break-words"><b>{c.coming ? `${c.doctor} comes` : `Waits for ${c.doctor}`}:</b> {urgencies[c.urgency].title.toLowerCase()}, called {day(c.at.slice(0, 10))}, {c.at.slice(11)}</p>)}
                        {r.tasks.length > 0 && <ul className="mt-1.5">{r.tasks.map((t, i) => <li key={i} className="grid grid-cols-[1.5rem_1fr_9rem] items-end gap-2 py-1"><Box /><span className="min-w-0 break-words">{t.words} <span className="text-mute">({t.at ? `${t.at.slice(0, 10) === s.shown.slice(0, 10) ? '' : `${day(t.at.slice(0, 10))}, `}${t.at.slice(11)}` : dues[t.due].toLowerCase()})</span></span><span className="border-b border-ink text-sm text-mute">Time, name</span></li>)}</ul>}
                        <Lines n={paperRules.lines} />
                    </div>
                </section>
            ))}
            <section className="break-inside-avoid border-b border-line py-3"><h2 className="text-xl">Came while there was no network</h2><p className="text-mute">Name, birth date, bed, time</p>{[0, 1, 2].map((i) => <div key={i} className="h-9 border-b border-ink" />)}{s.free.length > 0 && <p className="mt-2"><b>Without a patient on this list:</b> bed {s.free.join(', ')}. Look before you use one.</p>}</section>
            <section className="break-inside-avoid py-3"><h2 className="text-xl">Phone numbers</h2><Numbers list={numbers} /></section>
            <footer className="break-inside-avoid border-2 border-ink p-3"><p><b>When the network is back:</b> type in every line, under Beds, Without network. Somebody else compares. Then the paper goes where your hospital says, and never into the normal bin.</p><p className="mt-1">Printed by {by}. Who keeps this list? <span className="inline-block w-48 border-b border-ink">&nbsp;</span></p></footer>
        </article>
    );
}
