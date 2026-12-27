import { ApiError, type Api, type Message } from '@bwm/api';
import { kindWords, mineSays, type MyPaper, type MyWork } from '@bwm/domain/employers';
import { say, t } from '@bwm/domain/words';
import { Button, Card, Panel, Screen, T, useLoad, useSession } from '@bwm/mobile';
import { Check, X } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';

const spoken = (at: string) => `${Number(at.slice(8, 10))}.${Number(at.slice(5, 7))}.${at.slice(0, 4)}`;

function One({ p, busy, yes, stop }: { p: MyPaper; busy: boolean; yes: () => void; stop: () => void }) {
    return (
        <Card title={p.employer}>
            <T look="strong">{mineSays(p).words}</T>
            <T>{t`For ${p.who}. ${p.doctor}, ${p.centre}, ${spoken(p.at)}`}</T>
            <Panel><T look="mute">{t`This is all that your employer reads`}</T><T><T look="strong">{p.worker}</T>, {p.job}</T><T look="title">{say(kindWords[p.kind].title)}</T><T>{say(kindWords[p.kind].words)}</T>{p.limits !== '' && <T><T look="strong">{t`Must not do:`}</T> {p.limits}</T>}{p.until !== null && <T>{p.kind === 'fit' ? t`Look again on ${spoken(p.until)}` : t`Until ${spoken(p.until)}`}</T>}</Panel>
            {p.yes && p.open ? <Button icon={X} label={t`Stop it now`} busy={busy} onPress={stop} /> : p.open && <View style={{ gap: 10 }}><T>{t`No illness stands on it. You do not have to say yes. Is something wrong? Talk to your doctor first. Your employer is not told that you said no, but may ask you for the paper.`}</T><Button icon={Check} label={t`Yes, my employer may see it`} busy={busy} onPress={yes} /></View>}
            {(p.yes !== null || p.looks.length > 0) && <View style={{ gap: 4 }}><T look="strong">{t`Who looked`}</T>{p.looks.length === 0 ? <T>{t`Nobody yet.`}</T> : p.looks.slice(0, 10).map((l) => <T key={l.id}>{l.person}, {spoken(l.at)}, {l.at.slice(11)}</T>)}</View>}
        </Card>
    );
}

/** Papers for the employer: the same rules and words as on the website. */
export default function Work() {
    const { api, signOut } = useSession();
    const router = useRouter();
    const { data, setData, message, busy, again } = useLoad((a) => a.work());
    const [told, setTold] = useState<Message | null>(null);
    const [working, setWorking] = useState(false);
    const step = async (work: (a: Api) => Promise<MyWork>, done: Message) => {
        setWorking(true); setTold(null);
        try { setData(await work(api)); setTold(done); } catch (e) {
            if (!(e instanceof ApiError)) throw e;
            if (e.signedOut) await signOut(); else setTold(e.shown);
        } finally { setWorking(false); }
    };
    if (!data) return <Screen under={t`You decide`} title={t`Papers for work`} message={message} busy={busy} again={again}>{!busy && <Button label={t`Try again`} onPress={() => void again()} />}</Screen>;
    const wait = data.rows.filter((p) => p.open && !p.yes && !p.before).length;
    return (
        <Screen under={t`You decide`} title={t`Papers for work`} message={told ?? message} busy={busy} again={again}>
            <Panel><T look="title">{wait === 1 ? t`1 paper waits for you` : wait ? t`${wait} papers wait for you` : t`Nothing waits for you`}</T><T>{t`A doctor writes if you can do your work. You read it first. Your employer sees it only when you say yes, and never why.`}</T></Panel>
            {data.rows.map((p) => <One key={`${p.link}${p.id}${p.yes?.at}`} p={p} busy={working} yes={() => void step((a) => a.workYes(p.link, p.id), { kind: 'done', title: t`Your employer can see it now`, text: t`You can stop it here at any time.` })} stop={() => void step((a) => a.workStop(p.link, p.id), { kind: 'done', title: t`It is stopped`, text: t`Your employer cannot open it any more. What they printed stays with them.` })} />)}
            {data.rows.length === 0 && <Card title={t`No paper yet`}><T>{t`When a doctor signs a paper about your work, it stands here first.`}</T></Card>}
            <Button quiet label={t`Back to sharing`} onPress={() => router.navigate('/share')} />
        </Screen>
    );
}
