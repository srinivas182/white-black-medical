import { land } from '@bwm/domain/place';
import { shownCode, type ScriptFile } from '@bwm/domain/script';
import { day } from './money';

/** The prescription on paper, with everything that regulation 33 asks for. */
export function ScriptPaper({ file: f, picture, site }: { file: ScriptFile; picture: string; site: string }) {
    const { prescriber: d, patient: p } = f;
    return (
        <article aria-label={`Prescription ${f.number}`} className="script-paper rounded-3xl border-[1.5px] border-line bg-white p-5 sm:p-7 print:rounded-none print:border-0 print:p-0">
            {f.signed === 'practice' && <p className="mb-4 border-2 border-ink p-2 text-center font-bold">PRACTICE ONLY. NOT A REAL PRESCRIPTION. GIVE NOTHING.</p>}
            <header className="flex flex-wrap justify-between gap-4 border-b-2 border-ink pb-4">
                <div className="min-w-0"><p className="font-head text-2xl font-bold break-words">{d.centre}</p><p className="whitespace-pre-line">{d.address}</p>{d.phone && <p>Phone {d.phone}</p>}</div>
                <div className="sm:text-right"><p className="font-head text-2xl font-bold">Prescription {f.number}</p><p>{day(f.day)}</p><p>Bring it before {day(f.present)}</p></div>
            </header>
            <div className="grid gap-4 border-b border-line py-4 sm:grid-cols-2 print:grid-cols-2">
                <div><p className="text-mute">Patient</p><p className="text-lg font-bold break-words">{p.name}</p><p>{p.age}, {p.sex}</p><p>ID number: {p.id || 'none in the file'}</p><p className="break-words">{p.address}</p></div>
                <div><p className="text-mute">Prescriber</p><p className="text-lg font-bold break-words">{d.name}</p><p>{d.qualification}</p><p>{land().offices.council.name} {d.registration}</p>{d.practice && <p>Practice {d.practice}</p>}</div>
            </div>
            <ol className="grid">{f.items.map((i, n) => (
                <li key={n} className="border-b border-line py-4 break-inside-avoid">
                    <p className="text-lg font-bold break-words">{n + 1}. {i.name} {i.strength}</p>
                    <p>{i.form}, <b>{i.quantity}{i.words && ` (${i.words})`} {i.unit}</b>, Schedule {i.schedule}</p>
                    <p className="break-words">{i.how}</p>
                    <p>{i.times === 1 ? 'No repeat' : `Repeat ${i.times - 1} ${i.times === 2 ? 'time' : 'times'}${i.every ? `, ${i.every} days between two times` : ''}, until ${day(i.until)}`}</p>
                </li>
            ))}</ol>
            <p className="py-3 break-words"><b>Allergies:</b> {f.allergies}</p>
            {f.reasons.map((r) => <p key={r.words} className="pb-2 break-words"><b>{r.words}.</b> The doctor writes: {r.because}</p>)}
            <footer className="grid items-end gap-5 pt-4 sm:grid-cols-2 print:grid-cols-2 break-inside-avoid">
                <div className="flex items-center gap-4"><span className="block size-32 shrink-0 [&_svg]:size-full" role="img" aria-label="Code for the pharmacy" dangerouslySetInnerHTML={{ __html: picture }} /><div><p className="text-mute">For the pharmacy</p><p className="break-all">{site}/rx</p><p className="font-head text-xl font-bold tabular-nums">{shownCode(f.code)}</p></div></div>
                {f.signed === 'paper' ? <div className="pt-14"><p className="border-t-2 border-ink pt-2">Signature of {d.name}, by hand</p></div>
                    : <div><p className="font-bold">Signed electronically</p><p className="break-words">{f.seal?.by}, {f.seal && day(f.seal.at.slice(0, 10))} {f.seal?.at.slice(11)}</p><p>A print is only a copy. The pharmacy opens the code.</p></div>}
            </footer>
        </article>
    );
}
