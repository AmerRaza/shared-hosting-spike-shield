# Shared Hosting Spike Shield — WordPress Press Kit

## Product name
**Shared Hosting Spike Shield**

## Tagline
Protect WordPress from traffic spikes on shared hosting.

## WordPress.org short description (<=150 chars)
Stop WordPress overload on shared hosting during traffic spikes. Limit visitors, show a 503 busy page, and monitor traffic live.

## WordPress.org short description (alt, 149 chars)
Protect WordPress on shared hosting from traffic spikes. Limit concurrent visitors, show a custom 503 busy page, and track load in real time.

## Plugin header description (PHP)
Stop WordPress overload on shared hosting during traffic spikes. Limit concurrent visitors, show a customizable 503 busy page, and monitor traffic with a live dashboard.

## One-paragraph press description
Shared Hosting Spike Shield is a WordPress plugin that protects shared-hosting sites from traffic spikes and overload. When visitor surges push PHP workers and CPU too far, it limits concurrent visitors and serves a fast, customizable 503 busy page so sites stay stable during promos, launches, and viral traffic. It includes a live traffic dashboard, Protect Now emergency mode, bypass/skip rules, and troubleshooting logs.

## Full description (WordPress.org)

**Shared Hosting Spike Shield** protects WordPress sites on shared hosting from traffic spikes, overload, and slowdowns.

When too many visitors hit your site at once (sales, promos, viral posts, campaigns), shared hosting can run out of PHP workers and CPU. Instead of crashing or slowing down for everyone, Spike Shield limits concurrent visitors and shows a fast, customizable **503 “Server Busy” page** so your site stays stable.

Built for **small business sites, WooCommerce stores, blogs, membership sites, and landing pages** on shared hosting.

### Why use it
- Prevent overload during traffic spikes and promotions
- Protect sales/checkout experiences from slow or crashing pages
- Control concurrent visitors without changing hosts
- Show a professional busy page instead of server errors
- See live traffic and blocking activity in real time

### Key features
- **Live traffic dashboard** (auto-refresh): active visitors, requests today, blocked hits, CPU load (when available), peak active
- **Visitor limit protection:** set max concurrent visitors + session timeout
- **2 counting modes:** logged-in users only, or all visitors (guests included, cookie-based)
- **CPU load protection:** 1-minute load threshold with recommended value based on detected CPU cores
- **Custom 503 busy page:** title, message, retry seconds, optional logo, auto-refresh
- **Protect Now mode:** instantly force busy mode during maintenance or spikes
- **Bypass rules:** admins/roles, IP allowlist, user-agent allowlist
- **Skip paths:** exclude login, cron, AJAX, webhooks, checkout/health URLs with wildcards
- **Troubleshooting log:** diagnostic report (copy/email) for fast debugging
- **Stress test tool:** simulate visitors to confirm limits before a real campaign

### Best for
- Shared hosting WordPress sites
- WooCommerce stores during flash sales
- Campaign/landing pages with burst traffic
- Membership/blog sites with sudden spikes

### Notes
- CPU load limiting works where PHP can read load averages (typically Linux). If unavailable, CPU shows `N/A` and CPU-based blocking is skipped.
- Guest tracking uses a cookie (`wrg_vid`) to identify visitor sessions.
- PHP-level protection works for requests that reach WordPress. Requests fully served by CDN/full-page cache may bypass PHP.
- Not a DDoS/WAF replacement.

## Feature bullets (short)
- Live traffic dashboard with auto-refresh
- Concurrent visitor limiting for shared hosting
- CPU load threshold with smart recommendation
- Custom 503 busy page (Retry-After + auto-retry)
- Protect Now emergency mode
- Admin/role/IP/UA bypass rules
- Skip paths for login, webhooks, checkout, cron
- Troubleshooting log + email report
- Stress test simulator

## SEO keywords / tags
traffic spike, shared hosting, overload protection, busy page, 503, concurrent visitors, WooCommerce, CPU load, WordPress performance, maintenance mode

## Suggested categories / positioning
- Category: Performance / Site Management
- Positioning: Shared-hosting overload protection for traffic spikes
- Audience: Small businesses, WooCommerce stores, agencies, bloggers on shared hosting

## Pricing copy (Free / Pro / Agency)

### Free — $0
For small sites that need basic spike protection.
- Visitor limits + CPU threshold
- Custom 503 busy page
- Live dashboard
- Protect Now switch
- Bypass/skip rules + logs

### Pro — $79/year (1 site) — Recommended
For stores and campaigns that can’t afford downtime.
- Everything in Free
- FIFO waiting room (queue position + ETA + auto-admit)
- Scheduled protection for sales/launches
- WooCommerce checkout/admin/webhook smart rules
- Alerts (email/Slack/webhook) + incident reports
- Priority support

### Agency — $199/year (10 sites)
For agencies managing multiple client sites.
- Everything in Pro
- Multi-site license
- Client-ready reports
- Priority onboarding/support

**Guarantee:** 14-day money-back guarantee. Cancel anytime.

## FAQ
**Does it block incognito/logged-out visitors?**  
Yes, if Count Mode is set to “All visitors (including guests)”. In “Logged-in users only” mode, guests are not counted or blocked.

**Will this help during WooCommerce sales or promos?**  
Yes. It helps reduce overload by limiting concurrent traffic and showing a 503 busy page. Use skip/bypass rules so checkout/admin/webhooks behave as you need.

**Do I need to create a busy page?**  
No. The plugin serves a built-in 503 busy page automatically.

**Does it work with caching/CDN?**  
Requests fully served by cache/CDN may not reach PHP and cannot be limited by this plugin. It works best for uncached/PHP requests.

**Is this a DDoS firewall?**  
No. It’s an overload protection tool for traffic spikes.

## Press / launch blurb (social)
Launching Shared Hosting Spike Shield for WordPress 🚀
Protect your site from traffic spikes on shared hosting: limit concurrent visitors, show a custom 503 busy page, and monitor load in real time. Perfect for promos, launches, and WooCommerce sales. #WordPress #WooCommerce #WebPerformance
