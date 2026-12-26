import { Button, Card, Screen, T } from '@bwm/mobile';
import { Phone } from '@bwm/mobile/icons';
import { call } from '../map';
import { useLocalSearchParams } from 'expo-router';
import { useWork } from '../work';

/** The third part: pages where it belongs. */
const answers: [string, string, string[]?][] = [
    ['There is no internet', 'Go on. The phone keeps each step and sends it later. You see it under Me. Loading the van and packing need internet.', ['/route', '/me']],
    ['They do not find the code', 'It came by message to the person who ordered, and it stands on the page of the order. If they do not find it, take a photo of the goods. The centre says yes later.', ['/stop', '/job']],
    ['They ask for the code to be sent to you before', 'Never ask for it by phone. The code means: the goods are in our hands.', ['/stop', '/job']],
    ['Something is broken or missing', 'Tap "Not all good" at the product and say how many are good. The vendor sends the rest again.', ['/stop']],
    ['The batch on the shelf is another one', 'Take the one that the app names: it ends first. If it is not there, tap "Not enough on the shelf".', ['/pick', '/picks']],
    ['Something was called back', 'Do not hand it over and do not use it. Bring it back to the warehouse and put it aside.', ['/errand', '/errands']],
    ['It is not safe at the door', 'Go away first. Then tap "I could not hand it over". No delivery is worth a danger.', ['/route', '/stop', '/errand']],
];

export default function Help() {
    const { home, place } = useWork();
    const { from = '' } = useLocalSearchParams<{ from?: string }>();
    const here = answers.filter((a) => a[2]?.includes(from));
    const others = answers.filter((a) => !here.includes(a));
    return (
        <Screen under={place.vendor} title="Help">
            {here.length > 0 && <T look="head">About this page</T>}
            {here.map(([q, a]) => <Card key={q} title={q}><T>{a}</T></Card>)}
            {here.length > 0 && <T look="head">Other questions</T>}
            {others.map(([q, a]) => <Card key={q} title={q}><T>{a}</T></Card>)}
            <Button icon={Phone} label="Call the office" onPress={() => call(home.office)} />
        </Screen>
    );
}
