import { Screen } from '@bwm/mobile';
import { TripScreen, useTrips } from '../trip';
import { useWork } from '../work';

export default function Trip() {
    const { place } = useWork();
    const trips = useTrips(place.id);
    return <Screen under={place.name} title="Emergency trip" message={trips.told} busy={!trips.ready} again={trips.again}><TripScreen trips={trips} /></Screen>;
}
