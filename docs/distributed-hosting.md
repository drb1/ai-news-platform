# Distributed publisher hosting (first release)

One central control plane can register independent, dedicated publisher installations. Existing managed publishers remain local (remote_server_id is null). A registered remote installation currently supports exactly one website. Multiple remote installations can be registered on one physical VPS if each has its own app, database and persistent storage. No existing publisher is automatically moved.

## Central setup

1. Upgrade only after both CI workflows pass and verified database/storage backups exist. Apply pending migrations in the central and remote databases.
2. Generate an Ed25519 signing key on the central server using PHP sodium. Save the secret in a protected file or Dokploy secret environment; do not commit it, post it in chat or copy it to remote servers. For example, from a trusted local terminal with PHP sodium:
   - php -r 'echo base64_encode(sodium_crypto_sign_secretkey(sodium_crypto_sign_keypair())),PHP_EOL;'
   - Set REMOTE_SIGNING_SECRET_KEY to the generated value in the central deployment only.
   - Leave REMOTE_INSTALLATION_MODE=false (default).
3. Open Superadmin -> Remote servers, register a server, copy the one-time installation token and displayed signing public key into the publisher's protected environment. No public inbound port for an agent, SSH credentials, Docker socket or root permissions are required.
4. Create a publisher, select that unassigned server under Hosting location, choose the licence, domain and initial primary/secondary colours. Leave owner fields empty. Configure the logo on the remote installation instead. The central placeholder stays inactive and cannot serve the remote website. It represents licensing and assignment, not the remote editorial database.

## Dedicated remote installation

The publisher/operator must arrange a VPS, DNS, TLS, PostgreSQL, persistent storage and a privately authorised build of the same application version. Use the Dockerfile and docs/dokploy-deployment.md. Do not share the central database or APP_KEY. Use a new key and separate database. Do not seed demo content. Configure distinct local PLATFORM_ADMIN_HOST and PLATFORM_PUBLIC_HOST; neither may equal the publisher domain. Do not point the remote publisher's DNS at the central managed wildcard unless explicitly routing to its own infrastructure.

Set these additional environment values in the remote application:
    REMOTE_INSTALLATION_MODE=true
    REMOTE_CONTROL_URL=https://CENTRAL-ADMIN-HOST
    REMOTE_INSTALLATION_TOKEN=INSTALLATION-UUID.SECRET
    REMOTE_SIGNING_PUBLIC_KEY=PUBLIC-KEY-FROM-CENTRAL
    REMOTE_PUBLISHER_DOMAIN=EXACT-REGISTERED-DOMAIN
    NEWS_RELEASE_VERSION=RELEASE-TAG-OR-COMMIT

Never set REMOTE_SIGNING_SECRET_KEY on the remote application. Ensure the central proxy recognises actual HTTPS and its configured trusted proxy addresses. Apply migrations on the fresh database. Run php artisan platform:remote-sync --initialize as the application user, with the existing persistent storage mounted. This checks in, verifies the Ed25519 signature, matching installation/domain and request nonce, creates the local publisher and initial colours, and persists a signed lease. Initialization refuses a populated unrelated database. It does not activate DNS, migrate articles, or create an owner/password. Run platform:create-admin with a separate local operator email, use local Superadmin for domain verification, TLS confirmation and owner creation, then activate locally. Alternatively create the owner with lnn:create-editor after sync; keep credentials private. Upload the publisher logo locally using the existing branding interface. Use the existing WordPress migration wizard on the remote publisher's own HTTPS domain. Articles, readers, media and AI credentials stay on that server.

## Normal operation and failure semantics

The remote scheduler checks in every five minutes and renews the signed lease for seven days. Reports are self-reported container-visible disk/memory/database/queue metrics and release version, not a trusted host health attestation. Only the assigned domain is accepted. No article or reader data is sent. The local licence and plan mirror the central signed features and status, with one-site limit. AI uses the publisher's local credentials; no shared platform AI keys are transmitted. Local logo, profile and design changes remain local; the initial colours are copied only when initializing. Central licence suspension takes effect on successful check-in; if disconnected, the last valid lease remains usable until it expires, subject to the original subscription end date. Public articles remain readable; licensed editorial functions and AI stop when no valid active lease remains. Renewing a token requires updating the remote environment. Do not delete the persistent lease or rotate the signing key without coordinating every installation. Existing managed publishers do not depend on the signing key.

## Explicit limitations

This is a first control-plane/agent release, not a remote infrastructure provisioner. The agent does not accept arbitrary commands, restart services or pull Docker images. Secure registry distribution, signed release channels, automated deployments/rollbacks, backup verification, transferring a populated tenant between hosts, automatic domain re-binding, central logo/owner updates and remote storage accounting require follow-up work and live acceptance. Root owners of a self-hosted machine can alter the application; signed licences are not tamper-proof DRM. A live independent VPS setup and outage/recovery test are required before production rollout.
