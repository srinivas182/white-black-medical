// Collects every English text that a patient can read, for the page Languages of HQ.
// node scripts/words.mjs writes words/catalogue.json, node scripts/words.mjs --check only looks whether it is up to date.
import { parse } from '@babel/parser';
import { createHash } from 'node:crypto';
import { existsSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join } from 'node:path';
import { fileURLToPath } from 'node:url';

const domain = join(dirname(fileURLToPath(import.meta.url)), '..');
const root = join(domain, '../..');
const read = (path) => readFileSync(join(root, path), 'utf8');
const json = (name) => JSON.parse(readFileSync(join(domain, name), 'utf8'));

const web = 'apps/web/resources/js';
const mobile = 'packages/mobile/src';
const app = 'apps/patient/app';
const rules = json('words/places.json');

/** Where each file belongs. The first place that has a text keeps it. */
const files = {
    door: [`${web}/pages/SignIn.tsx`, `${web}/kit/SignInParts.tsx`, `${web}/pages/MySignIn.tsx`, `${web}/kit/Door.tsx`, `${mobile}/sign-in.tsx`],
    home: [`${web}/pages/Me.tsx`, `${web}/kit/Unclear.tsx`, `${web}/kit/LanguageChoice.tsx`, `${web}/kit/MyShell.tsx`, `${web}/kit/Shell.tsx`, `${web}/pages/me/Door.tsx`, `${app}/index.tsx`, `${app}/_layout.tsx`, `${app}/add.tsx`, 'apps/patient/relations.ts', 'apps/patient/birth-date.tsx', 'apps/patient/parts.tsx', ...['frame', 'parts', 'old', 'language', 'date', 'pick', 'flower', 'room', 'scan'].map((f) => `${mobile}/${f}.tsx`), `${web}/kit/Flower.tsx`],
    visits: [`${web}/pages/me/Visits.tsx`, `${web}/pages/me/Places.tsx`, `${web}/pages/me/Visit.tsx`, `${web}/pages/me/Book.tsx`, `${web}/kit/VisitList.tsx`, `${web}/kit/DayStrip.tsx`, `${web}/kit/charts.tsx`, `${app}/visits.tsx`, `${app}/visit.tsx`, `${app}/book.tsx`, `${app}/places.tsx`],
    privacy: [`${web}/pages/MyPrivacy.tsx`, `${web}/pages/me/Leave.tsx`, `${app}/privacy.tsx`, `${mobile}/account.tsx`],
    passport: [`${web}/pages/me/Passport.tsx`, `${web}/pages/me/Scripts.tsx`, `${web}/kit/passport.tsx`, `${app}/passport.tsx`, `${app}/scripts.tsx`, `${mobile}/passport.tsx`, 'packages/domain/src/passport.ts', `${mobile}/script-code.tsx`],
    share: [`${web}/pages/me/Work.tsx`, `${app}/work.tsx`, 'packages/domain/src/employers.ts', `${web}/pages/me/Systems.tsx`, `${app}/systems.tsx`, `${web}/pages/me/Share.tsx`, `${web}/kit/asked.tsx`, `${app}/share.tsx`],
    online: [`${web}/pages/me/Online.tsx`, `${web}/kit/CallStage.tsx`, `${web}/kit/RoomChat.tsx`, `${web}/kit/interpreter.tsx`, `${app}/online.tsx`],
    treatment: [`${web}/pages/me/GoingHome.tsx`, `${app}/going-home.tsx`, 'packages/domain/src/going-home.ts', 'packages/domain/src/after-home.ts', `${web}/kit/afterhome.tsx`, 'apps/patient/afterhome.tsx', `${web}/pages/me/Implants.tsx`, `${app}/implants.tsx`, 'packages/domain/src/theatre-stock.ts', `${web}/pages/me/Operation.tsx`, `${app}/operation.tsx`, 'packages/domain/src/before-operation.ts', `${web}/pages/me/StayMedicines.tsx`, `${app}/stay-medicines.tsx`, 'packages/domain/src/stay-medicines.ts', `${web}/pages/me/HospitalDay.tsx`, `${app}/hospital-day.tsx`, 'packages/domain/src/hospital-day.ts', `${web}/pages/me/FamilyNews.tsx`, `${web}/pages/Family.tsx`, `${web}/kit/visits.tsx`, `${app}/family-news.tsx`, 'packages/domain/src/family-news.ts', `${web}/pages/me/Stay.tsx`, `${app}/stay.tsx`, 'packages/domain/src/stay-ahead.ts', 'packages/domain/src/stay-prices.ts', 'packages/domain/src/stay-cases.ts', `${web}/pages/me/Treatment.tsx`, `${web}/pages/me/Results.tsx`, `${web}/pages/me/Result.tsx`, `${web}/kit/plain.tsx`, `${app}/results.tsx`, `${web}/kit/special.tsx`, `${app}/treatment.tsx`, `${web}/pages/me/HomeCare.tsx`, `${app}/home-care.tsx`, 'apps/patient/waiting.ts', 'packages/domain/src/home-care.ts', `${web}/pages/me/Care.tsx`, `${app}/next.tsx`, `${web}/kit/Health.tsx`],
    packages: [`${web}/pages/me/Packages.tsx`, `${web}/kit/packages.tsx`, `${app}/packages.tsx`],
    money: [`${web}/kit/proof.tsx`, 'packages/domain/src/proof.ts', `${web}/pages/me/Money.tsx`, `${web}/pages/me/Bill.tsx`, `${web}/kit/ownMoney.tsx`, `${app}/money.tsx`, `${app}/bill.tsx`, 'apps/patient/cost.tsx', 'packages/domain/src/patient-money.ts', 'packages/domain/src/stay-final.ts'],
    emergency: [`${web}/pages/me/Emergency.tsx`, `${app}/emergency.tsx`],
    help: [`${web}/pages/me/Says.tsx`, `${app}/says.tsx`, 'packages/domain/src/family-says.ts', `${web}/pages/MyHelp.tsx`, `${web}/kit/help.tsx`, `${web}/kit/AskMe.tsx`, `${app}/help.tsx`, `${mobile}/help.tsx`],
};
/** Lists of ours that a page puts through say(). */
const lists = {
    home: { 'place.ts': ['otherIdKinds'] },
    visits: { 'visit.ts': ['visitStates'], 'queue.ts': ['checkInWords'] },
    treatment: { 'collect.ts': ['mySays'], 'visit.ts': ['healthQuestions'], 'home-care.ts': ['weekdays', 'listWords'], 'programmes.ts': ['stateWords', 'myStateWords'], 'specialists.ts': ['planWords'], 'lab.ts': ['patientSays'], 'plain.ts': ['sideWords'] },
    passport: { 'passport.ts': ['paperKinds', 'entryKinds'], 'script.ts': ['stateWords'], 'vitals.ts': ['trends'] },
    share: { 'inspect.ts': ['fileParts'], 'exchange.ts': ['kindWords', 'whatWords'], 'employers.ts': ['kindWords'] },
    money: { 'proof.ts': ['paperKinds'] },
    emergency: { 'trips.ts': ['cardPoints'] },
    help: { 'family-says.ts': ['saySubjects', 'sayHard'] },
    packages: { 'package.ts': ['packageStates'] },
};
const controllers = {
    door: ['Identity/SignInController', 'Identity/MySignInController', 'Api/SignInController'],
    home: ['Patient/PeopleController', 'Patient/DoorController', 'Api/MeController'],
    visits: ['Patient/VisitsController', 'Api/VisitsController'],
    privacy: ['Patient/PrivacyController', 'Patient/LeaveController', 'Api/PrivacyController', 'Api/AccountController'],
    passport: ['Patient/PassportController', 'Api/PassportController'],
    share: ['Patient/WorkPapersController', 'Patient/SystemsController', 'Patient/ShareController', 'Api/ShareController'],
    online: ['Patient/RoomController'],
    treatment: ['Patient/OperationController', 'Patient/HospitalDayController', 'Patient/HomeCareController', 'Patient/TreatmentController', 'Patient/ResultsController'],
    money: ['Patient/MoneyController'],
    emergency: ['Patient/CardController'],
    packages: ['Patient/PackagesController'],
    help: ['Patient/SaysController', 'Patient/HelpController', 'Api/HelpController'],
};

