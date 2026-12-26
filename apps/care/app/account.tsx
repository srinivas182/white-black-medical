import type { Message } from '@bwm/api';
import { Screen } from '@bwm/mobile';
import { MyAccount } from '@bwm/mobile/account';
import { useState } from 'react';
import config from '../app.json';
import { useWork } from '../work';

export default function Account() {
    const [message, setMessage] = useState<Message | null>(null);
    return <Screen under={useWork().home.me.name} title="My account" message={message}><MyAccount app="care" version={config.expo.version} say={setMessage} /></Screen>;
}
