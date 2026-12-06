# System acceptance matrix
Run the full Quality gate on SQLite and PostgreSQL plus Container smoke test on disposable infrastructure. Never run this fixture or test suite against a customer database. The integrated commercial journey covers actual HTTP authentication, publisher activation, products, terms, promotions, account setup, verified service links, capacity reservation, monthly statements, operator order/ticket workflow, scoped SLA and PDF invoice, manual ledger reconciliation, notification delivery to the array transport and negative cross-customer access checks. Synthetic payment and provider references are not external actions.

| Area | Existing automated coverage | New infrastructure acceptance |
| --- | --- | --- |
| Platform initialization, publisher owner lifecycle | IndependentPlatformTest, PlatformAdminTest, PublisherOwnerAccountTest, PublisherJourneyAcceptanceTest | real DNS, TLS, mail and role login |
| Editorial, bilingual and AI | NewsroomTest, EditorialReliabilityTest, TwoWayTranslationTest, BilingualNarrationTest, EditorialAiToolsTest | real keys, small approved articles, human language checks, actual costs |
| Reader, branding, ads, polls | ReaderCommunityTest, PublisherBrandingTest, PublisherEnhancementsTest, browser suite | browser/mobile, real OAuth and SMTP |
| Customer and reseller | CommercialJourneyAcceptanceTest, CommercialLaunchTest, CustomerOnboardingTest, CommercialSecurityAuditTest | independent sessions, real email, operator review |
| Billing | HostingCommercialTest, VpsBillingTest, HostingPaymentsTest, HostingAutopayTest, HostingPaymentFailureTest, CommercialInvoiceDocumentTest | Stripe sandbox including decline/SCA/recovery; legal invoice configuration |
| Infrastructure | HostingManagementTest, HostingObservabilityTest, MediaQuotaTest, container smoke | provider-approved VPS sizing, monitoring and measured load |
| Distributed | DistributedHostingTest, RemoteOperationsTest, TenantReturnIntegrationTest, disposable remote acceptance | two actual VPS, remote lease, DNS cutover and isolated restore |
| Import and backup | WordPressMigrationTest, WordPressTransferTest, MigrationRecoveryTest, SQLite/PostgreSQL transfer, encrypted backup rehearsal | consented sample archive, object storage and offsite restore |

Live payments, provider orders and external service use remain disabled until separately approved. No test should be described as passed before its workflow result confirms success. Do not change the former client-owned VPS.
