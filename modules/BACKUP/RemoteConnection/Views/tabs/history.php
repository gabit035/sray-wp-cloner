<?php
/**
 * Tab: History
 * 
 * @var array $recent_syncs Lista de sincronizaciones recientes
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get filter parameters
$connection_filter = isset($_GET['connection']) ? intval($_GET['connection']) : 0;
$status_filter = isset($_GET['status']) ? sanitize_text_field($_GET['status']) : '';
?>

<div class="sray-history-tab">
    <!-- History Header -->
    <div class="sray-history-header">
        <h3><?php _e('Synchronization History', 'sray-wp-cloner'); ?></h3>
        
        <!-- Filters -->
        <div class="sray-history-filters">
            <select id="connection-filter" onchange="this.form.submit()">
                <option value=""><?php _e('All Connections', 'sray-wp-cloner'); ?></option>
                <?php
                global $wpdb;
                $connections = $wpdb->get_results("SELECT id, name FROM {$wpdb->prefix}sray_wpc_remote_connections ORDER BY name", ARRAY_A);
                foreach ($connections as $conn):
                ?>
                    <option value="<?php echo esc_attr($conn['id']); ?>" <?php selected($connection_filter, $conn['id']); ?>>
                        <?php echo esc_html($conn['name']); ?>
                    </option>
                <?php endforeach; ?>
            </select>
            
            <select id="status-filter" onchange="this.form.submit()">
                <option value=""><?php _e('All Statuses', 'sray-wp-cloner'); ?></option>
                <option value="completed" <?php selected($status_filter, 'completed'); ?>><?php _e('Completed', 'sray-wp-cloner'); ?></option>
                <option value="failed" <?php selected($status_filter, 'failed'); ?>><?php _e('Failed', 'sray-wp-cloner'); ?></option>
                <option value="cancelled" <?php selected($status_filter, 'cancelled'); ?>><?php _e('Cancelled', 'sray-wp-cloner'); ?></option>
                <option value="in_progress" <?php selected($status_filter, 'in_progress'); ?>><?php _e('In Progress', 'sray-wp-cloner'); ?></option>
            </select>
        </div>
    </div>

    <?php if (empty($recent_syncs)): ?>
        <div class="sray-empty-state">
            <div class="sray-empty-icon">📜</div>
            <h4><?php _e('No Sync History Yet', 'sray-wp-cloner'); ?></h4>
            <p><?php _e('Synchronization history will appear here once you start syncing with remote connections.', 'sray-wp-cloner'); ?></p>
        </div>
    <?php else: ?>
        <!-- History Timeline -->
        <div class="sray-history-timeline">
            <?php foreach ($recent_syncs as $sync): 
                $statusClass = '';
                $statusIcon = '';
                
                switch ($sync['status']) {
                    case 'completed':
                        $statusClass = 'success';
                        $statusIcon = '✓';
                        break;
                    case 'failed':
                        $statusClass = 'error';
                        $statusIcon = '✗';
                        break;
                    case 'cancelled':
                        $statusClass = 'cancelled';
                        $statusIcon = '⊘';
                        break;
                    case 'in_progress':
                        $statusClass = 'in-progress';
                        $statusIcon = '⏳';
                        break;
                    default:
                        $statusClass = 'pending';
                        $statusIcon = '○';
                }
                
                $metadata = $sync['metadata'] ?? [];
                $duration = !empty($sync['completed_at']) && !empty($sync['started_at']) 
                    ? strtotime($sync['completed_at']) - strtotime($sync['started_at'])
                    : 0;
            ?>
                <div class="sray-timeline-item <?php echo $statusClass; ?>">
                    <div class="sray-timeline-marker">
                        <span class="sray-timeline-icon"><?php echo $statusIcon; ?></span>
                    </div>
                    
                    <div class="sray-timeline-content">
                        <div class="sray-timeline-header">
                            <div class="sray-timeline-title">
                                <strong><?php echo esc_html($sync['connection_name'] ?? __('Unknown Connection', 'sray-wp-cloner')); ?></strong>
                                <span class="sray-sync-direction">
                                    <?php echo $sync['direction'] === 'push' ? '→' : '←'; ?>
                                </span>
                                <span class="sray-status-badge <?php echo $statusClass; ?>">
                                    <?php echo esc_html(ucfirst($sync['status'])); ?>
                                </span>
                            </div>
                            
                            <div class="sray-timeline-time">
                                <?php echo esc_html(date_i18n(get_option('datetime_format'), strtotime($sync['started_at']))); ?>
                            </div>
                        </div>
                        
                        <!-- Sync Details -->
                        <div class="sray-timeline-details">
                            <div class="sray-detail-row">
                                <div class="sray-detail-item">
                                    <span class="sray-detail-label"><?php _e('Type:', 'sray-wp-cloner'); ?></span>
                                    <span class="sray-detail-value"><?php echo esc_html(ucfirst($sync['type'])); ?></span>
                                </div>
                                
                                <?php if ($duration > 0): ?>
                                    <div class="sray-detail-item">
                                        <span class="sray-detail-label"><?php _e('Duration:', 'sray-wp-cloner'); ?></span>
                                        <span class="sray-detail-value">
                                            <?php echo esc_html(gmdate('H:i:s', $duration)); ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($metadata['files_synced'])): ?>
                                    <div class="sray-detail-item">
                                        <span class="sray-detail-label"><?php _e('Files:', 'sray-wp-cloner'); ?></span>
                                        <span class="sray-detail-value">
                                            <?php echo esc_html(number_format($metadata['files_synced'])); ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                                
                                <?php if (!empty($metadata['size_transferred'])): ?>
                                    <div class="sray-detail-item">
                                        <span class="sray-detail-label"><?php _e('Size:', 'sray-wp-cloner'); ?></span>
                                        <span class="sray-detail-value">
                                            <?php echo esc_html(size_format($metadata['size_transferred'])); ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if (!empty($sync['error_message'])): ?>
                                <div class="sray-error-message">
                                    <strong><?php _e('Error:', 'sray-wp-cloner'); ?></strong>
                                    <?php echo esc_html($sync['error_message']); ?>
                                </div>
                            <?php endif; ?>
                            
                            <?php if (!empty($metadata['log_file'])): ?>
                                <div class="sray-timeline-actions">
                                    <a href="<?php echo esc_url($metadata['log_file']); ?>" 
                                       class="button button-small" 
                                       target="_blank">
                                        📄 <?php _e('View Log', 'sray-wp-cloner'); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<style>
.sray-history-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 30px;
    padding: 20px;
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
}

.sray-history-header h3 {
    margin: 0;
}

.sray-history-filters {
    display: flex;
    gap: 10px;
}

.sray-history-filters select {
    min-width: 200px;
}

/* Timeline */
.sray-history-timeline {
    position: relative;
    padding-left: 40px;
}

