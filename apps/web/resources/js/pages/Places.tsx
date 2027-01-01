import type { Area } from '@bwm/design';
import { router } from '@inertiajs/react';
import { Ambulance, BriefcaseBusiness, Building2, ChevronRight, Clock, DoorOpen, ExternalLink, Handshake, LogOut, Megaphone, Rocket, RotateCcw, ShieldCheck, Smile, Store, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { Door } from '@/kit/Door';
import { signOut } from '@/kit/Shell';
import { Button, IconBox } from '@/kit/ui';

function Place({ icon, area, title, text, go }: { icon: LucideIcon; area: Area; title: string; text: string; go: () => void }) {
    return (
        <li data-area={area}>
            <button type="button" onClick={go} className="hero flex min-h-20 w-full items-center gap-4 rounded-3xl p-4 text-left">
                <IconBox icon={icon} />
                <span className="min-w-0 flex-1"><span className="block font-head text-xl font-bold">{title}</span><span>{text}</span></span>
                <ChevronRight className="text-k" aria-hidden />
            </button>
        </li>
    );
}

/** Only on a test system, so it stays English. */
function Rounds({ places }: { places: Record<string, string> }) {
    const [busy, setBusy] = useState(false);
    const [open, setOpen] = useState(false);
    return (
        <section className="mt-4 rounded-3xl border-[1.5px] border-dashed border-line px-4 py-2">
            <h2 className="text-lg"><button type="button" aria-expanded={open} onClick={() => setOpen(!open)} className="flex min-h-11 w-full items-center justify-between gap-2 text-left">Test a story again with a fresh place<ChevronRight size={20} aria-hidden className={open ? 'rotate-90' : ''} /></button></h2>
            {open && <><p>Everything starts new, with the same made-up people. Your team moves there too, so tell them.</p>
                <div className="mt-2 mb-2 flex flex-wrap gap-2">{Object.entries(places).map(([key, name]) => <Button key={key} quiet icon={RotateCcw} disabled={busy} onClick={() => router.post('/start/round', { place: key }, { onStart: () => setBusy(true), onFinish: () => setBusy(false) })}>{name}</Button>)}</div></>}
        </section>
    );
}

interface Ask { number: number; centre: string; stage: 'new' | 'checking' | 'refused'; reason: string | null; begin: 'begin' | 'go' | ''; asked: string }

export default function Places({ centres, hqRole, ended, requests, vendors, employers, ambulances, rides, elsewhere, partners = [], agent = false, rounds = null }: { /** Only for made-up people of a test system. */ rounds?: Record<string, string> | null; agent?: boolean; partners?: { id: string; name: string }[]; ambulances: { id: string; name: string }[]; rides: { id: string; centre: string }[]; employers: { id: string; name: string; centre: string }[]; elsewhere: { title: string; address: string }[]; vendors: { id: string; name: string; stage: 'new' | 'active' | 'paused' | 'refused' }[]; centres: { id: string; name: string; package: string }[]; hqRole: string | null; ended: string[]; requests: Ask[] }) {
    return (
        <Door icon={DoorOpen} title="Where to?" text="One phone number, all your places.">
            {ended.map((name) => <p key={name} className="mb-3 flex items-start gap-3 rounded-3xl bg-[#fff1cf] p-4"><Clock size={24} aria-hidden className="mt-0.5 shrink-0" /><span><b className="font-head text-lg">Your invitation to {name} has ended</b><span className="block">It worked for 7 days. Ask them to invite you again.</span></span></p>)}
            {requests.map((r) => (
                <div key={r.number} className="mb-3 rounded-3xl bg-[#fff1cf] p-4">
                    <p className="font-head text-lg font-bold">{r.stage === 'refused' ? `We cannot open ${r.centre} yet` : `Your request for ${r.centre}`}</p>
                    <p>{r.stage === 'refused' ? r.reason : r.stage === 'checking' ? 'We are checking it now, and will call you.' : `We received it on ${r.asked}. Nobody has looked at it yet.`}</p>
                    {r.begin !== '' && <><p className="mt-1">{r.begin === 'go' ? 'What you set up is kept.' : 'You need not wait. Set up your prices and hours now, and practise with made-up patients.'}</p><Button icon={Rocket} className="mt-3 max-sm:w-full" onClick={() => router.post(`/start/begin/${r.number}`)}>{r.begin === 'go' ? 'Go on with your set-up' : 'Begin now'}</Button></>}
                    {r.stage === 'refused' && r.begin === '' && <a href="/join" className="mt-3 inline-flex min-h-11 items-center rounded-2xl bg-white px-4 font-head font-bold">Ask again</a>}
                </div>
            ))}
            <ul className="grid gap-3">
                {centres.map((c) => <Place key={c.id} icon={Building2} area="centres" title={c.name} text={c.package} go={() => router.post(`/start/centres/${c.id}`)} />)}
                {vendors.map((v) => <Place key={v.id} icon={Store} area="store" title={v.name} text={{ new: 'Your shop, we are checking it', active: 'Your shop', paused: 'Your shop, closed for now', refused: 'Your shop, please correct something' }[v.stage]} go={() => router.post(`/start/vendors/${v.id}`)} />)}
                {agent && <Place icon={Megaphone} area="store" title="Agents" text="Your link, your centres and your commission" go={() => router.visit('/agent')} />}
                {partners.map((p) => <Place key={p.id} icon={Handshake} area="store" title={p.name} text="Your company brings centres to us" go={() => router.post(`/start/partners/${p.id}`)} />)}
                {employers.map((e) => <Place key={e.id} icon={BriefcaseBusiness} area="day" title={e.name} text={`Your company, at ${e.centre}`} go={() => router.post(`/start/employers/${e.id}`)} />)}
                {rides.map((r) => <Place key={r.id} icon={Ambulance} area="store" title={`Invitation of ${r.centre}`} text="This centre wants to ask your ambulance service for trips" go={() => router.visit(`/start/ambulance-invitations/${r.id}`)} />)}
                {ambulances.map((a) => <Place key={a.id} icon={Ambulance} area="store" title={a.name} text="Your ambulance service" go={() => router.post(`/start/ambulances/${a.id}`)} />)}
                {elsewhere.map((e) => <Place key={e.address} icon={ExternalLink} area="day" title={e.title} text="You also work here. It has its own address, so sign in again" go={() => { window.location.href = `${e.address}/sign-in`; }} />)}
                {hqRole && <Place icon={ShieldCheck} area="control" title="HQ" text={hqRole} go={() => router.visit('/hq')} />}
                <Place icon={Smile} area="support" title="My own care" text="You and your family" go={() => router.visit('/me')} />
            </ul>
            {rounds && <Rounds places={rounds} />}
            <Button quiet icon={LogOut} className="mt-4 w-full" onClick={signOut}>Sign out</Button>
            <a href="/my-sign-in" className="mt-3 inline-flex min-h-11 items-center font-semibold underline underline-offset-4">My sign-in: password, fingerprint, email</a>
        </Door>
    );
}
