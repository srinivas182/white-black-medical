import type { Area } from '@bwm/design';
import { urgencies, urgencyNotes, type Urgency } from '@bwm/domain/queue';
import { Choice, Field, T } from '@bwm/mobile';
import { Clock, HeartPulse, Siren, type LucideIcon } from '@bwm/mobile/icons';
import { View } from 'react-native';

export const urgentLooks: Record<Urgency, [Area, LucideIcon]> = { now: ['store', Siren], soon: ['day', HeartPulse], normal: ['centres', Clock] };

/** Can this person wait? A person decides, and says why. */
export function UrgentChoice({ urgency, because, error, onChange }: { urgency: Urgency; because: string; error?: string; onChange: (change: { urgency?: Urgency; because?: string }) => void }) {
    return (
        <View style={{ gap: 9 }}>
            <T look="strong">Can this person wait?</T>
            {(Object.keys(urgencies) as Urgency[]).map((u) => <Choice key={u} title={urgencies[u]} note={urgencyNotes[u]} icon={urgentLooks[u][1]} area={urgentLooks[u][0]} on={urgency === u} onPress={() => onChange({ urgency: u })} />)}
            {urgency === 'now' && <View style={{ backgroundColor: '#fde7ea', borderRadius: 18, padding: 14 }}><T look="strong">Tell a doctor or nurse now. Do not wait for the queue.</T></View>}
            {urgency !== 'normal' && <Field label="Why?" value={because} onChangeText={(because) => onChange({ because })} error={error} maxLength={200} placeholder="For example: high fever, small child" autoComplete="off" />}
        </View>
    );
}
