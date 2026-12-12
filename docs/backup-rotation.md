# Central encrypted backup replication and latest-only retention

The existing age-encrypted recovery format is unchanged. Large piped S3 uploads stage a single 64 MiB part for ordinary archive sizes (larger parts only when needed to respect the S3 part-count limit), not a second full archive. Completion requires exact input size and SHA-256; the stored object is then read back and checked in full. A failed or ambiguous upload retains the local archive.

## Operator rollout

Use a dedicated private backup bucket and restricted credentials. Do not share publisher media buckets. Install the matching application release and host scripts together; preserve any site-specific wrapper, environment file and encryption identity. Do not copy secrets into Git.

The host scripts are `deploy/backup.sh`, `deploy/backup-replication.sh` (sourced helper), and `deploy/replicate-backup.sh`. Existing retention is unchanged unless explicitly opted in.

Set/export in the host backup environment:

```sh
RECORD_HOST_BACKUPS=true
BACKUP_KEEP_LOCAL=false
BACKUP_LATEST_ONLY=true
```

The latest-only flag requires ledger recording. Local deletion requires a successful upload/verification, and successful ledger recording when enabled. Older remote archives are eligible only after an isolated restore is recorded, a newer replacement is verified, and the older key matches a verified ledger record in the current configured bucket. Unknown keys, newer archives, and database-only dumps are not removed. Older local full archives additionally require exact name and SHA-256 ledger matches. If a remote deletion fails, the process fails closed and retains the new local archive.

## Retry without maintenance

With APP_CONTAINER and BACKUP_DIR set and policy exported, run:

```sh
bash deploy/replicate-backup.sh news-YYYYMMDDTHHMMSSZ-0123456789abcdef.tar.age
```

This uses the same host lock as capture, does not recreate the archive or stop web/worker processes, and verifies existing remote objects instead of overwriting them. Use the actual archive filename.

After an isolated restoration of the verified off-site archive, record the actual matching archive and SHA-256 using `hosting:record-restore-check --confirm-isolated-restore`. Never record a restore that did not occur. Preview with `news:backup-rotate --name=ARCHIVE` (reads back the full replacement). To execute and clean older local copies under the same host lock, use:

```sh
bash deploy/replicate-backup.sh --rotate-only ARCHIVE
```

Only resume the scheduled capture after adequate disk space is confirmed. Capture still requires scratch space for the consistent database/media snapshot plus a safety reserve, and is intentionally performed in maintenance mode. The new preflight is conservative, not a guarantee against unrelated concurrent disk writes. Use a separate recovery machine for restore verification.

Provider changes require a fresh verification in the new destination. The script does not delete objects from the previous bucket, purge hidden object versions, or configure provider lifecycle rules. Keep old recovery copies until acceptance. A single backup generation cannot protect against all latent corruption or accidental deletion; independent recovery copies remain recommended.
