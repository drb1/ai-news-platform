# Background worker operation (phase 8)

The existing single supervised database worker consumes `news-ai,news-ai-auto` in that order. Existing jobs remain on the first queue; only newly scheduled automatic translations use the second. This prioritises manual work waiting in the queue, but does not interrupt an active job and continuous manual traffic may delay automatic work.

Automatic translation allows one queued/started translation per local publisher before scheduling additional work. The transaction rechecks this under the existing website lock. Staging's 80-article allowance, entitlements, daily quotas, 150-second timeout, 240-second retry window and no automatic paid retry are unchanged. This is per-publisher backpressure, not a global concurrency or CPU quota.

Automatic translation and moderation run in the background with scheduler overlap locks; moderation examines at most five comments per local site per invocation and prioritises due screening. This does not change manual moderation. The scheduler lock is time-limited; retain one scheduler per installation. Publishing retains its original schedule.

The AI worker recycles after 256 MiB reported memory use or one hour (checked between jobs); the PHP hard limit remains 512 MiB. Supervisor restarts the worker. This is not a hard process memory or CPU cap.

After staging deployment run:

    php artisan news:worker-check
    php artisan schedule:list

Inspect the supervisor status and repeat the public HTTP benchmark while automatic work is active. Record ready/reserved/delayed counts and oldest ready age. A reserved count does not prove a worker is healthy, and a ready age may increase with sustained manual traffic. No job payload or provider credential is reported.

Do not roll back to an older worker that only consumes news-ai without first dealing with the news-ai-auto backlog; arrange a compatible worker or a controlled drain. Do not blindly retry paid or expired jobs. Custom installations outside the supplied Supervisor configuration must also consume both queues. CI and live load verification are required before production rollout.
