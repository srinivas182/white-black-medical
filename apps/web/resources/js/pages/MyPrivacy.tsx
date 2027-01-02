import { say as sayIt, t } from '@bwm/domain/words';
import type { Area } from '@bwm/design';
import { router } from '@inertiajs/react';
import { Bell, Check, Download, FileJson, FileText, History, LogOut, Megaphone, NotebookPen, PieChart, ShieldCheck, Smartphone, Trash2, X, type LucideIcon } from 'lucide-react';
import { useState } from 'react';
import { Flower } from '@/kit/Flower';
import { useMessage } from '@/kit/page';
import { Shell, Welcome } from '@/kit/Shell';
import { Unclear } from '@/kit/Unclear';
import { Tiles } from '@/kit/Tiles';
import { Button, Card, IconBox, Notice, Pill } from '@/kit/ui';
import { myHelp, myHelpAt, myMenu, myPaths, type MyKey } from '@/kit/MyShell';

type Answer = 'yes' | 'no' | 'open';
interface Question { key: string; title: string; text: string; no: string }
interface Person { id: string; name: string; otherAdult: boolean; answers: Record<string, Answer> }
interface Props { questions: Question[]; people: Person[]; phones: { id: number; name: string; last: string }[]; history: { id: number; text: string; at: string }[] }

const look: Record<string, { icon: LucideIcon; area: Area }> = { reminders: { icon: Bell, area: 'centres' }, ai_notes: { icon: NotebookPen, area: 'control' }, reports: { icon: PieChart, area: 'setup' }, news: { icon: Megaphone, area: 'store' } };
const shown = (key: string) => look[key] ?? { icon: ShieldCheck, area: 'money' as const };

/** Yes and no are the same size, and nothing is chosen beforehand. */
function Ask({ question, person, agreed }: { question: Question; person: Person; agreed: boolean }) {
    const now = person.answers[question.key] ?? 'open';
    const { icon, area } = shown(question.key);
    const say = (answer: boolean) => router.post('/me/privacy/answers', { person: person.id, purpose: question.key, answer, asked: agreed }, { preserveScroll: true });
    const button = (yes: boolean) => {
        const on = now === (yes ? 'yes' : 'no');
        return <button type="button" aria-pressed={on} onClick={() => say(yes)} aria-label={t`${yes ? t`Yes` : t`No`} to ${question.title}`} className={`inline-flex min-h-12 flex-1 items-center justify-center gap-2 rounded-2xl border-2 font-head text-lg font-bold ${on ? 'border-k bg-k text-white' : 'border-line bg-white hover:border-k-light'}`}>{yes ? <Check size={20} aria-hidden /> : <X size={20} aria-hidden />}{yes ? t`Yes` : t`No`}</button>;
    };
    return (
        <li data-area={area} className="flex flex-col gap-3 rounded-3xl bg-k-tint p-4 sm:p-5">
            <div className="flex items-start gap-3"><IconBox icon={icon} /><div className="min-w-0 flex-1"><h3 className="text-xl">{question.title}</h3>{now === 'open' && <span className="mt-1 inline-block rounded-full bg-white px-3 py-0.5 font-semibold">{t`Not answered`}</span>}</div></div>
            <p className="flex-1">{question.text} <span className="text-mute">{question.no}</span></p>
            <div className="flex gap-2.5" role="group" aria-label={question.title}>{button(true)}{button(false)}</div>
        </li>
    );
}

