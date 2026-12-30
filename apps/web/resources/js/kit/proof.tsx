import { doorState, lookWords, paperKinds, type DoorRow, type PaperBody, type PaperKind } from '@bwm/domain/proof';
import { say, t } from '@bwm/domain/words';
import { day, money } from './money';
import { when } from './lab';
import { Pill } from './ui';

/** What stands on one paper. The same for the desk, the doctor and the medical aid. */
export function Body({ kind, body }: { kind: PaperKind; body: PaperBody }) {
    if ('packet' in body) {
        const p = body.packet;
        return <><dl className="grid gap-3 sm:grid-cols-2"><div><dt className="text-mute">Treated by</dt><dd className="font-semibold break-words">{p.person.name}{p.person.practice && `, practice ${p.person.practice}`}</dd></div>{kind === 'claim' && <div><dt className="text-mute">Codes</dt><dd className="font-semibold">{p.codes.join(', ') || 'None'}</dd></div>}{p.auth && <div><dt className="text-mute">Number of your yes</dt><dd className="font-semibold break-words">{p.auth}</dd></div>}</dl>
            <ul className="mt-4">{p.lines.map((l, i) => <li key={i} className="flex justify-between gap-3 border-b border-line py-2.5"><span className="min-w-0 break-words">{l.name}{l.code && <span className="block text-mute">Code {l.code}, {l.quantity} ×</span>}</span><span className="tabular-nums">{money(l.cents)}</span></li>)}</ul><p className="mt-3 flex justify-between font-head text-xl font-bold"><span>Total</span><span className="num">{money(p.total)}</span></p></>;
    }
    if ('minimum' in body) return <><p className="text-lg break-words whitespace-pre-line">{body.words}</p>{body.minimum && <p className="mt-4 rounded-2xl border-2 border-ink p-3.5 font-semibold">I say that this belongs to the prescribed minimum benefits.</p>}<p className="mt-6 text-lg"><b>{body.person}</b><span className="block">Registration {body.registration}</span></p></>;
    if ('values' in body) return <><h2 className="text-2xl break-words">{body.test}</h2><p className="text-mute">{day(body.day)}</p><ul className="mt-3">{body.values.map((v, i) => <li key={i} className="flex justify-between gap-3 border-b border-line py-2.5"><span className="min-w-0 break-words">{v.name}{(v.low || v.high) && <span className="block text-mute">Usual: {v.low}{v.low && v.high && ' to '}{v.high}</span>}</span><b>{v.value} {v.unit}</b></li>)}</ul></>;
    if ('stay' in body) return <dl className="grid gap-3 sm:grid-cols-2">{([['Stay', String(body.stay.number)], ['From', body.stay.from && day(body.stay.from)], ['Until', body.stay.until && day(body.stay.until)], ['Nights', String(body.stay.nights)], ['Number of your yes', body.stay.yes], ['Your yes went until', body.stay.yesUntil && day(body.stay.yesUntil)]] as const).filter(([, v]) => v).map(([k, v]) => <div key={k}><dt className="text-mute">{k}</dt><dd className="font-semibold break-words">{v}</dd></div>)}</dl>;
    if ('operations' in body) return <ul className="grid gap-4">{body.operations.map((o, i) => <li key={i}><h2 className="text-2xl">{day(o.day)}</h2>{o.times.length ? <ul>{o.times.map((x) => <li key={x.name} className="flex justify-between gap-3 border-b border-line py-2.5"><span>{x.name}</span><b>{x.at}</b></li>)}</ul> : <p>No times are written down.</p>}</li>)}</ul>;
    if ('implants' in body) return <ul>{body.implants.map((i, n) => <li key={n} className="border-b border-line py-2.5"><b className="break-words">{i.amount} × {i.name}</b><span className="block break-words">{[i.batch && `Batch ${i.batch}`, i.serial && `serial number ${i.serial}`].filter(Boolean).join(', ') || 'No batch and no serial number is written down'}</span><span className="block text-mute">{day(i.day)}{i.vendor && `, brought by ${i.vendor}`}</span></li>)}</ul>;
    if ('parts' in body) return <><h2 className="text-2xl break-words">{body.title}</h2><p className="text-mute">{day(body.day)}</p><dl className="mt-3 grid gap-3">{body.parts.map((x, i) => <div key={i}><dt className="font-semibold">{x.title}</dt><dd className="break-words whitespace-pre-line">{x.words}</dd></div>)}</dl><p className="mt-6 text-lg">Signed by <b>{body.signer}</b></p></>;
    return <><p className="text-mute">{day(body.day)}, {body.person}</p><ul className="mt-3">{body.items.map((i, n) => <li key={n} className="border-b border-line py-2.5"><b className="break-words">{i.name}</b>, {i.quantity}<span className="block break-words">{i.how}</span></li>)}</ul></>;
}

/** Who may look, until when, and each look. The patient sees the same. */
export function Looks({ d }: { d: DoorRow }) {
    return (
        <>
            <p className="flex flex-wrap items-center gap-2"><b className="font-head text-lg break-words">{d.who}</b><Pill area={d.live ? 'centres' : 'support'}>{doorState(d)}</Pill></p><p className="break-words">{d.company}. {t`Until ${when(d.until)}`}</p>
            {d.looks.length ? <ul aria-label={t`Who looked`} className="mt-2 max-h-56 overflow-y-auto" tabIndex={0}>{d.looks.map((l) => <li key={l.id} className="flex justify-between gap-3 border-b border-line py-1.5"><span>{lookWords(l.what)}{l.what in paperKinds && `: ${say(paperKinds[l.what as PaperKind].title)}`}</span><span className="text-mute">{when(l.at)}</span></li>)}</ul> : <p className="mt-2 text-mute">{t`Nobody has looked yet.`}</p>}
        </>
    );
}
