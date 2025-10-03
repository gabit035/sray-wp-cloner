<?php
/**
 * Tab: Monitor
 * 
 * @var array $connections Lista de conexiones
 * @var array $monitor_status Estado del monitor
 */

if (!defined('ABSPATH')) {
    exit;
}

$last_check = $monitor_status['last_check'] ?? null;
$next_check = $monitor_status['next_check'] ?? null;
?>

<div class="sray-monitor-tab">
    <!-- Monitor Header -->
    <div class="sray-monitor-header">
        <div class="sray-monitor-info">
            <h3><?php _e('Connection Monitor', 'sray-wp-cloner'); ?></h3>
            <p class="description">
                <?php _e('Real-time monitoring of all remote connections.', 'sray-wp-cloner'); ?>
            </p>
        </div>
        
        <div class="sray-monitor-actions">
            <button type="button" class="button button-primary" id="sray-run-health-check">
                🔍 <?php _e('Run Health Check Now', 'sray-wp-cloner'); ?>
            </button>
        </div>
    </div>

    <!-- Monitor Status -->
    <div class="sray-monitor-status-bar">
        <div class="sray-status-item">
            <span class="label"><?php _e('Last Check:', 'sray-wp-cloner'); ?></span>
            <span class="value">
                <?php 
                if ($last_check) {
                    echo esc_html(human_time_diff($last_check, current_time('timestamp'))) . ' ' . __('ago', 'sray-wp-cloner');
                } else {
                    echo __('Never', 'sray-wp-cloner');
                }
                ?>
            </span>
        </div>
        
        <div class="sray-status-item">
            <span class="label"><?php _e('Next Check:', 'sray-wp-cloner'); ?></span>
            <span class="value">
                <?php 
                if ($next_check) {
                    echo esc_html(human_time_diff(current_time('timestamp'), $next_check));
                } else {
                    echo __('N/A', 'sray-wp-cloner');
                }
                ?>
            </span>
        </div>
        
        <div class="sray-status-item">
            <span class="label"><?php _e('Auto Monitor:', 'sray-wp-cloner'); ?></span>
            <span class="value">
                <?php 
                $enabled = get_option('sray_wpc_enable_monitor', true);
                echo $enabled ? '✓ ' . __('Enabled', 'sray-wp-cloner') : '✗ ' . __('Disabled', 'sray-wp-cloner');
                ?>
            </span>
        </div>
    </div>

    <!-- Connections Monitor Grid -->
    <?php if (empty($connections)): ?>
        <div class="sray-empty-state">
            <div class="sray-empty-icon">📊</div>
            <h4><?php _e('No Connections to Monitor', 'sray-wp-cloner'); ?></h4>
            <p><?php _e('Add remote connections to start monitoring their health and status.', 'sray-wp-cloner'); ?></p>
        </div>
    <?php else: ?>
        <div class="sray-monitor-grid">
            <?php foreach ($connections as $connection): 
                $uptime_stats = $connection['uptime_stats'] ?? [];
                $health_score = $connection['health_score'] ?? 0;
                $healthClass = $health_score >= 80 ? 'excellent' : ($health_score >= 60 ? 'good' : ($health_score >= 40 ? 'warning' : 'critical'));
            ?>
                <div class="sray-monitor-card" data-connection-id="<?php echo esc_attr($connection['id']); ?>">
                    <!-- Card Header -->
                    <div class="sray-monitor-card-header">
                        <div class="sray-connection-title">
                            <span class="sray-status-dot <?php echo $connection['is_active'] ? 'online' : 'offline'; ?>"></span>
                            <strong><?php echo esc_html($connection['name']); ?></strong>
                        </div>
                        <div class="sray-health-score <?php echo $healthClass; ?>">
                            <?php echo esc_html($health_score); ?>%
                        </div>
                    </div>
                    
                    <!-- Health Bar -->
                    <div class="sray-health-bar-container">
                        <div class="sray-health-bar <?php echo $healthClass; ?>" 
                             style="width: <?php echo esc_attr($health_score); ?>%;"></div>
                    </div>
                    
                    <!-- Metrics -->
                    <div class="sray-monitor-metrics">
                        <div class="sray-metric">
                            <span class="metric-icon">⏱️</span>
                            <div class="metric-content">
                                <div class="metric-label"><?php _e('Latency', 'sray-wp-cloner'); ?></div>
                                <div class="metric-value">
                                    <?php echo esc_html($connection['last_latency'] ?? '-'); ?>ms
                                </div>
                            </div>
                        </div>
                        
                        <div class="sray-metric">
                            <span class="metric-icon">📊</span>
                            <div class="metric-content">
                                <div class="metric-label"><?php _e('Uptime', 'sray-wp-cloner'); ?></div>
                                <div class="metric-value">
                                    <?php echo esc_html($uptime_stats['uptime_percentage'] ?? '-'); ?>%
                                </div>
                            </div>
                        </div>
                        
                        <div class="sray-metric">
                            <span class="metric-icon">🔍</span>
                            <div class="metric-content">
                                <div class="metric-label"><?php _e('Last Check', 'sray-wp-cloner'); ?></div>
                                <div class="metric-value">
                                    <?php 
                                    if (!empty($connection['last_checked_at'])) {
                                        echo esc_html(human_time_diff(strtotime($connection['last_checked_at']), current_time('timestamp'))) . ' ' . __('ago', 'sray-wp-cloner');
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </div>
                            </div>
                        </div>
                        
                        <div class="sray-metric">
                            <span class="metric-icon">⚠️</span>
                            <div class="metric-content">
                                <div class="metric-label"><?php _e('Failed Checks', 'sray-wp-cloner'); ?></div>
                                <div class="metric-value">
                                    <?php echo esc_html($uptime_stats['failed_checks'] ?? 0); ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <!-- Actions -->
                    <div class="sray-monitor-actions-row">
                        <button type="button" 
                                class="button button-small sray-check-connection" 
                                data-connection-id="<?php echo esc_attr($connection['id']); ?>">
                            🔍 <?php _e('Check Now', 'sray-wp-cloner'); ?>
                        </button>
                        <a href="?page=sray-wpc-remote&tab=history&connection=<?php echo esc_attr($connection['id']); ?>" 
                           class="button button-small">
                            📜 <?php _e('View History', 'sray-wp-cloner'); ?>
                        </a>
                    </div>
                    
                    <!-- Recent Issues -->
                    <?php if (!empty($uptime_stats['recent_issues'])): ?>
                        <div class="sray-recent-issues">
                            <strong><?php _e('Recent Issues:', 'sray-wp-cloner'); ?></strong>
                            <ul>
                                <?php foreach (array_slice($uptime_stats['recent_issues'], 0, 3) as $issue): ?>
                                    <li>
                                        <span class="issue-time">
                                            <?php echo esc_html(date_i18n(get_option('time_format'), strtotime($issue['timestamp']))); ?>
                                        </span>
                                        - <?php echo esc_html($issue['message']); ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<style>
.sray-monitor-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 20px;
    padding: 20px;
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
}

