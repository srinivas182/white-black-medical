import { say, t } from '@bwm/domain/words';
import { ApiError, type Message } from '@bwm/api';
import { areas, ink, type Area } from '@bwm/design';
import { emergency, findHelp, helpHere, soundsIll, waited, type HelpAnswer, type HelpLine, type HelpPage } from '@bwm/domain/help';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Fragment, useState } from 'react';
import { Linking, Pressable, View } from 'react-native';
import { Screen } from './frame';
import { CheckCheck, Clock, MailOpen, Phone, Send, Siren, UserRound, type LucideIcon } from './icons';
import { Button, Card, Choice, Field, T, useArea } from './parts';
import { useLoad, useSession } from './session';

const stages: Record<HelpLine['stage'], [Area, LucideIcon, string]> = { open: ['day', Clock, 'Waits for an answer'], answered: ['support', MailOpen, 'Answered'], done: ['money', CheckCheck, 'Finished'] };

function Emergency() {
    return <View style={{ backgroundColor: '#fde7ea', borderRadius: 22, padding: 15, gap: 10 }}><T>{t`I cannot judge health. Ask your doctor or nurse. Is it an emergency? Call now.`}</T>{emergency().map((n) => <Button key={n.number} quiet icon={Phone} label={`${n.title} ${n.number}`} onPress={() => void Linking.openURL(`tel:${n.number}`)} />)}</View>;
}

