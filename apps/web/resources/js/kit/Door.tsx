import { say, t } from '@bwm/domain/words';
import { Head } from '@inertiajs/react';
import { Building2, HeartPulse, ShieldCheck, Smile, Stethoscope, type LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import { Flower, type Petal } from './Flower';
import { useMessage } from './page';
import { Logo } from './Shell';
import { Notice } from './ui';

const all: Petal[] = [
    { icon: Smile, area: 'support', label: 'Patients' },
    { icon: Building2, area: 'centres', label: 'Centres' },
    { icon: HeartPulse, area: 'store', label: 'Nurses' },
    { icon: Stethoscope, area: 'control', label: 'Doctors' },
    { icon: ShieldCheck, area: 'money', label: 'Private' },
];

const pages = [['/privacy', 'Privacy'], ['/support', 'Support'], ['/get-the-app', 'The app'], ['/delete-account', 'Delete my account']] as const;
/** Pages that need no sign-in. */
export function OpenLinks({ not, join }: { not?: string; /** Also the way in for a new centre. */ join?: boolean }) {
    return <nav aria-label={t`About us`} className={`${join ? 'mt-1' : 'mt-4'} flex flex-wrap gap-x-5`}>{pages.filter(([to]) => to !== not).map(([to, name]) => <a key={to} href={to} className="inline-flex min-h-11 min-w-11 items-center font-semibold underline underline-offset-4">{say(name)}</a>)}{join && <a href="/join" className="inline-flex min-h-11 items-center font-semibold underline underline-offset-4">{t`Join with a practice, laboratory or hospital`}</a>}</nav>;
}

/** The frame before somebody is inside: sign-in, second step, choose a place. */
export function Door({ title, text, icon: Icon, children, step }: { title: string; text: string; icon: LucideIcon; children: ReactNode; step?: string }) {
    return (
        <main data-area="centres" className="grid min-h-dvh lg:grid-cols-[1fr_1.15fr]">
            <Head title={title} />
            <div className="hero sticky top-0 hidden h-dvh flex-col justify-between overflow-hidden p-8 lg:flex">
                <div className="flex items-center gap-3 font-head text-xl font-bold"><Logo />{t`Black and White Medicals`}</div>
                <Flower petals={all} value="1" caption={t`number for the whole family`} className="mx-auto w-[min(24rem,48dvh)]" />
                <p className="font-head text-3xl font-bold">{t`Your care, in one place.`}</p>
            </div>
            <div className="mx-auto w-full max-w-xl self-center px-4 py-6 sm:px-8 lg:py-5">
                <div className="mb-6 flex items-center gap-3 font-head text-lg font-bold lg:hidden"><Logo />{t`Black and White Medicals`}</div>
                <div className="flex items-center gap-3.5"><span className="vivid grid size-12 shrink-0 place-items-center rounded-2xl text-white"><Icon size={27} aria-hidden /></span>
                    <div>{step && <p className="text-mute">{step}</p>}<h1 className="text-3xl sm:text-4xl">{title}</h1></div></div>
                <p className="mt-3 mb-5 text-lg">{text}</p>
                <Notice message={useMessage()} />
                {children}
            </div>
        </main>
    );
}
