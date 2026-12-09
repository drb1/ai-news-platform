# PageSpeed homepage improvements

Baseline: Lighthouse 13.7.0, 9 December 2026; Nepali mobile/desktop 75/74, English 79/78. CLS 0.327/0.180 and 0.355/0.504 respectively. Total blocking time zero. Image savings estimates 6,139–8,554 KiB (primarily GIF advertisements). These are estimates, not observed savings.

## Deployment and preparation

Build the container normally. No database migration or new environment setting is required. ImageMagick is installed in the runtime image. Before re-running PageSpeed on an isolated staging deployment, run as www-data:
    
    php artisan news:prepare-ad-images --domain=london-nepal-news.platform.drb.codes --limit=20

Run for every publisher and again when an advertisement or logo is added/replaced. This bounded operator command leaves originals intact and creates local private derivatives only, including for remote originals. It never invokes ImageMagick from HTTP requests. It skips existing manifests; --force retries a bounded batch. Conversion requires at least 1 GiB free disk; unsupported sizes, frame counts, conversion failures or variants that are larger than the original retain the original. Frame count and delays are checked; verify visual appearance and looping of actual campaigns manually. New creatives require the command; automatic scheduling is not included. Derived files are disposable, and old derivatives are not automatically deleted. Monitor disk space; do not delete originals. 

Ad and logo URLs remain tenant scoped. Ads use live active/start/end checks and no-cache; click/impression URLs are unchanged. Do not configure a CDN to ignore these protections. Responsive news derivatives preserve their watermark and full-size source, with smaller encoding only for responsive variants. Static cache headers apply to real CSS/JS/font files only. Bundle preserves original stylesheet order and early theme initialization. Latin fonts use optional display to avoid late swaps; Devanagari stays available and primary weights preload.

## Acceptance (do not assume Lighthouse scores)

- Run PHP regression suite and Docker smoke tests. Verify CSS bundle and fonts exist, and 200/304 cache headers apply only to real assets; missing asset and dynamic responses must not become public cached.
- Run the ad preparation command, inspect output for failed/original-retained creatives. Check actual content type/transfer bytes for responsive ad and logo URLs; confirm each campaign animates correctly and retains aspect ratio, click and impression tracking. Disable or expire a test ad and verify its derivative becomes inaccessible. Check cross-tenant requests.
- Test both editions on phone and desktop, light/dark, all themes, headline/logo fallback, drawer, language switch, reader login, video, ads, and article pages. Confirm new layout and typography without clipping.
- Repeat PageSpeed mobile/desktop for / and /en. Compare median of three runs, aim CLS <=0.1, LCP <=2.5s, performance >=90; no score guarantee.
- Third-party YouTube cache TTL, manual structured-data and trust/safety audits are outside this change. No blanket HSTS/CSP/COOP/Trusted Types changes without integration/security review.
- Rollback by reverting this release; original files remain unchanged. Rebuild frontend assets. Derived files are not needed by the previous revision.

## Long GIF retry

GIFs now use Gifsicle for bounded resizing and gif2webp for encoding. ImageMagick remains in use for other formats. The GIF path accepts up to 2,000 frames subject to the 10 MiB source, 4,096px canvas, one-billion cumulative canvas-pixel and 30-minute animation limits. Each subprocess has a 512 MiB address-space limit, 32 MiB file limit, 85 CPU-second limit and 90-second wall-clock timeout. The original, total playback duration (normalising browser-short delays) and loop count are checked; an animation that cannot be represented or made smaller is retained. Identical frames may be merged by the WebP encoder. Actual visual quality still requires manual review. Do not weaken resource guards to force a conversion.

After building the updated container, retry only affected active ads, as www-data:

    php artisan news:prepare-ad-images --domain=london-nepal-news.platform.drb.codes --only-id=3 --only-id=4 --only-id=7 --only-id=8 --only-id=10 --limit=5

Empty manifests are retryable; valid previous variants are skipped unless --force is supplied. If multiple ads share one asset, the command processes that asset only once. The same live tenant and campaign checks apply. For remaining unsuitable creatives, evaluate a separately validated video delivery option or request smaller artwork from the advertiser.
