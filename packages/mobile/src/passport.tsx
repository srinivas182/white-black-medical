import { say as sayIt, t } from '@bwm/domain/words';
import { ApiError } from '@bwm/api';
import { areas, ink, type Area } from '@bwm/design';
import { paperKinds, sourceOf, type Entry, type EntryKind, type PaperKind } from '@bwm/domain/passport';
import { shownValues } from '@bwm/domain/vitals';
import { useRouter } from 'expo-router';
import { useState, type ReactNode } from 'react';
import { Image, View } from 'react-native';
import { FileText, HeartPulse, MessageCircle, NotebookPen, Pill, ScrollText, Stethoscope, Syringe, type LucideIcon, TestTubes, ScanLine, Siren } from './icons';
import { Button, IconBox, T } from './parts';
import { useSession } from './session';

const looks: Record<EntryKind, [Area, LucideIcon]> = { visit: ['centres', Stethoscope], vitals: ['store', HeartPulse], treatment: ['support', Syringe], note: ['day', NotebookPen], medicine: ['money', Pill], script: ['money', ScrollText], advice: ['support', MessageCircle], trip: ['store', Siren], paper: ['control', FileText], test: ['setup', TestTubes], picture: ['control', ScanLine] };
const day = (at: string) => new Date(`${at.slice(0, 10)}T12:00:00Z`).toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric', timeZone: 'UTC' });
const when = (at: string) => (at.length > 10 ? `${day(at)}, ${at.slice(11)}` : day(at));

/** A centre waits for a yes or a no. */
export function AskedBar({ n }: { n: number }) {
    const router = useRouter();
    return <View style={{ backgroundColor: '#fff1cf', borderRadius: 24, padding: 15, gap: 11 }}><T look="head">{n === 1 ? t`A centre asks to read your passport` : t`${n} centres ask to read your passport`}</T><Button label={t`Answer`} onPress={() => router.push('/share' as '/')} /></View>;
}

/** One line of the passport, for the patient and for a doctor with a yes. Buttons that change something come as children. */
export function StoryLine({ e, mine, paper, children }: { e: Entry; mine: boolean; paper: () => Promise<{ picture: string }>; children?: ReactNode }) {
    const { signOut } = useSession();
    // The server can send a new kind of line before this app is updated.
    const [area, icon] = looks[e.kind] ?? ['setup', FileText];
    const [picture, setPicture] = useState<{ uri: string; ratio: number } | null>(null);
    const [all, setAll] = useState(false);
    const values = e.values ? shownValues(e.values) : [];
    const [opening, setOpening] = useState(false);
    const [wrong, setWrong] = useState('');
    const open = async () => {
        setOpening(true); setWrong('');
        try {
            const { picture: uri } = await paper();
            Image.getSize(uri, (w, h) => setPicture({ uri, ratio: w / h }), () => setPicture({ uri, ratio: 0.7 }));
        } catch (x) {
            if (!(x instanceof ApiError)) throw x;
            if (x.signedOut) await signOut(); else setWrong(x.shown.text);
        } finally { setOpening(false); }
    };
    return (
        <View style={{ gap: 9, borderRadius: 22, borderWidth: 1.5, borderColor: ink.line, padding: 13 }}>
            <View style={{ flexDirection: 'row', gap: 12 }}>
                <IconBox icon={icon} area={area} />
                <View style={{ flex: 1, gap: 2 }}><T look="head">{e.kind === 'medicine' ? t`Started: ${e.title}` : e.title}</T><T look="mute">{when(e.at)}. {mine || e.centre ? sourceOf(e) : t`Written by the patient`}</T>{e.kind === 'paper' && <T>{sayIt(paperKinds[e.text as PaperKind])}</T>}{e.corrected && <T look="strong">{t`Corrected`}</T>}</View>
            </View>
            {(all ? values : values.slice(0, 3)).map((v) => <View key={v.key} accessible style={{ flexDirection: 'row', flexWrap: 'wrap', justifyContent: 'space-between', columnGap: 12 }}><T look="mute">{v.title}</T><T look="strong">{v.text}</T></View>)}
            {values.length > 3 && <Button quiet label={all ? t`Show fewer` : t`Show all ${values.length} values`} onPress={() => setAll(!all)} />}
            {e.items.map((i, n) => <T key={n}>{t`Used: ${i.count} × ${i.name}${i.batch ? t`, batch ${i.batch}` : ''}`}</T>)}
            {e.kind === 'visit' && e.text && <T>{t`${mine ? t`You` : t`The patient`} told the doctor: ${e.text}`}</T>}
            {(e.kind === 'advice' || e.kind === 'trip' || e.kind === 'test' || e.kind === 'picture') && !!e.text && <T>{e.text}</T>}
            {e.kind === 'script' && <T>{e.text}.{e.ended ? t` Stopped on ${day(e.ended)}.` : ''}</T>}
            {e.kind === 'medicine' && <T>{[e.text, e.ended ? t`Stopped on ${day(e.ended)}` : mine ? t`You take it now` : t`Taken now`].filter(Boolean).join('. ')}</T>}
            {picture && <Image source={{ uri: picture.uri }} accessibilityLabel={e.title} style={{ width: '100%', aspectRatio: picture.ratio, borderRadius: 14 }} resizeMode="contain" />}
            {!!wrong && <T look="strong" accessibilityRole="alert">{wrong}</T>}
            {e.kind === 'paper' && <Button quiet busy={opening} label={picture ? t`Close ${e.title}` : t`Open ${e.title}`} onPress={() => (picture ? setPicture(null) : void open())} />}
            {e.note?.locked ? <T>{t`A private note. Only ${e.by} can read it.`}</T> : (e.parts ?? []).map((p) => <View key={p.key} style={p.key === 'advice' ? { backgroundColor: areas.day.tint, borderRadius: 16, padding: 12 } : undefined}><T look="strong">{p.title}</T><T>{p.text}</T></View>)}
            {e.helped && <T look="mute">{t`A computer wrote the first draft. ${e.by} checked and signed it.`}</T>}
            {children}
        </View>
    );
}

