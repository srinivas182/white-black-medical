import { examWords } from '@bwm/domain/imaging';
import { heads, nexts, sortMine } from '@bwm/domain/plain';
import { say, t } from '@bwm/domain/words';
import { areas } from '@bwm/design';
import { Button, IconBox, Panel, Screen, T, Tiles, dayText, useLoad } from '@bwm/mobile';
import { CalendarDays, Check, ChevronRight, FileText, Hand, MessageCircleQuestion, TestTubes } from '@bwm/mobile/icons';
import { useRouter } from 'expo-router';
import { Pressable, View } from 'react-native';

/** All results that a doctor lets this person see. What is new stands on top. */
export default function Results() {
    const { data, message, busy, again } = useLoad((api) => api.myResults());
    const router = useRouter();
    const rows = sortMine(data?.mine.rows ?? []);
    const pictures = data?.mine.pictures ?? [];
    const many = rows.length + pictures.length;
    const fresh = rows.filter((r) => (r.fresh || r.answered) && !r.again).length + pictures.filter((r) => r.fresh && !r.again).length;
    return (
        <Screen under={t`What your doctor found, in plain words`} title={t`My results`} busy={busy} again={again} message={message}>
            {data && <>
                <Panel area="money"><T look="title">{fresh === 1 ? t`1 result is new` : fresh ? t`${fresh} results are new` : many ? t`You have seen everything` : t`No results yet`}</T><T style={{ fontSize: 18 }}>{many ? t`Read it, listen to it, and ask when something is not clear.` : t`When your doctor has looked at a result, it stands here with words that you understand.`}</T></Panel>
                {many > 0 && <Tiles tiles={[{ area: 'support', icon: TestTubes, value: String(fresh), label: t`New` }, { area: 'centres', icon: FileText, value: String(many), label: t`Results` }, { area: 'day', icon: CalendarDays, value: String(rows.filter((r) => r.nextOn).length), label: t`With a next day` }, { area: 'store', icon: MessageCircleQuestion, value: String(rows.filter((r) => r.asked).length), label: t`Questions open` }]} />}
                {rows.map((r) => { const h = r.head && heads[r.head]; const area = h ? h.area : 'control'; const words = r.again ? t`This result is looked at again.` : h ? say(h.title) : t`Read what your doctor says`; const mark = r.answered ? t`Answer` : r.fresh && !r.again ? t`New` : r.asked ? t`Asked` : ''; return (
                    <Pressable key={`${r.link}${r.id}`} accessibilityRole="button" accessibilityLabel={`${r.test}, ${r.who}. ${words}${mark && `. ${mark}`}`} onPress={() => router.navigate({ pathname: '/result', params: { link: r.link, id: r.id } })} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, padding: 14, borderRadius: 24, backgroundColor: areas[area].tint }}>
                        <IconBox icon={r.head === 'well' ? Check : r.head === 'talk' ? Hand : TestTubes} area={area} />
                        <View style={{ flex: 1 }}><T look="head">{r.test}</T><T>{words}</T>{!!mark && <T look="strong">{mark}</T>}{r.next && r.nextOn && <T look="strong">{`${say(nexts[r.next].title)}, ${dayText(r.nextOn)}`}</T>}<T look="mute">{`${r.who}, ${dayText(r.day)}`}</T></View>
                        <ChevronRight size={22} color={areas[area].base} />
                    </Pressable>); })}
                {pictures.length > 0 && <T look="title">{t`X-rays and scans`}</T>}
                {pictures.map((p) => { const h = p.head && heads[p.head]; const area = h ? h.area : 'control'; const title = examWords({ exam: p.title, side: p.side }); const words = p.again ? t`This result is looked at again.` : h ? say(h.title) : ''; const mark = p.fresh && !p.again ? t`New` : ''; return (
                    <Pressable key={`${p.link}${p.id}`} accessibilityRole="button" accessibilityLabel={`${title}, ${p.who}. ${words}${mark && `. ${mark}`}`} onPress={() => router.navigate({ pathname: '/picture', params: { link: p.link, id: p.id } })} style={{ flexDirection: 'row', alignItems: 'center', gap: 14, padding: 14, borderRadius: 24, backgroundColor: areas[area].tint }}>
                        <IconBox icon={p.head === 'well' ? Check : p.head === 'talk' ? Hand : FileText} area={area} />
                        <View style={{ flex: 1 }}><T look="head">{title}</T><T>{words}</T>{!!mark && <T look="strong">{mark}</T>}{p.next && p.nextOn && <T look="strong">{`${say(nexts[p.next].title)}, ${dayText(p.nextOn)}`}</T>}<T look="mute">{`${p.who}, ${dayText(p.day)}`}</T></View>
                        <ChevronRight size={22} color={areas[area].base} />
                    </Pressable>); })}
            </>}
            {!data && message && <Button label={t`Try again`} onPress={() => void again()} />}
        </Screen>
    );
}
