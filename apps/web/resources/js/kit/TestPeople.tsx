import { router } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { useState } from 'react';

/** Made-up people of a test system. Never there on the live one, so these words stay English. */
export interface TestGroup { title: string; people: { phone: string; email: string; role: string; name: string; words: string; /** Their own page asks for it. */ born: string | null }[] }

const title = 'Try it as somebody';
const text = 'A test system with made-up people. Choose a place, then a role.';

export function TestPeople({ groups }: { groups: TestGroup[] }) {
    const [at, setAt] = useState<string | null>(null);
    const open = groups.find((g) => g.title === at);
    return (
        <section className="mt-5 rounded-3xl bg-k-tint p-4" aria-labelledby="try">
            <h2 id="try" className="text-xl">{title}</h2><p className="mt-0.5">{text}</p>
            <div className="mt-2.5 flex flex-wrap gap-2">{groups.map((g) => <button key={g.title} type="button" aria-expanded={g.title === at} onClick={() => setAt(g.title === at ? null : g.title)} className={`min-h-11 rounded-full px-4 font-semibold ${g.title === at ? 'bg-k text-white' : 'bg-white'}`}>{g.title}</button>)}</div>
            {open && <ul className="mt-3 grid gap-1 rounded-2xl bg-white p-2 sm:grid-cols-2">{open.people.map((p) => <li key={p.phone}><button type="button" onClick={() => router.post('/sign-in', { phone: p.phone })} className="flex min-h-12 w-full items-center gap-2 rounded-xl px-2 py-1.5 text-left hover:bg-k-tint"><span className="min-w-0 flex-1"><b>{p.role}</b><span className="block text-mute">{p.name}</span><span className="num block text-[1rem]">{p.phone}{p.born && `, born ${p.born}`}</span></span><ChevronRight size={20} aria-hidden /></button></li>)}</ul>}
        </section>
    );
}
