# Commercial catalogue v2

New versioned software and managed AI plans, local shared hosting, reviewed add-on service drafts, and a GBP AI wallet rate card. Existing licences, hosting contracts, customer orders, wallet entries and operator-edited prices are not replaced. No database migration is needed.

## Operator workflow

1. Review costs, provider availability and actual server capacity. Run the read-only preview:
   php artisan platform:seed-commercial-v2
2. Insert missing inactive plans, GBP prices, shared hosting packages and reviewed service drafts:
   php artisan platform:seed-commercial-v2 --execute
3. Review in Plans & pricing, Hosting commercial and Commercial customers. Activate additional service drafts individually after confirming scope.
4. After accepting the launch prices and capacity, activate the versioned publishing and hosting rows:
   php artisan platform:seed-commercial-v2 --execute --publish
5. Separately approve the global AI rate card, since it affects existing gateway customers' future requests:
   php artisan platform:seed-commercial-v2 --execute --apply-ai-rates

Re-running the draft seeder never overwrites existing plan features, prices or hosting contracts. Publishing is an explicit availability change. Applying rates intentionally replaces the listed global retail prices and top-up amounts, without changing model selections, provider secrets, balances, or feature flags. Do not enable live payments as part of seeding.

## Plans

Managed monthly GBP 19 / 39 / 79; annual GBP 190 / 390 / 790. Monthly shared hosting GBP 7 / 13 / 24. The software portion absorbs the annual bundle discount to preserve the existing monthly hosting contract and renewal accounting. Standalone software monthly GBP 12 / 26 / 55, annual 120 / 260 / 550, lifetime 299 / 649 / 1299. Managed AI is recurring only; standalone AI requires separately configured BYOK or prepaid gateway service. No promise of unrestricted future updates.

NPR 1,999 / 3,999 / 7,999 monthly and 19,990 / 39,990 / 79,990 annually are reviewed regional quotations. The current combined checkout and renewal engine is GBP only. Do not advertise automatic NPR settlement. Enterprise and dedicated VPS are quoted. Additional services require operator fulfilment and do not change resource entitlements on purchase.

One website per standard plan; 3 / 10 / 25 staff seats and 5 / 20 / 50 GiB local managed media allowance. Quotas are not dedicated CPU/RAM capacity guarantees. Paid operation access is separate from daily included allowances; the same CMS and licensed AI features remain available on each software tier. Do not advertise differentiated template or support entitlements until implemented and tested.

## AI

100 credits = GBP 1, with top-ups 500 / 1000 / 2500 / 5000 / 10000 / 25000 credits. Daily allowances use the existing organisation policy and reset, then the existing wallet is charged for excess. Historical translation has a distinct optional price, 2 pence per article after explicit rate approval. Failed attempts can incur provider costs; review refund terms and reconcile provider charges. Fixed operation pricing is provisional: validate worst-case input/output lengths, model/image/audio costs, payment fees and included allowance consumption before launch. No automatic wallet recharge, NPR credits, or automatic new refund policy is introduced.

Founding-client rates require separate approved agreements; never assign them automatically. GBP-only self-service and existing production enablement guards remain in place.
