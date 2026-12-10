# Default commercial catalogue

After applying migrations, run on the central installation:

    php artisan platform:seed-catalogue

The normal central platform initialization also uses PlatformSeeder. The explicit command is safe to repeat. It inserts missing software plan codes and missing GBP prices on active default plans, and inserts missing hosting package names. It never overwrites an existing price, package, entitlement, retired status, publisher or customer agreement. Existing legacy packages remain legacy until explicitly edited. The remote installation retains the original Standard fallback only.

## Agreed software prices (GBP)

| Plan | Websites | Editors | Monthly | Annual | Lifetime |
| --- | ---: | ---: | ---: | ---: | ---: |
| Essential | 1 | 5 | 9.99 | 99 | 300 |
| Professional | 1 | 10 | 19.99 | 199 | 500 |

Essential: CMS, summary and translation. Professional adds writing assistant, audio, categorisation, SEO, social and moderation. AI usage/payment policy is separate. Custom software plans use the existing custom onboarding workflow, not a fixed-price public plan. No foreign-currency prices are invented.

## Agreed hosting prices (GBP)

Starter: 2.99/month, 5 GiB; Professional: 4.99/month, 15 GiB; Business: 9.99/month, 30 GiB. Annual equivalents are 35.88, 59.88, 119.88. New rows use local original media allowances and hard enforcement. Existing rows are untouched.

Cloud Starter (25 GiB), Cloud Professional (50 GiB), Cloud Business (100 GiB), and Hybrid Business (20 GiB local + 100 GiB cloud) are inactive draft rows. They use placeholder tier prices 2.99, 4.99, 9.99, 9.99 respectively, not approved commercial offers. Edit and enable only after agreeing pricing and provider costs. No automatic bucket creation, publisher creation or charges. Custom hosting is negotiated in the existing onboarding flow.

Inspect Plans & pricing and Hosting subscriptions after seeding. For an existing package that has only the legacy warning field, explicitly update its storage terms for future assignments; current customer contracts remain intact. No new migration is needed beyond the storage-policy migration from PR 112.
