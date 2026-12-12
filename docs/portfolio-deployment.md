# Klinikku portfolio deployment

1. Build the current staff web for Vercel Hobby with an empty API origin. Review the demo fixtures and keep real records, environment files, backend code, and credentials out of the published artifact.
2. Prepare the Vercel build output in an isolated directory. Deploy only that output to a dedicated portfolio project. Keep the source repository and clinical environments separate from the demo.
3. Verify the public `/preview` page over HTTPS, then open the front desk, doctor, and platform demo entry points without signing in. Share the verified URL.
4. Stage the connected app separately with synthetic fixtures once a zero-cost environment covers Laravel, MySQL, Redis, the worker, and the scheduler. Treat mobile builds and clinical production as separate releases with their own validation and cost decisions.

## Published demo

- URL: <https://klinikku-portfolio.vercel.app/preview>
- Provider and plan: Vercel Hobby. The deployment uses a standalone build artifact. The source repository is not linked to the hosting project.
- Build: `NITRO_PRESET=vercel`, empty `NUXT_PUBLIC_API_BASE_URL`. Keep Nitro's static asset routes and `__fallback` handler in the deployment package. Omit the generated route aliases, which use the same handler and exceed the Hobby function limit. Verify deep links after packing.
- Verified without authentication: preview directory, front desk queue, doctor appointments, customer service, queue tracking, waiting-room display, referral verification, and patient help. All eight routes returned HTTP 200 and their expected content.
