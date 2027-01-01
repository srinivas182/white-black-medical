import { router } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';

/** Made-up people of a test system. Never there on the live one, so these words stay English. */
export interface TestGroup { title: string; people: { phone: string; email: string; role: string; name: string; words: string; /** Their own page asks for it. */ born: string | null }[] }

const title = 'Try it as somebody';
const text = 'A test system with made-up people. Tap a role, then type the test code of your team.';

export function TestPeople({ groups }: { groups: TestGroup[] }) {
    return (
        <section className="mt-6 rounded-3xl bg-k-tint p-4" aria-labelledby="try">
            <h2 id="try" className="text-xl">{title}</h2><p className="mt-1">{text}</p>
            <div className="mt-3 grid gap-2">{groups.map((g) => (
                <details key={g.title} className="rounded-2xl bg-white px-3.5"><summary className="flex min-h-12 cursor-pointer items-center justify-between font-semibold">{g.title}<span className="text-mute">{g.people.length}</span></summary>
                    <ul className="grid gap-1 pb-3">{g.people.map((p) => <li key={p.phone}><button type="button" onClick={() => router.post('/sign-in', { phone: p.phone })} className="flex min-h-12 w-full items-center gap-3 rounded-xl px-2 py-1.5 text-left hover:bg-k-tint"><span className="min-w-0 flex-1"><b>{p.role}</b><span className="block text-mute">{p.name}. {p.words}</span><span className="num block text-[1rem]">{p.phone}{p.born && `, born ${p.born}`}</span></span><ChevronRight size={20} aria-hidden /></button></li>)}</ul></details>
            ))}</div>
        </section>
    );
}
