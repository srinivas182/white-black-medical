import { answers } from '@bwm/domain/help';
import { HelpScreen } from '@bwm/mobile';
import { useWork } from '../work';

export default function Help() {
    const { place } = useWork();
    return <HelpScreen answers={answers.centre} centre={place.id} under={place.name} />;
}
