<?php
/**
 * Tab: Conexiones
 * 
 * @var array $connections Lista de conexiones
 * @var array $statistics Estadísticas
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="sray-connections-tab">
    <!-- Estadísticas rápidas -->
    <div class="sray-stats-cards">
        <div class="sray-stat-card">
            <div class="sray-stat-icon">🔗</div>
            <div class="sray-stat-content">
                <div class="sray-stat-value"><?php echo esc_html($statistics['total_connections'] ?? 0); ?></div>
                <div class="sray-stat-label"><?php _e('Total Connections', 'sray-wp-cloner'); ?></div>
            </div>
        </div>
        
        <div class="sray-stat-card sray-stat-success">
            <div class="sray-stat-icon">✓</div>
            <div class="sray-stat-content">
                <div class="sray-stat-value"><?php echo esc_html($statistics['online_connections'] ?? 0); ?></div>
                <div class="sray-stat-label"><?php _e('Online', 'sray-wp-cloner'); ?></div>
            </div>
        </div>
        
        <div class="sray-stat-card sray-stat-warning">
            <div class="sray-stat-icon">⚠</div>
            <div class="sray-stat-content">
                <div class="sray-stat-value"><?php echo esc_html($statistics['offline_connections'] ?? 0); ?></div>
                <div class="sray-stat-label"><?php _e('Offline', 'sray-wp-cloner'); ?></div>
            </div>
        </div>
        
        <div class="sray-stat-card sray-stat-info">
            <div class="sray-stat-icon">🔄</div>
            <div class="sray-stat-content">
                <div class="sray-stat-value"><?php echo esc_html($statistics['total_syncs'] ?? 0); ?></div>
                <div class="sray-stat-label"><?php _e('Total Syncs', 'sray-wp-cloner'); ?></div>
            </div>
        </div>
    </div>

    <?php if (empty($connections)): ?>
        <!-- Estado vacío -->
        <div class="sray-empty-state">
            <div class="sray-empty-icon">🌐</div>
            <h3><?php _e('No Remote Connections Yet', 'sray-wp-cloner'); ?></h3>
            <p><?php _e('Get started by adding your first remote connection. You can sync databases, files, and more with other WordPress sites.', 'sray-wp-cloner'); ?></p>
            <button type="button" class="button button-primary button-hero" id="sray-add-first-connection">
                <?php _e('Add Your First Connection', 'sray-wp-cloner'); ?>
            </button>
        </div>
    <?php else: ?>
        <!-- Lista de conexiones -->
        <div class="sray-connections-grid">
            <?php foreach ($connections as $connection): ?>
                <div class="sray-connection-card <?php echo $connection['is_active'] ? 'is-active' : 'is-inactive'; ?>" 
                     data-connection-id="<?php echo esc_attr($connection['id']); ?>">
                    
                    <!-- Header -->
                    <div class="sray-connection-header">
                        <div class="sray-connection-status">
                            <span class="sray-status-indicator <?php echo $connection['is_active'] ? 'online' : 'offline'; ?>"></span>
                            <strong><?php echo esc_html($connection['name']); ?></strong>
                        </div>
                        <div class="sray-connection-actions">
                            <button type="button" 
                                    class="button button-small sray-sync-connection" 
                                    data-connection-id="<?php echo esc_attr($connection['id']); ?>"
                                    title="<?php _e('Sync Now', 'sray-wp-cloner'); ?>">
                                🔄
                            </button>
                            <button type="button" 
                                    class="button button-small sray-edit-connection" 
                                    data-connection-id="<?php echo esc_attr($connection['id']); ?>"
                                    title="<?php _e('Edit', 'sray-wp-cloner'); ?>">
                                ✏️
                            </button>
                            <button type="button" 
                                    class="button button-small button-link-delete sray-delete-connection" 
                                    data-connection-id="<?php echo esc_attr($connection['id']); ?>"
                                    title="<?php _e('Delete', 'sray-wp-cloner'); ?>">
                                🗑️
                            </button>
                        </div>
                    </div>
                    
                    <!-- Body -->
                    <div class="sray-connection-body">
                        <div class="sray-connection-url">
                            <span class="dashicons dashicons-admin-site"></span>
                            <a href="<?php echo esc_url($connection['url']); ?>" target="_blank">
                                <?php echo esc_html($connection['url']); ?>
                            </a>
                        </div>
                        
                        <?php if (!empty($connection['description'])): ?>
                            <div class="sray-connection-description">
                                <?php echo esc_html($connection['description']); ?>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Sync Options -->
                        <div class="sray-sync-options">
                            <?php if ($connection['sync_database']): ?>
                                <span class="sray-badge">💾 DB</span>
                            <?php endif; ?>
                            <?php if ($connection['sync_files']): ?>
                                <span class="sray-badge">📁 Files</span>
                            <?php endif; ?>
                            <?php if ($connection['sync_plugins']): ?>
                                <span class="sray-badge">🔌 Plugins</span>
                            <?php endif; ?>
                            <?php if ($connection['sync_themes']): ?>
                                <span class="sray-badge">🎨 Themes</span>
                            <?php endif; ?>
                            <?php if ($connection['sync_uploads']): ?>
                                <span class="sray-badge">🖼️ Uploads</span>
                            <?php endif; ?>
                        </div>
                        
                        <!-- Stats -->
                        <div class="sray-connection-stats">
                            <div class="sray-stat-item">
                                <span class="label"><?php _e('Health:', 'sray-wp-cloner'); ?></span>
                                <span class="value">
                                    <?php 
                                    $health = $connection['health_score'] ?? 0;
                                    $healthClass = $health >= 80 ? 'good' : ($health >= 50 ? 'warning' : 'bad');
                                    ?>
                                    <span class="health-indicator <?php echo $healthClass; ?>">
                                        <?php echo esc_html($health); ?>%
                                    </span>
                                </span>
                            </div>
                            
                            <div class="sray-stat-item">
                                <span class="label"><?php _e('Latency:', 'sray-wp-cloner'); ?></span>
                                <span class="value">
                                    <?php echo esc_html($connection['last_latency'] ?? '-'); ?>ms
                                </span>
                            </div>
                            
                            <div class="sray-stat-item">
                                <span class="label"><?php _e('Last Sync:', 'sray-wp-cloner'); ?></span>
                                <span class="value">
                                    <?php 
                                    if (!empty($connection['last_sync_at'])) {
                                        echo esc_html(human_time_diff(strtotime($connection['last_sync_at']), current_time('timestamp'))) . ' ' . __('ago', 'sray-wp-cloner');
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </span>
                            </div>
                        </div>
                        
                        <?php if ($connection['auto_sync']): ?>
                            <div class="sray-auto-sync-indicator">
                                <span class="dashicons dashicons-update-alt"></span>
                                <?php 
                                printf(
                                    __('Auto sync: %s', 'sray-wp-cloner'),
                                    esc_html($connection['sync_interval'])
                                );
                                ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Footer -->
                    <div class="sray-connection-footer">
                        <small>
                            <?php 
                            printf(
                                __('Created: %s', 'sray-wp-cloner'),
                                esc_html(date_i18n(get_option('date_format'), strtotime($connection['created_at'])))
                            );
                            ?>
                        </small>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<style>
/* Stats Cards */
.sray-stats-cards {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
    gap: 20px;
    margin-bottom: 30px;
}

