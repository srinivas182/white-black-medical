import { useEffect, useState } from 'react';

/**
 * The size of a band or a label comes in its own small file, because our content policy allows no style inside the page.
 * Before it is here, the printer would get a strip of the wrong size. So nobody can print until it has come.
 */
export function usePaperSize(path: string): boolean {
    const here = () => [...document.styleSheets].some((s) => s.href !== null && new URL(s.href).pathname === path);
    const [ready, setReady] = useState(false);
    useEffect(() => {
        if (ready) return;
        const look = setInterval(() => { if (here()) setReady(true); }, 50);
        return () => clearInterval(look);
    }, [ready]); // eslint-disable-line react-hooks/exhaustive-deps
    return ready;
}
