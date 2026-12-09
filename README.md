# Shared Hosting Spike Shield

Protect WordPress sites on shared hosting from traffic spikes.

Shared Hosting Spike Shield limits concurrent visitors, shows a customizable **503 busy page**, and gives you a live traffic dashboard so your site stays stable during promos, launches, and sudden surges.

## Features

- **Live traffic dashboard** (auto-refresh): active visitors, requests, blocked hits, CPU load (when available), peak active
- **Visitor limit protection:** max concurrent visitors + session timeout
- **Counting modes:** logged-in users only, or all visitors (including guests, cookie-based)
- **CPU load threshold:** 1-minute load average with recommended value (when supported by server)
- **Custom 503 busy page:** title, message, retry seconds, optional logo, auto-refresh
- **Protect Now mode:** force busy mode instantly during maintenance/spikes
- **Bypass rules:** admins/roles, IP allowlist, user-agent allowlist
- **Skip paths:** ignore login/cron/AJAX/webhooks/custom paths (wildcards supported)
- **Troubleshooting log:** diagnostic report (copy/email) for debugging
- **Stress test tool:** simulate visitors to verify limits

## Install

1. Download/clone this repository.
2. Copy the plugin folder to `wp-content/plugins/shared-hosting-spike-shield/` (or zip and upload via WordPress Admin).
3. Activate **Shared Hosting Spike Shield** in WordPress.
4. Go to **Settings → Spike Shield** and configure limits.

## Quick test

1. Set **Count Mode** to **All visitors (including guests)**.
2. Set **Max Concurrent Visitors** to a small number (e.g. 10).
3. Use **Stress Test** to simulate visitors.
4. Open the site in an incognito window — you should see the built-in 503 busy page.
5. Clear simulated visitors when done.

## Notes

- CPU load limiting works where PHP can read load averages (typically Linux). If unavailable, CPU shows `N/A` and CPU-based blocking is skipped.
- Guest tracking uses a cookie (`wrg_vid`) to identify visitor sessions.
- This is PHP-level protection. Requests fully served by CDN/full-page cache may bypass PHP.
- Not a DDoS/WAF replacement.

## Project structure

```text
shared-hosting-spike-shield.php   # Main plugin file
js/settings.js                    # Admin dashboard/settings JS
css/settings.css                  # Admin styles
readme.txt                        # WordPress.org readme
landing-page.html                 # Landing page
wordpress-press-kit.md            # Press/marketing copy
```

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).
