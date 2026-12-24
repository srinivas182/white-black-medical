# 0001: One repository, website and phone apps

Status: agreed 24 December 2026

**Decision.** One repository (pnpm and Turborepo). Laravel holds the API and the website (Inertia, React, TypeScript, Tailwind). Phone apps use React Native with Expo and share colours, roles and types, not screens.

**Why.** One team language (TypeScript and PHP), one login and one set of rules. A change to a role or colour reaches every app.

**Compared with.** Flutter: good apps, but a second language and a second design kit. Separate website and API: more parts to run, no gain today, because the same Laravel app can serve both.
