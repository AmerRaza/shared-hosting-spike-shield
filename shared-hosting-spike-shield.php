<?php
/*
Plugin Name: Shared Hosting Spike Shield
Plugin URI: https://wordpress.org/plugins/shared-hosting-spike-shield/
Description: Stop WordPress overload on shared hosting during traffic spikes. Limit concurrent visitors, show a customizable 503 busy page, and monitor traffic with a live dashboard.
Version: 1.0.0
Author: Aba Saleh Team
Author URI: https://abasaleh.org
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: shared-hosting-spike-shield
Requires at least: 5.8
Requires PHP: 7.4
*/

if (!defined('ABSPATH')) {
    exit;
}

define('WRG_VERSION', '1.0.0');
define('WRG_TABLE', 'wrg_active_visitors');
define('WRG_COOKIE', 'wrg_vid');

/**
 * Activation: create/update table.
 */
function wrg_activate() {
    wrg_create_or_update_table();
    wrg_get_stats(); // initialize stats option
    if (get_option('wrg_cpu_load_threshold', null) === null || get_option('wrg_cpu_load_threshold', '') === '') {
        update_option('wrg_cpu_load_threshold', wrg_get_recommended_cpu_threshold());
    }
    if (get_option('wrg_debug_log_enabled', null) === null) {
        update_option('wrg_debug_log_enabled', 1);
    }
    wrg_log('Plugin activated', array('version' => WRG_VERSION));
}
register_activation_hook(__FILE__, 'wrg_activate');

/**
 * Create or update the visitors table.
 */
function wrg_create_or_update_table() {
    global $wpdb;
    $table_name = $wpdb->prefix . WRG_TABLE;
    $charset_collate = $wpdb->get_charset_collate();

    $sql = "CREATE TABLE $table_name (
        visitor_key varchar(64) NOT NULL,
        user_id bigint(20) unsigned NULL,
        visitor_type varchar(10) NOT NULL,
        last_activity datetime NOT NULL,
        ip_hash varchar(64) NULL,
        PRIMARY KEY  (visitor_key),
        KEY last_activity (last_activity),
        KEY visitor_type (visitor_type)
    ) $charset_collate;";

    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    dbDelta($sql);

    update_option('wrg_db_version', WRG_VERSION);
}

/**
 * Maybe upgrade schema.
 */
function wrg_maybe_upgrade() {
    if (get_option('wrg_db_version') !== WRG_VERSION) {
        wrg_create_or_update_table();
        // Migrate legacy table data if present.
        wrg_migrate_legacy_table();
    }
}
add_action('plugins_loaded', 'wrg_maybe_upgrade');

/**
 * Migrate legacy active_users table (v1.6) into new table.
 */
function wrg_migrate_legacy_table() {
    global $wpdb;
    $legacy = $wpdb->prefix . 'active_users';
    $new = $wpdb->prefix . WRG_TABLE;
    $legacy_exists = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $legacy));
    if ($legacy_exists !== $legacy) {
        return;
    }
    $rows = $wpdb->get_results("SELECT user_id, last_activity FROM $legacy");
    if (!empty($rows)) {
        foreach ($rows as $row) {
            $wpdb->replace($new, array(
                'visitor_key' => 'user_' . intval($row->user_id),
                'user_id' => intval($row->user_id),
                'visitor_type' => 'user',
                'last_activity' => $row->last_activity,
                'ip_hash' => null,
            ), array('%s', '%d', '%s', '%s', '%s'));
        }
    }
}

/**
 * Deactivation: keep data by default (no destructive drop). 
 * Legacy behavior dropped the table; we preserve it for safety.
 */
function wrg_deactivate() {
    // Intentionally no drop. Admin can clear data manually if needed.
}
register_deactivation_hook(__FILE__, 'wrg_deactivate');

/**
 * Helpers: options.
 */
function wrg_get_count_mode() {
    $mode = get_option('wrg_count_mode', 'logged_in');
    return in_array($mode, array('logged_in', 'all'), true) ? $mode : 'logged_in';
}

function wrg_get_max_users() {
    return max(1, absint(get_option('wrg_max_users', 10)));
}

function wrg_get_busy_page_url() {
    $url = get_option('wrg_busy_page_url', '/server-busy');
    return is_string($url) && $url !== '' ? $url : '/server-busy';
}

function wrg_get_session_timeout_minutes() {
    return max(1, absint(get_option('wrg_session_timeout', 5)));
}

function wrg_detect_cpu_cores() {
    // Linux /proc/cpuinfo
    if (is_readable('/proc/cpuinfo')) {
        $cpuinfo = @file_get_contents('/proc/cpuinfo');
        if (is_string($cpuinfo) && $cpuinfo !== '') {
            if (preg_match_all('/^processor\s*:/m', $cpuinfo, $m)) {
                $n = count($m[0]);
                if ($n > 0) return $n;
            }
        }
    }
    // nproc
    if (function_exists('shell_exec')) {
        $out = @shell_exec('nproc 2>/dev/null');
        if (is_string($out) && trim($out) !== '' && is_numeric(trim($out))) {
            return max(1, intval(trim($out)));
        }
    }
    // Windows env
    $env = getenv('NUMBER_OF_PROCESSORS');
    if ($env && is_numeric($env)) {
        return max(1, intval($env));
    }
    return null;
}

function wrg_get_recommended_cpu_threshold() {
    $cores = wrg_detect_cpu_cores();
    if ($cores && $cores > 0) {
        // Conservative default: ~70% of cores (1-min load average).
        $rec = max(1, round($cores * 0.7, 1));
        return $rec;
    }
    return 2.0;
}

function wrg_get_cpu_load_threshold() {
    $default = wrg_get_recommended_cpu_threshold();
    $v = get_option('wrg_cpu_load_threshold', null);
    if ($v === null || $v === '') {
        return max(0.1, floatval($default));
    }
    return max(0.1, floatval($v));
}

function wrg_get_admin_email() {
    $email = get_option('wrg_admin_email', get_option('admin_email'));
    $email = sanitize_email($email);
    return $email ? $email : get_option('admin_email');
}

function wrg_is_force_protect_enabled() {
    return (bool) get_option('wrg_force_protect', false);
}

function wrg_get_bypass_admins() {
    return (bool) get_option('wrg_bypass_admins', true);
}

function wrg_get_allowlist_ips() {
    $raw = (string) get_option('wrg_allowlist_ips', '');
    return wrg_lines_to_list($raw);
}

function wrg_get_allowlist_user_agents() {
    $raw = (string) get_option('wrg_allowlist_user_agents', '');
    return wrg_lines_to_list($raw);
}

function wrg_get_skip_paths() {
    $raw = (string) get_option('wrg_skip_paths', "/wp-login.php\n/wp-admin/admin-ajax.php\n/wp-cron.php\n/xmlrpc.php");
    return wrg_lines_to_list($raw);
}

function wrg_get_bypass_roles() {
    $roles = get_option('wrg_bypass_roles', array('administrator'));
    if (is_string($roles)) {
        $roles = wrg_lines_to_list($roles);
    }
    if (!is_array($roles)) {
        $roles = array('administrator');
    }
    $roles = array_values(array_filter(array_map('sanitize_key', $roles)));
    return $roles;
}

function wrg_get_busy_title() {
    $v = (string) get_option('wrg_busy_title', "We'll be right back");
    return $v !== '' ? $v : "We'll be right back";
}

function wrg_get_busy_message() {
    $v = (string) get_option('wrg_busy_message', "We are experiencing high traffic right now. Please try again in a few minutes.");
    return $v !== '' ? $v : "We are experiencing high traffic right now. Please try again in a few minutes.";
}

function wrg_get_busy_retry_seconds() {
    return max(10, absint(get_option('wrg_busy_retry_seconds', 60)));
}

function wrg_get_busy_logo_url() {
    return esc_url_raw((string) get_option('wrg_busy_logo_url', ''));
}

function wrg_lines_to_list($text) {
    $lines = preg_split('/\r\n|\r|\n/', (string) $text);
    $out = array();
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || strpos($line, '#') === 0) continue;
        $out[] = $line;
    }
    return $out;
}

/**
 * Troubleshooting log (capped).
 */
function wrg_log_enabled() {
    return (bool) get_option('wrg_debug_log_enabled', true);
}

function wrg_log($message, $context = array()) {
    if (!wrg_log_enabled()) {
        return;
    }
    $entry = array(
        'time' => current_time('mysql'),
        'message' => (string) $message,
        'context' => is_array($context) ? $context : array(),
    );
    $logs = get_option('wrg_debug_log', array());
    if (!is_array($logs)) {
        $logs = array();
    }
    $logs[] = $entry;
    if (count($logs) > 200) {
        $logs = array_slice($logs, -200);
    }
    update_option('wrg_debug_log', $logs, false);
}

function wrg_get_logs() {
    $logs = get_option('wrg_debug_log', array());
    return is_array($logs) ? $logs : array();
}

function wrg_clear_logs() {
    update_option('wrg_debug_log', array(), false);
}