.sray-stat-card {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 20px;
    display: flex;
    align-items: center;
    gap: 15px;
    box-shadow: 0 1px 3px rgba(0,0,0,0.05);
    transition: all 0.3s ease;
}

.sray-stat-card:hover {
    box-shadow: 0 4px 8px rgba(0,0,0,0.1);
    transform: translateY(-2px);
}

.sray-stat-icon {
    font-size: 32px;
    opacity: 0.8;
}

.sray-stat-content {
    flex: 1;
}

.sray-stat-value {
    font-size: 28px;
    font-weight: bold;
    line-height: 1;
    margin-bottom: 5px;
}

.sray-stat-label {
    font-size: 12px;
    color: #666;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.sray-stat-success { border-left: 4px solid #46b450; }
.sray-stat-warning { border-left: 4px solid #ffb900; }
.sray-stat-info { border-left: 4px solid #00a0d2; }

/* Empty State */
.sray-empty-state {
    text-align: center;
    padding: 60px 20px;
    background: #fafafa;
    border: 2px dashed #ddd;
    border-radius: 8px;
}

.sray-empty-icon {
    font-size: 80px;
    margin-bottom: 20px;
    opacity: 0.5;
}

.sray-empty-state h3 {
    margin-bottom: 10px;
    color: #333;
}

.sray-empty-state p {
    color: #666;
    max-width: 500px;
    margin: 0 auto 30px;
}

/* Connections Grid */
.sray-connections-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(350px, 1fr));
    gap: 20px;
}

.sray-connection-card {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    overflow: hidden;
    transition: all 0.3s ease;
}

.sray-connection-card:hover {
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    transform: translateY(-2px);
}

.sray-connection-card.is-active {
    border-left: 4px solid #46b450;
}

.sray-connection-card.is-inactive {
    border-left: 4px solid #dc3232;
    opacity: 0.7;
}

/* Connection Header */
.sray-connection-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 15px 20px;
    background: #f9f9f9;
    border-bottom: 1px solid #e0e0e0;
}