export default function MyPrivacy({ questions, people, phones, history }: Props) {
    const [id, setId] = useState(people[0]?.id);
    const [agreed, setAgreed] = useState(false);
    const person = people.find((p) => p.id === id) ?? people[0];
    const all = people.flatMap((p) => questions.map((q) => p.answers[q.key]));
    const open = all.filter((a) => a === 'open').length;
    const next = people.find((p) => questions.some((q) => p.answers[q.key] === 'open'));
    const go = (key: MyKey) => { if (key !== 'privacy') router.visit(myPaths[key]); };
    const choose = (p: string) => { setId(p); setAgreed(false); };

    return (
        <Shell ask="me" menu={myMenu} at="privacy" go={go} person={people[0]?.name ?? t`You`} help={myHelp} askAt={myHelpAt} under={t`You decide`} title={t`Privacy`}>
            <Notice message={useMessage()} />
            {person ? (
                <>
                    <Welcome title={open === 0 ? t`Everything is answered` : t`${open} ${open === 1 ? t`question` : t`questions`} for you`} text={t`A no is fine. Your care stays the same, and you can change your mind at any time.`}
                        action={next && next.id !== person.id ? { label: t`Answer for ${next.name}`, icon: ShieldCheck, run: () => choose(next.id) } : undefined}
                        flower={<Flower petals={questions.map((q) => ({ ...shown(q.key), label: sayIt(q.title), done: person.answers[q.key] !== 'open' }))} value={`${questions.filter((q) => person.answers[q.key] !== 'open').length} of ${questions.length}`} caption={t`answered for ${person.name}`} />} />
                    <Tiles tiles={[
                        { area: 'money', icon: Check, value: String(all.filter((a) => a === 'yes').length), label: t`Said yes` },
                        { area: 'store', icon: X, value: String(all.filter((a) => a === 'no').length), label: t`Said no` },
                        { area: 'centres', icon: Smartphone, value: String(phones.length), label: t`Phones signed in`, note: t`With the app` },
                        { area: 'control', icon: History, value: String(open), label: t`Not answered`, note: t`Counts as no` },
                    ]} />
                    {people.length > 1 && <div className="mt-5 flex flex-wrap gap-2" role="group" aria-label={t`Answers for`}>{people.map((p) => <button key={p.id} type="button" aria-pressed={p.id === person.id} onClick={() => choose(p.id)} className={`min-h-11 rounded-full px-5 font-semibold ${p.id === person.id ? 'bg-k text-white' : 'bg-k-tint text-k-ink'}`}>{p.name}</button>)}</div>}
                    {person.otherAdult && <label className="mt-4 flex min-h-12 cursor-pointer items-center gap-3 rounded-2xl bg-[#fff1cf] p-4"><input type="checkbox" checked={agreed} onChange={(e) => setAgreed(e.target.checked)} className="!min-h-0 size-6 shrink-0 accent-[var(--k)]" />{t`${person.name} is an adult. I asked ${person.name}, and this is what ${person.name} wants.`}</label>}
                    <ul className="mt-4 grid gap-3 lg:grid-cols-2">{questions.map((q) => <Ask key={q.key} question={q} person={person} agreed={agreed} />)}</ul>
                </>
            ) : <Card title={t`First tell us who you are`} note={t`Then you can answer the questions.`}><Button onClick={() => router.visit('/me?add=1')}>{t`Start`}</Button></Card>}
            <div className="mt-4 grid items-start gap-4 lg:grid-cols-2">
                <div className="grid gap-4">
                    <Card title={t`Download my data`} note={t`Everything we keep about you and your family`}>
                        <div className="grid gap-2.5 sm:grid-cols-2">
                            <Button quiet icon={FileText} onClick={() => { window.location.href = '/me/privacy/my-data.html'; }}>{t`To read`}</Button>
                            <Button quiet icon={FileJson} onClick={() => { window.location.href = '/me/privacy/my-data.json'; }}>{t`For a computer`}</Button>
                        </div>
                        <p className="mt-3 flex items-start gap-2 text-mute"><Download size={19} aria-hidden className="mt-0.5 shrink-0" />{t`The file is personal. Do not save it on a shared computer.`}</p>
                    </Card>
                    <Card title={t`Where you are signed in`}>
                        <ul className="mb-3 grid gap-3">
                            <li className="flex items-center gap-3"><IconBox icon={ShieldCheck} area="money" size={36} /><span className="flex-1">{t`This browser`}</span><Pill area="money">{t`In use`}</Pill></li>
                            {phones.map((p) => <li key={p.id} className="flex flex-wrap items-center gap-3"><IconBox icon={Smartphone} area="centres" size={36} /><span className="min-w-32 flex-1">{p.name}<span className="block text-mute">{p.last}</span></span><Button quiet className="!min-h-11" onClick={() => router.delete(`/me/privacy/phones/${p.id}`, { preserveScroll: true })} aria-label={t`Sign out ${p.name}`}>{t`Sign out`}</Button></li>)}
                        </ul>
                        <Button quiet icon={LogOut} className="w-full" onClick={() => router.post('/me/privacy/sign-out-everywhere', {}, { preserveScroll: true })}>{t`Sign out everywhere else`}</Button>
                        <a href="/my-sign-in" className="mt-3 inline-flex min-h-11 items-center font-semibold underline underline-offset-4">{t`My sign-in: password, fingerprint, email`}</a>
                        <p className="mt-2 text-mute">{t`Lost your phone? Tap this first.`}</p>
                    </Card>
                    <Card title={t`Delete my account`} note={t`Closed at once, erased a week later`}><Button quiet icon={Trash2} className="w-full" onClick={() => router.visit('/me/leave')}>{t`See what happens`}</Button></Card>
                </div>
                <Card title={t`What happened`} note={t`Nobody can change or delete a line in the app`}>
                    <ul className="grid gap-3">{history.map((h) => <li key={h.id} className="border-b border-line pb-2.5 last:border-0 last:pb-0">{h.text}<span className="block text-mute">{h.at}</span></li>)}</ul>
                    {history.length === 0 && <p>{t`Nothing yet.`}</p>}
                </Card>
            </div>
            <Unclear />
        </Shell>
    );
}
