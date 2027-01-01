# Black and White Medicals: working rules

SaaS for GPs, medical centres, laboratories, hospitals and equipment vendors. South Africa first, then Africa.

## Every sprint
1. Written plan first (`docs/sprints/sprint-NN.md`).
2. Work on a branch, open a pull request, merge when all checks are green, report the status, and go on with the next part. No approval is needed in between (owner, 24 December 2026).
   Still ask first for: anything that cannot be undone, contracts and costs, real patient data, going live, and a change of a fixed decision.
3. The status report always has:
   - what the leaders do, their gaps, our recommendation, what we did better, a score out of 10. Minimum 9. Say plainly what is not proven.
   - preview PNGs, desktop and phone.
4. Keep the documents in step with the code.
5. After each update of the test system: test on the real address, repair, update again until nothing is found, and only then make the PDF for testers. See `deploy/test/README.md` (owner, 1 January 2027).

## Fixed decisions
- Website: Laravel, Inertia, React, TypeScript, Tailwind. Phone apps: React Native with Expo. No Flutter.
- Three phone apps: patient, care, delivery. HQ, vendors and outside parties use the website.
- **Money goes straight to the tenant's own account, with the tenant's own branding. No split payments, no commission. HQ only sells packages.** See `docs/decisions/0002`.
- Keys of outside services are entered in HQ or in the centre's own settings, stored encrypted, never in `.env`. New services go into `packages/domain/connections.json` and get a card in Settings with a test button.
- Everything sent to a person goes through `App\Messages\Messenger`, with a fixed text from `packages/domain/messages.json`.
- AI writes drafts only. A person checks and signs. No diagnosis.

## Code
- Thin controllers. Rules live in services or plain functions with tests.
- Every table with centre data has `centre_id` and calls `CentreSeparation::protect()` in the same migration. Work inside `CentreContext::run()`.
- Migrations run as `bwm_owner`, the app runs as `bwm_app`.
- Website and API share their rules: put them in a service, then call it from both controllers. API v1 is only added to, never changed.
- A change of the tables only adds: the program before this one must still work with it (CI runs its tests). Remove in a later release.
- A new function that changes how people work goes into `packages/domain/updates.json` behind `Updates::has()`, with a test for "off". See `docs/updates.md`.
- Icons of the phone apps only through `@bwm/mobile/icons`.
- Colours only from `packages/design`. Roles only from `packages/domain/roles.json`.

## Screens
- Phone first, white page, one colour per area, welcome panel with the flower, four number tiles, charts with a table switch.
- One main button per screen. Touch targets of 44 px. Text contrast of 4.5 to 1. Works with large text.
- Simple words, no jargon. Three messages: done, stopped, failed. Each says what to do next.

## Checks
`pnpm typecheck && pnpm test && pnpm build && pnpm e2e`, and in `apps/web`: `composer check`