function wrg_get_diagnostic_report() {
    global $wpdb;
    $snapshot = wrg_get_dashboard_snapshot_safe();
    $lines = array();
    $lines[] = '=== Shared Hosting Spike Shield Diagnostic Report ===';
    $lines[] = 'Generated: ' . current_time('mysql');
    $lines[] = 'Site URL: ' . home_url('/');
    $lines[] = 'WP Version: ' . get_bloginfo('version');
    $lines[] = 'PHP Version: ' . phpversion();
    $lines[] = 'Plugin Version: ' . WRG_VERSION;
    $lines[] = 'Server Software: ' . (isset($_SERVER['SERVER_SOFTWARE']) ? $_SERVER['SERVER_SOFTWARE'] : 'unknown');
    $lines[] = 'DB Table: ' . $wpdb->prefix . WRG_TABLE;
    $lines[] = '';
    $lines[] = '--- Settings ---';
    $lines[] = 'count_mode: ' . wrg_get_count_mode();
    $lines[] = 'max_users: ' . wrg_get_max_users();
    $lines[] = 'busy_page_url: ' . wrg_get_busy_page_url();
    $lines[] = 'session_timeout_minutes: ' . wrg_get_session_timeout_minutes();
    $lines[] = 'cpu_load_threshold: ' . wrg_get_cpu_load_threshold();
    $lines[] = 'admin_email: ' . wrg_get_admin_email();
    $lines[] = 'debug_log_enabled: ' . (wrg_log_enabled() ? '1' : '0');
    $lines[] = 'force_protect: ' . (wrg_is_force_protect_enabled() ? '1' : '0');
    $lines[] = 'bypass_admins: ' . (wrg_get_bypass_admins() ? '1' : '0');
    $lines[] = 'bypass_roles: ' . implode(',', wrg_get_bypass_roles());
    $lines[] = 'allowlist_ips: ' . implode(',', wrg_get_allowlist_ips());
    $lines[] = 'allowlist_user_agents: ' . implode(',', wrg_get_allowlist_user_agents());
    $lines[] = 'skip_paths: ' . implode(',', wrg_get_skip_paths());
    $lines[] = 'busy_title: ' . wrg_get_busy_title();
    $lines[] = 'busy_retry_seconds: ' . wrg_get_busy_retry_seconds();
    $lines[] = 'busy_logo_url: ' . wrg_get_busy_logo_url();
    $lines[] = '';
    $lines[] = '--- Snapshot ---';
    foreach ($snapshot as $k => $v) {
        if (is_array($v)) $v = wp_json_encode($v);
        if (is_bool($v)) $v = $v ? 'true' : 'false';
        if ($v === null) $v = 'null';
        $lines[] = $k . ': ' . $v;
    }
    $lines[] = '';
    $lines[] = '--- Recent Log (last 200) ---';
    $logs = wrg_get_logs();
    if (empty($logs)) {
        $lines[] = '(no log entries)';
    } else {
        foreach ($logs as $e) {
            $ctx = !empty($e['context']) ? ' ' . wp_json_encode($e['context']) : '';
            $lines[] = '[' . (isset($e['time']) ? $e['time'] : '') . '] ' . (isset($e['message']) ? $e['message'] : '') . $ctx;
        }
    }
    return implode("\n", $lines);
}

/**
 * Safe snapshot for diagnostics (no cleanup side effects beyond normal).
 */
function wrg_get_dashboard_snapshot_safe() {
    try {
        return wrg_get_dashboard_snapshot();
    } catch (Exception $e) {
        return array('error' => $e->getMessage());
    }
}

/**
 * Stats (requests/blocked/peak) stored in option, reset daily.
 */
function wrg_get_stats() {
    $today = wp_date('Y-m-d');
    $defaults = array(
        'date' => $today,
        'total_requests' => 0,
        'blocked_hits' => 0,
        'peak_active' => 0,
        'last_blocked_at' => null,
    );
    $stats = get_option('wrg_stats', array());
    if (!is_array($stats) || empty($stats['date']) || $stats['date'] !== $today) {
        $stats = $defaults;
        update_option('wrg_stats', $stats, false);
    } else {
        $stats = wp_parse_args($stats, $defaults);
    }
    return $stats;
}

function wrg_update_stats($delta_requests = 0, $delta_blocked = 0, $active_count = null) {
    $stats = wrg_get_stats();
    $stats['total_requests'] = max(0, intval($stats['total_requests']) + intval($delta_requests));
    $stats['blocked_hits'] = max(0, intval($stats['blocked_hits']) + intval($delta_blocked));
    if ($delta_blocked > 0) {
        $stats['last_blocked_at'] = current_time('mysql');
    }
    if ($active_count !== null) {
        $stats['peak_active'] = max(intval($stats['peak_active']), intval($active_count));
    }
    update_option('wrg_stats', $stats, false);
    return $stats;
}

function wrg_reset_stats() {
    $today = wp_date('Y-m-d');
    $stats = array(
        'date' => $today,
        'total_requests' => 0,
        'blocked_hits' => 0,
        'peak_active' => 0,
        'last_blocked_at' => null,
    );
    update_option('wrg_stats', $stats, false);
    return $stats;
}

/**
 * CPU load (1-minute). Returns float or null if unavailable.
 */
function wrg_get_cpu_load() {
    if (function_exists('sys_getloadavg')) {
        $load = @sys_getloadavg();
        if (is_array($load) && isset($load[0]) && is_numeric($load[0])) {
            return floatval($load[0]);
        }
    }
    // Windows fallback not reliable; return null.
    return null;
}

/**
 * Visitor key and type for current request.
 */
function wrg_get_current_visitor() {
    $mode = wrg_get_count_mode();
    $user_id = get_current_user_id();

    if ($user_id > 0) {
        return array(
            'key' => 'user_' . $user_id,
            'user_id' => $user_id,
            'type' => 'user',
        );
    }

    if ($mode !== 'all') {
        return null; // guests not counted in logged_in mode
    }

    $token = isset($_COOKIE[WRG_COOKIE]) ? sanitize_text_field(wp_unslash($_COOKIE[WRG_COOKIE])) : '';
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        $token = bin2hex(random_bytes(16));
        // Set cookie (expire in 1 day). Only if headers not sent.
        if (!headers_sent()) {
            $secure = is_ssl();
            setcookie(WRG_COOKIE, $token, array(
                'expires' => time() + DAY_IN_SECONDS,
                'path' => defined('COOKIEPATH') && COOKIEPATH ? COOKIEPATH : '/',
                'domain' => defined('COOKIE_DOMAIN') ? COOKIE_DOMAIN : '',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ));
        }
        $_COOKIE[WRG_COOKIE] = $token;
    }

    return array(
        'key' => 'guest_' . $token,
        'user_id' => null,
        'type' => 'guest',
    );
}

/**
 * Get client IP hash (for diagnostics, not primary key).
 */
function wrg_get_ip_hash() {
    $ip = '';
    foreach (array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR') as $k) {
        if (!empty($_SERVER[$k])) {
            $ip = trim(explode(',', (string) $_SERVER[$k])[0]);
            break;
        }
    }
    if ($ip === '') {
        return null;
    }
    return hash('sha256', $ip . wp_salt('auth'));
}

/**
 * Cleanup expired visitors.
 */
function wrg_cleanup_expired_visitors() {
    global $wpdb;
    $table_name = $wpdb->prefix . WRG_TABLE;
    $timeout = wrg_get_session_timeout_minutes();
    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $wpdb->query($wpdb->prepare("DELETE FROM $table_name WHERE last_activity < (NOW() - INTERVAL %d MINUTE)", $timeout));
}

/**
 * Count active visitors according to mode.
 */
function wrg_count_active_visitors($mode = null) {
    global $wpdb;
    $table_name = $wpdb->prefix . WRG_TABLE;
    $mode = $mode ? $mode : wrg_get_count_mode();
    wrg_cleanup_expired_visitors();

    if ($mode === 'logged_in') {
        $count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name WHERE visitor_type = 'user'");
    } else {
        $count = $wpdb->get_var("SELECT COUNT(*) FROM $table_name");
    }
    return intval($count);
}

/**
 * Upsert current visitor activity.
 */
function wrg_touch_current_visitor($visitor) {
    if (!$visitor || empty($visitor['key'])) {
        return;
    }
    global $wpdb;
    $table_name = $wpdb->prefix . WRG_TABLE;
    $now = current_time('mysql');
    $wpdb->replace($table_name, array(
        'visitor_key' => $visitor['key'],
        'user_id' => $visitor['user_id'] ? intval($visitor['user_id']) : null,
        'visitor_type' => $visitor['type'],
        'last_activity' => $now,
        'ip_hash' => wrg_get_ip_hash(),
    ), array('%s', '%d', '%s', '%s', '%s'));
}

function wrg_client_ip() {
    foreach (array('HTTP_CF_CONNECTING_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR') as $k) {
        if (!empty($_SERVER[$k])) {
            return trim(explode(',', (string) $_SERVER[$k])[0]);
        }
    }
    return '';
}

function wrg_path_matches_patterns($path, $patterns) {
    $path = '/' . ltrim((string) $path, '/');
    foreach ((array) $patterns as $pattern) {
        $pattern = trim((string) $pattern);
        if ($pattern === '') continue;
        // If pattern looks like full URL, compare path part.
        if (preg_match('#^https?://#i', $pattern)) {
            $pattern = (string) wp_parse_url($pattern, PHP_URL_PATH);
        }
        $pattern = '/' . ltrim($pattern, '/');
        $quoted = preg_quote($pattern, '#');
        $quoted = str_replace('\*', '.*', $quoted);
        if (preg_match('#^' . $quoted . '$#i', $path)) {
            return true;
        }
    }
    return false;
}

