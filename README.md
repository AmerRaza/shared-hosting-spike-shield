# Shared Hosting Spike Shield 🛡️
**GPL-2.0-or-later** • **100% Open Source** • **WordPress Traffic & CPU Spike Protection**

Protect WordPress sites on shared hosting from traffic spikes, resource throttling, and 508/500 crashes.

Originally developed as a **closed-source project**, **Shared Hosting Spike Shield is now open source** under the [GPL-2.0-or-later](./LICENSE) license so WordPress site owners, agencies, and developers can inspect the code, verify its performance overhead, and use it freely.

Shared Hosting Spike Shield limits concurrent visitors, monitors server CPU load, displays a customizable **503 busy page**, and provides a live traffic dashboard so your site stays stable during promos, launches, and sudden surges.

---

## ✨ Features

* **Live Traffic Dashboard (Auto-Refresh):** Monitor active visitors, total requests, blocked hits, server CPU load (when available), and peak concurrent activity in real time.
* **Concurrent Visitor Limit Protection:** Set maximum concurrent visitor thresholds and custom session timeouts.
* **Flexible Counting Modes:** Track logged-in users only, or count all visitors (including guests via lightweight cookie tracking).
* **CPU Load Threshold:** Automatically throttle incoming traffic based on the server's 1-minute load average with built-in recommended thresholds (when supported by the host).
* **Custom 503 Busy Page:** Configure the waiting room title, message, `Retry-After` seconds, optional brand logo, and automatic page refresh.
* **Protect Now Mode:** Enable busy/waiting-room mode with one click during maintenance or unexpected surges.
* **Granular Bypass Rules:** Whitelist administrators/specific user roles, trusted IP addresses, and custom User-Agents (e.g., uptime monitors or search crawlers).
* **Skip Paths:** Exclude `wp-login.php`, `wp-cron.php`, `admin-ajax.php`, payment webhooks, or custom paths (wildcards supported).
* **Built-In Stress Test Tool:** Simulate concurrent visitors directly from the dashboard to verify your 503 busy page and limits safely.
* **Troubleshooting & Diagnostics:** Generate a one-click diagnostic report (copy or email) for fast debugging.

---

## 🚀 Installation

1. **Download or clone this repository:**
   ```bash
   git clone https://github.com
   ```
2. **Upload to WordPress:**
   * Copy the plugin folder into `wp-content/plugins/shared-hosting-spike-shield/`, **or**
   * Zip the repository folder and upload it via **WordPress Admin → Plugins → Add New → Upload Plugin**.
3. **Activate:** Enable **Shared Hosting Spike Shield** in your WordPress Plugins list.
4. **Configure:** Navigate to **Settings → Spike Shield** to set your visitor and CPU limits.

---

## 🧪 Quick Test

1. Set **Count Mode** to **All visitors (including guests)**.
2. Set **Max Concurrent Visitors** to a low test value (e.g., `10`).
3. Use the built-in **Stress Test** tool to simulate active visitors.
4. Open your website in an Incognito/Private browser window—you should see your customizable **503 busy page**.
5. Click **Clear simulated visitors** in the dashboard once testing is complete.

---

## ⚠️ Important Technical Notes

* **Server Compatibility:** CPU load limiting requires PHP access to system load averages (standard on Linux shared hosting). On Windows or restricted environments, CPU displays `N/A` and CPU-based blocking is safely skipped.
* **Session Cookie:** Guest visitor tracking sets a lightweight functional cookie (`wrg_vid`) to identify active sessions.
* **Caching & CDN Behavior:** Because this plugin operates at the PHP/WordPress level, static requests served directly from a CDN or full-page disk cache (e.g., Cloudflare, LiteSpeed Cache) will bypass PHP and will not count toward PHP worker limits.
* **Scope:** Designed for graceful queue management and resource protection on shared hosting—not a replacement for a network-level DDoS mitigation service or Web Application Firewall (WAF).

---

## 📁 Project Structure

```text
shared-hosting-spike-shield.php   # Main plugin bootstrap & request guard
js/settings.js                    # Admin live dashboard & settings UI logic
css/settings.css                  # Admin interface styling
readme.txt                        # WordPress.org plugin directory readme
landing-page.html                 # Standalone product landing page
wordpress-press-kit.md            # Press & marketing copy
```

---

## 🤝 Contributing & License

Contributions, bug reports, and pull requests are welcome now that the project is open source.

Licensed under the [GNU General Public License v2.0 or later (GPL-2.0-or-later)](./LICENSE).
