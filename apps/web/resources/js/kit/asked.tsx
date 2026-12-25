import { router } from '@inertiajs/react';
import { Hand } from 'lucide-react';
import { Button } from './ui';

/** A centre waits for a yes or a no. */
export function AskedBar({ n }: { n: number }) {
    return <section aria-label="A centre asks" className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fff1cf] p-4"><span className="grid size-11 shrink-0 place-items-center rounded-2xl bg-warn text-ink"><Hand size={24} aria-hidden /></span><p className="min-w-48 flex-1 font-head text-lg font-bold">{n === 1 ? 'A centre asks to read your passport' : `${n} centres ask to read your passport`}</p><Button onClick={() => router.visit('/me/share')}>Answer</Button></section>;
}