function wrg_is_path_skipped() {
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/';
    $path = (string) wp_parse_url($uri, PHP_URL_PATH);
    if ($path === '') $path = '/';
    $patterns = wrg_get_skip_paths();
    return wrg_path_matches_patterns($path, $patterns);
}

function wrg_is_ip_allowlisted() {
    $ip = wrg_client_ip();
    if ($ip === '') return false;
    $list = wrg_get_allowlist_ips();
    return in_array($ip, $list, true);
}

function wrg_is_user_agent_allowlisted() {
    $ua = isset($_SERVER['HTTP_USER_AGENT']) ? (string) $_SERVER['HTTP_USER_AGENT'] : '';
    if ($ua === '') return false;
    foreach (wrg_get_allowlist_user_agents() as $needle) {
        if ($needle !== '' && stripos($ua, $needle) !== false) {
            return true;
        }
    }
    return false;
}

function wrg_is_current_user_bypassed() {
    if (is_user_logged_in()) {
        if (wrg_get_bypass_admins() && current_user_can('manage_options')) {
            return true;
        }
        $user = wp_get_current_user();
        $bypass_roles = wrg_get_bypass_roles();
        if (!empty($user->roles) && !empty($bypass_roles)) {
            foreach ((array) $user->roles as $role) {
                if (in_array($role, $bypass_roles, true)) return true;
            }
        }
    }
    if (wrg_is_ip_allowlisted()) return true;
    if (wrg_is_user_agent_allowlisted()) return true;
    return false;
}

/**
 * Whether request should be tracked/enforced.
 */
function wrg_should_track_request() {
    if (defined('DOING_CRON') && DOING_CRON) return false;
    if (defined('XMLRPC_REQUEST') && XMLRPC_REQUEST) return false;
    if (defined('REST_REQUEST') && REST_REQUEST) return false;
    if (wp_doing_ajax()) return false;
    if (is_admin()) return false;
    $uri = isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '';
    // Skip static-like requests as best effort.
    if (preg_match('/\.(css|js|png|jpe?g|gif|svg|ico|webp|woff2?|ttf|map|xml|txt)(\?|$)/i', $uri)) {
        return false;
    }
    // Skip configured paths (login, webhooks, health checks, etc.)
    if (wrg_is_path_skipped()) {
        return false;
    }
    return true;
}

/**
 * Check if current URL is the busy page (avoid redirect loop).
 */
function wrg_is_busy_page_request() {
    $busy = wrg_get_busy_page_url();
    $busy_path = wp_parse_url($busy, PHP_URL_PATH);
    if (!$busy_path) {
        $busy_path = $busy;
    }
    $busy_path = '/' . ltrim((string) $busy_path, '/');
    $req_path = wp_parse_url(isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '/', PHP_URL_PATH);
    $req_path = '/' . ltrim((string) $req_path, '/');
    return rtrim($req_path, '/') === rtrim($busy_path, '/');
}

/**
 * Render built-in busy/block page.
 */
