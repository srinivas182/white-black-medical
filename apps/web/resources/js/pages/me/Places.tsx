import { t } from '@bwm/domain/words';
import { router } from '@inertiajs/react';
import { Building2, ChevronRight, Radio, Search, UserPlus } from 'lucide-react';
import { useState } from 'react';
import { OwnLogo } from '@/kit/look';
import { MyShell } from '@/kit/MyShell';
import { Button, Card, Field, IconBox, Pill } from '@/kit/ui';

interface Place { id: string; name: string; town: string; logo: string | null; /** A doctor takes patients this minute. Only a hint. */ now: boolean }

const List = ({ places }: { places: Place[] }) => (
    <ul className="grid gap-2.5 md:grid-cols-2">
        {places.map((p) => <li key={p.id}><button type="button" onClick={() => router.visit(`/me/book/${p.id}`)} className="flex w-full items-center gap-3.5 rounded-2xl border-[1.5px] border-line p-3 text-left hover:border-k-light">{p.logo ? <OwnLogo logo={p.logo} className="h-11 w-16 !p-0" /> : <IconBox icon={Building2} />}<span className="min-w-0 flex-1"><b className="block font-head text-lg break-words"><span className="sr-only">{t`Book at`} </span>{p.name}</b><span className="text-mute">{p.town}</span>{p.now && <span className="mt-1 block"><Pill area="money" icon={Radio}>{t`Free now`}</Pill></span>}</span><ChevronRight size={22} aria-hidden className="shrink-0 text-k" /></button></li>)}
    </ul>
);

export default function Places({ find, places, mine, family }: { find: string; places: Place[]; mine: Place[]; family: { id: string }[] }) {
    const [text, setText] = useState(find);
    if (family.length === 0) {
        return <MyShell at="visits" title={t`Book a visit`} under={t`First step`}><section className="hero rounded-3xl p-5 lg:p-7"><h2 className="text-3xl">{t`First tell us who you are`}</h2><p className="my-3 text-lg">{t`Name and birth date. It takes less than a minute.`}</p><Button icon={UserPlus} className="max-sm:w-full" onClick={() => router.visit('/me?add')}>{t`Start`}</Button></section></MyShell>;
    }
    return (
        <MyShell at="visits" title={t`Book a visit`} under={t`Where do you want to go?`}>
            {mine.length > 0 && !find && <Card title={t`Your centres`} className="mb-4"><List places={mine} /></Card>}
            <Card title={mine.length > 0 && !find ? t`Another centre` : t`Find your centre`}>
                <form role="search" onSubmit={(e) => { e.preventDefault(); router.get('/me/book', { find: text }, { preserveState: true, replace: true }); }}>
                    <Field label={t`Name or town`} htmlFor="find"><span className="flex gap-2"><input id="find" type="search" autoComplete="off" value={text} onChange={(e) => setText(e.target.value)} placeholder={t`For example: Soweto`} /><Button type="submit" icon={Search} aria-label={t`Find`} className="shrink-0 !px-4" /></span></Field>
                </form>
                <div className="mt-4">{places.length ? <List places={places} /> : <p>{t`Nothing found. Check the spelling, or try the town. Not every centre takes bookings here: you can always call yours.`}</p>}</div>
                {places.length === 20 && <p className="mt-3 text-mute">{t`The first 20 are shown. Type more to find yours.`}</p>}
            </Card>
        </MyShell>
    );
}
