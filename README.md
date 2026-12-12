# Klinikku

Klinikku is a multi-tenant clinic operations platform for Indonesian clinics. It connects front desk, clinical care, pharmacy, laboratory, and billing workflows in one responsive staff workspace.

**[Open the live demo](https://klinikku-portfolio.vercel.app/preview)** · [Staff web guide](apps/web/README.md) · [Deployment notes](docs/portfolio-deployment.md)

## Try the demo

The public demo uses synthetic data, opens without credentials, and keeps changes in your browser session. Explore an individual workspace or switch roles to follow the same visit.

| Workspace | What to explore |
| --- | --- |
| [Front Desk](https://klinikku-portfolio.vercel.app/?demo=front_desk&view=queue) | Register a patient, manage the queue, and open billing. |
| [Doctor](https://klinikku-portfolio.vercel.app/?demo=dokter&view=clinical) | Open a visit, document an examination, and create a prescription. |
| [Pharmacy](https://klinikku-portfolio.vercel.app/?demo=apoteker&view=prescriptions) | Review prescriptions, track dispensing, and manage drug stock. |
| [Platform support](https://klinikku-portfolio.vercel.app/platform?role=cs) | Review tickets and explore the diagnostic access workflow. |

## What Klinikku covers

- **Patient flow.** Book an appointment or register a walk-in, check in, call the patient, and track the visit.
- **Clinical workflow.** Record findings and vital signs, prescribe from the clinic drug catalog, and issue lab orders or referrals.
- **Operations.** Dispense prescriptions, manage stock and lab work, record payments, and review clinic activity.
- **Platform administration.** Onboard clinics, manage operator access, handle support tickets and incidents, and audit diagnostic access.

## Architecture

| Directory | Purpose | Stack |
| --- | --- | --- |
| [`apps/api`](apps/api) | Clinic-scoped API, identity, workflow rules, and background jobs | Laravel 13, PHP 8.5, MySQL, Redis, Laravel Reverb |
| [`apps/web`](apps/web) | Responsive staff workspace, platform console, and public-facing clinic pages | Nuxt 4, Vue 3, TypeScript |
| [`apps/mobile`](apps/mobile) | Patient app source | Expo, React Native, TypeScript |

The connected staff web uses the Laravel API for identity, permissions, and persistence. MySQL stores clinical and operational records. Redis supports background processing. The public portfolio demo runs independently of the API. Connected staging and patient store releases are pending.

## Run the demo locally

Use Node.js 22 with npm, then run:

~~~sh
cd apps/web
npm ci
npm run dev
~~~

Open [localhost:3000/preview](http://localhost:3000/preview) with `NUXT_PUBLIC_API_BASE_URL` unset. To run the connected app, follow the [staff web setup](apps/web/README.md#run-locally) and the [backend staging guide](docs/backend-staging.md).

## Verification and documentation

- [GitHub Actions](.github/workflows/ci.yml) defines backend tests, linting and type checks, and the web build.
- [Staff web implementation](docs/staff-web-implementation.md) describes workflows, permissions, and integration boundaries.
- [Actor map](docs/klinikku-actor-map.md) describes clinic, patient, and platform roles.
- [System architecture](docs/architecture/system-architecture-diagram.png) shows the application boundaries.
- [API contract](docs/api-contract/klinikku-step8-api-contract.docx) and [backend decisions](docs/backend-hardening.md) document integration and hardening choices.