function wrg_render_busy_page($reason = '') {
    $retry = wrg_get_busy_retry_seconds();
    if (!headers_sent()) {
        status_header(503);
        nocache_headers();
        header('Content-Type: text/html; charset=utf-8');
        header('Retry-After: ' . $retry);
    }
    $site = get_bloginfo('name');
    $title = wrg_get_busy_title();
    $message = wrg_get_busy_message();
    $logo = wrg_get_busy_logo_url();
    $home = home_url('/');
    ?>
    <!doctype html>
    <html lang="en">
    <head>
        <meta charset="utf-8" />
        <meta name="viewport" content="width=device-width, initial-scale=1" />
        <meta name="robots" content="noindex,nofollow" />
        <title><?php echo esc_html($site ? $site . ' - ' . $title : $title); ?></title>
        <style>
            body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;background:#f6f7f7;color:#1d2327;display:flex;min-height:100vh;align-items:center;justify-content:center;padding:24px}
            .card{max-width:680px;width:100%;background:#fff;border:1px solid #dcdcde;border-radius:10px;padding:32px;box-shadow:0 4px 18px rgba(0,0,0,.06);text-align:left}
            .logo{margin-bottom:16px}.logo img{max-height:56px;max-width:220px;height:auto;width:auto}
            h1{margin:0 0 12px;font-size:30px;line-height:1.2}
            p{margin:0 0 12px;line-height:1.7;color:#50575e}
            .badge{display:inline-block;background:#fcf0f1;color:#8a2424;border:1px solid #f0c7c7;border-radius:999px;padding:4px 10px;font-size:12px;font-weight:600;margin-bottom:14px}
            .actions{margin-top:20px;display:flex;gap:10px;flex-wrap:wrap;align-items:center}
            .btn{display:inline-block;background:#2271b1;color:#fff;text-decoration:none;padding:10px 16px;border-radius:6px;font-weight:600}
            .btn:hover{background:#135e96}
            .muted{color:#787c82;font-size:13px}
            small{display:block;margin-top:18px;color:#787c82}
        </style>
    </head>
    <body>
        <div class="card">
            <?php if ($logo) : ?><div class="logo"><img src="<?php echo esc_url($logo); ?>" alt="<?php echo esc_attr($site); ?>" /></div><?php endif; ?>
            <div class="badge">503 &bull; Temporarily Busy</div>
            <h1><?php echo esc_html($title); ?></h1>
            <p><?php echo esc_html($message); ?></p>
            <p class="muted">Please retry in about <?php echo esc_html($retry); ?> seconds.</p>
            <div class="actions">
                <a class="btn" href="<?php echo esc_url($home); ?>">Try again</a>
                <span class="muted">Auto-refresh recommended.</span>
            </div>
            <small><?php echo esc_html($site); ?> &middot; Protected by Shared Hosting Spike Shield</small>
        </div>
        <script>setTimeout(function(){ window.location.reload(); }, <?php echo (int) ($retry * 1000); ?>);</script>
    </body>
    </html>
    <?php
    exit;
}

/**
 * Show built-in busy page when wrg_busy=1 (or busy path) is requested.
 */
function wrg_maybe_render_busy_page() {
    $is_busy_flag = isset($_GET['wrg_busy']) && (string) $_GET['wrg_busy'] === '1';
    $is_busy_path = wrg_is_busy_page_request();

    if ($is_busy_flag || $is_busy_path) {
        wrg_log('Busy page shown', array(
            'uri' => isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '',
            'by_flag' => $is_busy_flag,
            'by_path' => $is_busy_path,
            'ip_hash' => wrg_get_ip_hash(),
        ));
        wrg_render_busy_page();
    }
}
add_action('template_redirect', 'wrg_maybe_render_busy_page', 0);

/**
 * Main tracking + enforcement.
 */
function wrg_track_and_enforce() {
    if (is_admin()) {
        return;
    }
    if (!wrg_should_track_request()) {
        return;
    }
    if (wrg_is_busy_page_request() || (isset($_GET['wrg_busy']) && (string) $_GET['wrg_busy'] === '1')) {
        return;
    }

    // Make sure table exists (cheap check via option).
    if (get_option('wrg_db_version') !== WRG_VERSION) {
        wrg_log('Skipped enforcement: DB version mismatch', array('db_version' => get_option('wrg_db_version')));
        return;
    }

    wrg_cleanup_expired_visitors();

    $visitor = wrg_get_current_visitor();
    $mode = wrg_get_count_mode();
    $max = wrg_get_max_users();
    $cpu_threshold = wrg_get_cpu_load_threshold();
    $cpu_load = wrg_get_cpu_load();
    $is_bypassed = wrg_is_current_user_bypassed();
    $force_protect = wrg_is_force_protect_enabled();

    // Count request (front-end page view we decided to track).
    wrg_update_stats(1, 0, null);

    // Determine current active count including this visitor.
    $active_before = wrg_count_active_visitors($mode);
    $is_already_active = false;
    if ($visitor) {
        global $wpdb;
        $table_name = $wpdb->prefix . WRG_TABLE;
        $exists = $wpdb->get_var($wpdb->prepare("SELECT visitor_key FROM $table_name WHERE visitor_key = %s", $visitor['key']));
        $is_already_active = !empty($exists);
    }

    $projected_active = $active_before + ($visitor && !$is_already_active ? 1 : 0);

    $over_user_limit = $projected_active > $max;
    $over_cpu_limit = ($cpu_load !== null) && ($cpu_load > $cpu_threshold);
    $should_block = ($over_user_limit || $over_cpu_limit || $force_protect);

    // Log decision when relevant.
    if ($should_block) {
        wrg_log('Protection check: BLOCK condition', array(
            'reason_force_protect' => $force_protect,
            'over_user_limit' => $over_user_limit,
            'over_cpu_limit' => $over_cpu_limit,
            'mode' => $mode,
            'active_before' => $active_before,
            'projected_active' => $projected_active,
            'max' => $max,
            'cpu_load' => $cpu_load,
            'cpu_threshold' => $cpu_threshold,
            'is_bypassed' => $is_bypassed,
            'visitor_type' => $visitor ? $visitor['type'] : 'none',
            'uri' => isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '',
        ));
    }

    if ($should_block && !$is_bypassed) {
        wrg_update_stats(0, 1, $active_before);
        if ($over_user_limit || $over_cpu_limit) {
            wrg_maybe_send_alert_email($active_before, $cpu_load, $over_user_limit, $over_cpu_limit);
        }

        $busy_url = wrg_get_busy_page_url();
        if (strpos($busy_url, 'http://') !== 0 && strpos($busy_url, 'https://') !== 0) {
            $busy_url = home_url($busy_url);
        }
        $busy_url = add_query_arg('wrg_busy', '1', $busy_url);
        wrg_log('Redirecting to busy page', array('busy_url' => $busy_url, 'force_protect' => $force_protect));
        wp_safe_redirect($busy_url, 307);
        exit;
    }

    if ($should_block && $is_bypassed) {
        wrg_log('Bypass allowed during protection', array('uri' => isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : ''));
    }

    // Not blocked: record activity.
    if ($visitor) {
        wrg_touch_current_visitor($visitor);
        $active_after = wrg_count_active_visitors($mode);
        wrg_update_stats(0, 0, $active_after);
    } else {
        // Visitor not tracked (e.g. guest in logged_in mode). Still update peak with current.
        wrg_update_stats(0, 0, $active_before);
        if ($mode === 'logged_in' && !is_user_logged_in()) {
            $last = intval(get_option('wrg_last_guest_skip_log', 0));
            if ((time() - $last) > 60) {
                wrg_log('Guest request not counted (count mode is logged_in)', array(
                    'uri' => isset($_SERVER['REQUEST_URI']) ? (string) $_SERVER['REQUEST_URI'] : '',
                ));
                update_option('wrg_last_guest_skip_log', time(), false);
            }
        }
    }
}
add_action('init', 'wrg_track_and_enforce', 1);

/**
 * Rate-limited alert email.
 */
function wrg_maybe_send_alert_email($active, $cpu_load, $over_user_limit, $over_cpu_limit) {
    $last = intval(get_option('wrg_last_alert_at', 0));
    if ($last && (time() - $last) < 15 * MINUTE_IN_SECONDS) {
        return;
    }
    $to = wrg_get_admin_email();
    if (!$to) {
        return;
    }
    $subject = '[' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . '] Shared Hosting Spike Shield: high load';
    $reasons = array();
    if ($over_user_limit) $reasons[] = 'active visitors over limit (' . intval($active) . ' / ' . wrg_get_max_users() . ')';
    if ($over_cpu_limit) $reasons[] = 'CPU load over threshold (' . ($cpu_load !== null ? $cpu_load : 'N/A') . ' / ' . wrg_get_cpu_load_threshold() . ')';
    $body = "Spike Shield detected high load.\n\n";
    $body .= "Reasons: " . implode('; ', $reasons) . "\n";
    $body .= "Time: " . current_time('mysql') . "\n";
    $body .= "URL: " . home_url('/') . "\n";
    wp_mail($to, $subject, $body);
    update_option('wrg_last_alert_at', time(), false);
}

/**
 * Admin: enqueue scripts/styles on settings page.
 */
function wrg_enqueue_scripts($hook) {
    if ($hook !== 'settings_page_wrg-settings') {
        return;
    }
    wp_enqueue_script('wrg-settings-script', plugin_dir_url(__FILE__) . 'js/settings.js', array('jquery'), WRG_VERSION, true);
    wp_localize_script('wrg-settings-script', 'wrgAjax', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('wrg_admin_nonce'),
        'refreshInterval' => 5000,
    ));
    wp_enqueue_style('wrg-settings-style', plugin_dir_url(__FILE__) . 'css/settings.css', array(), WRG_VERSION);
}
add_action('admin_enqueue_scripts', 'wrg_enqueue_scripts');

/**
 * Admin menu.
 */
function wrg_register_settings_page() {
    add_options_page(
        'Shared Hosting Spike Shield Settings',
        'Spike Shield',
        'manage_options',
        'wrg-settings',
        'wrg_settings_page'
    );
}
add_action('admin_menu', 'wrg_register_settings_page');

/**
 * Settings registration.
 */
function wrg_settings_init() {
    register_setting('wrg_settings_group', 'wrg_max_users', array(
        'type' => 'integer',
        'sanitize_callback' => 'absint',
        'default' => 10,
    ));
    register_setting('wrg_settings_group', 'wrg_busy_page_url', array(
        'type' => 'string',
        'sanitize_callback' => 'esc_url_raw',
        'default' => '/server-busy',
    ));
    register_setting('wrg_settings_group', 'wrg_session_timeout', array(
        'type' => 'integer',
        'sanitize_callback' => 'absint',
        'default' => 5,
    ));
    register_setting('wrg_settings_group', 'wrg_cpu_load_threshold', array(
        'type' => 'number',
        'sanitize_callback' => 'wrg_sanitize_float',
        'default' => 2.0,
    ));
    register_setting('wrg_settings_group', 'wrg_admin_email', array(
        'type' => 'string',
        'sanitize_callback' => 'sanitize_email',
        'default' => get_option('admin_email'),
    ));
    register_setting('wrg_settings_group', 'wrg_count_mode', array(
        'type' => 'string',
        'sanitize_callback' => 'wrg_sanitize_count_mode',
        'default' => 'logged_in',
    ));
    register_setting('wrg_settings_group', 'wrg_debug_log_enabled', array(
        'type' => 'boolean',
        'sanitize_callback' => 'wrg_sanitize_bool',
        'default' => true,
    ));
    register_setting('wrg_settings_group', 'wrg_force_protect', array(
        'type' => 'boolean',
        'sanitize_callback' => 'wrg_sanitize_bool',
        'default' => false,
    ));
    register_setting('wrg_settings_group', 'wrg_bypass_admins', array(
        'type' => 'boolean',
        'sanitize_callback' => 'wrg_sanitize_bool',
        'default' => true,
    ));
    register_setting('wrg_settings_group', 'wrg_bypass_roles', array(
        'type' => 'array',
        'sanitize_callback' => 'wrg_sanitize_roles',
        'default' => array('administrator'),
    ));
    register_setting('wrg_settings_group', 'wrg_allowlist_ips', array(
        'type' => 'string',
        'sanitize_callback' => 'wrg_sanitize_lines',
        'default' => '',
    ));
    register_setting('wrg_settings_group', 'wrg_allowlist_user_agents', array(
        'type' => 'string',
        'sanitize_callback' => 'wrg_sanitize_lines',
        'default' => '',
    ));
    register_setting('wrg_settings_group', 'wrg_skip_paths', array(
        'type' => 'string',
        'sanitize_callback' => 'wrg_sanitize_lines',
        'default' => "/wp-login.php\n/wp-admin/admin-ajax.php\n/wp-cron.php\n/xmlrpc.php",
    ));
    register_setting('wrg_settings_group', 'wrg_busy_title', array(
        'type' => 'string',
        'sanitize_callback' => 'sanitize_text_field',
        'default' => "We'll be right back",
    ));
    register_setting('wrg_settings_group', 'wrg_busy_message', array(
        'type' => 'string',
        'sanitize_callback' => 'sanitize_textarea_field',
        'default' => "We are experiencing high traffic right now. Please try again in a few minutes.",
    ));
    register_setting('wrg_settings_group', 'wrg_busy_retry_seconds', array(
        'type' => 'integer',
        'sanitize_callback' => 'absint',
        'default' => 60,
    ));
    register_setting('wrg_settings_group', 'wrg_busy_logo_url', array(
        'type' => 'string',
        'sanitize_callback' => 'esc_url_raw',
        'default' => '',
    ));

    // Settings sections (rendered inside the options form).
    add_settings_section('wrg_settings_section', 'Traffic Management Settings', 'wrg_settings_section_callback', 'wrg_settings');
    add_settings_section('wrg_busy_page_section', 'Busy / Block Page', 'wrg_busy_page_section_callback', 'wrg_settings');
    add_settings_section('wrg_access_section', 'Access Bypass & Allowlist', 'wrg_access_section_callback', 'wrg_settings');
    add_settings_section('wrg_skip_section', 'Skip Paths / Whitelist', 'wrg_skip_section_callback', 'wrg_settings');

    add_settings_field('wrg_count_mode', 'Count Mode', 'wrg_count_mode_callback', 'wrg_settings', 'wrg_settings_section');
    add_settings_field('wrg_max_users', 'Maximum Concurrent Visitors', 'wrg_max_users_callback', 'wrg_settings', 'wrg_settings_section');
    add_settings_field('wrg_busy_page_url', 'Server Busy Page URL', 'wrg_busy_page_url_callback', 'wrg_settings', 'wrg_settings_section');
    add_settings_field('wrg_session_timeout', 'Session Timeout (Minutes)', 'wrg_session_timeout_callback', 'wrg_settings', 'wrg_settings_section');
    add_settings_field('wrg_cpu_load_threshold', 'CPU Load Threshold (1-min)', 'wrg_cpu_load_threshold_callback', 'wrg_settings', 'wrg_settings_section');
    add_settings_field('wrg_admin_email', 'Admin Alert Email', 'wrg_admin_email_callback', 'wrg_settings', 'wrg_settings_section');
    add_settings_field('wrg_debug_log_enabled', 'Troubleshooting Log', 'wrg_debug_log_enabled_callback', 'wrg_settings', 'wrg_settings_section');
    add_settings_field('wrg_force_protect', 'Protect Now (Manual)', 'wrg_force_protect_callback', 'wrg_settings', 'wrg_settings_section');

    add_settings_field('wrg_busy_title', 'Busy Page Title', 'wrg_busy_title_callback', 'wrg_settings', 'wrg_busy_page_section');
    add_settings_field('wrg_busy_message', 'Busy Page Message', 'wrg_busy_message_callback', 'wrg_settings', 'wrg_busy_page_section');
    add_settings_field('wrg_busy_retry_seconds', 'Retry-After (Seconds)', 'wrg_busy_retry_seconds_callback', 'wrg_settings', 'wrg_busy_page_section');
    add_settings_field('wrg_busy_logo_url', 'Logo URL (optional)', 'wrg_busy_logo_url_callback', 'wrg_settings', 'wrg_busy_page_section');
    add_settings_field('wrg_create_busy_page', 'Busy Page Helper', 'wrg_create_busy_page_callback', 'wrg_settings', 'wrg_busy_page_section');

    add_settings_field('wrg_bypass_admins', 'Bypass Administrators', 'wrg_bypass_admins_callback', 'wrg_settings', 'wrg_access_section');
    add_settings_field('wrg_bypass_roles', 'Bypass Roles', 'wrg_bypass_roles_callback', 'wrg_settings', 'wrg_access_section');
    add_settings_field('wrg_allowlist_ips', 'Allowlist IPs', 'wrg_allowlist_ips_callback', 'wrg_settings', 'wrg_access_section');
    add_settings_field('wrg_allowlist_user_agents', 'Allowlist User Agents', 'wrg_allowlist_user_agents_callback', 'wrg_settings', 'wrg_access_section');

    add_settings_field('wrg_skip_paths', 'Skip Paths', 'wrg_skip_paths_callback', 'wrg_settings', 'wrg_skip_section');
}
add_action('admin_init', 'wrg_settings_init');

function wrg_sanitize_float($value) {
    $v = floatval($value);
    return $v > 0 ? $v : 2.0;
}

function wrg_sanitize_count_mode($value) {
    return in_array($value, array('logged_in', 'all'), true) ? $value : 'logged_in';
}

function wrg_sanitize_bool($value) {
    return !empty($value) ? 1 : 0;
}

function wrg_sanitize_lines($value) {
    $lines = wrg_lines_to_list((string) $value);
    return implode("\n", $lines);
}

function wrg_sanitize_roles($value) {
    if (is_string($value)) {
        $value = wrg_lines_to_list($value);
    }
    if (!is_array($value)) {
        return array();
    }
    $roles = array();
    foreach ($value as $role) {
        $role = sanitize_key($role);
        if ($role !== '') $roles[] = $role;
    }
    return array_values(array_unique($roles));
}

/**
 * Dashboard section (live).
 */
function wrg_dashboard_section_callback() {
    $stats = wrg_get_dashboard_snapshot();
    ?>
    <div class="wrg-settings-section wrg-dashboard" id="wrg-dashboard"
         data-refresh-interval="5000">
        <div class="wrg-dashboard-header">
            <p class="description">Live traffic overview. Updates automatically every 5 seconds.</p>
            <div class="wrg-dashboard-actions">
                <button type="button" class="button button-secondary" id="wrg-refresh-dashboard">Refresh now</button>
                <button type="button" class="button" id="wrg-reset-stats">Reset today's stats</button>
                <button type="button" class="button <?php echo $stats['force_protect'] ? 'button-primary' : ''; ?>" id="wrg-toggle-protect" data-enabled="<?php echo $stats['force_protect'] ? '1' : '0'; ?>">
                    <?php echo $stats['force_protect'] ? 'Protect Now: ON' : 'Protect Now: OFF'; ?>
                </button>
                <span id="wrg-dashboard-status" class="wrg-status"></span>
            </div>
        </div>

        <div class="wrg-cards" id="wrg-dashboard-cards">
            <?php echo wrg_render_dashboard_cards($stats); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>

        <div class="wrg-dashboard-meta" id="wrg-dashboard-meta">
            <?php echo wrg_render_dashboard_meta($stats); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped ?>
        </div>
    </div>
    <?php
}

function wrg_get_dashboard_snapshot() {
    $stats = wrg_get_stats();
    $mode = wrg_get_count_mode();
    $active = wrg_count_active_visitors($mode);
    $max = wrg_get_max_users();
    $cpu = wrg_get_cpu_load();
    $cpu_threshold = wrg_get_cpu_load_threshold();
    $over_limit = $active >= $max || ($cpu !== null && $cpu > $cpu_threshold);

    // Keep peak in sync.
    if ($active > intval($stats['peak_active'])) {
        $stats = wrg_update_stats(0, 0, $active);
    }

    $force = wrg_is_force_protect_enabled();
    return array(
        'active_visitors' => $active,
        'max_visitors' => $max,
        'count_mode' => $mode,
        'count_mode_label' => $mode === 'all' ? 'All visitors (guests included)' : 'Logged-in users only',
        'total_requests' => intval($stats['total_requests']),
        'blocked_hits' => intval($stats['blocked_hits']),
        'peak_active' => intval($stats['peak_active']),
        'cpu_load' => $cpu,
        'cpu_load_display' => $cpu === null ? 'N/A' : number_format_i18n($cpu, 2),
        'cpu_threshold' => $cpu_threshold,
        'over_limit' => $over_limit,
        'force_protect' => $force,
        'force_protect_label' => $force ? 'ON (busy page forced)' : 'OFF',
        'last_blocked_at' => !empty($stats['last_blocked_at']) ? $stats['last_blocked_at'] : '—',
        'session_timeout' => wrg_get_session_timeout_minutes(),
        'server_time' => current_time('mysql'),
    );
}

function wrg_render_dashboard_cards($s) {
    $cpu_class = '';
    if ($s['cpu_load'] === null) {
        $cpu_class = 'is-muted';
    } elseif ($s['cpu_load'] > $s['cpu_threshold']) {
        $cpu_class = 'is-danger';
    } else {
        $cpu_class = 'is-ok';
    }
    $active_class = $s['active_visitors'] >= $s['max_visitors'] ? 'is-danger' : 'is-ok';

    ob_start();
    ?>
    <div class="wrg-card <?php echo esc_attr($active_class); ?>">
        <div class="wrg-card-label">Active now</div>
        <div class="wrg-card-value" data-field="active_visitors"><?php echo esc_html($s['active_visitors']); ?></div>
        <div class="wrg-card-sub">of <?php echo esc_html($s['max_visitors']); ?> max</div>
    </div>
    <div class="wrg-card">
        <div class="wrg-card-label">Requests today</div>
        <div class="wrg-card-value" data-field="total_requests"><?php echo esc_html($s['total_requests']); ?></div>
        <div class="wrg-card-sub">front-end page views</div>
    </div>
    <div class="wrg-card <?php echo $s['blocked_hits'] > 0 ? 'is-warn' : ''; ?>">
        <div class="wrg-card-label">Blocked hits today</div>
        <div class="wrg-card-value" data-field="blocked_hits"><?php echo esc_html($s['blocked_hits']); ?></div>
        <div class="wrg-card-sub">redirected to busy page</div>
    </div>
    <div class="wrg-card <?php echo esc_attr($cpu_class); ?>">
        <div class="wrg-card-label">CPU load (1 min)</div>
        <div class="wrg-card-value" data-field="cpu_load_display"><?php echo esc_html($s['cpu_load_display']); ?></div>
        <div class="wrg-card-sub">threshold <?php echo esc_html(number_format_i18n($s['cpu_threshold'], 2)); ?></div>
    </div>
    <div class="wrg-card">
        <div class="wrg-card-label">Peak active today</div>
        <div class="wrg-card-value" data-field="peak_active"><?php echo esc_html($s['peak_active']); ?></div>
        <div class="wrg-card-sub">concurrent visitors</div>
    </div>
    <?php
    return ob_get_clean();
}

function wrg_render_dashboard_meta($s) {
    ob_start();
    ?>
    <p><strong>Counting mode:</strong> <span data-field="count_mode_label"><?php echo esc_html($s['count_mode_label']); ?></span></p>
    <p><strong>Protect Now:</strong> <span data-field="force_protect_label"><?php echo esc_html($s['force_protect_label']); ?></span></p>
    <p><strong>Session timeout:</strong> <span data-field="session_timeout"><?php echo esc_html($s['session_timeout']); ?></span> minute(s)</p>
    <p><strong>Last blocked:</strong> <span data-field="last_blocked_at"><?php echo esc_html($s['last_blocked_at']); ?></span></p>
    <p><strong>Server time:</strong> <span data-field="server_time"><?php echo esc_html($s['server_time']); ?></span></p>
    <p class="description">Notes: "All visitors" counts guests using a cookie token (<code><?php echo esc_html(WRG_COOKIE); ?></code>). CPU load is shown when available on the server (Linux <code>sys_getloadavg</code>).</p>
    <?php
    return ob_get_clean();
}

/**
 * Settings section callbacks.
 */
function wrg_hosting_section_callback() {
    echo '<div class="wrg-settings-section">';
    $memory_limit = ini_get('memory_limit');
    $opcache_enabled = ini_get('opcache.enable') ? 'Enabled' : 'Disabled';
    $max_execution_time = ini_get('max_execution_time');
    $php_version = phpversion();
    $is_woocommerce_active = class_exists('WooCommerce');
    $plugin_count = count((array) get_option('active_plugins', array()));

    $memory_suggestion = intval($memory_limit) < ($is_woocommerce_active ? 256 : 128) ?
        "Increase to " . ($is_woocommerce_active ? "256M" : "128M") . " in php.ini or contact your host." :
        "Looks good!";
    $opcache_suggestion = $opcache_enabled === 'Disabled' ?
        "Enable OPcache in php.ini for better performance." :
        "Looks good!";
    $execution_suggestion = intval($max_execution_time) < 60 ?
        "Increase to 60 seconds in php.ini." :
        "Looks good!";
    $php_version_suggestion = version_compare($php_version, '7.4', '<') ?
        "Upgrade to PHP 7.4+ for security and speed." :
        "Looks good!";
    $plugin_suggestion = $plugin_count > 20 ?
        "Optimize by deactivating unnecessary plugins." :
        "Looks good!";

    echo "<p><strong>PHP Memory Limit:</strong> " . esc_html($memory_limit) . "<br>" . esc_html($memory_suggestion) . "</p>";
    echo "<p><strong>OPcache:</strong> " . esc_html($opcache_enabled) . "<br>" . esc_html($opcache_suggestion) . "</p>";
    echo "<p><strong>Max Execution Time:</strong> " . esc_html($max_execution_time) . " seconds<br>" . esc_html($execution_suggestion) . "</p>";
    echo "<p><strong>PHP Version:</strong> " . esc_html($php_version) . "<br>" . esc_html($php_version_suggestion) . "</p>";
    echo "<p><strong>WooCommerce:</strong> " . ($is_woocommerce_active ? "Active" : "Not Active") . "<br>" .
         esc_html($is_woocommerce_active ? "Consider higher memory limit (256M) for WooCommerce." : "No additional settings needed.") . "</p>";
    echo "<p><strong>Active Plugins:</strong> " . esc_html($plugin_count) . "<br>" . esc_html($plugin_suggestion) . "</p>";
    echo '</div>';
}

function wrg_settings_section_callback() {
    echo '<div class="wrg-settings-section">';
    echo "<p>Configure how Spike Shield counts visitors and when to show the busy page.</p>";
    echo '</div>';
}

function wrg_stress_test_section_callback() {
    ?>
    <div class="wrg-settings-section">
        <p class="description">These tools insert/remove simulated visitors in the tracking table to help test limits and the dashboard. They do <strong>not</strong> generate real front-end traffic.</p>
        <div id="simulate-users-message" style="display:none;"></div>
        <form id="simulate-users-form" method="post">
            <label for="simulate_users_count"><strong>Visitors to simulate:</strong></label>
            <input type="number" name="simulate_users_count" id="simulate_users_count" min="1" value="10" />
            <input type="submit" name="simulate_users" id="simulate-users-button" value="Run Stress Test" class="button button-primary" />
        </form>
        <div id="clear-simulated-users-message" style="display:none;"></div>
        <form id="clear-simulated-users-form" method="post">
            <input type="submit" name="clear_simulated_users" id="clear-simulated-users-button" value="Clear Simulated Visitors" class="button button-secondary" />
        </form>
    </div>
    <?php
}

function wrg_performance_section_callback() {
    echo '<div class="wrg-settings-section">';
    echo "<p>Analyze plugin database query usage (experimental). Requires <code>SAVEQUERIES</code> to be enabled in <code>wp-config.php</code> for accurate timing.</p>";
    if (isset($_GET['wrg_profile']) && current_user_can('manage_options')) {
        wrg_display_performance_insights();
    } else {
        $profile_url = add_query_arg(array('page' => 'wrg-settings', 'wrg_profile' => '1'), admin_url('options-general.php'));
        $run_url = add_query_arg('wrg_profile', '1', home_url('/'));
        echo '<p><a class="button button-primary" href="' . esc_url($run_url) . '" target="_blank" rel="noopener">Run Performance Test (opens homepage)</a> ';
        echo '<a class="button" href="' . esc_url($profile_url) . '">View Saved Results</a></p>';
        echo '<p class="description">Run the test, then come back and click "View Saved Results".</p>';
    }
    echo '</div>';
}

/**
 * Field callbacks.
 */
function wrg_count_mode_callback() {
    $mode = wrg_get_count_mode();
    ?>
    <label>
        <input type="radio" name="wrg_count_mode" value="logged_in" <?php checked($mode, 'logged_in'); ?> />
        Logged-in users only
    </label><br />
    <label>
        <input type="radio" name="wrg_count_mode" value="all" <?php checked($mode, 'all'); ?> />
        All visitors (including guests, cookie-based)
    </label>
    <p class="description">Choose who counts toward the concurrent limit. "All visitors" uses a cookie (<code><?php echo esc_html(WRG_COOKIE); ?></code>) to identify guest sessions.</p>
    <?php
}

function wrg_max_users_callback() {
    $max_users = wrg_get_max_users();
    echo '<input type="number" name="wrg_max_users" value="' . esc_attr($max_users) . '" min="1" />';
    echo '<p class="description">Maximum number of concurrent active visitors allowed before redirecting to the busy page.</p>';
}

function wrg_busy_page_url_callback() {
    $busy_page_url = wrg_get_busy_page_url();
    echo '<input type="text" name="wrg_busy_page_url" value="' . esc_attr($busy_page_url) . '" size="50" />';
    echo '<p class="description">URL of the server-busy page (e.g., <code>/server-busy</code>). Visitors over the limit are redirected here.</p>';
}

function wrg_session_timeout_callback() {
    $session_timeout = wrg_get_session_timeout_minutes();
    echo '<input type="number" name="wrg_session_timeout" value="' . esc_attr($session_timeout) . '" min="1" />';
    echo '<p class="description">How long a visitor is considered "active" after their last page view (minutes).</p>';
}

function wrg_cpu_load_threshold_callback() {
    $cpu_load_threshold = wrg_get_cpu_load_threshold();
    $recommended = wrg_get_recommended_cpu_threshold();
    $cores = wrg_detect_cpu_cores();
    $cores_text = $cores ? ($cores . ' CPU core' . ($cores > 1 ? 's' : '') . ' detected') : 'CPU cores not detected';
    echo '<input type="number" step="0.1" name="wrg_cpu_load_threshold" value="' . esc_attr($cpu_load_threshold) . '" min="0.1" />';
    echo '<p class="description">1-minute CPU load average threshold. Recommended for this server: <strong>' . esc_html(number_format_i18n($recommended, 1)) . '</strong> (' . esc_html($cores_text) . '). ';
    echo 'If exceeded (and load is detectable), visitors are redirected to the busy page. On servers without <code>sys_getloadavg</code>, CPU-based limiting is skipped.</p>';
}

function wrg_busy_page_section_callback() {
    echo '<div class="wrg-settings-section"><p>Customize the block page shown when a visitor is limited or when “Protect Now” is enabled. The plugin serves this built-in page automatically for the busy URL / <code>?wrg_busy=1</code>.</p></div>';
}

function wrg_access_section_callback() {
    echo '<div class="wrg-settings-section"><p>Control who is never blocked (admins, specific roles, IPs, or user agents).</p></div>';
}

function wrg_skip_section_callback() {
    echo '<div class="wrg-settings-section"><p>Paths that should be ignored by tracking/enforcement (one per line). Supports simple <code>*</code> wildcard.</p></div>';
}

function wrg_force_protect_callback() {
    $enabled = wrg_is_force_protect_enabled();
    echo '<label><input type="checkbox" name="wrg_force_protect" value="1" ' . checked($enabled, true, false) . ' /> Enable “Protect Now” (force busy page for non-bypassed visitors)</label>';
    echo '<p class="description">Use this during maintenance or spikes. Bypassed admins/allowlisted users can still access the site.</p>';
}

function wrg_busy_title_callback() {
    echo '<input type="text" name="wrg_busy_title" value="' . esc_attr(wrg_get_busy_title()) . '" size="60" />';
}

function wrg_busy_message_callback() {
    echo '<textarea name="wrg_busy_message" rows="3" cols="60">' . esc_textarea(wrg_get_busy_message()) . '</textarea>';
}

function wrg_busy_retry_seconds_callback() {
    echo '<input type="number" name="wrg_busy_retry_seconds" value="' . esc_attr(wrg_get_busy_retry_seconds()) . '" min="10" step="1" />';
    echo '<p class="description">Sent as <code>Retry-After</code> header and shown to visitors.</p>';
}

function wrg_busy_logo_url_callback() {
    echo '<input type="url" name="wrg_busy_logo_url" value="' . esc_attr(wrg_get_busy_logo_url()) . '" size="60" placeholder="https://..." />';
    echo '<p class="description">Optional logo image URL shown on the busy page.</p>';
}

function wrg_create_busy_page_callback() {
    $url = wrg_get_busy_page_url();
    echo '<p><strong>Current busy URL:</strong> <code>' . esc_html($url) . '</code></p>';
    echo '<button type="button" class="button" id="wrg-create-busy-page">Create/Attach “Server Busy” WP Page</button> ';
    echo '<span id="wrg-create-page-status" class="wrg-status"></span>';
    echo '<p class="description">Creates a WordPress page (if missing) and sets the busy URL to it. The plugin will still serve the built-in block page for that URL.</p>';
}

function wrg_bypass_admins_callback() {
    $enabled = wrg_get_bypass_admins();
    echo '<label><input type="checkbox" name="wrg_bypass_admins" value="1" ' . checked($enabled, true, false) . ' /> Bypass users with <code>manage_options</code> (administrators)</label>';
}

function wrg_bypass_roles_callback() {
    $selected = wrg_get_bypass_roles();
    $roles = function_exists('wp_roles') ? wp_roles()->roles : array();
    if (empty($roles)) {
        echo '<p class="description">No roles found.</p>';
        return;
    }
    echo '<div style="max-height:160px;overflow:auto;border:1px solid #dcdcde;padding:8px;background:#fff;">';
    foreach ($roles as $key => $role) {
        $label = isset($role['name']) ? $role['name'] : $key;
        echo '<label style="display:block;margin:2px 0;"><input type="checkbox" name="wrg_bypass_roles[]" value="' . esc_attr($key) . '" ' . checked(in_array($key, $selected, true), true, false) . ' /> ' . esc_html($label) . ' <code>' . esc_html($key) . '</code></label>';
    }
    echo '</div>';
    echo '<p class="description">Selected roles will not be blocked/redirected.</p>';
}

function wrg_allowlist_ips_callback() {
    echo '<textarea name="wrg_allowlist_ips" rows="4" cols="60" placeholder="203.0.113.10&#10;198.51.100.0/24 (not supported yet; exact IPs only)">' . esc_textarea((string) get_option('wrg_allowlist_ips', '')) . '</textarea>';
    echo '<p class="description">One IP per line. Exact IP match. Leave empty to disable.</p>';
}

function wrg_allowlist_user_agents_callback() {
    echo '<textarea name="wrg_allowlist_user_agents" rows="4" cols="60" placeholder="UptimeRobot&#10;Googlebot">' . esc_textarea((string) get_option('wrg_allowlist_user_agents', '')) . '</textarea>';
    echo '<p class="description">One user-agent substring per line (case-insensitive). Matching requests are bypassed.</p>';
}

function wrg_skip_paths_callback() {
    echo '<textarea name="wrg_skip_paths" rows="6" cols="60">' . esc_textarea((string) get_option('wrg_skip_paths', "/wp-login.php\n/wp-admin/admin-ajax.php\n/wp-cron.php\n/xmlrpc.php")) . '</textarea>';
    echo '<p class="description">One path per line. Examples: <code>/wp-login.php</code>, <code>/checkout/*</code>, <code>/wp-json/*</code>. Matching requests are not counted or blocked.</p>';
}

function wrg_admin_email_callback() {
    $admin_email = wrg_get_admin_email();
    echo '<input type="email" name="wrg_admin_email" value="' . esc_attr($admin_email) . '" size="50" />';
    echo '<p class="description">Email address for high-load alerts (rate-limited to one per 15 minutes).</p>';
}

function wrg_debug_log_enabled_callback() {
    $enabled = wrg_log_enabled();
    echo '<label><input type="checkbox" name="wrg_debug_log_enabled" value="1" ' . checked($enabled, true, false) . ' /> Enable troubleshooting log</label>';
    echo '<p class="description">Keeps a small rolling log (last 200 events) to help diagnose blocking/redirect issues. You can copy or send it from the Troubleshooting section below.</p>';
}

/**
 * AJAX: dashboard stats.
 */
function wrg_ajax_dashboard_stats() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');
    wp_send_json_success(wrg_get_dashboard_snapshot());
}
add_action('wp_ajax_wrg_dashboard_stats', 'wrg_ajax_dashboard_stats');

/**
 * AJAX: reset stats.
 */
function wrg_ajax_reset_stats() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');
    wrg_reset_stats();
    wp_send_json_success(array('message' => 'Today\'s stats were reset.', 'snapshot' => wrg_get_dashboard_snapshot()));
}
add_action('wp_ajax_wrg_reset_stats', 'wrg_ajax_reset_stats');

/**
 * AJAX: simulate visitors (stress test).
 */
function wrg_simulate_users_ajax() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');

    $count = isset($_POST['simulate_users_count']) ? absint($_POST['simulate_users_count']) : 0;
    if ($count < 1 || $count > 500) {
        wp_send_json_error(array('message' => 'Please enter a number between 1 and 500.'));
    }

    global $wpdb;
    $table_name = $wpdb->prefix . WRG_TABLE;
    $current_time = current_time('mysql');
    $mode = wrg_get_count_mode();

    $prefix = 'sim_' . wp_generate_password(8, false, false) . '_';
    for ($i = 0; $i < $count; $i++) {
        $fake_id = 1000000 + wp_rand(1, 2147483647);
        $key = $prefix . $i;
        $wpdb->replace($table_name, array(
            'visitor_key' => $key,
            'user_id' => $fake_id,
            'visitor_type' => ($mode === 'all' ? 'guest' : 'user'),
            'last_activity' => $current_time,
            'ip_hash' => null,
        ), array('%s', '%d', '%s', '%s', '%s'));
    }

    wp_send_json_success(array(
        'message' => "Simulated $count active visitors.",
        'snapshot' => wrg_get_dashboard_snapshot(),
    ));
}
add_action('wp_ajax_wrg_simulate_users', 'wrg_simulate_users_ajax');

/**
 * AJAX: send debug report to admin email.
 */
function wrg_ajax_send_debug_report() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');

    $to = wrg_get_admin_email();
    if (!$to) {
        wp_send_json_error(array('message' => 'No admin email configured.'));
    }
    $subject = '[' . wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES) . '] Shared Hosting Spike Shield diagnostic report';
    $report = wrg_get_diagnostic_report();
    $sent = wp_mail($to, $subject, $report);
    if ($sent) {
        wrg_log('Diagnostic report emailed', array('to' => $to));
        wp_send_json_success(array('message' => 'Report sent to ' . $to));
    }
    wrg_log('Diagnostic report email failed', array('to' => $to));
    wp_send_json_error(array('message' => 'Could not send email. Check your site mail configuration, or copy the report manually.'));
}
add_action('wp_ajax_wrg_send_debug_report', 'wrg_ajax_send_debug_report');

/**
 * AJAX: clear debug log.
 */
function wrg_ajax_clear_debug_log() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');
    wrg_clear_logs();
    wrg_log('Log cleared by admin');
    wp_send_json_success(array('message' => 'Log cleared.'));
}
add_action('wp_ajax_wrg_clear_debug_log', 'wrg_ajax_clear_debug_log');

