import { deskRules, finished, toSend, type Kept, type Pack, type Tap } from '@bwm/domain/desk';
import { useCallback, useEffect, useRef, useState } from 'react';
import { dropTaps, keepPack, nextSeq, owner as ownerOf, packOf, saveTap, tapsOf, type Owner } from './box';
import { fetchPack, sendByHand, sendTap } from './line';
import { seal, unseal } from './lock';

/** "ok": the server answers. "looking": we do not know yet. */
export type Line = 'looking' | 'ok' | 'gone' | 'sign' | 'closed';
/** Tried: it may have arrived, although no answer came back. So it cannot simply be taken away. */
export interface Mine extends Kept { tried: boolean }
type New<T> = T extends Tap ? Omit<T, 'key' | 'seq' | 'at'> : never;
export type NewTap = New<Tap>;

/** The desk of one person on one computer: a tap is kept first, shown at once, and sent when there is a line. */
export function useDesk(me: Owner, key: CryptoKey) {
    const [pack, setPack] = useState<Pack | null>(null);
    const [kept, setKept] = useState<Mine[]>([]);
    const [line, setLine] = useState<Line>('looking');
    const [told, setTold] = useState('');
    const [ready, setReady] = useState(false);
    const [full, setFull] = useState(false);
    const busy = useRef(false);
    const now = useCallback(() => Date.now() + me.skew, [me.skew]);

    const put = useCallback(async (k: Mine) => {
        await saveTap({ key: k.tap.key, person: me.id, seq: k.tap.seq, stuck: !!k.answer && k.answer.state !== 'done', sent: k.answer?.state === 'done', sealed: await seal(me.safe, k) });
    }, [me]);
    /** Reads what lies here. Another window may have added something. */
    const read = useCallback(async (): Promise<Mine[]> => {
        const all = await Promise.all((await tapsOf(me.id)).map((t) => unseal<Mine>(key, t.sealed)));
        setKept(all);
        return all;
    }, [key, me.id]);

    const renew = useCallback(async (all: Mine[]) => {
        const got = await fetchPack();
        if (!('ok' in got)) { setLine(got.no); setTold(got.text); return; }
        if (got.ok.person.id !== me.id) { setLine('sign'); setTold(`Sign in as ${me.name}, in ${me.centre}.`); return; }
        setLine('ok'); setTold('');
        await keepPack(got.ok);
        const old = finished(all, got.ok).map((k) => k.tap.key);
        if (old.length) await dropTaps(old);
        setPack(got.ok);
        await read();
    }, [me, read]);

    const go = useCallback(async () => {
        if (busy.current) return;
        busy.current = true;
        try {
            let all = await read();
            for (let next = toSend(all)[0] as Mine | undefined; next; next = toSend(all)[0] as Mine | undefined) {
                if (!next.tried) await put({ ...next, tried: true });
                const got = await sendTap(me.id, next.tap);
                if (!('ok' in got)) { setLine(got.no); setTold(got.text); await read(); return; }
                await put({ ...next, tried: true, answer: got.ok });
                all = await read();
            }
            await renew(all);
        } finally { busy.current = false; }
    }, [me.id, put, read, renew]);

    useEffect(() => {
        let over = false;
        void (async () => {
            const lies = await packOf(me.id);
            const p = lies ? await unseal<Pack>(key, lies.sealed) : null;
            if (over) return;
            if (p && now() < Date.parse(p.until)) setPack(p);
            await read();
            setReady(true);
            await go();
        })();
        const timer = setInterval(() => void go(), 20_000);
        const back = () => void go();
        const off = () => { setLine('gone'); setTold('No internet.'); };
        window.addEventListener('online', back);
        window.addEventListener('offline', off);
        return () => { over = true; clearInterval(timer); window.removeEventListener('online', back); window.removeEventListener('offline', off); };
    }, [go, key, me.id, now, read]);
    // The day ends also while the page is open.
    useEffect(() => { const timer = setInterval(() => setPack((p) => (p && now() > Date.parse(p.until) ? null : p)), 30_000); return () => clearInterval(timer); }, [now]);

    const tap = async (said: NewTap): Promise<Tap | null> => {
        if (kept.filter((k) => k.answer?.state !== 'done').length >= deskRules.mostWaiting) { setFull(true); return null; }
        try {
            const seq = await nextSeq(me.id);
            const done = { ...said, key: crypto.randomUUID(), seq, at: new Date(now()).toISOString() } as Tap;
            if (done.kind === 'walkin') done.label = `${me.tag}-${seq}`;
            if (done.kind === 'cash') done.paper = `${me.tag}-${(pack?.day ?? done.at.slice(0, 10)).slice(5).replace('-', '')}-${seq}`;
            await put({ tap: done, answer: null, tried: false });
            await read();
            void go();
            return done;
        } catch { setFull(true); return null; }
    };
    /** Only what surely never left this computer, and never money. What hangs on it goes too. */
    const takeBack = async (k: Mine) => { await dropTaps(kept.filter((o) => o.tap.key === k.tap.key || ('on' in o.tap && o.tap.on === k.tap.key)).map((o) => o.tap.key)); await read(); };
    const answer = async (k: Mine, choice?: { same?: string; not_same?: string[] }) => {
        const got = await sendTap(me.id, k.tap, choice);
        if (!('ok' in got)) { setLine(got.no); setTold(got.text); return; }
        await put({ ...k, answer: got.ok });
        await read();
        await go();
    };
    const byHand = async (k: Mine, why: string) => {
        const got = await sendByHand(me.id, k.tap, why);
        if (!('ok' in got)) { setLine(got.no); setTold(got.text); return; }
        if (got.ok.state !== 'done') { setTold(got.ok.state === 'stopped' ? got.ok.text : ''); return; }
        await dropTaps([k.tap.key]);
        await read();
        await go();
    };
    return { pack, kept, line, told, ready, full, now, tap, takeBack, answer, byHand, again: go, newest: () => ownerOf(me.id) };
}
