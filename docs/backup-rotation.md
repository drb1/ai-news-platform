# Central encrypted backup replication and multi-generation retention

The existing age-encrypted recovery format is unchanged. Large piped S3 uploads stage a single 64 MiB part for ordinary archive sizes (larger parts only when needed to respect the S3 part-count limit), not a second full archive. Completion requires exact input size and SHA-256; the stored object is then read back and checked in full. A failed or ambiguous upload retains the local archive.

## Operator rollout

Use a dedicated private backup bucket and restricted credentials. Do not share publisher media buckets. Install the matching application release and host scripts together; preserve any site-specific wrapper, environment file and encryption identity. Do not copy secrets into Git.

Install `deploy/backup.sh`, `deploy/backup-replication.sh`, `deploy/backup-snapshot.sh`, `deploy/verify-snapshot-media.py`, and `deploy/replicate-backup.sh` together. The host requires Python 3 in addition to Docker, age, GNU tar and the existing shell utilities. Existing retention is unchanged unless explicitly opted in.

Set/export in the host backup environment:

```sh
RECORD_HOST_BACKUPS=true
BACKUP_KEEP_LOCAL=false
BACKUP_LATEST_ONLY=false
BACKUP_GENERATIONAL=true
```

The recommended generational flag requires ledger recording and is mutually exclusive with the legacy latest-only flag. In generational mode retain the newest copy per UTC day for the latest seven calendar days, per ISO week for the latest four calendar weeks, and per month for the latest three calendar months (all windows include the newest backup's period). Overlapping tiers use the same object. Always retain the newest two available verified copies and the newest captured copy that passed an isolated restore. Rotation is deferred if no restore-tested object is present in the active bucket. Retention windows are relative to the newest verified capture, not wall-clock time, so missed backup runs cannot expire the last good copies. Legacy latest-only mode remains available but is not recommended. Local deletion requires a successful upload/verification, and successful ledger recording when enabled. Older remote archives are eligible only after an isolated restore is recorded, a newer replacement is verified, and the older key matches a verified ledger record in the current configured bucket. Unknown keys, newer archives, and database-only dumps are not removed. Older local full archives are automatically swept only in legacy latest-only mode and additionally require exact name and SHA-256 ledger matches. Generational mode deletes only the specific local archive after its own upload and verification; it never sweeps older unreplicated files. For historical backfill temporarily export both BACKUP_GENERATIONAL=false and BACKUP_LATEST_ONLY=false under the existing host lock workflow, then replicate the older archives individually before activating rotation. If a remote deletion fails, the process fails closed and retains the new local archive.

## Retry without maintenance

With APP_CONTAINER and BACKUP_DIR set and policy exported, run:

```sh
bash deploy/replicate-backup.sh news-YYYYMMDDTHHMMSSZ-0123456789abcdef.tar.age
```

This uses the same host lock as capture, does not recreate the archive or stop web/worker processes, and verifies existing remote objects instead of overwriting them. Use the actual archive filename.

After an isolated restoration of the verified off-site archive, record the actual matching archive and SHA-256 using `hosting:record-restore-check --confirm-isolated-restore`. Never record a restore that did not occur. Preview with `news:backup-rotate --name=ARCHIVE --generational` (reads back the full replacement). To execute the configured retention policy under the same host lock, use:

```sh
bash deploy/replicate-backup.sh --rotate-only ARCHIVE
```

## Online capture (default; no maintenance fallback)

The routine capture never enables Laravel maintenance mode, stops supervisors, or pauses editorial/AI processing. PostgreSQL's exported repeatable-read snapshot supplies both the consistent pg_dump and the required media-reference inventory. The exporter closes after database capture. All current private-media references, historical remote image references, and inline-media tenant boundaries must pass archive validation before a backup can be promoted. Rebuildable watermarked image derivatives and their lookup index are excluded from the online archive. Tar errors or a missing required file fail the capture, leaving the prior backup intact. There is no fallback that takes the website offline.

This is not an atomic filesystem-plus-database snapshot. Managed immutable media paths are the intended model. Avoid concurrent destructive bulk migrations, provider cutovers, schema deployments and out-of-band modifications. Live in-place media overwrites can defeat cross-system point-in-time consistency; use versioned immutable originals or coordinated storage snapshots if exact atomic recovery is required. A failed online capture is an operational alert, not a reason to pause readers. Backups also consume CPU, bandwidth, disk and database resources; benchmark live service latency during acceptance.

Only resume the scheduled capture after adequate disk space is confirmed. Capture still requires temporary disk for the database/media snapshot plus a safety reserve. The preflight is conservative, not a guarantee against unrelated concurrent writes. Run restore verification on a separate recovery machine. The optional backup-and-verify wrapper now requires `CONFIRM_ISOLATED_RESTORE=true`, not a maintenance window.

Provider changes require a fresh verification in the new destination. The script does not delete objects from the previous bucket, purge hidden object versions, or configure provider lifecycle rules. Keep old recovery copies until acceptance. Do not apply an unconditional cloud lifecycle expiry to the backup prefix: it could delete protected recovery points during a prolonged backup outage. Generations in one bucket do not protect against account compromise; a separate restricted or immutable recovery copy and periodic restore rehearsals remain recommended.
