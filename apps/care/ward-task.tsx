import { newKey } from '@bwm/domain/bill';
import { everyWords, laterBy, type NurseTask } from '@bwm/domain/ward-nurse';
import { Button, Chips, Field, T, useSession } from '@bwm/mobile';
import { Check, HeartPulse } from '@bwm/mobile/icons';
import { useState } from 'react';
import { View } from 'react-native';
import { box } from './follow';
import { useStep } from './step';
import { useWork } from './work';

const quick = { 30: 'In 30 minutes', 60: 'In 1 hour', 120: 'In 2 hours', 240: 'In 4 hours' };

/** One thing to do: done, or not now with a reason and a new hour. */
export function WardTaskItem({ t, stay, hour, late, who, now, onMeasure, onDone }: { t: NurseTask; stay: string; hour: string; late: boolean; /** Left out on the page of this person. */ who?: string; now: string; onMeasure?: () => void; onDone: () => void }) {
    const { place } = useWork();
    const { api } = useSession();
    const { step, told, working, errors, fixed } = useStep();
    const [moves, setMoves] = useState<{ key: string; words: string; by: string } | null>(null);
    const about = [t.words, who].filter(Boolean).join(', ');
    const move = async () => { if (moves && await step(() => api.wardTaskLater(place.id, stay, t.id, { key: moves.key, words: moves.words, at: laterBy(now, Number(moves.by)) }))) { setMoves(null); onDone(); } };
    return (
        <View style={{ ...box, ...(late && { borderColor: '#c81c37', backgroundColor: '#fff5f6' }) }}>
            <T look="strong">{hour}</T><T look="head">{t.words}</T>{who && <T>{who}</T>}
            <T look="mute">{`${t.every === null ? '' : `${everyWords[String(t.every)]}, `}planned by ${t.by}`}</T>{t.moved && <T look="mute">{`Moved by ${t.moved.by}: ${t.moved.words}`}</T>}
            {told && told.kind !== 'done' && <T look="strong" accessibilityRole="alert">{Object.values(errors)[0] ?? told.text}</T>}
            {moves ? <>
                <Field label="Why not now?" value={moves.words} onChangeText={(words) => { setMoves({ ...moves, words }); fixed('words'); }} maxLength={200} error={errors.words} autoComplete="off" />
                <Chips name="When then?" options={quick} value={moves.by} onChange={(by) => { setMoves({ ...moves, by }); fixed('at'); }} />
                <Button label="Move it" busy={working} onPress={() => void move()} /><Button quiet label="Back" onPress={() => setMoves(null)} />
            </> : <>
                {t.kind === 'measure' ? onMeasure && <Button icon={HeartPulse} label="Measure" about={who} onPress={onMeasure} /> : <Button icon={Check} label="Done" about={about} busy={working} onPress={() => void step(() => api.wardTask(place.id, stay, t.id, 'done')).then((ok) => { if (ok) onDone(); })} />}
                <Button quiet label="Not now" about={about} onPress={() => setMoves({ key: newKey(), words: '', by: '30' })} />
            </>}
        </View>
    );
}
