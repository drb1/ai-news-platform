# Half-price commercial catalogue (v3)

Monthly/annual software and managed bundle totals are half the original v2 amounts; standalone hosting, lifetime prices and AI rates are unchanged. The annual discount remains in the software component. Regional monthly quotes are rounded down to NPR 999/1999/3999, annual quotes exactly half the earlier annual prices (9995/19995/39995). These are reviewed quotations, not NPR checkout.

Run after migration and deployment:
- php artisan platform:commercial-v3 (read-only inventory and proposed catalogue)
- php artisan platform:commercial-v3 --execute --publish (seed and activate v3; does not change licences or AI prices)
- php artisan platform:commercial-v3 --execute --publisher=EXACT_DOMAIN_1 --publisher=EXACT_DOMAIN_2 --publisher=EXACT_DOMAIN_3 (convert exactly the three existing local organisations, preserve status, hosting, provider modes and balances)
- php artisan platform:commercial-v3 --cleanup-old (preview deletion/retirement)
- php artisan platform:commercial-v3 --execute --cleanup-old (delete unreferenced old public plans and their prices; retire referenced plans; private agreements are excluded)

Conversion does not collect a payment, issue a fictitious invoice or change active/suspended status. Existing authorised complimentary platform AI is grandfathered separately on the lifetime licence; this is not a new benefit for future lifetime customers. A publisher who switches away from this AI mode loses the grandfathered grant. Existing managed gateway subscriptions lose daily included allowances; prepaid enforcement is retained. Combined payment agreements, outstanding software payments, excess staff or unsupported feature downgrades block conversion for review. Review existing client terms before execution.

No change to existing infrastructure or AI rates. No new payment flags. Existing v2 plans remain usable until the new catalogue is seeded and published. Additional service drafts stay inactive. This is not an automatic live production migration of customer data.
