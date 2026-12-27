import { costWords, type Cost } from '@bwm/domain/patient-money';
import { t } from '@bwm/domain/words';
import { Panel, T, dayText } from '@bwm/mobile';
import { rands } from './rands';

/** The likely cost, always with the words that it is not promised. */
export function LikelyCost({ cost }: { cost: Cost | null }) {
    const w = cost && costWords(cost, rands, dayText);
    return (
        <Panel area="money">
            <T look="strong">{t`What you pay, most likely`}</T>
            <T look="title">{w ? w.amount : t`Ask the centre`}</T>
            <T style={{ fontSize: 18 }}>{w ? w.why : t`It has not written down a price yet.`}</T>
            <T look="strong">{t`Likely, not promised.`}</T>
            <T>{t`This is only the visit. Tests, medicines and treatment cost extra.`}{cost?.payer === 'medical_aid' ? ` ${t`Your medical aid decides after the visit.`}` : ''}</T>
        </Panel>
    );
}
