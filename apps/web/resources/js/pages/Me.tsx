import { hospitalButton, type HospitalTime } from '@bwm/domain/hospital-app';
import { say, t } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import { router, useForm } from '@inertiajs/react';
import { Hospital, MessageCircleHeart, BedDouble, Bone, UtensilsCrossed, Luggage, Coins, Baby, CalendarHeart, HandHeart, CalendarCheck, CalendarDays, CalendarPlus, ClipboardList, FileText, HeartHandshake, Pencil, Plus, ReceiptText, ShieldCheck, Siren, UserPlus, UserRound, Users, UsersRound, type LucideIcon, FlaskConical, Pill as PillIcon, House } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { LanguageChoice } from '@/kit/LanguageChoice';
import { Flower } from '@/kit/Flower';
import { AskedBar } from '@/kit/asked';
import { myHelp, myHelpAt, myMenu, myPaths, shortDay, type MyKey, type MyVisit } from '@/kit/MyShell';
import { useMessage } from '@/kit/page';
import { Shell, Welcome } from '@/kit/Shell';
import { Unclear } from '@/kit/Unclear';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, Choice, Field, IconBox, Notice } from '@/kit/ui';

type Relation = 'self' | 'child' | 'parent' | 'partner' | 'other';
interface Person { id: string; name: string; first_name: string; last_name: string; birth_date: string; age: number; relation: Relation }

const look: Record<Relation, { title: string; icon: LucideIcon; area: Area }> = {
    self: { title: 'Me', icon: UserRound, area: 'centres' },
    child: { title: 'My child', icon: Baby, area: 'support' },
    parent: { title: 'My parent', icon: HeartHandshake, area: 'store' },
    partner: { title: 'My partner', icon: Users, area: 'control' },
    other: { title: 'Someone else', icon: UserPlus, area: 'setup' },
};
function PersonForm({ person, first, onSaved }: { person?: Person; first: boolean; onSaved: () => void }) {
    const form = useForm({ relation: person?.relation ?? ((first ? 'self' : 'child') as Relation), first_name: person?.first_name ?? '', last_name: person?.last_name ?? '', birth_date: person?.birth_date ?? '' });
    const save = (e: FormEvent) => { e.preventDefault(); form.submit(person ? 'put' : 'post', person ? `/me/people/${person.id}` : '/me/people', { onSuccess: (page) => { if ((page.props.message as { kind?: string } | null)?.kind === 'done') onSaved(); } }); };
    return (
        <Card className="lg:max-w-3xl lg:p-7">
            <form onSubmit={save} noValidate className="grid gap-5">
                <div>
                    <p className="mb-2 font-semibold">{t`Who is it?`}</p>
                    <div className="grid gap-2.5 sm:grid-cols-2" role="group" aria-label={t`Who is it?`}>
                        {(Object.keys(look) as Relation[]).filter((r) => first || r !== 'self' || person?.relation === 'self').map((r) => <Choice key={r} on={form.data.relation === r} onPick={() => form.setData('relation', r)} title={say(look[r].title)} icon={look[r].icon} area={look[r].area} />)}
                    </div>
                </div>
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label={t`First name`} htmlFor="first_name" error={form.errors.first_name}><input id="first_name" value={form.data.first_name} onChange={(e) => form.setData('first_name', e.target.value)} /></Field>
                    <Field label={t`Last name`} htmlFor="last_name" error={form.errors.last_name}><input id="last_name" value={form.data.last_name} onChange={(e) => form.setData('last_name', e.target.value)} /></Field>
                    <Field label={t`Birth date`} htmlFor="birth_date" error={form.errors.birth_date}><input id="birth_date" type="date" value={form.data.birth_date} onChange={(e) => form.setData('birth_date', e.target.value)} /></Field>
                </div>
                <Button type="submit" className="sm:justify-self-start" disabled={form.processing}>{t`Save this person`}</Button>
            </form>
        </Card>
    );
}

