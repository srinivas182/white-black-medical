import type { Connect, Note } from './types';
import { sampleMs } from './types';

/** Our server trims what it gets, but the last line of a call description must end with a new line. */
const whole = (sdp: string) => `${sdp.trimEnd()}\r\n`;

/** "3 v=0…": the number of the offer, and the description. */
const parts = (text: string): [string, string] => { const at = text.indexOf(' '); return [text.slice(0, at), text.slice(at + 1)]; };

/** All ways to reach us in one note, so we need only two notes. */
const ready = (pc: RTCPeerConnection) => new Promise<void>((done) => {
    if (pc.iceGatheringState === 'complete') { done(); return; }
    const timer = window.setTimeout(done, 2500);
    pc.addEventListener('icegatheringstatechange', () => { if (pc.iceGatheringState === 'complete') { window.clearTimeout(timer); done(); } });
});

/**
 * The test service: straight from browser to browser. Good enough on one network, to try and to teach.
 * The staff side calls, the patient side answers. Each page has its own number, so an old note is never taken for a new one.
 */
export const connect: Connect = async (ticket, voice, picture, on, pass) => {
    const me = crypto.randomUUID().slice(0, 8);
    const calls = ticket.side === 'staff';
    let pc: RTCPeerConnection | null = null;
    let them = '';
    let mine = picture;
    let held = false;
    let theirsOn = false;
    let spares = false;
    let left = false;
    let round = 0;
    let asked = '';
    let was = { lost: 0, got: 0 };
    let theirs = new MediaStream();
    const tell = () => on.theirs(theirs, theirsOn && !spares && theirs.getVideoTracks().length > 0);
    let at = (await pass(null, -1))?.at ?? 0;
    const write = async (kind: string, text?: string) => { await pass({ kind, text: text ?? null, from: me }, at); };
    const show = () => pc?.getTransceivers().find((t) => t.receiver.track.kind === 'video')?.sender.replaceTrack(held ? null : mine);

    const fresh = () => {
        pc?.close();
        theirs = new MediaStream();
        was = { lost: 0, got: 0 };
        const now = new RTCPeerConnection({ iceServers: [] });
        now.ontrack = (e) => { theirs.addTrack(e.track); tell(); };
        now.onconnectionstatechange = () => {
            if (now !== pc || left) return;
            if (now.connectionState === 'connected') { on.other(true); on.state('on'); void write('picture', mine ? 'on' : 'off'); }
            if (now.connectionState === 'disconnected') on.state('again');
            if (now.connectionState === 'failed') { on.other(false); on.state('on'); void write('hello'); }
        };
        pc = now;
        return now;
    };
    const offer = async () => {
        const mine = ++round;
        asked = them;
        const now = fresh();
        now.addTransceiver(voice, { direction: 'sendrecv' });
        now.addTransceiver('video', { direction: 'sendrecv' });
        await show();
        await now.setLocalDescription(await now.createOffer());
        await ready(now);
        // Meanwhile another one can have begun. Only the last one counts.
        if (mine === round) await write('offer', `${mine} ${now.localDescription?.sdp}`);
    };
    const answer = async (text: string) => {
        const [number, sdp] = parts(text);
        const now = fresh();
        await now.setRemoteDescription({ type: 'offer', sdp: whole(sdp) });
        for (const t of now.getTransceivers()) { t.direction = 'sendrecv'; if (t.receiver.track.kind === 'audio') await t.sender.replaceTrack(voice); }
        await show();
        await now.setLocalDescription(await now.createAnswer());
        await ready(now);
        if (now === pc) await write('answer', `${number} ${now.localDescription?.sdp}`);
    };
    const read = async (n: Note) => {
        if (n.kind === 'closed') { leave(); on.state('closed'); return; }
        const from = n.from ?? '';
        if (n.kind === 'hello' || n.kind === 'here') {
            them = from;
            // A fresh page says hello and always gets a new offer. "Here" is only the answer to our own hello.
            if (calls) { if (n.kind === 'hello' || asked !== from) await offer(); } else if (n.kind === 'hello') await write('here');
        }
        if (n.kind === 'offer' && !calls && n.text) { them = from; await answer(n.text); }
        if (n.kind === 'answer' && calls && n.text && from === them && pc?.signalingState === 'have-local-offer') { const [number, sdp] = parts(n.text); if (number === String(round)) await pc.setRemoteDescription({ type: 'answer', sdp: whole(sdp) }); }
        if (from !== them) return;
        if (n.kind === 'picture') { theirsOn = n.text === 'on'; tell(); }
        if (n.kind === 'spare') { held = n.text === 'on'; await show(); }
        if (n.kind === 'bye') { on.other(false); theirs = new MediaStream(); theirsOn = false; tell(); }
    };
    const listen = async () => {
        while (!left) {
            const got = await pass(null, at);
            if (got) { at = got.at; for (const n of got.notes) await read(n).catch(() => undefined); }
            await new Promise((r) => window.setTimeout(r, pc?.connectionState === 'connected' ? 2000 : 700));
        }
    };
    const look = async () => {
        if (!pc || pc.connectionState === 'new') return;
        if (pc.connectionState !== 'connected') { on.sample('gone'); return; }
        let [lost, got, trip] = [0, 0, 0];
        (await pc.getStats()).forEach((r) => {
            if (r.type === 'inbound-rtp') { lost += r.packetsLost ?? 0; got += r.packetsReceived ?? 0; }
            if (r.type === 'candidate-pair' && r.nominated) trip = Math.max(trip, r.currentRoundTripTime ?? 0);
        });
        const [l, g] = [Math.max(0, lost - was.lost), got - was.got];
        was = { lost, got };
        on.sample(l / Math.max(1, l + g) > 0.08 || trip > 0.7 ? 'weak' : 'good');
    };
    const timer = window.setInterval(() => void look(), sampleMs);
    const leave = () => { if (left) return; left = true; window.clearInterval(timer); void write('bye'); pc?.close(); };

    on.state('on');
    await write('hello');
    void listen();
    return {
        send: async (p) => { mine = p; await show(); await write('picture', p ? 'on' : 'off'); },
        spare: (yes) => { spares = yes; tell(); void write('spare', yes ? 'on' : 'off'); },
        leave,
    };
};
