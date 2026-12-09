jQuery(document).ready(function($) {
    function showNotice($el, type, message) {
        var cls = 'notice notice-' + type;
        $el.html('<div class="' + cls + '"><p>' + $('<div>').text(message).html() + '</p></div>').show();
    }

    function getMessage(response, fallback) {
        if (!response) return fallback;
        if (typeof response.data === 'string') return response.data;
        if (response.data && response.data.message) return response.data.message;
        if (response.message) return response.message;
        return fallback;
    }

    function renderSnapshot(snapshot) {
        if (!snapshot) return;
        $('[data-field="active_visitors"]').text(snapshot.active_visitors);
        $('[data-field="total_requests"]').text(snapshot.total_requests);
        $('[data-field="blocked_hits"]').text(snapshot.blocked_hits);
        $('[data-field="cpu_load_display"]').text(snapshot.cpu_load_display);
        $('[data-field="peak_active"]').text(snapshot.peak_active);
        $('[data-field="count_mode_label"]').text(snapshot.count_mode_label);
        $('[data-field="force_protect_label"]').text(snapshot.force_protect_label || (snapshot.force_protect ? 'ON (busy page forced)' : 'OFF'));
        $('[data-field="protection_mode"]').text(snapshot.protection_mode || 'block');
        $('[data-field="queue_size"]').text((typeof snapshot.queue_size !== 'undefined') ? snapshot.queue_size : '0');
        $('[data-field="schedule_label"]').text(snapshot.schedule_label || 'Off');
        $('[data-field="session_timeout"]').text(snapshot.session_timeout);
        $('[data-field="last_blocked_at"]').text(snapshot.last_blocked_at || '—');
        $('[data-field="server_time"]').text(snapshot.server_time);

        var $protect = $('#wrg-toggle-protect');
        if ($protect.length && typeof snapshot.force_protect !== 'undefined') {
            $protect.data('enabled', snapshot.force_protect ? '1' : '0');
            $protect.toggleClass('button-primary', !!snapshot.force_protect);
            $protect.text(snapshot.force_protect ? 'Protect Now: ON' : 'Protect Now: OFF');
            $('input[name="wrg_force_protect"]').prop('checked', !!snapshot.force_protect);
        }

        // Update card classes
        var $cards = $('#wrg-dashboard-cards .wrg-card');
        $cards.removeClass('is-danger is-warn is-ok is-muted');
        // Active card (1st)
        var $active = $cards.eq(0);
        if (parseInt(snapshot.active_visitors, 10) >= parseInt(snapshot.max_visitors, 10)) {
            $active.addClass('is-danger');
        } else {
            $active.addClass('is-ok');
        }
        // Blocked card (3rd)
        var $blocked = $cards.eq(2);
        if (parseInt(snapshot.blocked_hits, 10) > 0) {
            $blocked.addClass('is-warn');
        }
        // CPU card (4th)
        var $cpu = $cards.eq(3);
        if (snapshot.cpu_load === null || snapshot.cpu_load_display === 'N/A') {
            $cpu.addClass('is-muted');
        } else if (parseFloat(snapshot.cpu_load) > parseFloat(snapshot.cpu_threshold)) {
            $cpu.addClass('is-danger');
        } else {
            $cpu.addClass('is-ok');
        }

        // Update subtexts that include limits/thresholds
        $active.find('.wrg-card-sub').text('of ' + snapshot.max_visitors + ' max');
        $cpu.find('.wrg-card-sub').text('threshold ' + Number(snapshot.cpu_threshold).toFixed(2));
    }

    function refreshDashboard(showStatus) {
        var $status = $('#wrg-dashboard-status');
        if (showStatus) {
            $status.text('Refreshing...').removeClass('is-error').addClass('is-loading');
        }
        $.post(wrgAjax.ajaxurl, {
            action: 'wrg_dashboard_stats',
            nonce: wrgAjax.nonce
        }).done(function(response) {
            if (response && response.success && response.data) {
                renderSnapshot(response.data);
                $status.text('Updated ' + (response.data.server_time || '')).removeClass('is-error is-loading');
            } else {
                $status.text(getMessage(response, 'Failed to refresh.')).addClass('is-error').removeClass('is-loading');
            }
        }).fail(function() {
            $status.text('Failed to refresh dashboard.').addClass('is-error').removeClass('is-loading');
        });
    }

    // Dashboard auto-refresh
    if ($('#wrg-dashboard').length && typeof wrgAjax !== 'undefined') {
        var interval = parseInt(wrgAjax.refreshInterval, 10) || 5000;
        refreshDashboard(false);
        setInterval(function() { refreshDashboard(false); }, interval);

        $('#wrg-refresh-dashboard').on('click', function() {
            refreshDashboard(true);
        });

        $('#wrg-reset-stats').on('click', function() {
            var $btn = $(this);
            var $status = $('#wrg-dashboard-status');
            if (!confirm('Reset today\'s request/blocked counters?')) return;
            $btn.prop('disabled', true);
            $status.text('Resetting...').removeClass('is-error').addClass('is-loading');
            $.post(wrgAjax.ajaxurl, {
                action: 'wrg_reset_stats',
                nonce: wrgAjax.nonce
            }).done(function(response) {
                $btn.prop('disabled', false);
                if (response && response.success) {
                    if (response.data && response.data.snapshot) {
                        renderSnapshot(response.data.snapshot);
                    } else {
                        refreshDashboard(false);
                    }
                    $status.text(getMessage(response, 'Stats reset.')).removeClass('is-error is-loading');
                } else {
                    $status.text(getMessage(response, 'Reset failed.')).addClass('is-error').removeClass('is-loading');
                }
            }).fail(function() {
                $btn.prop('disabled', false);
                $status.text('Reset failed.').addClass('is-error').removeClass('is-loading');
            });
        });
    }

    // Protect Now toggle
    $('#wrg-toggle-protect').on('click', function() {
        var $btn = $(this);
        var enabled = $btn.data('enabled') === '1' || $btn.data('enabled') === 1;
        var next = enabled ? '0' : '1';
        var $status = $('#wrg-dashboard-status');
        $btn.prop('disabled', true);
        $status.text('Updating...').removeClass('is-error').addClass('is-loading');
        $.post(wrgAjax.ajaxurl, { action: 'wrg_toggle_force_protect', nonce: wrgAjax.nonce, enabled: next })
            .done(function(response) {
                $btn.prop('disabled', false);
                if (response && response.success) {
                    if (response.data && response.data.snapshot) renderSnapshot(response.data.snapshot);
                    $status.text(getMessage(response, 'Updated.')).removeClass('is-error is-loading');
                } else {
                    $status.text(getMessage(response, 'Update failed.')).addClass('is-error').removeClass('is-loading');
                }
            })
            .fail(function() {
                $btn.prop('disabled', false);
                $status.text('Update failed.').addClass('is-error').removeClass('is-loading');
            });
    });

    // Create/attach busy page
    $('#wrg-create-busy-page').on('click', function() {
        var $btn = $(this);
        var $status = $('#wrg-create-page-status');
        $btn.prop('disabled', true);
        $status.text('Creating...').removeClass('is-error').addClass('is-loading');
        $.post(wrgAjax.ajaxurl, { action: 'wrg_create_busy_page', nonce: wrgAjax.nonce })
            .done(function(response) {
                $btn.prop('disabled', false);
                if (response && response.success) {
                    $status.text((response.data && response.data.message ? response.data.message : 'Done.') + (response.data && response.data.url ? ' URL: ' + response.data.url : '')).removeClass('is-error is-loading');
                } else {
                    $status.text(getMessage(response, 'Failed.')).addClass('is-error').removeClass('is-loading');
                }
            })
            .fail(function() {
                $btn.prop('disabled', false);
                $status.text('Failed.').addClass('is-error').removeClass('is-loading');
            });
    });

    // License activate
    $('#wrg-activate-license').on('click', function () {
        var key = $('#wrg-license-key').val();
        var $s = $('#wrg-license-msg');
        $s.text('Activating...').removeClass('is-error').addClass('is-loading');
        $.post(wrgAjax.ajaxurl, { action: 'wrg_activate_license', nonce: wrgAjax.nonce, license_key: key })
            .done(function (r) {
                if (r && r.success) { $('#wrg-license-status').text('ACTIVE'); $s.text(getMessage(r,'Activated.')).removeClass('is-error is-loading'); }
                else { $('#wrg-license-status').text((r.data && r.data.status) ? r.data.status.toUpperCase() : 'INVALID'); $s.text(getMessage(r,'Activation failed.')).addClass('is-error').removeClass('is-loading'); }
            }).fail(function(){ $s.text('Activation failed.').addClass('is-error').removeClass('is-loading'); });
    });
    // License deactivate
    $('#wrg-deactivate-license').on('click', function () {
        var $s = $('#wrg-license-msg');
        $s.text('Deactivating...').removeClass('is-error').addClass('is-loading');
        $.post(wrgAjax.ajaxurl, { action: 'wrg_deactivate_license', nonce: wrgAjax.nonce })
            .done(function (r) {
                if (r && r.success) { $('#wrg-license-status').text('INACTIVE'); $s.text(getMessage(r,'Deactivated.')).removeClass('is-error is-loading'); }
                else { $s.text(getMessage(r,'Failed.')).addClass('is-error').removeClass('is-loading'); }
            }).fail(function(){ $s.text('Failed.').addClass('is-error').removeClass('is-loading'); });
    });
    // WooCommerce presets
    $('#wrg-apply-woo-presets').on('click', function () {
        var $s = $('#wrg-woo-preset-status');
        $s.text('Applying...').removeClass('is-error').addClass('is-loading');
        $.post(wrgAjax.ajaxurl, { action: 'wrg_apply_woo_presets', nonce: wrgAjax.nonce })
            .done(function (r) {
                if (r && r.success) {
                    $s.text(getMessage(r,'Applied.')).removeClass('is-error is-loading');
                    if (r.data && r.data.skip_paths) { $('textarea[name="wrg_skip_paths"]').val(r.data.skip_paths); }
                } else { $s.text(getMessage(r,'Failed.')).addClass('is-error').removeClass('is-loading'); }
            }).fail(function(){ $s.text('Failed.').addClass('is-error').removeClass('is-loading'); });
    });

    // Troubleshooting: send report
    $('#wrg-send-report').on('click', function() {
        var $btn = $(this);
        var $status = $('#wrg-report-status');
        $btn.prop('disabled', true);
        $status.text('Sending...').removeClass('is-error').addClass('is-loading');
        $.post(wrgAjax.ajaxurl, { action: 'wrg_send_debug_report', nonce: wrgAjax.nonce })
            .done(function(response) {
                $btn.prop('disabled', false);
                if (response && response.success) {
                    $status.text(getMessage(response, 'Report sent.')).removeClass('is-error is-loading');
                } else {
                    $status.text(getMessage(response, 'Failed to send report.')).addClass('is-error').removeClass('is-loading');
                }
            })
            .fail(function() {
                $btn.prop('disabled', false);
                $status.text('Failed to send report.').addClass('is-error').removeClass('is-loading');
            });
    });

    // Troubleshooting: copy report
    $('#wrg-copy-report').on('click', function() {
        var $status = $('#wrg-report-status');
        var text = $('#wrg-debug-report').val();
        function done() { $status.text('Report copied.').removeClass('is-error is-loading'); }
        function fail() { $status.text('Could not copy. Select and copy manually.').addClass('is-error').removeClass('is-loading'); }
        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(done).catch(fail);
        } else {
            var $t = $('#wrg-debug-report');
            $t.focus().select();
            try { document.execCommand('copy') ? done() : fail(); } catch (e) { fail(); }
        }
    });

    // Troubleshooting: clear log
    $('#wrg-clear-log').on('click', function() {
        if (!confirm('Clear the troubleshooting log?')) return;
        var $btn = $(this);
        var $status = $('#wrg-report-status');
        $btn.prop('disabled', true);
        $status.text('Clearing...').removeClass('is-error').addClass('is-loading');
        $.post(wrgAjax.ajaxurl, { action: 'wrg_clear_debug_log', nonce: wrgAjax.nonce })
            .done(function(response) {
                $btn.prop('disabled', false);
                if (response && response.success) {
                    $status.text(getMessage(response, 'Log cleared.')).removeClass('is-error is-loading');
                    // Refresh report box
                    $.post(wrgAjax.ajaxurl, { action: 'wrg_get_debug_report', nonce: wrgAjax.nonce }).done(function(r) {
                        if (r && r.success && r.data && r.data.report) {
                            $('#wrg-debug-report').val(r.data.report);
                        }
                    });
                } else {
                    $status.text(getMessage(response, 'Failed to clear log.')).addClass('is-error').removeClass('is-loading');
                }
            })
            .fail(function() {
                $btn.prop('disabled', false);
                $status.text('Failed to clear log.').addClass('is-error').removeClass('is-loading');
            });
    });

    // Simulate Users Form
    $('#simulate-users-form').submit(function(e) {
        e.preventDefault();
        var count = $('#simulate_users_count').val();
        var $msg = $('#simulate-users-message');
        var $btn = $('#simulate-users-button');
        if (count < 1) {
            showNotice($msg, 'error', 'Please enter a valid number of users to simulate.');
            return;
        }
        $btn.prop('disabled', true).text('Simulating...').addClass('loading');
        showNotice($msg, 'info', 'Simulating users, please wait...');
        $.post(wrgAjax.ajaxurl, {
            action: 'wrg_simulate_users',
            simulate_users_count: count,
            nonce: wrgAjax.nonce
        }).done(function(response) {
            $btn.prop('disabled', false).text('Run Stress Test').removeClass('loading');
            if (response.success) {
                showNotice($msg, 'success', getMessage(response, 'Simulated users.'));
                if (response.data && response.data.snapshot) renderSnapshot(response.data.snapshot);
            } else {
                showNotice($msg, 'error', getMessage(response, 'Simulation failed.'));
            }
        }).fail(function() {
            $btn.prop('disabled', false).text('Run Stress Test').removeClass('loading');
            showNotice($msg, 'error', 'Request failed.');
        });
    });

    // Clear Simulated Users Form
    $('#clear-simulated-users-form').submit(function(e) {
        e.preventDefault();
        var $msg = $('#clear-simulated-users-message');
        var $btn = $('#clear-simulated-users-button');
        $btn.prop('disabled', true).text('Clearing...').addClass('loading');
        showNotice($msg, 'info', 'Clearing simulated users, please wait...');
        $.post(wrgAjax.ajaxurl, {
            action: 'wrg_clear_simulated_users',
            nonce: wrgAjax.nonce
        }).done(function(response) {
            $btn.prop('disabled', false).text('Clear Simulated Visitors').removeClass('loading');
            if (response.success) {
                showNotice($msg, 'success', getMessage(response, 'Cleared simulated users.'));
                if (response.data && response.data.snapshot) renderSnapshot(response.data.snapshot);
            } else {
                showNotice($msg, 'error', getMessage(response, 'Clear failed.'));
            }
        }).fail(function() {
            $btn.prop('disabled', false).text('Clear Simulated Visitors').removeClass('loading');
            showNotice($msg, 'error', 'Request failed.');
        });
    });
});
