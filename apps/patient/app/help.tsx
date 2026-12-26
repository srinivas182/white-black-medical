import { t } from '@bwm/domain/words';
import { answers } from '@bwm/domain/help';
import { HelpScreen } from '@bwm/mobile';

export default function Help() {
    return <HelpScreen answers={answers.me} under={t`Help`} />;
}
