# Reader authentication and publisher branding

## Before enabling public login

Publish accurate privacy and terms pages in Newsroom → Publisher profile, including how readers request data deletion and a working contact address. Configure reCAPTCHA and HTTPS for the exact publisher hostname. Keep the session cookie host-only and SameSite=Lax for the OAuth top-level GET callback. Use secure cookies in production. Staff accounts and reader accounts are separate.

## Google

1. Open https://console.cloud.google.com/auth/clients and select or create the publisher's Google Cloud project.
2. Configure the OAuth branding/consent screen, authorized domains, homepage, privacy and terms URLs, and audience.
3. Create a Web application OAuth client. Register the exact HTTPS authorized redirect URI shown in Newsroom → Integrations: https://YOUR-PUBLISHER-HOST/reader/auth/google/callback.
4. Save the client ID and secret privately in the publisher's Integrations screen, enable Google and save.
5. Use an authorized test user until Google permits public access. Test sign-in, cancellation, return to a news article, commenting and logout in a private browser window.

## Facebook

1. Open https://developers.facebook.com/apps/ and create or select the publisher's app with the Facebook Login use case.
2. Configure the website domain, privacy policy, terms and data deletion instructions, as required by the provider. Configure web OAuth login.
3. Add https://YOUR-PUBLISHER-HOST/reader/auth/facebook/callback to Valid OAuth Redirect URIs.
4. Copy the App ID and App Secret into the website's Facebook integration fields, enable and save.
5. Use an app-role test account first. Complete Meta's required review and switch to public/live access when eligible.

No reader access tokens, social passwords or email addresses are stored. Reader identities are scoped to website and provider. Do not rotate the OAuth client/app ID once readers exist without a planned identity migration; rotate the secret instead. Disabling a provider prevents new sign-ins without deleting accounts.

Configuration status is not proof of live provider connectivity. Test the actual consent/return flow for both providers and both publishers before public release.

## Existing deployments

Global GOOGLE_* and FACEBOOK_* settings are no longer inherited by any publisher. Save the existing intended credentials per website before enabling OAuth; do not share keys in support chat. Managed domains may still use explicitly configured shared platform reCAPTCHA credentials. Custom domains use their own reCAPTCHA credentials. No new database migration is needed.

Brand colours and logos come from published Design settings rather than an organisation slug. Upload and publish the desired logo and colours. Set the website display timezone (e.g. Europe/London) and bilingual footer descriptions in Publisher profile. Without a logo, public media still receives a protected publisher-name watermark. The previously bundled prototype logo is never selected by runtime branding. Existing database content, licence terms, storage and API keys remain intact. The local-only demo seed now uses neutral Demo News data; do not reseed an existing deployment.