.sray-monitor-info h3 {
    margin: 0 0 5px 0;
}

.sray-monitor-status-bar {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 15px;
    margin-bottom: 30px;
    padding: 20px;
    background: #f9f9f9;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
}

.sray-status-item {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.sray-status-item .label {
    font-size: 12px;
    color: #666;
    font-weight: 600;
}

.sray-status-item .value {
    font-size: 16px;
    font-weight: 700;
}

.sray-monitor-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(400px, 1fr));
    gap: 20px;
}

.sray-monitor-card {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    transition: all 0.3s ease;
}

.sray-monitor-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
}

.sray-monitor-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
}

.sray-connection-title {
    display: flex;
    align-items: center;
    gap: 10px;
}

.sray-status-dot {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: inline-block;
}

.sray-status-dot.online {
    background: #46b450;
    box-shadow: 0 0 0 3px rgba(70, 180, 80, 0.2);
}

.sray-status-dot.offline {
    background: #dc3232;
    box-shadow: 0 0 0 3px rgba(220, 50, 50, 0.2);
}

.sray-health-score {
    font-size: 24px;
    font-weight: bold;
    padding: 5px 15px;
    border-radius: 20px;
}

.sray-health-score.excellent {
    background: #d4edda;
    color: #155724;
}

.sray-health-score.good {
    background: #d1ecf1;
    color: #0c5460;
}

