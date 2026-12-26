import { expect, it } from 'vitest';
import { answers, emergency, findHelp, helpHere, soundsIll, waited } from './help';

const first = (kind: keyof typeof answers, typed: string) => findHelp(answers[kind], typed)[0]?.question;

it('finds the answer with the words people use', () => {
    expect(first('centre', 'wrong invoice')).toBe('There is a mistake on a bill');
    expect(first('centre', 'how do I invite a nurse')).toBe('How do I add someone?');
    expect(first('centre', 'patient did not get the sms')).toBe('Patients do not get our messages');
    expect(first('centre', 'invited colleagues')).toBe('How do I add someone?');
    expect(first('vendor', 'change the pictures')).toBe('Can I change words and photos?');
    expect(first('me', 'my phone was stolen')).toBe('I lost my phone');
    expect(first('me', 'appointment for my daughter')).toBe('How do I book for my child?');
});

it('shows all without words, and nothing when it does not know', () => {
    expect(findHelp(answers.me, ' ')).toHaveLength(answers.me.length);
    expect(findHelp(answers.me, 'zebra')).toEqual([]);
    expect(findHelp(answers.me, 'can you')).toEqual([]);
});

it('gives phone numbers when somebody types about health', () => {
    expect(['I have chest pain', "he can't breathe", 'how much dose for my baby', 'I want to end my life'].every(soundsIll)).toBe(true);
    expect(['book a visit', 'change my number', 'the photo benefits'].some(soundsIll)).toBe(false);
    expect(emergency().map((n) => n.number)).toEqual(['10177', '112']);
});

it('says how long somebody waits', () => {
    expect([waited(0), waited(1), waited(59), waited(95), waited(3000)]).toEqual(['under a minute', '1 minute', '59 minutes', '1 hour', '2 days']);
});

it('answers first what belongs to the page', () => {
    expect(helpHere(answers.me, '/me/book/0199', 'web').map((a) => a.question)).toContain('How do I book for my child?');
    expect(helpHere(answers.centre, '/cash', 'app').map((a) => a.question)).toEqual(['The cash does not match']);
    expect(helpHere(answers.hq, '/hq/launch', 'web')[0]?.question).toBe('How do we go live?');
    // The first page of HQ is not the answer to every page of HQ.
    expect(helpHere(answers.hq, '/hq/packages', 'web')).toEqual([]);
    expect(helpHere(answers.me, '/me/elsewhere', 'web')).toEqual([]);
});