/** Files that nobody else reads: there no word may stand beside t``. */
const forPatients = (path) => /pages\/me\/|pages\/(Me|MyPrivacy|MyHelp|SignIn)\.tsx|kit\/(MyShell|Door|asked)\.tsx|^apps\/patient\//.test(path);
const found = new Map();
const left = [];
/** With a letter in front: PHP makes a number of a key that has only digits. */
const id = (en) => `w${createHash('sha256').update(en).digest('hex').slice(0, 15)}`;
const hasWords = (s) => /[A-Za-z]{2,}/.test(s.replace(/\{\w+\}/g, ''));
const add = (place, en, extra = {}) => {
    if (!en || !hasWords(en)) return;
    if (found.has(en)) return;
    const { careful } = rules.find((p) => p.key === place);
    found.set(en, { id: id(en), place, en, ...(careful && { careful: true }), ...extra });
};
const looksLikeWords = (v) => v === 'Me' || /[A-Za-z]{3,}/.test(v) && (/^[A-Z]/.test(v) || / /.test(v)) && !/^(M\d|flex|grid|rounded|https?:|#|UTC$|ExponentPush|Gabarito|Atkinson|border-|translate\()/.test(v) && !/\b(px-|gap-|text-|max-)/.test(v);

function walk(node, visit, parent = null, deep = false) {
    if (!node || typeof node.type !== 'string') return;
    if (node.type === 'ImportDeclaration' || node.type.startsWith('TSType') || node.type.startsWith('TSInterface')) return;
    const now = deep || /Function/.test(node.type);
    if (visit(node, parent, now) === false) return;
    for (const [key, x] of Object.entries(node)) {
        if (['loc', 'extra', 'leadingComments', 'trailingComments', 'innerComments'].includes(key)) continue;
        if (Array.isArray(x)) x.forEach((y) => walk(y, visit, node, now)); else if (x && typeof x === 'object') walk(x, visit, node, now);
    }
}
const program = (path) => parse(read(path), { sourceType: 'module', plugins: ['jsx', 'typescript'] }).program;
const plain = (node) => (node.type === 'StringLiteral' ? node.value : node.type === 'TemplateLiteral' && node.expressions.length === 0 ? node.quasis[0].value.cooked : null);

// The name of the paper that most people have, in each real country.
for (const c of json('countries.json')) if (!c.test) {
    if (c.idNumber) add('home', c.idNumber.title);
    c.emergency.forEach((n) => add('help', n.title));
    c.holidays.days.forEach((h) => add('help', h.title));
    // As in app/Identity/Phone.php, hint().
    add('door', `Check the number. It has ${c.phone.length + c.phone.trunk.length} digits, for example ${c.phone.example}.`);
}

for (const [place, paths] of Object.entries(files)) {
    for (const path of paths) {
        if (!existsSync(join(root, path))) throw new Error(`${path} is gone. Change scripts/words.mjs.`);
        walk(program(path), (n, parent, deep) => {
            if (n.type === 'TaggedTemplateExpression' && /^tr?$/.test(n.tag.name ?? '')) {
                add(place, n.quasi.quasis.reduce((all, q, i) => (i === 0 ? q.value.cooked : `${all}{${i - 1}}${q.value.cooked}`), ''));
                return true;
            }
            if (n.type === 'JSXAttribute' && /^(className|href|id|style|d|viewBox|fill|stroke|data-.*)$/.test(n.name.name ?? '')) return false;
            const v = plain(n);
            // A list at the top of a file. Its texts go through say() where they are shown.
            if (v && !deep && parent?.type !== 'TaggedTemplateExpression' && looksLikeWords(v)) add(place, v);
            if (n.type === 'JSXText' && /[A-Za-z]{2,}/.test(n.value) && forPatients(path)) left.push(`${path}:${n.loc.start.line} ${n.value.trim().slice(0, 60)}`);
            return true;
        });
    }
}
for (const [place, tables] of Object.entries(lists)) {
    for (const [file, names] of Object.entries(tables)) {
        const seen = new Set();
        walk(program(`packages/domain/src/${file}`), (n) => {
            if (!['VariableDeclarator', 'FunctionDeclaration'].includes(n.type) || !names.includes(n.id?.name)) return true;
            seen.add(n.id.name);
            walk(n.init ?? n.body, (m, parent) => { if (parent?.type === 'ObjectProperty' && parent.key === m) return false; const v = plain(m); if (v && looksLikeWords(v) && v !== 'mmHg') add(place, v); return true; });
            return false;
        });
        names.filter((x) => !seen.has(x)).forEach((x) => { throw new Error(`${x} is not in ${file}. Change scripts/words.mjs.`); });
    }
}
// What the server says after a tap, when nothing of a person is inside.
for (const [place, names] of Object.entries(controllers)) {
    for (const name of names) {
        const code = read(`apps/web/app/Http/Controllers/${name}.php`);
        for (const m of code.matchAll(/(?:done\(|Refusal\(|, |=> |\? |: )'((?:[^'\\]|\\.)*)'/g)) {
            const text = m[1].replace(/\\'/g, "'");
            if (/^[A-Z][^/]*[ ].*[.?!]$/.test(text) || (/^[A-Z][a-z]/.test(text) && code.includes(`done('${m[1]}'`))) add(place, text);
        }
    }
}
// The same with a name or a number inside: "{$person->first_name} is added" is "{0} is added". The page finds it again by its shape.
for (const [place, names] of Object.entries(controllers)) {
    for (const name of names) {
        for (const m of read(`apps/web/app/Http/Controllers/${name}.php`).matchAll(/(?:done\(|Refusal\(|, |\? |: )"((?:[^"\\]|\\.)*)"/g)) {
            let n = 0;
            const text = m[1].replace(/\{\$[^}]+\}|\$\w+/g, () => `{${n++}}`);
            if (n > 0 && text.replace(/\{\d+\}/g, '').length >= 8 && / /.test(text)) add(place, text);
        }
    }
}
const texts = read('packages/api/src/index.ts');
for (const m of texts.matchAll(/(?:title|text): '([^']+)'|failed\('([^']+)', '([^']+)'\)/g)) [m[1], m[2], m[3]].forEach((x) => x && add('home', x));

json('consents.json').forEach((q) => [q.title, q.text, q.no].forEach((x) => add('privacy', x)));
json('help.json').answers.me.forEach((a) => [a.question, a.answer].forEach((x) => add('help', x)));
Object.values(json('help.json').topics.me).forEach((x) => add('help', x));
json('visit-package.json').points.forEach((p) => [p.title, p.text].forEach((x) => add('packages', x)));
Object.values(json('home-care.json').times).forEach((x) => add('treatment', x));
const bills = json('patient-money.json');
[...Object.values(bills.why), ...Object.values(bills.states).flatMap((s) => [s.title, s.text]), ...bills.steps].forEach((x) => add('money', x));
Object.values(json('trips.json').reasons).forEach((x) => add('emergency', x));
const special = json('specialists.json');
[...Object.values(special.eyes.lenses), ...Object.values(special.eyes.states), ...Object.values(special.therapy.states)].forEach((x) => add('treatment', x));
for (const why of Object.values(json('test-words.json').whys)) add('treatment', why);
const easy = json('plain.json');
[...Object.values(easy.heads).flatMap((h) => [h.title, h.note]), ...Object.values(easy.nexts).map((n) => n.title)].forEach((x) => add('treatment', x));
json('messages.json').filter((m) => m.own || m.key === 'sign_in_code').forEach((m) => { found.delete(m.text); add('messages', m.text, { message: m.key }); });

if (left.length) { console.error(`These words do not go through t\`\`:\n${left.join('\n')}`); process.exit(1); }
const order = rules.map((p) => p.key);
const all = [...found.values()].sort((a, b) => order.indexOf(a.place) - order.indexOf(b.place));
const text = `[\n${all.map((x) => `  ${JSON.stringify(x)}`).join(',\n')}\n]\n`;
const at = join(domain, 'words/catalogue.json');
if (process.argv.includes('--check')) {
    if (!existsSync(at) || readFileSync(at, 'utf8') !== text) { console.error('The list of texts is old. Run: pnpm --filter @bwm/domain words'); process.exit(1); }
} else { writeFileSync(at, text); console.log(`${all.length} texts`, Object.fromEntries(order.map((o) => [o, all.filter((x) => x.place === o).length]))); }
