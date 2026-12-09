=== Shared Hosting Spike Shield ===
Contributors: abasalehteam
Tags: traffic spike, shared hosting, overload protection, busy page, woocommerce
Requires at least: 5.8
Tested up to: 6.7
Requires PHP: 7.4
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Stop WordPress crashes during traffic spikes. Limit concurrent visitors, show a 503 busy page, and protect shared hosting during sales and promos.

== Description ==

**Shared Hosting Spike Shield** protects WordPress sites on shared hosting from traffic spikes, overload, and slowdowns.

When too many visitors hit your site at once (sales, promos, viral posts, campaigns), shared hosting can run out of PHP workers and CPU. Instead of crashing or slowing down for everyone, Spike Shield limits concurrent visitors and shows a fast, customizable **503 “Server Busy” page** so your site stays stable.

Built for **small business sites, WooCommerce stores, blogs, membership sites, and landing pages** on shared hosting.

### Why use it

* Prevent overload during traffic spikes and promotions
* Protect sales/checkout experiences from slow or crashing pages
* Control concurrent visitors without changing hosts
* Show a professional busy page instead of server errors
* See live traffic and blocking activity in real time

### Key features

* **Live traffic dashboard** (auto-refresh): active visitors, requests today, blocked hits, CPU load (when available), peak active
* **Visitor limit protection:** set max concurrent visitors + session timeout
* **2 counting modes:** logged-in users only, or all visitors (guests included, cookie-based)
* **CPU load protection:** 1-minute load threshold with recommended value based on detected CPU cores
* **Custom 503 busy page:** title, message, retry seconds, optional logo, auto-refresh
* **Protect Now mode:** instantly force busy mode during maintenance or spikes
* **Bypass rules:** admins/roles, IP allowlist, user-agent allowlist
* **Skip paths:** exclude login, cron, AJAX, webhooks, checkout/health URLs with wildcards
* **Troubleshooting log:** diagnostic report (copy/email) for fast debugging
* **Stress test tool:** simulate visitors to confirm limits before a real campaign

### Best for

* Shared hosting WordPress sites
* WooCommerce stores during flash sales
* Campaign/landing pages with burst traffic
* Membership/blog sites with sudden spikes

### Notes

* CPU load limiting works where PHP can read load averages (typically Linux). If unavailable, CPU shows `N/A` and CPU-based blocking is skipped.
* Guest tracking uses a cookie (`wrg_vid`) to identify visitor sessions.
* PHP-level protection works for requests that reach WordPress. Requests fully served by CDN/full-page cache may bypass PHP.
* Not a DDoS/WAF replacement.

== Installation ==

1. Upload the `shared-hosting-spike-shield` folder to `/wp-content/plugins/` (or install the ZIP via **Plugins > Add New > Upload Plugin**).
2. Activate the plugin.
3. Go to **Settings > Spike Shield**.
4. Choose **Count Mode**:
   * **Logged-in users only** (default)
   * **All visitors (including guests)** for public traffic protection
5. Set **Maximum Concurrent Visitors**, **Session Timeout**, and **CPU Load Threshold**.
6. (Optional) Click **Create/Attach "Server Busy" WP Page**.
7. Save settings and run a stress test.

== Frequently Asked Questions ==

= Does it block incognito/logged-out visitors? =

Yes, if **Count Mode** is set to **All visitors (including guests)**. In "Logged-in users only" mode, guests are not counted or blocked.

= Will this help during WooCommerce sales or promos? =

Yes. It helps reduce overload by limiting concurrent traffic and showing a 503 busy page. Use skip/bypass rules so checkout/admin/webhooks behave as you need.

= Do I need to create a busy page? =

No. The plugin serves a built-in 503 busy page automatically.

= Does it work with caching/CDN? =

Requests fully served by cache/CDN may not reach PHP and cannot be limited by this plugin. It works best for uncached/PHP requests.

= Is this a DDoS firewall? =

No. It’s an overload protection tool for traffic spikes.

== Screenshots ==

1. Live traffic dashboard and Protect Now switch.
2. Traffic limits and CPU threshold settings.
3. Custom busy page, bypass, and skip-path rules.
4. Troubleshooting report and stress test.

== Changelog ==

= 1.0.0 =
* Initial release.
* Live dashboard, visitor limits, CPU threshold.
* Built-in customizable 503 busy page.
* Protect Now mode, bypass/skip rules.
* Troubleshooting logs and stress test.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