.sray-health-score.warning {
    background: #fff3cd;
    color: #856404;
}

.sray-health-score.critical {
    background: #f8d7da;
    color: #721c24;
}

.sray-health-bar-container {
    width: 100%;
    height: 8px;
    background: #f0f0f0;
    border-radius: 4px;
    overflow: hidden;
    margin-bottom: 20px;
}

.sray-health-bar {
    height: 100%;
    transition: width 0.3s ease;
    border-radius: 4px;
}

.sray-health-bar.excellent { background: #46b450; }
.sray-health-bar.good { background: #00a0d2; }
.sray-health-bar.warning { background: #ffb900; }
.sray-health-bar.critical { background: #dc3232; }

.sray-monitor-metrics {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 15px;
    margin-bottom: 20px;
}

.sray-metric {
    display: flex;
    align-items: center;
    gap: 10px;
    padding: 12px;
    background: #f9f9f9;
    border-radius: 6px;
}

.metric-icon {
    font-size: 20px;
}

.metric-content {
    flex: 1;
}

.metric-label {
    font-size: 11px;
    color: #666;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 3px;
}

.metric-value {
    font-size: 16px;
    font-weight: 600;
}

.sray-monitor-actions-row {
    display: flex;
    gap: 10px;
    padding-top: 15px;
    border-top: 1px solid #f0f0f0;
}

.sray-recent-issues {
    margin-top: 15px;
    padding: 12px;
    background: #fff3cd;
    border-left: 4px solid #ffc107;
    border-radius: 4px;
    font-size: 12px;
}

.sray-recent-issues strong {
    display: block;
    margin-bottom: 8px;
}

.sray-recent-issues ul {
    margin: 0;
    padding-left: 20px;
}

.sray-recent-issues li {
    margin-bottom: 5px;
}

.issue-time {
    font-weight: 600;
}

@media (max-width: 782px) {
    .sray-monitor-grid {
        grid-template-columns: 1fr;
    }
    
    .sray-monitor-header {
        flex-direction: column;
        gap: 15px;
    }
}
</style>

<script>
jQuery(document).ready(function($) {
    // Run health check for all connections
    $('#sray-run-health-check').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).text('<?php _e('Checking...', 'sray-wp-cloner'); ?>');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_run_health_check',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data.message);
                }
            },
            complete: function() {
                $btn.prop('disabled', false).text('🔍 <?php _e('Run Health Check Now', 'sray-wp-cloner'); ?>');
            }
        });
    });
    
    // Check individual connection
    $('.sray-check-connection').on('click', function() {
        const connectionId = $(this).data('connection-id');
        const $btn = $(this);
        
        $btn.prop('disabled', true).text('<?php _e('Checking...', 'sray-wp-cloner'); ?>');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_check_connection',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>',
                connection_id: connectionId
            },
            success: function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data.message);
                }
            },
            complete: function() {
                $btn.prop('disabled', false).text('🔍 <?php _e('Check Now', 'sray-wp-cloner'); ?>');
            }
        });
    });
    
    // Auto-refresh every 30 seconds
    setInterval(function() {
        $('.sray-monitor-card').each(function() {
            const $card = $(this);
            const connectionId = $card.data('connection-id');
            
            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'sray_get_connection_status',
                    nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>',
                    connection_id: connectionId
                },
                success: function(response) {
                    if (response.success) {
                        // Update card with new data
                        // This would update the health score, latency, etc.
                    }
                }
            });
        });
    }, 30000);
});
</script>
