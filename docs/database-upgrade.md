# Database upgrade and cutover

The additive migrations keep existing SQLite articles and credentials intact. Production target is PostgreSQL 16+ with optional pgvector. Do not change DB_CONNECTION on an existing installation expecting Laravel to copy data.

1. Stop writes, workers and scheduler; make a verified SQLite backup using SQLite `.backup` (including committed WAL data), private storage backup and encrypted backup of APP_KEY.
2. Provision PostgreSQL using a separate empty database and least-privilege role. Install PDO pgsql and pgvector if required. Run `php artisan migrate --force` against the empty target, without seeding demo/founder records.
3. Use a reviewed data transfer preserving primary keys, JSON, UTC timestamps, tenant references and encrypted ciphertext. Transfer tables in foreign-key dependency order; do not import transient sessions, jobs or failed jobs. Reset PostgreSQL identity sequences to maxima. Preserve APP_KEY securely; do not rotate it during transfer.
4. Validate table counts, foreign keys, article/translation URLs, images, staff login, token encryption and editorial permissions for each tenant. Compare source and target counts and sampled content hashes; rehearse restore.
5. Switch configuration only after acceptance, clear caches, restart workers and scheduler, optionally run `news:vector-setup` and `news:vector-sync` per site. Retain immutable source backup for rollback. Do not deploy production until CI and acceptance tests pass.

This runbook is not an automated data migration. The current live database has not been accessed or changed.
