import { Screen } from '@bwm/mobile';
import { RoundList, useRound } from '../round';
import { useWork } from '../work';

export default function Round() {
    const { place } = useWork();
    const round = useRound(place.id);
    return <Screen under={place.name} title="Home visits" message={round.told} busy={!round.ready} again={round.again}><RoundList round={round} /></Screen>;
}
