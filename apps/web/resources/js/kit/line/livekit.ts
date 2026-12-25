import { ConnectionQuality, ExternalE2EEKeyProvider, isE2EESupported, Room, RoomEvent, setLogLevel, Track, VideoPresets43, type RemoteTrackPublication } from 'livekit-client';
import E2EEWorker from 'livekit-client/e2ee-worker?worker';
import type { Connect } from './types';
import { sampleMs } from './types';

const rank = { [ConnectionQuality.Excellent]: 0, [ConnectionQuality.Good]: 0, [ConnectionQuality.Unknown]: 0, [ConnectionQuality.Poor]: 1, [ConnectionQuality.Lost]: 2 } as const;

/** Through a service. Picture and sound are locked here with a key that the service never gets. */
export const connect: Connect = async (ticket, voice, picture, on) => {
    if (!isE2EESupported()) throw new Error('old');
    // Room numbers and the like do not belong in the console of a patient.
    setLogLevel('warn');
    const keyProvider = new ExternalE2EEKeyProvider();
    const worker = new E2EEWorker();
    const room = new Room({ dynacast: true, stopLocalTrackOnUnpublish: false, encryption: { keyProvider, worker }, publishDefaults: { simulcast: true, videoSimulcastLayers: [VideoPresets43.h180], videoEncoding: { maxBitrate: 500_000, maxFramerate: 24 } } });
    const theirs = new MediaStream();
    // The doctor hears two people. Each voice has its own place, so none takes the place of the other.
    const third = new MediaStream();
    const isThird = (who: { identity: string }) => who.identity === 'interpreter';
    const main = () => [...room.remoteParticipants.values()].filter((p) => !isThird(p) || ticket.side === 'interpreter').length > 0;
    const voices = () => on.third(third.getTracks().length > 0 ? third : null);
    // The interpreter hears the doctor in the first place and the patient in the second.
    const second = (who: { identity: string }) => (ticket.side === 'interpreter' ? who.identity === 'patient' : isThird(who));
    let spare = false;
    let again = false;
    let sent: MediaStreamTrack | null = null;
    const tell = () => on.theirs(theirs, theirs.getVideoTracks().some((t) => t.readyState === 'live'));
    const clear = (kind: 'audio' | 'video') => theirs.getTracks().filter((t) => t.kind === kind).forEach((t) => theirs.removeTrack(t));
    const pictures = () => [...room.remoteParticipants.values()].flatMap((p) => [...p.trackPublications.values()]).filter((p) => p.kind === Track.Kind.Video) as RemoteTrackPublication[];

    room.on(RoomEvent.TrackSubscribed, (t, _, who) => { if (second(who)) { if (t.kind !== Track.Kind.Audio) return; third.getTracks().forEach((x) => third.removeTrack(x)); third.addTrack(t.mediaStreamTrack); voices(); return; } clear(t.kind as 'audio' | 'video'); theirs.addTrack(t.mediaStreamTrack); tell(); })
        .on(RoomEvent.TrackUnsubscribed, (t, _, who) => { if (second(who)) { third.removeTrack(t.mediaStreamTrack); voices(); return; } theirs.removeTrack(t.mediaStreamTrack); tell(); })
        .on(RoomEvent.TrackPublished, (p) => { if (spare && p.kind === Track.Kind.Video) p.setSubscribed(false); })
        .on(RoomEvent.ParticipantConnected, () => on.other(main()))
        .on(RoomEvent.ParticipantDisconnected, (who) => { on.other(main()); if (second(who)) { third.getTracks().forEach((x) => third.removeTrack(x)); voices(); return; } clear('audio'); clear('video'); tell(); })
        .on(RoomEvent.Reconnecting, () => { again = true; on.state('again'); })
        .on(RoomEvent.Reconnected, () => { again = false; on.state('on'); })
        .on(RoomEvent.Disconnected, () => { window.clearInterval(timer); on.state('closed'); });
    const timer = window.setInterval(() => { const q = rank[room.localParticipant.connectionQuality]; on.sample(again || q === 2 ? 'gone' : q === 1 ? 'weak' : 'good'); }, sampleMs);

    try {
        await keyProvider.setKey(ticket.key);
        await room.setE2EEEnabled(true);
        await room.connect(ticket.url, ticket.token);
        const spoken = await room.localParticipant.publishTrack(voice, { source: Track.Source.Microphone });
        // An interpreter hears and does not see. The service itself keeps the picture back, not only the page of the interpreter.
        if (ticket.side !== 'interpreter') room.localParticipant.setTrackSubscriptionPermissions(false, [{ participantIdentity: ticket.side === 'staff' ? 'patient' : 'staff', allowAll: true }, { participantIdentity: 'interpreter', allowedTrackSids: [spoken.trackSid] }]);
        if (picture) { await room.localParticipant.publishTrack(picture, { source: Track.Source.Camera }); sent = picture; }
    } catch (e) {
        window.clearInterval(timer);
        await room.disconnect();
        worker.terminate();
        throw e;
    }
    on.state('on');
    on.other(main());
    return {
        send: async (p) => {
            if (sent) await room.localParticipant.unpublishTrack(sent, false);
            sent = p;
            if (p) await room.localParticipant.publishTrack(p, { source: Track.Source.Camera });
        },
        spare: (yes) => { spare = yes; pictures().forEach((p) => p.setSubscribed(!yes)); },
        leave: () => { window.clearInterval(timer); void room.disconnect().finally(() => worker.terminate()); },
    };
};
