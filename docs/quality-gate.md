# Quality gate

This branch introduces automated PHP linting, compiled Blade linting, JavaScript syntax checks, fresh migrations, the complete PHPUnit suite on SQLite and PostgreSQL, pgvector schema setup, dependency audits and Chromium browser tests at desktop and mobile viewport sizes. The browser fixture is testing-only.

Merge only after both matrix jobs pass and the publisher verifies real OpenAI, SMTP, OAuth and DNS integrations in a non-production environment. No real provider secrets are required in CI. Existing tests have not been certified by this commit. Composer and npm lockfiles must be generated from successful dependency resolution and committed before a release; the current workflow supports npm ci when a lockfile exists.

Manual acceptance: upload/reorder several images, verify published watermarks and gallery navigation; enter Nepali and English text, reload recovery, edit a translation without unpublishing it; confirm newsletter signup and password reset with a test SMTP inbox; verify a controlled DNS TXT record; rehearse SQLite-to-PostgreSQL data transfer and restore. Verify long articles against actual PHP upload/request budgets and provider limits. Test Safari/Firefox and load separately.
