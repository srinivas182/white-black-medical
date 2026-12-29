import { codeError, deskRules } from '@bwm/domain/desk';
import { paperRules } from '@bwm/domain/ward-paper';
import { ExternalLink, MonitorCheck } from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import type { Owner } from '@/desk/box';
import { keepHelper, markDesk } from './offline';
import { Button, Card, Field, Notice, type Message } from './ui';

const works = (): boolean => typeof indexedDB !== 'undefined' && !!globalThis.crypto?.subtle && 'serviceWorker' in navigator;

/** One computer keeps the lists of the wards of one person, locked with the own code. */
export function WardReady({ me }: { me: string }) {
    const [mine, setMine] = useState<Owner | null | undefined>(undefined);
    const [code, setCode] = useState('');
    const [again, setAgain] = useState('');
    const [errors, setErrors] = useState<{ code?: string; again?: string }>({});
    const [state, setState] = useState<'' | 'busy' | string>('');
    const [told, setTold] = useState<Message | null>(null);
    useEffect(() => { if (!works()) { setMine(null); return; } void import('@/desk/box').then((b) => b.owner(me)).then((o) => setMine(o ?? null)).catch(() => setMine(null)); }, [me]);
    const save = async (e?: FormEvent) => {
        e?.preventDefault();
        if (!mine) {
            const wrong = codeError(code);
            if (wrong || code !== again) { setErrors(wrong ? { code: wrong } : { again: 'The two are not the same.' }); return; }
        }
        setErrors({}); setState('busy');
        try {
            const got = await (await import('@/desk/line')).fetchWards();
            if (!('ok' in got) || got.ok.person.id !== me) { setState('ok' in got ? 'Another centre is open. Load this page again.' : got.text); return; }
            if (!(await keepHelper())) { setState('This browser could not keep the page. Look if the internet is good, and try again.'); return; }
            const o = await (await import('@/desk/box')).makeWardReady(got.ok, mine ? null : code);
            markDesk(true); setMine(o); setState('');
            setTold({ kind: 'done', title: 'This computer is ready', text: 'Open the list once now and try your code.' });
        } catch { setState('This browser keeps nothing. Is it a private window? Open a normal one.'); }
    };
    const off = async () => {
        const box = await import('@/desk/box');
        await box.wardOff(me);
        const left = await box.owner(me);
        if (!(await box.owners()).length) markDesk(false);
        setMine(left ?? null); setTold({ kind: 'done', title: 'Taken off', text: 'No list of a ward is on this computer any more.' });
    };
    const ready = !!mine?.ward;
    return (
        <Card area="setup" title={ready ? 'This computer is ready' : 'Get this computer ready'} note={ready ? 'For you, in this browser' : 'So you can print when the network is gone already'}>
            {told && <Notice message={told} />}
            {mine === undefined && <p>One moment</p>}
            {mine !== undefined && !works() && <p>This browser is too old for it, or it is a private window. Use a new Chrome, Edge, Firefox or Safari.</p>}
            {ready && <><p>The lists of your wards are renewed every {deskRules.minutes} minutes while you work here. They are locked with your code, and go after {paperRules.keptHours} hours without network, or when you sign out.</p><div className="mt-3 flex flex-wrap gap-2.5"><Button icon={ExternalLink} onClick={() => window.location.assign('/desk')}>Try it now</Button><Button quiet onClick={() => void off()}>Take the lists off this computer</Button></div></>}
            {mine && !ready && <><p>You have a code for the desk on this computer already. The same code opens the lists of your wards.</p><Button icon={MonitorCheck} className="mt-3" disabled={state === 'busy'} onClick={() => void save()}>Keep the lists here too</Button></>}
            {mine === null && works() && <form noValidate className="grid gap-4" onSubmit={(e) => void save(e)}>
                <p>Choose a code that only you know. We never see it, and nobody can tell it to you again.</p>
                <Field label="Your code" unit={`at least ${deskRules.codeLeast} letters or numbers`} htmlFor="ward-code" error={errors.code}><input id="ward-code" type="password" autoComplete="new-password" value={code} onChange={(e) => { setCode(e.target.value); setErrors({}); }} /></Field>
                <Field label="The same code again" htmlFor="ward-again" error={errors.again}><input id="ward-again" type="password" autoComplete="new-password" value={again} onChange={(e) => { setAgain(e.target.value); setErrors({}); }} /></Field>
                <Button type="submit" icon={MonitorCheck} className="justify-self-start max-sm:w-full" disabled={state === 'busy'}>{state === 'busy' ? 'One moment' : 'Get this computer ready'}</Button>
            </form>}
            {state && state !== 'busy' && <p role="alert" className="mt-3 font-semibold text-bad">{state}</p>}
        </Card>
    );
}