.sray-history-timeline::before {
    content: '';
    position: absolute;
    left: 15px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: #e0e0e0;
}

.sray-timeline-item {
    position: relative;
    margin-bottom: 30px;
    padding-bottom: 30px;
}

.sray-timeline-item:last-child {
    margin-bottom: 0;
    padding-bottom: 0;
}

.sray-timeline-marker {
    position: absolute;
    left: -40px;
    width: 32px;
    height: 32px;
    background: #fff;
    border: 3px solid #e0e0e0;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    z-index: 1;
}

.sray-timeline-item.success .sray-timeline-marker {
    border-color: #46b450;
    background: #d4edda;
}

.sray-timeline-item.error .sray-timeline-marker {
    border-color: #dc3232;
    background: #f8d7da;
}

.sray-timeline-item.cancelled .sray-timeline-marker {
    border-color: #999;
    background: #f0f0f0;
}

.sray-timeline-item.in-progress .sray-timeline-marker {
    border-color: #00a0d2;
    background: #e7f5ff;
}

.sray-timeline-icon {
    font-weight: bold;
    font-size: 16px;
}

.sray-timeline-content {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
}

.sray-timeline-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 15px;
    padding-bottom: 15px;
    border-bottom: 1px solid #f0f0f0;
}

.sray-timeline-title {
    display: flex;
    align-items: center;
    gap: 10px;
}

.sray-sync-direction {
    font-size: 18px;
    color: #666;
}

.sray-status-badge {
    padding: 4px 10px;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
}

.sray-status-badge.success {
    background: #d4edda;
    color: #155724;
}

.sray-status-badge.error {
    background: #f8d7da;
    color: #721c24;
}

.sray-status-badge.cancelled {
    background: #f0f0f0;
    color: #666;
}

.sray-status-badge.in-progress {
    background: #e7f5ff;
    color: #0c5460;
}

.sray-timeline-time {
    font-size: 13px;
    color: #666;
}

.sray-timeline-details {
    font-size: 14px;
}

.sray-detail-row {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
    gap: 15px;
}

.sray-detail-item {
    display: flex;
    flex-direction: column;
    gap: 3px;
}

.sray-detail-label {
    font-size: 11px;
    color: #666;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.sray-detail-value {
    font-weight: 600;
}

.sray-error-message {
    margin-top: 15px;
    padding: 12px;
    background: #f8d7da;
    border-left: 4px solid #dc3232;
    border-radius: 4px;
    font-size: 13px;
    color: #721c24;
}

.sray-timeline-actions {
    margin-top: 15px;
    padding-top: 15px;
    border-top: 1px solid #f0f0f0;
}

@media (max-width: 782px) {
    .sray-history-header {
        flex-direction: column;
        gap: 15px;
    }
    
    .sray-history-filters {
        flex-direction: column;
        width: 100%;
    }
    
    .sray-history-filters select {
        width: 100%;
    }
    
    .sray-timeline-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 10px;
    }
}
</style>