export default function Me({ people, visits, records, asked, results, money = null, cards = null, stay = null, operation = null, implants = null, goingHome = null, says = null, stayNow = false, inside = null, hospitalDay = null, medicineLists = 0, hospital = null }: { /** Everything about a hospital is on one page. Null: the single buttons stay. */ hospital?: { now: HospitalTime | null; open: number; answers: number } | null; /** Answers to what somebody told a centre. Null: nobody asks. */ says?: number | null; /** Medicine lists of a stay that can be read. */ medicineLists?: number; /** Open wishes while somebody is in hospital. Null: nobody is. */ hospitalDay?: number | null;  /** Somebody is in hospital, and can read what it costs. */ stayNow?: boolean; /** People who may be told while somebody is in hospital. Null: nobody is. */ inside?: number | null; /** Before an operation: how many have something open. Null: none planned. */ operation?: number | null; /** Pages for home that nobody has read. Null: there is none. */ goingHome?: number | null; /** Things in the body. Null: none. */ implants?: number | null; /** Stays that are not prepared. Null: none planned. */ stay?: number | null; /** Emergency cards that were made. Null: not here. */ cards?: number | null; /** Bills that wait. Null: none at all. */ money?: number | null; /** How many are new. Null: none at all. */ results: number | null; people: Person[]; visits: MyVisit[]; records: number; asked: number }) {
    const [at, setAt] = useState<'home' | 'add'>(people.length && !new URLSearchParams(window.location.search).has('add') ? 'home' : 'add');
    const [person, setPerson] = useState<Person | undefined>();
    const go = (key: MyKey) => { setPerson(undefined); if (key === 'home' || key === 'add') setAt(key); else router.visit(myPaths[key]); };
    const next = visits[0];
    const correct = (p: Person) => { setPerson(p); setAt('add'); window.scrollTo(0, 0); };
    const me = people.find((p) => p.relation === 'self');
    const children = people.filter((p) => p.age < 18).length;
    return (
        <Shell ask="me" menu={myMenu} at={at} go={go} person={me?.name ?? t`You`} help={myHelp} askAt={myHelpAt} under={at === 'home' ? t`Your care` : t`Takes less than a minute`} title={at === 'home' ? (me ? t`Hello, ${me.name.split(' ')[0]}` : t`Hello`) : person ? t`Correct ${person.first_name}` : me ? t`Add a person` : t`Tell us who you are`}>
            <Notice message={useMessage()} />
            {at === 'add' && <PersonForm key={person?.id ?? people.length} person={person} first={!me} onSaved={() => go('home')} />}
            {at === 'home' && (
                <>
                    {asked > 0 && <AskedBar n={asked} />}
                    {hospital && <section aria-label={t`My hospital`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e8ecff] p-4"><IconBox icon={Hospital} area="centres" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{t`Before, in and after the hospital, on one page`}</p><Button quiet={hospital.now !== 'inside' && hospital.open === 0 && hospital.answers === 0} className="max-sm:w-full" onClick={() => router.visit('/me/stay/all')}>{hospitalButton(hospital)}</Button></section>}
                    {!hospital && hospitalDay != null && <section aria-label={t`My day in hospital`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e8ecff] p-4"><IconBox icon={BedDouble} area="centres" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{t`What comes next, your meals, and questions for the doctor`}</p><Button className="max-sm:w-full" onClick={() => router.visit('/me/stay/day')}>{t`My day in hospital`}</Button></section>}
                    {!hospital && goingHome !== null && <section aria-label={t`Going home`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fdeadd] p-4"><IconBox icon={House} area="store" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{t`What to do at home, warning signs, and whom to call`}</p><Button quiet={goingHome === 0} className="max-sm:w-full" onClick={() => router.visit('/me/stay/home')}>{t`My page for home`}</Button></section>}
                    {!hospital && medicineLists > 0 && <section aria-label={t`My medicines from the hospital`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e2f5ec] p-4"><IconBox icon={PillIcon} area="money" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{t`What you take, how, and what it is for`}</p><Button className="max-sm:w-full" onClick={() => router.visit('/me/stay/medicines')}>{t`My medicines from the hospital`}</Button></section>}
                    {!hospital && inside != null && <section aria-label={t`Who may be told`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fde8f3] p-4"><IconBox icon={UsersRound} area="support" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{inside === 0 ? t`Who may be told that you are in hospital?` : t`Your family gets news from the hospital`}</p><Button quiet={inside > 0} className="max-sm:w-full" onClick={() => router.visit('/me/stay/family')}>{t`Who may be told`}</Button></section>}
                    {!hospital && !!says && <section aria-label={t`Your answer`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fde8f3] p-4"><IconBox icon={MessageCircleHeart} area="support" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{t`The centre has answered you`}</p><Button className="max-sm:w-full" onClick={() => router.visit('/me/says')}>{t`Read the answer`}</Button></section>}
                    {!hospital && stayNow && <section aria-label={t`Costs of the stay`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e2f5ec] p-4"><IconBox icon={Coins} area="money" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{t`What the stay in hospital costs until now`}</p><Button quiet className="max-sm:w-full" onClick={() => router.visit('/me/stay')}>{t`Read the costs`}</Button></section>}
                    {!hospital && operation !== null && <section aria-label={t`Before the operation`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#efe7ff] p-4"><IconBox icon={UtensilsCrossed} area="control" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{operation > 0 ? t`Read and answer before the operation, and see until when to eat` : t`You are ready for the operation. See until when to eat`}</p><Button quiet={operation === 0} onClick={() => router.visit('/me/stay/operation')}>{t`Open it`}</Button></section>}
                    {!hospital && stay !== null && <section aria-label={t`Your stay`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e8ecff] p-4"><IconBox icon={Luggage} area="centres" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{stay > 0 ? t`Prepare at home for your stay` : t`You are ready for your stay`}</p><Button quiet={stay === 0} className="max-sm:w-full" onClick={() => router.visit('/me/stay')}>{t`Open it`}</Button></section>}
                    {!!money && <section aria-label={t`Bills`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#fdeadd] p-4"><IconBox icon={ReceiptText} area="store" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{money === 1 ? t`One bill waits for you` : t`${money} bills wait for you`}</p><Button className="max-sm:w-full" onClick={() => router.visit('/me/money')}>{t`See my bills`}</Button></section>}
                    {!!results && <section aria-label={t`New results`} className="mb-4 flex flex-wrap items-center gap-3 rounded-3xl bg-[#e2f5ec] p-4"><IconBox icon={FlaskConical} area="money" /><p className="min-w-48 flex-1 font-head text-lg font-bold">{results === 1 ? t`Your doctor has something new for you` : t`Your doctor has ${results} new things for you`}</p><Button onClick={() => router.visit('/me/results')}>{t`Open`}</Button></section>}
                    <Welcome title={next ? `${next.who}: ${shortDay(next.day)}, ${next.time}` : t`Need a doctor?`} text={next ? t`${next.staff} at ${next.centre}.` : t`Choose a free time for you or your family. No phone call.`} action={next ? { label: t`Open this visit`, icon: CalendarCheck, run: () => router.visit(`/me/visits/${next.link}/${next.id}`) } : { label: t`Book a visit`, icon: CalendarPlus, run: () => router.visit('/me/book') }}
                        flower={<Flower petals={(Object.keys(look) as Relation[]).map((r) => ({ icon: look[r].icon, area: look[r].area, label: say(look[r].title), done: people.some((p) => p.relation === r) }))} value={String(people.length)} caption={people.length === 1 ? t`person` : t`people`} />} />
                    <Tiles tiles={[
                        { area: 'centres', icon: Users, value: String(people.length), label: t`People`, note: t`Under your number` },
                        { area: 'support', icon: Baby, value: String(children), label: t`Children`, note: t`You decide for them` },
                        { area: 'store', icon: CalendarDays, value: String(visits.length), label: t`Visits`, note: visits.length ? t`Coming up` : t`None booked` },
                        { area: 'control', icon: FileText, value: String(records), label: t`In your passport`, note: records ? t`Written or added by you` : t`Add medicines and papers` },
                    ]} />
                    <ul className="mt-4 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                        {people.map((p) => <li key={p.id} data-area={look[p.relation].area}><button type="button" onClick={() => correct(p)} className="flex w-full items-center gap-4 rounded-3xl bg-k-tint p-4 text-left"><IconBox icon={look[p.relation].icon} /><span className="min-w-0 flex-1"><b className="block truncate font-head text-xl"><span className="sr-only">{t`Correct`} </span>{p.name}</b><span>{say(look[p.relation].title)}, {p.age} {p.age === 1 ? t`year` : t`years`}</span></span><Pencil size={20} aria-hidden className="shrink-0 text-k" /></button></li>)}
                    </ul>
                    <div className="mt-4 flex flex-wrap gap-2.5">{says !== null && <Button quiet icon={MessageCircleHeart} className="max-sm:w-full" onClick={() => router.visit('/me/says')}>{t`Tell us how it was`}</Button>}{cards !== null && <Button quiet={cards > 0} area="store" icon={Siren} className="max-sm:w-full" onClick={() => router.visit('/me/emergency')}>{cards > 0 ? t`Emergency card` : t`Make an emergency card`}</Button>}{implants !== null && <Button quiet icon={Bone} className="max-sm:w-full" onClick={() => router.visit('/me/stay/implants')}>{t`What I carry in my body`}</Button>}{money !== null && <Button quiet icon={ReceiptText} className="max-sm:w-full" onClick={() => router.visit('/me/money')}>{t`My bills`}</Button>}{results !== null && <Button quiet icon={FlaskConical} className="max-sm:w-full" onClick={() => router.visit('/me/results')}>{t`My results`}</Button>}{next && <Button quiet icon={CalendarPlus} className="max-sm:w-full" onClick={() => router.visit('/me/book')}>{t`Book another visit`}</Button>}<Button quiet icon={CalendarHeart} className="max-sm:w-full" onClick={() => router.visit('/me/care')}>{t`What comes next`}</Button><Button quiet icon={ClipboardList} className="max-sm:w-full" onClick={() => router.visit('/me/treatment')}>{t`My treatment`}</Button><Button quiet icon={HandHeart} className="max-sm:w-full" onClick={() => router.visit('/me/home')}>{t`Help at home`}</Button><Button quiet icon={Plus} className="max-sm:w-full" onClick={() => go('add')}>{t`Add a person`}</Button></div>
                    <LanguageChoice inside />
                    <p className="mt-5 flex items-start gap-2 text-mute"><ShieldCheck size={20} aria-hidden className="mt-0.5 shrink-0" />{t`Names and birth dates are stored locked.`}</p>
                </>
            )}
            <Unclear />
        </Shell>
    );
}
