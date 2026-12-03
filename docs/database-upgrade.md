# PostgreSQL upgrade (local development)

The transfer command copies all persistent tables, including publisher data, article and translation IDs, revisions, password hashes and encrypted settings. It checks migration sets and columns, orders tables by foreign keys, verifies row counts and resets sequences. It refuses a nonempty target or pending source AI jobs. Sessions, reset tokens, queue/cache tables and derived vectors are excluded. Keep APP_KEY and private storage unchanged. Use a dedicated empty PostgreSQL database; stop all writes during the backup and cutover.

1. Pull staging and run `php artisan migrate` on existing SQLite. Drain the AI queue, then stop the web server, worker and scheduler. Check pending AI usage in monitoring. Back up .env, storage and SQLite using `sqlite3 database/database.sqlite ".backup database/news-before-postgres.sqlite"` (adjust the source path to your actual DB_DATABASE). Keep these private and out of Git.
2. On macOS, if PostgreSQL 17 is not already installed: `brew install postgresql@17`. Start with `brew services start postgresql@17`. Add `export PATH="$(brew --prefix postgresql@17)/bin:$PATH"` and use `createdb news_platform` to create a dedicated empty target. Confirm PHP has pdo_pgsql and pdo_sqlite.
3. With the existing .env unchanged, run:

```bash
php artisan optimize:clear
export DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 DB_DATABASE=news_platform DB_USERNAME="$(whoami)" DB_PASSWORD=""
php artisan migrate --force
php artisan news:sqlite-to-postgres --source=database/news-before-postgres.sqlite
php artisan news:sqlite-to-postgres --source=database/news-before-postgres.sqlite --execute
```

4. Only if transfer succeeds, set the matching DB_CONNECTION, DB_HOST, DB_PORT, DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env. Keep APP_KEY unchanged. Clear caches; verify both editions, login, articles, images, counts and credentials. Start worker and scheduler. Log in again (sessions were intentionally not transferred).
5. Keep VECTOR_BACKEND=local until pgvector extension is installed in PostgreSQL. Then run news:vector-setup, set VECTOR_BACKEND=pgvector and run news:vector-sync per publisher.
6. Keep the SQLite backup and original .env for rollback. Before reverting after any new PostgreSQL writes, reconcile those writes. Do not run migrate:fresh or seed against an existing target.

The tool does not copy filesystem assets; keep existing private storage or restore it separately. It is not a substitute for testing backups and functional acceptance. The actual local transfer must be run by the operator.
