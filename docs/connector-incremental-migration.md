# Incremental WordPress HTTPS connector (v1.2)

The receiving publisher owner can select Incremental after a completed connector transfer. The server derives the protected high-water ID from completed transfers for the same recorded source URL and retains the prior source language. No database credentials or manually entered ID are required. The source URL must match exactly, including scheme and path. An owner must select an existing fallback category.

Upgrade the WordPress plugin to v1.2 before starting an incremental transfer. The connector checks public source records in bounded two-pass requests; IDs at or below the completed baseline omit binary media but retain source article metadata for fingerprint comparison. No historical articles are re-imported. A change to an existing source record is review-only. A missing historical ID or collision is quarantined. New IDs are validated and only referenced media is sent. Unmapped categories and missing media produce held drafts; no categories are created by this mode. Explicit owner approval is required before importing; clean drafts may then be separately released with original dates under existing translation rules.

For Nepal News HD, the verified prior transfer was #1, source host nepalnewshd.com, through ID 384, 210 processed including one quarantined. Do not hardcode these values into the application. The wizard derives them from the tenant's own history.

## Pilot steps
1. After CI and deployment, log into the target publisher's WordPress migration wizard. Download v1.2.
2. Upgrade the plugin on the original WordPress website. Select Incremental in the target wizard, choose a surviving fallback category, and create a fresh private token.
3. Enter the target HTTPS receiver and new token into the source connector. Start/resume preflight. Review CSV and counts before approving.
4. Approve only if new records are expected; release verified drafts separately. No new content means no new drafts. Existing source changes require manual review.
5. Do not change source DNS, target domain or indexing until migration and launch acceptance finish.

A new completed transfer advances the protected baseline. This remains a snapshot-based manual catch-up, not a continuous sync. The metadata scan still covers the source archive (both passes); only historical binary uploads are avoided. Deleted or newly public records at/below the baseline are not automatically restored; source deletions are not applied. A revoked/incomplete transfer is not a new completed baseline. Keep source available, check its identity, and review any incomplete transfers before retrying. The existing full archive connector and operator CLI remain separate. No live migration or domain changes occur at deployment.
