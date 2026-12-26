# The apps in the stores

Ready on our side, 26 December 2026. **Nothing was sent, no account was opened, nothing was paid and no terms were accepted.** That needs the owner.

| | Patient app | Care app | Delivery app |
|---|---|---|---|
| Papers | [patient.md](patient.md) | [care.md](care.md) | Icon, permissions and version check are done. Its papers come when vendors use it |
| Name inside | `com.blackandwhitemedicals.patient` | `com.blackandwhitemedicals.care` | `com.blackandwhitemedicals.delivery` |

**The name inside can never change after the first upload.** Look at it before.

## What only the owner can do
1. Open three accounts **in the name of the company**, not of a person: Expo, Apple Developer, Google Play Console. Apple and Google ask for money and for company papers. Look at the price there.
2. Accept their terms.
3. A lawyer reads `/privacy` and the answers in `patient.md` and `care.md`.
4. Type the support email and phone: HQ, Settings, Phone apps.
5. In Expo: make a project for each app, and an access key for sending. The key goes into HQ, Settings, card "Messages on phones", never into a file. The number of the project is not secret and goes into `app.json` (`extra.eas.projectId`).
6. Connect Apple and Google for notifications in Expo (its own pages lead through it).
7. Real addresses in `eas.json` in place of `example.invalid`, after the hosting is there.
8. Two real phones, one of each kind, for the first test.

## What the stores ask, and where it is
| They ask | We have |
|---|---|
| Delete the account in the app ([Apple](https://developer.apple.com/support/offering-account-deletion-in-your-app)) | Patient app: Privacy. Care app: My day, "Notifications and my account" |
| The same by a link, without the app ([Google](https://support.google.com/googleplay/android-developer/answer/13327111)) | `/delete-account` |
| Say what is kept because of a law (both) | On that page, in the app before the last tap, and in `/privacy` |
| Privacy page in the app and in the store | `/privacy`, open to everybody. **A draft until a lawyer has read it** |
| Support page | `/support` |
| Health apps form ([Google](https://support.google.com/googleplay/android-developer/answer/14738291)) | Answers per app |
| A plain sentence that it is no medical device ([Google](https://support.google.com/googleplay/android-developer/answer/16679511)) | In the store text, on the first screen and on `/support` |
| Android 16, API 36 or newer ([Google](https://support.google.com/googleplay/android-developer/answer/11926878)) | React Native 0.88 builds for 36. **Not proven with a real build** |
| Only the permissions that are needed | Table per app. A test looks at it |
| A way in for the person who checks the app ([Apple](https://developer.apple.com/app-store/review/guidelines/), [Google](https://support.google.com/googleplay/android-developer/answer/15748846)) | The button "Look around with made-up people" on the first screen of the patient and the care app. No number, no code. **Needs the system below** |

## The system for looking around
A small server of its own, never a copy of the live one, no real person in it. Settings: `APP_ENV=staging`, `PLATFORM_DEMO=true`, `PLATFORM_LOOK_AROUND=true`, `QUEUE_CONNECTION=sync`, no connections, no keys of the live system. Each visitor gets an own made-up centre for 24 hours. Each night: `php artisan migrate:fresh` as `bwm_owner`. Its address goes into `EXPO_PUBLIC_LOOK_URL` in `eas.json` before a build. It has to run all the time, also after the first yes of the stores. **It costs money, so the owner decides.**

Words for the person who checks: *"Tap 'Look around with made-up people' on the first screen. No account and no code is needed. Everything you see is invented."*

All three apps have the button. In the delivery app the visitor packs, drives and sets up machines for an invented vendor.

## Pictures
`docs/stores/pictures`: four for each app and store, invented people only. New ones: `STORE_PICTURES=folder npx playwright test --project=apps -g "pictures for the stores"`. They come from the browser preview. **Compare sizes with the page of the store on the day of the upload, and take them again on a real phone if a store wants that.**

## A new version, later
1. New number in `app.json`, build, upload, wait until both stores show it.
2. HQ, Settings, Phone apps: write the links. Raise "Oldest version that still works" only when an old app would do harm. The page says how many phones that stops.
