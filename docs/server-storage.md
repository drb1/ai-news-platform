# Server and storage management

In Superadmin, open Server & storage. Live infrastructure metrics poll every 15 seconds while the tab is visible. They describe the filesystem and memory visible to the Laravel container, not a privileged host monitoring agent. Database size is the full application database, not a per-tenant figure. Queue counts do not prove workers are running.

The storage inventory command measures publisher-private files under sites/{website_id}, including generated watermarks, import files and originals. When S3 is configured it also lists the publisher's objects prefix. It does not read object contents, follow symlinks or delete files. Each scan is bounded by file count and elapsed time between entries; slow object requests can exceed the time target. The scheduler processes up to three due publishers per minute, aiming for a fresh snapshot every 30 minutes. Pending requests are prioritised. Results are cached for seven days; a redeployment may require a new scan. Partial scans are explicitly marked. Remote bucket lifecycle, noncurrent versions, backups and unrelated prefixes are not included in these measurements. Local logical file sizes are not allocated filesystem blocks.

Use Request scan to prioritise a publisher and refresh the page to see the new inventory after the scheduler runs. Alternatively an operator may run php artisan platform:storage-inventory --limit=3 in the application container. Warning thresholds are advisory, not quotas; they do not block uploads or change migration limits. The existing 15 GiB local reserve stays unchanged.

Manage host CPU/RAM, disk expansion, service restarts, storage credentials, and backup schedules through Dokploy and verified operator procedures. Never mount the Docker socket into the newsroom. Switching NEWS_MEDIA_DISK does not migrate existing files; keep original storage accessible until all references and backups are verified. The dashboard does not execute arbitrary commands, perform destructive cleanup, provision servers, or verify backups. For the current backup procedure see docs/dokploy-deployment.md and deploy/backup.sh.


## Contabo Object Storage and publisher portability

For the deployment-wide shared media bucket, set the following environment values in Dokploy (enter real credentials only in protected environment settings):

```dotenv
NEWS_MEDIA_DISK=s3
NEWS_S3_ENDPOINT=https://eu2.contabostorage.com
NEWS_S3_REGION=default
NEWS_S3_PATH_STYLE=true
NEWS_S3_BUCKET=<private-shared-media-bucket>
NEWS_S3_KEY=<access-key>
NEWS_S3_SECRET=<secret-key>
```

Create separate private platform backup and Dokploy backup buckets with separate credentials. Set NEWS_BACKUP_S3_* explicitly for application backups; do not rely on media bucket fallback. For customer-owned or premium buckets, open Superadmin > publisher > storage destinations, select Contabo Object Storage, enter the bucket name, location (eu2, usc1 or sin1), and restricted S3 keys, then Test and save. Only fixed official HTTPS endpoints are allowed. This verifies write/read/list/delete for a test object; it does not establish that a credential cannot access another bucket. Restrict permissions in Contabo itself. See https://docs.contabo.com/docs/storage/object-storage/.

Every shared object is under sites/{website_id}/objects/ and a dedicated profile under sites/{website_id}/objects/b-{profile_uuid}/. Local originals remain under sites/{website_id}/. Numeric website IDs are deliberately preserved for existing data; return migration remaps them. Switching destinations affects future writes, not existing files. Keep historical profiles and buckets accessible until migration and backup verification. Do not expose originals with public bucket policies.

Publisher exports collect local originals, shared objects, and all historical dedicated media profiles for the selected website, not the platform database or credentials. Exact profile prefixes and checksums are enforced. Use the existing offline tenant export and restore workflow with --localize-objects when restoring without source credentials; central return remaps into private local storage. Generated watermarks are regenerated. The source must be inactive, single-website, and free of active jobs. Do not remove that gate for an online export: a consistent live snapshot requires a separate coordinated write barrier and object versioning/retention design.

Before live onboarding, verify the S3 connection with synthetic files, switch one test publisher between shared, dedicated and local storage, verify isolation and quota rejection, export and restore the publisher on an isolated installation, and compare manifest checksums. Simulated disks in CI do not verify Contabo connectivity, storage policies, real performance, or provider quotas. Account usage may also include object versions and backups beyond the application media quota.
