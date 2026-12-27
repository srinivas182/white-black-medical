import { imageRules, type ImageExam, type ImageRow } from '@bwm/domain/imaging';
import type { SpecialPatient } from '@bwm/domain/specialists';
import { router } from '@inertiajs/react';
import { CentreShell } from '@/kit/CentreShell';
import { ImageStatePill, when } from '@/kit/imaging';
import { PictureForm } from '@/kit/orders';
import type { CentreFrame } from '@/kit/page';
import { PatientHero, small } from '@/kit/special';
import { Button, Card } from '@/kit/ui';

interface File { patient: SpecialPatient; unchecked: boolean; exams: ImageExam[]; may: { order: boolean; self: boolean }; orders: ImageRow[] }

export default function ImagingPatient({ file: f, doubts, ...frame }: CentreFrame & { file: File; doubts: string[] }) {
    const open = f.orders.filter((o) => !['done', 'off'].includes(o.state)).length;
    return (
        <CentreShell at="imaging" title="Pictures" frame={frame}>
            <PatientHero p={f.patient} text={open ? `${open} ${open === 1 ? 'picture has' : 'pictures have'} to be made.` : 'No picture has to be made now.'} />
            {f.may.order && (f.unchecked ? <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>First check who this is.</b> The picture carries this name. Open the file of the patient.</p> : f.exams.length ? <Card area="money" title="Order a picture" className="mt-4"><PictureForm f={f} doubts={doubts} /></Card> : <p className="mt-4 rounded-3xl bg-[#fff1cf] p-4"><b>The list of pictures is empty.</b> Somebody has to write down first what your machines can do.</p>)}
            <Card title="Orders" note={`The same picture within ${imageRules.repeatDays} days asks for a second look`} className="mt-4">{f.orders.length ? <ul className="grid gap-2.5">{f.orders.map((o) => <li key={o.id} className="flex flex-wrap items-center justify-between gap-3 rounded-2xl border-[1.5px] border-line p-3.5"><span className="min-w-0"><b className="block font-head text-lg break-words">{o.exam}{o.side && `, ${o.side}`}</b><span className="text-mute">Order {o.number}, {o.at && o.state !== 'off' ? when(o.at) : `asked ${when(o.since)}`}</span></span><span className="flex flex-wrap items-center gap-2.5"><ImageStatePill r={o} /><Button quiet className={small} aria-label={`Open order ${o.number}`} onClick={() => router.visit(`/centre/imaging/orders/${o.id}`)}>Open</Button></span></li>)}</ul> : <p>No X-ray or scan yet.</p>}</Card>
        </CentreShell>
    );
}
