import type { Area } from '@bwm/design';
import { Head, Link } from '@inertiajs/react';
import { Blocks, Building, ChevronRight, HeartPulse, RotateCcw, Smile, Stethoscope, UserRoundCheck } from 'lucide-react';
import { useState } from 'react';
import { Flower } from '@/kit/Flower';
import { Logo } from '@/kit/Shell';
import { Button, IconBox } from '@/kit/ui';
import { startAgain } from '@/visit/store';

const roles = [
    { to: 'patient', icon: Smile, area: 'support', title: 'Patient', text: 'Book a visit, see your records, pay' },
    { to: 'reception', icon: UserRoundCheck, area: 'centres', title: 'Receptionist', text: 'Check people in, book, take payment' },
    { to: 'nurse', icon: HeartPulse, area: 'store', title: 'Nurse', text: 'Do the checks before the doctor' },
    { to: 'doctor', icon: Stethoscope, area: 'control', title: 'Doctor', text: 'See the patient, write, finish' },
    { to: 'owner', icon: Building, area: 'money', title: 'Centre owner', text: 'See how the centre is doing' },
] as const satisfies { to: string; icon: typeof Smile; area: Area; title: string; text: string }[];

export default function Start() {
    const [reset, setReset] = useState(false);
    return (
        <main className="mx-auto grid min-h-dvh max-w-6xl content-center gap-8 px-4 py-8 lg:grid-cols-[1fr_1.1fr] lg:items-center lg:gap-14">
            <Head title="Choose a role" />
            <div>
                <div className="flex items-center gap-3 font-head text-xl font-bold"><Logo />Black and White Medicals</div>
                <div className="mx-auto my-4 hidden w-80 lg:block"><Flower petals={roles.map((r) => ({ icon: r.icon, area: r.area, label: r.title }))} value="5" caption="roles to try" /></div>
                <h1 className="mt-5 max-w-[14ch] text-4xl lg:text-5xl">Follow one visit through the centre</h1>
                <p className="mt-3 max-w-[48ch] text-lg">Book as the patient, then change role. Each person sees what the one before did. All people here are made up.</p>
            </div>
            <div>
                <ul className="grid gap-3">
                    {roles.map((r) => (
                        <li key={r.to} data-area={r.area}>
                            <Link href={`/demo/${r.to}`} className="hero flex min-h-20 items-center gap-4 rounded-3xl p-4">
                                <IconBox icon={r.icon} />
                                <span className="flex-1"><span className="block font-head text-xl font-bold">{r.title}</span><span>{r.text}</span></span>
                                <ChevronRight className="text-k" aria-hidden />
                            </Link>
                        </li>
                    ))}
                </ul>
                <div className="mt-4 flex flex-wrap items-center gap-2.5">
                    <Button quiet icon={RotateCcw} onClick={() => { startAgain(); setReset(true); }}>Start the test day again</Button>
                    <Link href="/demo/kit" className="inline-flex min-h-12 items-center gap-2 rounded-2xl px-3 font-semibold underline underline-offset-4"><Blocks size={20} aria-hidden />See the design parts</Link>
                    <span role="status">{reset && 'The test day is back at 10:20.'}</span>
                </div>
            </div>
        </main>
    );
}