/** Ask me and the questions to a person. The same screen in every app. */
export function HelpScreen({ answers, centre, under }: { answers: HelpAnswer[]; centre?: string; under: string }) {
    const { api, signOut } = useSession();
    const router = useRouter();
    const c = useArea();
    const { data, setData, message: loading, busy, again } = useLoad((a) => a.help(centre));
    const [message, setMessage] = useState<Message | null>(null);
    const [typed, setTyped] = useState('');
    const [open, setOpen] = useState<string | null>(null);
    const [ask, setAsk] = useState(false);
    const [form, setForm] = useState({ topic: '', words: '', urgent: false });
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [sending, setSending] = useState(false);
    // Nothing typed yet: first what belongs to the page where Help was opened.
    const { from = '' } = useLocalSearchParams<{ from?: string }>();
    const near = typed.trim() ? [] : helpHere(answers, from, 'app');
    const found = [...near, ...findHelp(answers, typed).filter((h) => !near.includes(h))];
    const thread = data?.thread;
    const step = async (work: () => Promise<HelpPage>, title?: string, text = '') => {
        setSending(true); setErrors({}); setMessage(null);
        try { setData(await work()); setForm({ topic: '', words: '', urgent: false }); setAsk(false); if (title) setMessage({ kind: 'done', title, text }); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else if (Object.keys(e.fields).length) setErrors(e.fields); else setMessage(e.shown);
        } finally { setSending(false); }
    };
    const soon = t`A person reads it. You get a message when the answer is here.`;

    if (data && thread) {
        const [, icon, state] = stages[thread.stage];
        return (
            <Screen under={t`Question ${thread.number}`} title={thread.topic} message={message} again={again}>
                <View style={{ flexDirection: 'row', alignItems: 'center', gap: 8 }}>{icon === Clock ? <Clock size={19} color={ink.text} /> : <CheckCheck size={19} color={ink.text} />}<T look="strong">{say(state)}</T></View>
                {thread.messages.map((m) => <View key={m.id} style={{ alignSelf: m.hq ? 'flex-start' : 'flex-end', maxWidth: '92%', borderRadius: 24, padding: 15, gap: 4, backgroundColor: m.hq ? '#fff' : c.tint, borderWidth: 1.5, borderColor: m.hq ? ink.line : c.tint }}><T look="mute">{m.by}{m.hq ? t`, HQ` : ''}, {m.at}</T><T>{m.words}</T></View>)}
                <Field label={thread.stage === 'done' ? t`It came back? Write again` : t`Write more`} multiline maxLength={2000} value={form.words} onChangeText={(words) => { setForm((f) => ({ ...f, words })); setErrors((e) => ({ ...e, words: '' })); }} error={errors.words} />
                <Button icon={Send} label={t`Send`} busy={sending} onPress={() => void step(() => api.replyHelp(centre, thread.id, form.words), t`Sent`, soon)} />
                {thread.stage !== 'done' && <Button quiet icon={CheckCheck} label={t`It is solved`} onPress={() => void step(() => api.finishHelp(centre, thread.id), t`Good to hear`, t`Write again if it comes back.`)} />}
                <Button quiet label={t`Back to help`} onPress={() => { setMessage(null); void again(); }} />
            </Screen>
        );
    }

    return (
        <Screen under={under} title={ask ? t`Ask a person` : t`How can I help?`} message={message ?? loading} busy={busy} again={again}>
            {ask && data ? (
                <>
                    <T>{centre ? t`We need no names and no ID numbers of patients.` : t`For questions about this app. For your health, ask your centre.`}</T>
                    {!centre && soundsIll(form.words) && <Emergency />}
                    <View style={{ gap: 8 }}><T look="strong">{t`What is it about?`}</T><View style={{ flexDirection: 'row', flexWrap: 'wrap', gap: 8 }}>{Object.entries(data.topics).map(([key, title]) => { const on = form.topic === key; return <Pressable key={key} accessibilityRole="button" accessibilityLabel={title} accessibilityState={{ selected: on }} onPress={() => { setForm((f) => ({ ...f, topic: key })); setErrors((e) => ({ ...e, topic: '' })); }} style={{ minHeight: 46, paddingHorizontal: 18, borderRadius: 23, justifyContent: 'center', backgroundColor: on ? c.base : c.tint }}><T look="strong" style={{ color: on ? '#fff' : c.ink }}>{title}</T></Pressable>; })}</View>{!!errors.topic && <T accessibilityRole="alert" look="strong" style={{ color: areas.store.ink }}>{errors.topic}</T>}</View>
                    <Field label={t`Your question`} multiline maxLength={2000} value={form.words} onChangeText={(words) => { setForm((f) => ({ ...f, words })); setErrors((e) => ({ ...e, words: '' })); }} placeholder={t`What did you do, and what happened?`} error={errors.words} />
                    {centre && <Choice icon={Siren} area="store" title={t`We cannot work`} note={t`It goes to the top of the list`} on={form.urgent} onPress={() => setForm((f) => ({ ...f, urgent: !f.urgent }))} />}
                    <Button icon={Send} label={t`Send`} busy={sending} onPress={() => void step(() => api.askHelp(centre, form.topic, form.words, form.urgent), t`Your question is sent`, soon)} />
                    <Button quiet label={t`Back`} onPress={() => setAsk(false)} />
                </>
            ) : (
                <>
                    {!centre && <Emergency />}
                    <Field label={t`Type your question`} maxLength={120} value={typed} onChangeText={(t) => { setTyped(t); setOpen(null); }} placeholder={t`For example: lost phone`} returnKeyType="search" />
                    {found.length === 0 && <T>{t`I have no answer for this. Try one other word, or ask a person.`}</T>}
                    {near.length > 0 && <T look="head">{t`About this page`}</T>}
                    {found.map((h, i) => (<Fragment key={h.question}>
                        {near.length > 0 && i === near.length && <T look="head">{t`Other questions`}</T>}
                        <View style={{ borderRadius: 20, borderWidth: 1.5, borderColor: ink.line, overflow: 'hidden' }}>
                            <Pressable accessibilityRole="button" accessibilityLabel={say(h.question)} accessibilityState={{ expanded: open === h.question }} onPress={() => setOpen(open === h.question ? null : h.question)} style={{ minHeight: 52, paddingHorizontal: 16, paddingVertical: 10, justifyContent: 'center' }}><T look="strong">{say(h.question)}</T></Pressable>
                            {open === h.question && <View style={{ paddingHorizontal: 16, paddingBottom: 14, gap: 12 }}><T>{say(h.answer)}</T>{h.app && h.app !== from && <Button quiet label={t`Take me there`} onPress={() => router.navigate(h.app as '/')} />}</View>}
                        </View></Fragment>
                    ))}
                    {data && <Button icon={UserRound} label={t`Ask a person`} onPress={() => { setMessage(null); setAsk(true); }} />}
                    {data && data.requests.length > 0 && (
                        <Card title={t`Your questions`}>{data.requests.map((r) => { const [area, icon, words] = stages[r.stage]; return <Choice key={r.id} icon={icon} area={area} title={r.topic} note={`${r.unread && r.mine !== false ? t`New answer` : say(words)}${r.waiting === null ? '' : t`, sent ${waited(r.waiting)} ago`}`} onPress={() => void step(() => api.help(centre, r.id))} />; })}</Card>
                    )}
                </>
            )}
        </Screen>
    );
}
