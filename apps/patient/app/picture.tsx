import { examWords } from '@bwm/domain/imaging';
import { heads, nexts, talkLangs } from '@bwm/domain/plain';
import { say, t } from '@bwm/domain/words';
import { Button, Card, Panel, Screen, T, dayText, useLoad } from '@bwm/mobile';
import { CalendarPlus, Phone } from '@bwm/mobile/icons';
import { useLocalSearchParams, useRouter } from 'expo-router';
import { Linking } from 'react-native';
import { ReadAloud } from '../voice';

const call = (n: string) => void Linking.openURL(`tel:${n.replace(/[^\d+]/g, '')}`).catch(() => undefined);

/** What the doctor says about an X-ray or a scan. */
export default function Picture() {
    const { link, id } = useLocalSearchParams<{ link: string; id: string }>();
    const router = useRouter();
    const { data, message, busy, again } = useLoad((a) => a.myPicture(link, id));
    const p = data?.page.picture;
    const h = p?.head && heads[p.head];
    const step = p?.next && nexts[p.next];
    const aloud = p ? [...(p.lang === 'en' && h ? [`${h.title}.`, h.note] : []), p.advice, ...(p.lang === 'en' && step ? [`${step.title}${p.nextOn ? `, ${dayText(p.nextOn)}` : ''}.`] : [])].join('\n') : '';
    return (
        <Screen under={p ? `${p.who}, ${dayText(p.day)}, ${p.centre}` : t`My results`} title={p ? examWords({ exam: p.title, side: p.side }) : t`Result`} busy={busy} again={again} message={message}>
            {p?.again && <Card title={t`This result is looked at again.`}><T>{t`Your centre calls you if something changes.`}</T></Card>}
            {p && !p.again && <>
                {h && <Panel area={h.area}><T look="title">{say(h.title)}</T><T style={{ fontSize: 18 }}>{say(h.note)}</T></Panel>}
                <Card title={t`From your doctor`} note={`${p.by}${p.lang === 'en' ? '' : `, ${talkLangs[p.lang]}`}`}><T style={{ fontSize: 19 }}>{p.advice}</T><ReadAloud text={aloud} lang={p.lang} /></Card>
                {step && p.next !== 'none' && <Card title={t`What comes next`}><T look="head">{`${say(step.title)}${p.nextOn ? `, ${dayText(p.nextOn)}` : ''}`}</T>{step.dated && <Button icon={CalendarPlus} label={t`Book a visit`} onPress={() => router.navigate('/places')} />}</Card>}
                {p.report && <Card title={t`The report for your doctor`} note={t`Written for doctors. Ask your doctor about words that you do not know.`}><T style={{ fontSize: 18 }}>{p.report.conclusion}</T><T>{p.report.seen}</T><T look="mute">{p.report.by}</T></Card>}
            </>}
            {p?.phone && <Card title={t`You have a question? Please call your centre.`}><Button quiet icon={Phone} label={t`Call the centre`} onPress={() => call(p.phone!)} /></Card>}
            {!data && message && <Button label={t`Try again`} onPress={() => void again()} />}
        </Screen>
    );
}