.sray-connection-status {
    display: flex;
    align-items: center;
    gap: 10px;
}

.sray-status-indicator {
    width: 10px;
    height: 10px;
    border-radius: 50%;
    display: inline-block;
}

.sray-status-indicator.online {
    background: #46b450;
    box-shadow: 0 0 0 3px rgba(70, 180, 80, 0.2);
}

.sray-status-indicator.offline {
    background: #dc3232;
    box-shadow: 0 0 0 3px rgba(220, 50, 50, 0.2);
}

.sray-connection-actions {
    display: flex;
    gap: 5px;
}

/* Connection Body */
.sray-connection-body {
    padding: 20px;
}

.sray-connection-url {
    display: flex;
    align-items: center;
    gap: 8px;
    margin-bottom: 15px;
    font-size: 14px;
}

.sray-connection-url a {
    color: #0073aa;
    text-decoration: none;
    word-break: break-all;
}

.sray-connection-url a:hover {
    text-decoration: underline;
}

.sray-connection-description {
    font-size: 13px;
    color: #666;
    margin-bottom: 15px;
    line-height: 1.5;
}

.sray-sync-options {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 15px;
}

.sray-badge {
    display: inline-block;
    padding: 4px 10px;
    background: #f0f0f0;
    border-radius: 12px;
    font-size: 11px;
    font-weight: 500;
}

.sray-connection-stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 15px;
    padding-top: 15px;
    border-top: 1px solid #f0f0f0;
}

.sray-stat-item {
    display: flex;
    flex-direction: column;
    gap: 5px;
}

.sray-stat-item .label {
    font-size: 11px;
    color: #666;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

.sray-stat-item .value {
    font-size: 14px;
    font-weight: 600;
}

.health-indicator {
    padding: 2px 8px;
    border-radius: 10px;
    font-size: 12px;
}

.health-indicator.good {
    background: #d4edda;
    color: #155724;
}

.health-indicator.warning {
    background: #fff3cd;
    color: #856404;
}

.health-indicator.bad {
    background: #f8d7da;
    color: #721c24;
}

.sray-auto-sync-indicator {
    display: flex;
    align-items: center;
    gap: 5px;
    margin-top: 15px;
    padding: 8px 12px;
    background: #e7f5ff;
    border-radius: 4px;
    font-size: 12px;
    color: #0073aa;
}

/* Connection Footer */
.sray-connection-footer {
    padding: 10px 20px;
    background: #f9f9f9;
    border-top: 1px solid #e0e0e0;
    font-size: 12px;
    color: #666;
}

/* Responsive */
@media (max-width: 782px) {
    .sray-connections-grid {
        grid-template-columns: 1fr;
    }
    
    .sray-connection-stats {
        grid-template-columns: 1fr;
    }
}
</style>

<script>
jQuery(document).ready(function($) {
    // Add first connection button
    $('#sray-add-first-connection').on('click', function() {
        $('#sray-add-connection').trigger('click');
    });
    
    // Edit connection
    $('.sray-edit-connection').on('click', function() {
        const connectionId = $(this).data('connection-id');
        // TODO: Load connection data and populate modal
        $('#sray-modal-title').text('<?php _e('Edit Connection', 'sray-wp-cloner'); ?>');
        $('#connection-id').val(connectionId);
        $('#sray-connection-modal').fadeIn();
    });
    
    // Delete connection
    $('.sray-delete-connection').on('click', function() {
        if (!confirm('<?php _e('Are you sure you want to delete this connection?', 'sray-wp-cloner'); ?>')) {
            return;
        }
        
        const connectionId = $(this).data('connection-id');
        const $card = $(this).closest('.sray-connection-card');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_delete_connection',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>',
                connection_id: connectionId
            },
            success: function(response) {
                if (response.success) {
                    $card.fadeOut(function() {
                        $(this).remove();
                    });
                } else {
                    alert(response.data.message);
                }
            }
        });
    });
    
    // Sync connection
    $('.sray-sync-connection').on('click', function() {
        const connectionId = $(this).data('connection-id');
        const $btn = $(this);
        
        $btn.prop('disabled', true).text('⏳');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_sync_connection',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>',
                connection_id: connectionId
            },
            success: function(response) {
                if (response.success) {
                    alert('<?php _e('Sync started successfully', 'sray-wp-cloner'); ?>');
                } else {
                    alert(response.data.message);
                }
            },
            complete: function() {
                $btn.prop('disabled', false).text('🔄');
            }
        });
    });
});
</script>
