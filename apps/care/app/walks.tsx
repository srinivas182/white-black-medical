import { Button, Card, Field, Screen, T } from '@bwm/mobile';
import { BookOpen, Check } from '@bwm/mobile/icons';
import type { QualityTask } from '@bwm/domain/quality';
import { useRouter } from 'expo-router';
import { useState } from 'react';
import { View } from 'react-native';
import { day } from '../patient-words';
import { addKept } from '../photo';
import { useStep } from '../step';
import { ClearPhotos, PhotoButton, useWalks, WalkList, type Walks } from '../walks';
import { useWork } from '../work';
import { useSession } from '@bwm/mobile';

function Task({ t, walks, centre }: { t: QualityTask; walks: Walks; centre: string }) {
    const { api } = useSession();
    const { told, working, errors, step, fixed } = useStep();
    const [open, setOpen] = useState(false);
    const [note, setNote] = useState('');
    const [photo, setPhoto] = useState<string | null>(null);
    const [clear, setClear] = useState(false);
    const send = async () => {
        const form = new FormData();
        form.append('note', note);
        const clean = photo ? addKept(form, 'picture', photo) : () => undefined;
        if (clear) form.append('clear', '1');
        const r = await step(() => api.taskDone(centre, t.id, form)).finally(clean);
        if (r) { walks.setTold({ kind: 'done', title: 'Done', text: 'Somebody else looks at it, if that is needed.' }); await walks.usePack(r.pack); }
    };
    const bad = told ? (errors.note ?? errors.picture ?? errors.clear ?? told.text) : null;
    return (
        <View style={{ gap: 9, borderWidth: 1.5, borderColor: t.late ? '#a3122a' : '#dfe3ee', borderRadius: 18, padding: 13 }}>
            <T look="head" style={{ fontSize: 19 }}>{t.title}</T><T look="mute">{`${t.late ? 'Late: until' : 'Until'} ${day(t.due)}, given by ${t.from}`}</T>
            {t.look === 'back' && <T look="strong">{t.lines.at(-1) ?? 'Not yet fine'}</T>}
            {open ? <>
                <Field label="What did you do?" maxLength={300} value={note} onChangeText={(v) => { setNote(v); fixed('note'); }} />
                <T look="strong">{t.photo ? 'A photo of how it is now is needed' : 'A photo of how it is now, if it helps'}</T>
                <PhotoButton about={t.title} value={photo ?? undefined} onChange={(p) => { setPhoto(p); setClear(false); }} />
                {photo && <ClearPhotos on={clear} onChange={setClear} />}
                {bad && <T look="strong" accessibilityRole="alert" style={{ color: '#a3122a' }}>{bad}</T>}
                <Button icon={Check} label="It is done" busy={working} onPress={() => void send()} />
                <Button quiet label="Back" onPress={() => setOpen(false)} />
            </> : <Button icon={Check} label="Done" about={t.title} onPress={() => setOpen(true)} />}
        </View>
    );
}

/** Walks, the own tasks, and what this person still has to read. */
export default function WalksPage() {
    const { place } = useWork();
    const router = useRouter();
    const walks = useWalks(place.id);
    const p = walks.pack;
    return (
        <Screen under={place.name} title="Walks and policies" message={walks.told} busy={!walks.ready} again={walks.again}>
            <WalkList walks={walks}>
                {!!p?.policies.length && <Card title={p.policies.length === 1 ? 'One policy for you to read' : `${p.policies.length} policies for you to read`}>{p.policies.map((x) => <Button key={x.id} icon={BookOpen} label={x.name} onPress={() => router.push({ pathname: '/rule', params: { id: x.id } })} />)}</Card>}
                {!!p?.tasks.length && <Card title="Tasks for you">{p.tasks.map((t) => <Task key={t.id} t={t} walks={walks} centre={place.id} />)}</Card>}
                {!p?.walks && !p?.policies.length && !p?.tasks.length && <T>Nothing waits for you here.</T>}
            </WalkList>
        </Screen>
    );
}