/**
 * AJAX: toggle force protect.
 */
function wrg_ajax_toggle_force_protect() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');
    $enabled = isset($_POST['enabled']) && (string) $_POST['enabled'] === '1';
    update_option('wrg_force_protect', $enabled ? 1 : 0, false);
    wrg_log('Force protect toggled', array('enabled' => $enabled));
    wp_send_json_success(array(
        'message' => $enabled ? 'Protect Now is ON.' : 'Protect Now is OFF.',
        'enabled' => $enabled,
        'snapshot' => wrg_get_dashboard_snapshot(),
    ));
}
add_action('wp_ajax_wrg_toggle_force_protect', 'wrg_ajax_toggle_force_protect');

/**
 * AJAX: create/attach busy page.
 */
function wrg_ajax_create_busy_page() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');

    $existing_id = 0;
    // Try to find existing by path/slug.
    $pages = get_pages(array('post_status' => array('publish', 'draft', 'private')));
    foreach ($pages as $p) {
        if ($p->post_name === 'server-busy' || stripos($p->post_title, 'Server Busy') !== false) {
            $existing_id = $p->ID;
            break;
        }
    }

    if (!$existing_id) {
        $existing_id = wp_insert_post(array(
            'post_type' => 'page',
            'post_status' => 'publish',
            'post_title' => 'Server Busy',
            'post_name' => 'server-busy',
            'post_content' => "This page is used by Shared Hosting Spike Shield as the busy-page URL. The plugin serves a built-in 503 block page automatically when protection is active.",
        ), true);
        if (is_wp_error($existing_id)) {
            wp_send_json_error(array('message' => 'Could not create page: ' . $existing_id->get_error_message()));
        }
    }

    $url = get_permalink($existing_id);
    if (!$url) {
        $url = home_url('/server-busy/');
    }
    $path = wp_parse_url($url, PHP_URL_PATH);
    if ($path) {
        update_option('wrg_busy_page_url', $path);
    } else {
        update_option('wrg_busy_page_url', '/server-busy');
    }
    wrg_log('Busy page created/attached', array('page_id' => $existing_id, 'url' => $url));
    wp_send_json_success(array('message' => 'Busy page ready.', 'url' => $path ? $path : $url, 'page_id' => $existing_id));
}
add_action('wp_ajax_wrg_create_busy_page', 'wrg_ajax_create_busy_page');

