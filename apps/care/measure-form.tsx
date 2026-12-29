import type { NewVitals } from '@bwm/api';
import { status } from '@bwm/design';
import { newKey } from '@bwm/domain/bill';
import { awakeWords, measures, numberText, type VitalSet } from '@bwm/domain/vitals';
import { airWords } from '@bwm/domain/ward-nurse';
import { Button, Card, Chips, Field, T } from '@bwm/mobile';
import { Check } from '@bwm/mobile/icons';
import { useState } from 'react';

/** The same form in a practice and on a ward. "save" gives back what is wrong in each field, or null. */
export function MeasureForm({ old, asksPregnancy, note, ward, save: send, busy, onBack }: { old?: VitalSet; asksPregnancy: boolean; /** What a missing answer about pregnancy means. */ note?: string; /** On a ward: what the score of the hospital needs. */ ward?: { needs: string }; save: (v: NewVitals) => Promise<Record<string, string> | null>; busy: boolean; onBack: () => void }) {
    const [typed, setTyped] = useState<NewVitals>(() => ({ key: newKey(), awake: old?.values.awake ?? '', pregnant: old?.values.pregnant ?? '', note: old?.note ?? '', ...(ward && { air: old?.values.air ?? '' }), ...Object.fromEntries(measures.map((m) => [m.key, old?.values[m.key] === undefined ? '' : numberText(old.values[m.key]!)])) }));
    const [errors, setErrors] = useState<Record<string, string>>({});
    const set = (change: Partial<NewVitals>) => { setTyped((t) => ({ ...t, sure: false, ...change })); setErrors((e) => Object.fromEntries(Object.entries(e).filter(([k]) => !(k in change)))); };
    const save = async (takenOut = false) => {
        const wrong = await send({ ...typed, taken_out: takenOut });
        if (wrong) { setErrors(wrong); if ('sure' in wrong) setTyped((t) => ({ ...t, sure: true })); } else onBack();
    };
    return (
        <Card title={old ? 'Correct a measurement' : 'Measure'} note={old ? 'The old line stays, crossed out.' : 'Fill in only what you measured.'}>
            {!!ward?.needs && <T><T look="strong">For the score measure: </T>{ward.needs}. Something missing? Then there is no score, and the task stays open.</T>}
            {measures.map((m) => <Field key={m.key} big label={`${m.title} (${m.unit})`} value={typed[m.key]} onChangeText={(v) => set({ [m.key]: v })} error={errors[m.key]} keyboardType={m.decimals ? 'decimal-pad' : 'number-pad'} maxLength={6} autoComplete="off" />)}
            {errors.values && <T look="strong" accessibilityRole="alert" style={{ color: status.bad }}>{errors.values}</T>}
            <Chips name="Awake?" options={awakeWords} value={typed.awake ?? ''} onChange={(k) => set({ awake: typed.awake === k ? '' : k })} />
            {ward && <Chips name="Air or oxygen?" options={airWords} value={typed.air ?? ''} onChange={(k) => set({ air: typed.air === k ? '' : k })} />}
            {asksPregnancy && <Chips name="Pregnant?" options={{ no: 'No', yes: 'Yes' }} value={typed.pregnant ?? ''} onChange={(k) => set({ pregnant: typed.pregnant === k ? '' : k })} />}
            {asksPregnancy && note && <T look="mute">{note}</T>}
            <Field label="Note" value={typed.note} onChangeText={(v) => set({ note: v })} error={errors.note} maxLength={500} placeholder="For example: after sitting for 5 minutes" autoComplete="off" />
            {old && <Field label="What was wrong?" value={typed.why ?? ''} onChangeText={(v) => set({ why: v })} error={errors.why} maxLength={200} autoComplete="off" />}
            <Button icon={Check} label={typed.sure ? 'Yes, it is right. Save' : old ? 'Save the correction' : 'Save and sign'} busy={busy} onPress={() => void save()} />
            {old && <Button quiet label="It was another patient" busy={busy} onPress={() => void save(true)} />}
            <Button quiet label="Back" onPress={onBack} />
        </Card>
    );
}
