import { newKey } from '@bwm/domain/bill';
import { aboutWords, hards, hardWords, mySayState, sayLetters, saySubjects, type Hard, type MySaysPage, type SayAbout } from '@bwm/domain/family-says';
import { t } from '@bwm/domain/words';
import { useForm } from '@inertiajs/react';
import { MessageCircleHeart, Send } from 'lucide-react';
import { EmergencyNumbers } from '@/kit/AskMe';
import { MyShell, shortDay } from '@/kit/MyShell';
import { Chips, taken } from '@/kit/special';
import { Button, Card, Field, Pill } from '@/kit/ui';

function Tell({ places }: { places: MySaysPage['places'] }) {
    const form = useForm({ link: places.length === 1 ? places[0]!.link : '', about: '' as SayAbout | '', hard: null as Hard | null, words: '', named: false as boolean, key: newKey() });
    const [d, e] = [form.data, form.errors];
    const set = (v: Partial<typeof d>) => { form.setData((o) => ({ ...o, ...v })); form.clearErrors(); };
    return (
        <Card area="support" title={t`How was it?`} note={t`Good or bad. Write as you talk, in any language`} className="mt-4">
            <form noValidate className="grid gap-5" onSubmit={(x) => { x.preventDefault(); form.post('/me/says', { onSuccess: (p) => { if (taken(p)) form.setData({ link: places.length === 1 ? places[0]!.link : '', about: '', hard: null, words: '', named: false, key: newKey() }); } }); }}>
                {places.length > 1 && <Chips label={t`Where was it?`} options={places.map((p) => [p.link, p.self ? p.centre : `${p.centre}, ${p.who}`] as [string, string])} value={d.link} onPick={(link) => set({ link })} error={e.link} />}
                <Chips label={t`What is it about?`} options={(Object.keys(saySubjects) as SayAbout[]).map((k) => [k, aboutWords(k)] as [SayAbout, string])} value={d.about} onPick={(about) => set({ about })} error={e.about} />
                <Chips label={t`How was it for you?`} options={hards.map((h) => [String(h), hardWords(h)] as [string, string])} value={d.hard === null ? '' : String(d.hard)} onPick={(h) => set({ hard: Number(h) as Hard })} error={e.hard} />
                <Field label={t`Tell us in your own words`} htmlFor="s-words" error={e.words}><textarea id="s-words" rows={5} maxLength={sayLetters} value={d.words} onChange={(x) => set({ words: x.target.value })} /></Field>
                <Chips label={t`May we see your name?`} options={[['no', t`No, without my name`], ['yes', t`Yes, with my name`]] as ['no' | 'yes', string][]} value={d.named ? 'yes' : 'no'} onPick={(v) => set({ named: v === 'yes' })} />
                <p className="text-mute">{t`Without a name the people at the centre do not see who wrote it. From your words somebody may still guess it. The answer comes here in both cases. Your care stays the same.`}</p>
                <Button type="submit" icon={Send} className="min-h-14" disabled={form.processing}>{t`Send it`}</Button>
            </form>
        </Card>
    );
}

/** In the own words. No stars and no points. */
export default function Says({ page: p }: { page: MySaysPage }) {
    return (
        <MyShell at="help" title={t`Tell us how it was`} under={t`Somebody at the centre reads it`}>
            <EmergencyNumbers />
            <p className="mt-3">{t`Do you feel worse, or can it not wait? Do not write here. Call, or go to a person.`}</p>
            {p.places.length > 0 ? <Tell places={p.places} /> : <Card title={t`No centre asks here yet`} className="mt-4"><p>{t`When your centre wants to hear how it was, you can write it here. Until then please tell it to a person there.`}</p></Card>}
            {p.rows.length > 0 && <section aria-label={t`What you have told`} className="mt-6"><h2 className="mb-3 text-2xl">{t`What you have told`}</h2><ul className="grid gap-3">{p.rows.map((r) => (
                <li key={r.id} data-area={r.answer ? 'money' : 'day'} className="rounded-3xl border-[1.5px] border-line p-4"><div className="flex flex-wrap items-start justify-between gap-2"><h3 className="min-w-0 text-xl break-words">{aboutWords(r.about)}</h3><Pill area={r.answer ? 'money' : 'day'}>{mySayState(r.state)}</Pill></div>
                    <p className="text-mute">{r.centre}, {shortDay(r.at.slice(0, 10))}. {hardWords(r.hard)}. {r.named ? t`With your name` : t`Without your name`}</p><p className="mt-2 break-words whitespace-pre-line">{r.words}</p>
                    {r.answer && <div className="mt-3 rounded-2xl bg-k-tint p-3.5"><p className="flex items-center gap-2 font-semibold"><MessageCircleHeart size={20} aria-hidden className="shrink-0 text-k" />{t`The answer`}</p><p className="mt-1 break-words whitespace-pre-line">{r.answer.words}</p><p className="mt-1 text-mute">{shortDay(r.answer.at.slice(0, 10))}</p></div>}</li>))}</ul></section>}
        </MyShell>
    );
}