/**
 * AJAX: get fresh debug report.
 */
function wrg_ajax_get_debug_report() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');
    wp_send_json_success(array('report' => wrg_get_diagnostic_report()));
}
add_action('wp_ajax_wrg_get_debug_report', 'wrg_ajax_get_debug_report');

/**
 * AJAX: clear simulated visitors.
 */
function wrg_clear_simulated_users_ajax() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error(array('message' => 'Unauthorized'), 403);
    }
    check_ajax_referer('wrg_admin_nonce', 'nonce');

    global $wpdb;
    $table_name = $wpdb->prefix . WRG_TABLE;
    // Remove simulated rows (keys starting with sim_).
    $wpdb->query("DELETE FROM $table_name WHERE visitor_key LIKE 'sim_%'");

    wp_send_json_success(array(
        'message' => 'Cleared simulated visitors.',
        'snapshot' => wrg_get_dashboard_snapshot(),
    ));
}
add_action('wp_ajax_wrg_clear_simulated_users', 'wrg_clear_simulated_users_ajax');

/**
 * Plugin Performance Insights (Experimental).
 * Notes: depends on SAVEQUERIES and $wpdb->queries structure.
 */
function wrg_start_profiling() {
    if (is_admin() || !isset($_GET['wrg_profile'])) {
        return;
    }
    if (!current_user_can('manage_options')) {
        return;
    }
    if (!defined('SAVEQUERIES')) {
        define('SAVEQUERIES', true);
    }
    $GLOBALS['wrg_profile_active'] = true;
}
add_action('plugins_loaded', 'wrg_start_profiling', 1);

