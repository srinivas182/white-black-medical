import { deskRules } from '@bwm/domain/desk';
import { router } from '@inertiajs/react';
import { Send, WifiOff } from 'lucide-react';
import { useEffect, useState } from 'react';
import type { CentreFrame } from './page';
import { Button } from './ui';

const mark = 'bwm-desk';
/** Is there anything of the desk on this computer? Asked first, so most pages never load the rest. */
export const deskIsHere = (): boolean => { try { return localStorage.getItem(mark) === '1'; } catch { return false; } };
export const markDesk = (on: boolean): void => { try { if (on) localStorage.setItem(mark, '1'); else localStorage.removeItem(mark); } catch { /* storage is blocked: then there is no desk here either */ } };

export async function cleanDesk(person?: string): Promise<number> {
    if (!deskIsHere()) return 0;
    try {
        const box = await import('@/desk/box');
        const line = await import('@/desk/line');
        // Signing out: last chance to tell what was printed without network.
        for (const o of (await box.owners()).filter((x) => !person || x.id === person)) await line.sendPrints(o.id);
        const left = await box.forget(person);
        if (!(await box.owners()).length && !(await box.printsOf()).length) markDesk(false);
        return left;
    } catch { return 0; }
}

/** Keeps the helper of /desk in this browser. It reaches only that page. */
export async function keepHelper(): Promise<boolean> {
    try {
        const r = await navigator.serviceWorker.register('/desk-helper.js', { scope: '/desk' });
        for (let i = 0; i < 60 && !r.active; i++) await new Promise((go) => setTimeout(go, 250));
        return !!r.active;
    } catch { return false; }
}

/** Without a line, or with something that waits, every page of the centre says so. While all is well it only renews the list of today. */
export function DeskBar({ frame }: { frame: CentreFrame }) {
    const desk = frame.can.register && frame.new.includes('desk-offline');
    const ward = !!frame.can.wardPaper && frame.new.includes('ward-paper');
    const may = desk || ward;
    const [gone, setGone] = useState(false);
    const [here, setHere] = useState({ ready: false, waits: 0, ward: false });
    const me = frame.me.id;
    useEffect(() => {
        const off = () => setGone(true);
        const on = () => setGone(false);
        setGone(!navigator.onLine);
        window.addEventListener('offline', off);
        window.addEventListener('online', on);
        // The computer has a line to the router, but the router has none to us.
        const broken = router.on('networkError', off);
        const works = router.on('success', on);
        return () => { window.removeEventListener('offline', off); window.removeEventListener('online', on); broken(); works(); };
    }, []);
    useEffect(() => {
        if (!deskIsHere()) return;
        let over = false;
        const renew = async () => {
            // Both at once: when the line breaks in between, the second would never come.
            const [box, line] = await Promise.all([import('@/desk/box'), import('@/desk/line')]);
            await box.tidy();
            const mine = await box.owner(me);
            if ((await box.printsOf(me)).length) await line.sendPrints(me);
            if (mine?.ward) {
                const got = ward ? await line.fetchWards() : null;
                if (got && 'ok' in got && got.ok.person.id === me) await box.keepSheets(got.ok);
                else if (!got || ('no' in got && got.no === 'closed')) await box.wardOff(me);
            }
            if (mine && box.usesDesk(mine)) {
                if (desk) { const got = await line.fetchPack(); if ('ok' in got && got.ok.person.id === me) await box.keepPack(got.ok); } else if (!ward) await cleanDesk(me);
            }
            if (mine && may) await keepHelper();
            const waits = await box.waitingOf(me);
            if (!over) setHere({ ready: !!mine && may, waits, ward: !!mine?.ward && !box.usesDesk(mine) });
        };
        const quietly = () => void renew().catch(() => null);
        quietly();
        const timer = setInterval(quietly, deskRules.minutes * 60_000);
        return () => { over = true; clearInterval(timer); };
    }, [me, may, desk, ward]);
    if (!gone && !here.waits) return null;
    // The line can break before this page knew: then the mark is enough.
    const ready = here.ready || (may && deskIsHere());
    // Not by the router of the program: it would ask the server.
    const go = () => window.location.assign('/desk');
    return (
        <section role="status" aria-label="Internet" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4 print:hidden">
            <span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-warn text-ink">{gone ? <WifiOff size={24} aria-hidden /> : <Send size={24} aria-hidden />}</span>
            <div className="min-w-48 flex-1">
                <p className="font-head text-lg font-bold">{gone ? 'No internet' : here.waits === 1 ? 'One thing waits on this computer' : `${here.waits} things wait on this computer`}</p>
                <p>{!gone ? 'It was done without internet. Open the desk with your code, and it is sent.' : ready ? here.ward || !desk ? 'This page cannot save now. Open the list of your ward, print it, and write on paper.' : 'This page cannot save now. Go on at the desk of this computer.' : 'This page cannot save now. Write on paper until it is back.'}</p>
            </div>
            {(here.waits > 0 || (gone && ready)) && <Button onClick={go}>{!gone ? 'Send them' : here.ward || !desk ? 'Open the list of the ward' : 'Go to the desk'}</Button>}
        </section>
    );
}
