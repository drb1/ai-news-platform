# AI News Platform

Private commercial multilingual news CMS. London Nepal News is the founding publisher.

## Architecture
Laravel modular monolith, organisation and website tenancy, domain-based routing, publisher-specific permissions, and independent software, hosting and AI entitlements.

The commercial model supports fixed-term subscriptions, perpetual software licences and complimentary licences. Managed hosting, AI credits and update/support renewals are separate services; perpetual licences do not imply unlimited hosted resources. Pricing is configurable.

## Development workflow
- `main`: production-ready code only.
- `staging`: integration and testing.
- Feature branches: changes reviewed before merging into staging.

The Phase 2A prototype requires dependency installation and runtime/security testing before production. No customer deployments or paid AI processing are enabled yet.

All rights reserved. No redistribution or public licence is granted.