function wrg_save_profile_data() {
    if (empty($GLOBALS['wrg_profile_active'])) {
        return;
    }
    global $wpdb;
    if (empty($wpdb->queries) || !is_array($wpdb->queries)) {
        return;
    }

    $by_plugin = array();
    foreach ($wpdb->queries as $q) {
        // $q = [sql, elapsed, caller, start, ...] (shape varies by WP version)
        $sql = isset($q[0]) ? $q[0] : '';
        $elapsed = isset($q[1]) ? floatval($q[1]) : 0.0;
        $caller = isset($q[2]) ? (string) $q[2] : '';
        $plugin = 'Core/Theme/Unknown';

        // Try to detect plugin from caller/backtrace string.
        if (preg_match('#wp-content[\\\\/]plugins[\\\\/]([^\\\\/]+)#i', $caller, $m)) {
            $plugin = $m[1];
        } elseif (preg_match('#wp-content[\\\\/]themes[\\\\/]([^\\\\/]+)#i', $caller, $m)) {
            $plugin = 'theme:' . $m[1];
        } elseif (preg_match('#wp-admin#i', $caller)) {
            $plugin = 'wp-admin';
        } elseif (preg_match('#wp-includes#i', $caller)) {
            $plugin = 'wp-includes';
        }

        if (!isset($by_plugin[$plugin])) {
            $by_plugin[$plugin] = array('count' => 0, 'total_time' => 0.0);
        }
        $by_plugin[$plugin]['count']++;
        $by_plugin[$plugin]['total_time'] += $elapsed;
    }

    $profiles = get_option('wrg_profiles', array());
    if (!is_array($profiles)) {
        $profiles = array();
    }
    $profiles[] = array(
        'timestamp' => current_time('mysql'),
        'url' => isset($_SERVER['REQUEST_URI']) ? esc_url_raw(home_url((string) $_SERVER['REQUEST_URI'])) : home_url('/'),
        'total_queries' => count($wpdb->queries),
        'total_time' => array_sum(array_map(function ($q) { return isset($q[1]) ? floatval($q[1]) : 0.0; }, $wpdb->queries)),
        'by_plugin' => $by_plugin,
    );
    if (count($profiles) > 10) {
        $profiles = array_slice($profiles, -10);
    }
    update_option('wrg_profiles', $profiles, false);
}
add_action('shutdown', 'wrg_save_profile_data');

