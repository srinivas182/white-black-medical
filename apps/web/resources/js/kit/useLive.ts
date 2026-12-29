import { router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';

/** Asks for one part of the page again, only while somebody looks. "stale" says that nothing came for a while: then the page must not look alive. */
export function useLive(part: string, value: unknown, seconds: number, on = true): { stale: boolean } {
    const last = useRef(0);
    const [stale, setStale] = useState(false);
    useEffect(() => { last.current = Date.now(); setStale(false); }, [value]);
    useEffect(() => {
        if (!on) return;
        const ask = () => router.reload({ only: [part] });
        const timer = setInterval(() => { if (!document.hidden) ask(); setStale(Date.now() - last.current > seconds * 2500); }, seconds * 1000);
        // Whoever comes back to the page sees the truth at once.
        const back = () => { if (!document.hidden) ask(); };
        document.addEventListener('visibilitychange', back);
        return () => { clearInterval(timer); document.removeEventListener('visibilitychange', back); };
    }, [part, seconds, on]);
    return { stale };
}