function wrg_display_performance_insights() {
    $profiles = get_option('wrg_profiles', array());
    if (empty($profiles) || !is_array($profiles)) {
        echo '<p>No performance data available yet. Run a test first (and make sure <code>SAVEQUERIES</code> can be enabled).</p>';
        return;
    }

    $profiles = array_reverse($profiles);
    foreach ($profiles as $profile) {
        $timestamp = isset($profile['timestamp']) ? $profile['timestamp'] : '';
        $url = isset($profile['url']) ? $profile['url'] : '';
        $by_plugin = isset($profile['by_plugin']) && is_array($profile['by_plugin']) ? $profile['by_plugin'] : array();

        echo '<h3>Profile: ' . esc_html($timestamp) . '</h3>';
        if ($url) {
            echo '<p><strong>URL:</strong> ' . esc_html($url) . '</p>';
        }
        echo '<table class="wp-list-table widefat striped">';
        echo '<thead><tr><th>Component</th><th>Queries</th><th>Total Time (s)</th><th>Suggestion</th></tr></thead>';
        echo '<tbody>';
        if (empty($by_plugin)) {
            echo '<tr><td colspan="4">No query data captured.</td></tr>';
        } else {
            uasort($by_plugin, function ($a, $b) {
                return ($b['total_time'] <=> $a['total_time']);
            });
            foreach ($by_plugin as $plugin => $stats) {
                $count = intval($stats['count']);
                $time = floatval($stats['total_time']);
                $suggestion = ($count > 20 || $time > 0.1) ? 'Consider optimizing or replacing this plugin.' : 'Looks good.';
                echo '<tr>';
                echo '<td>' . esc_html($plugin) . '</td>';
                echo '<td>' . esc_html($count) . '</td>';
                echo '<td>' . esc_html(number_format_i18n($time, 6)) . '</td>';
                echo '<td>' . esc_html($suggestion) . '</td>';
                echo '</tr>';
            }
        }
        echo '</tbody></table>';
    }
}

/**
 * Troubleshooting section.
 */
function wrg_troubleshooting_section_callback() {
    $logs = wrg_get_logs();
    $report = wrg_get_diagnostic_report();
    $enabled = wrg_log_enabled();
    ?>
    <div class="wrg-settings-section">
        <p class="description">Use this log to diagnose why blocking/redirects did or didn’t happen. You can send the report to the configured admin email.</p>
        <p>
            <button type="button" class="button button-primary" id="wrg-send-report">Email report to admin email</button>
            <button type="button" class="button" id="wrg-copy-report">Copy report</button>
            <button type="button" class="button" id="wrg-clear-log">Clear log</button>
            <span id="wrg-report-status" class="wrg-status"></span>
        </p>
        <p><strong>Log status:</strong> <?php echo $enabled ? 'Enabled' : 'Disabled'; ?> &middot; <strong>Entries:</strong> <?php echo esc_html(count($logs)); ?></p>
        <textarea id="wrg-debug-report" readonly rows="14" style="width:100%;font-family:monospace;font-size:12px;white-space:pre;"><?php echo esc_textarea($report); ?></textarea>
        <details style="margin-top:10px;">
            <summary>Show recent log entries</summary>
            <div style="max-height:260px;overflow:auto;margin-top:8px;border:1px solid #dcdcde;background:#f6f7f7;padding:8px;">
                <?php if (empty($logs)) : ?>
                    <p><em>No log entries yet.</em></p>
                <?php else : ?>
                    <table class="widefat striped" style="font-size:12px;">
                        <thead><tr><th>Time</th><th>Message</th><th>Context</th></tr></thead>
                        <tbody>
                        <?php foreach (array_reverse($logs) as $e) : ?>
                            <tr>
                                <td><?php echo esc_html(isset($e['time']) ? $e['time'] : ''); ?></td>
                                <td><?php echo esc_html(isset($e['message']) ? $e['message'] : ''); ?></td>
                                <td><code><?php echo esc_html(!empty($e['context']) ? wp_json_encode($e['context']) : ''); ?></code></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </details>
    </div>
    <?php
}

/**
 * Settings page.
 */
function wrg_settings_page() {
    if (!current_user_can('manage_options')) {
        return;
    }
    ?>
    <div class="wrap wrg-wrap">
        <h1>Shared Hosting Spike Shield</h1>
        <p>Protect your site from overload by limiting concurrent visitors and monitoring traffic in real time.</p>

        <h2>Live Traffic Dashboard</h2>
        <?php wrg_dashboard_section_callback(); ?>

        <form method="post" action="options.php">
            <?php
            settings_fields('wrg_settings_group');
            do_settings_sections('wrg_settings');
            submit_button('Save Settings');
            ?>
        </form>

        <h2>Hosting Environment Evaluation</h2>
        <?php wrg_hosting_section_callback(); ?>

        <h2>Stress Test Loader</h2>
        <?php wrg_stress_test_section_callback(); ?>

        <h2>Plugin Performance Insights (Experimental)</h2>
        <?php wrg_performance_section_callback(); ?>

        <h2>Troubleshooting (Developer)</h2>
        <?php wrg_troubleshooting_section_callback(); ?>

        <p class="description">Developed by the <strong>مؤسسہ ابا صالح Team</strong>.</p>
    </div>
    <?php
}
