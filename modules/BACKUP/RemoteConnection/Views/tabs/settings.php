<?php
/**
 * Tab: Settings
 * 
 * Configuración global del módulo RemoteConnection
 */

if (!defined('ABSPATH')) {
    exit;
}

// Get current settings
$settings = [
    'enable_cors' => get_option('sray_wpc_enable_cors', false),
    'rate_limit' => get_option('sray_wpc_rate_limit', 60),
    'token_lifetime' => get_option('sray_wpc_token_lifetime', 3600),
    'monitor_interval' => get_option('sray_wpc_monitor_interval', 300),
    'monitor_email' => get_option('sray_wpc_monitor_email', get_option('admin_email')),
    'chunk_size' => get_option('sray_wpc_chunk_size', 5),
    'enable_encryption' => get_option('sray_wpc_enable_encryption', true),
    'enable_compression' => get_option('sray_wpc_enable_compression', true),
    'auto_backup' => get_option('sray_wpc_auto_backup', true),
    'enable_monitor' => get_option('sray_wpc_enable_monitor', true),
    'log_retention_days' => get_option('sray_wpc_log_retention_days', 30),
    'max_retries' => get_option('sray_wpc_max_retries', 3),
];
?>

<div class="sray-settings-tab">
    <form method="post" action="" id="sray-settings-form">
        <?php wp_nonce_field('sray_wpc_remote'); ?>
        <input type="hidden" name="action" value="save_settings">
        
        <!-- API Settings -->
        <div class="sray-settings-section">
            <h3><?php _e('API Configuration', 'sray-wp-cloner'); ?></h3>
            <p class="description">
                <?php _e('Configure how the Remote Connection API behaves.', 'sray-wp-cloner'); ?>
            </p>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="enable-cors">
                            <?php _e('Enable CORS', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" 
                                   id="enable-cors" 
                                   name="enable_cors" 
                                   value="1" 
                                   <?php checked($settings['enable_cors']); ?>>
                            <?php _e('Allow Cross-Origin Resource Sharing', 'sray-wp-cloner'); ?>
                        </label>
                        <p class="description">
                            <?php _e('Enable this if you need to access the API from different domains.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="rate-limit">
                            <?php _e('Rate Limit', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="number" 
                               id="rate-limit" 
                               name="rate_limit" 
                               value="<?php echo esc_attr($settings['rate_limit']); ?>" 
                               min="1" 
                               max="1000" 
                               class="small-text">
                        <span><?php _e('requests per minute', 'sray-wp-cloner'); ?></span>
                        <p class="description">
                            <?php _e('Maximum number of API requests allowed per minute per connection.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="token-lifetime">
                            <?php _e('Token Lifetime', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="number" 
                               id="token-lifetime" 
                               name="token_lifetime" 
                               value="<?php echo esc_attr($settings['token_lifetime']); ?>" 
                               min="300" 
                               max="86400" 
                               class="small-text">
                        <span><?php _e('seconds', 'sray-wp-cloner'); ?></span>
                        <p class="description">
                            <?php _e('How long authentication tokens remain valid (3600 = 1 hour).', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="max-retries">
                            <?php _e('Max Retries', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="number" 
                               id="max-retries" 
                               name="max_retries" 
                               value="<?php echo esc_attr($settings['max_retries']); ?>" 
                               min="0" 
                               max="10" 
                               class="small-text">
                        <p class="description">
                            <?php _e('Number of retry attempts for failed API requests.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Transfer Settings -->
        <div class="sray-settings-section">
            <h3><?php _e('Transfer Settings', 'sray-wp-cloner'); ?></h3>
            <p class="description">
                <?php _e('Configure data transfer and synchronization options.', 'sray-wp-cloner'); ?>
            </p>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="chunk-size">
                            <?php _e('Chunk Size', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="number" 
                               id="chunk-size" 
                               name="chunk_size" 
                               value="<?php echo esc_attr($settings['chunk_size']); ?>" 
                               min="1" 
                               max="50" 
                               class="small-text">
                        <span><?php _e('MB', 'sray-wp-cloner'); ?></span>
                        <p class="description">
                            <?php _e('Size of data chunks for transfer. Smaller chunks are more reliable but slower.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="enable-compression">
                            <?php _e('Enable Compression', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" 
                                   id="enable-compression" 
                                   name="enable_compression" 
                                   value="1" 
                                   <?php checked($settings['enable_compression']); ?>>
                            <?php _e('Compress data during transfer', 'sray-wp-cloner'); ?>
                        </label>
                        <p class="description">
                            <?php _e('Reduces bandwidth usage but increases CPU load.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="enable-encryption">
                            <?php _e('Enable Encryption', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" 
                                   id="enable-encryption" 
                                   name="enable_encryption" 
                                   value="1" 
                                   <?php checked($settings['enable_encryption']); ?>>
                            <?php _e('Encrypt sensitive data during transfer', 'sray-wp-cloner'); ?>
                        </label>
                        <p class="description">
                            <?php _e('Recommended for production environments.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="auto-backup">
                            <?php _e('Auto Backup', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" 
                                   id="auto-backup" 
                                   name="auto_backup" 
                                   value="1" 
                                   <?php checked($settings['auto_backup']); ?>>
                            <?php _e('Create automatic backup before sync', 'sray-wp-cloner'); ?>
                        </label>
                        <p class="description">
                            <?php _e('Automatically backup database before each synchronization.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Monitor Settings -->
        <div class="sray-settings-section">
            <h3><?php _e('Monitor Settings', 'sray-wp-cloner'); ?></h3>
            <p class="description">
                <?php _e('Configure connection monitoring and health checks.', 'sray-wp-cloner'); ?>
            </p>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="enable-monitor">
                            <?php _e('Enable Monitor', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" 
                                   id="enable-monitor" 
                                   name="enable_monitor" 
                                   value="1" 
                                   <?php checked($settings['enable_monitor']); ?>>
                            <?php _e('Enable automatic connection monitoring', 'sray-wp-cloner'); ?>
                        </label>
                        <p class="description">
                            <?php _e('Periodically check connection health and uptime.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="monitor-interval">
                            <?php _e('Check Interval', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <select name="monitor_interval" id="monitor-interval">
                            <option value="60" <?php selected($settings['monitor_interval'], 60); ?>>
                                <?php _e('Every minute', 'sray-wp-cloner'); ?>
                            </option>
                            <option value="300" <?php selected($settings['monitor_interval'], 300); ?>>
                                <?php _e('Every 5 minutes', 'sray-wp-cloner'); ?>
                            </option>
                            <option value="600" <?php selected($settings['monitor_interval'], 600); ?>>
                                <?php _e('Every 10 minutes', 'sray-wp-cloner'); ?>
                            </option>
                            <option value="1800" <?php selected($settings['monitor_interval'], 1800); ?>>
                                <?php _e('Every 30 minutes', 'sray-wp-cloner'); ?>
                            </option>
                            <option value="3600" <?php selected($settings['monitor_interval'], 3600); ?>>
                                <?php _e('Every hour', 'sray-wp-cloner'); ?>
                            </option>
                        </select>
                        <p class="description">
                            <?php _e('How often to check connection health.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <label for="monitor-email">
                            <?php _e('Notification Email', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="email" 
                               id="monitor-email" 
                               name="monitor_email" 
                               value="<?php echo esc_attr($settings['monitor_email']); ?>" 
                               class="regular-text">
                        <p class="description">
                            <?php _e('Email address to receive connection health notifications.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Logging Settings -->
        <div class="sray-settings-section">
            <h3><?php _e('Logging & Maintenance', 'sray-wp-cloner'); ?></h3>
            <p class="description">
                <?php _e('Configure logging and data retention policies.', 'sray-wp-cloner'); ?>
            </p>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="log-retention-days">
                            <?php _e('Log Retention', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <input type="number" 
                               id="log-retention-days" 
                               name="log_retention_days" 
                               value="<?php echo esc_attr($settings['log_retention_days']); ?>" 
                               min="1" 
                               max="365" 
                               class="small-text">
                        <span><?php _e('days', 'sray-wp-cloner'); ?></span>
                        <p class="description">
                            <?php _e('How long to keep sync logs and history. Older logs will be automatically deleted.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <?php _e('Maintenance', 'sray-wp-cloner'); ?>
                    </th>
                    <td>
                        <button type="button" class="button" id="clear-old-logs">
                            <?php _e('Clear Old Logs', 'sray-wp-cloner'); ?>
                        </button>
                        <button type="button" class="button" id="optimize-tables">
                            <?php _e('Optimize Database Tables', 'sray-wp-cloner'); ?>
                        </button>
                        <p class="description">
                            <?php _e('Perform maintenance tasks to keep the plugin running smoothly.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Debug Settings -->
        <div class="sray-settings-section">
            <h3><?php _e('Debug & Development', 'sray-wp-cloner'); ?></h3>
            <p class="description">
                <?php _e('Advanced settings for debugging and development.', 'sray-wp-cloner'); ?>
            </p>
            
            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="enable-debug">
                            <?php _e('Debug Mode', 'sray-wp-cloner'); ?>
                        </label>
                    </th>
                    <td>
                        <label>
                            <input type="checkbox" 
                                   id="enable-debug" 
                                   name="enable_debug" 
                                   value="1" 
                                   <?php checked(get_option('sray_wpc_enable_debug', false)); ?>>
                            <?php _e('Enable detailed logging', 'sray-wp-cloner'); ?>
                        </label>
                        <p class="description">
                            <strong><?php _e('Warning:', 'sray-wp-cloner'); ?></strong>
                            <?php _e('Debug mode may affect performance. Only enable when troubleshooting.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
                
                <tr>
                    <th scope="row">
                        <?php _e('System Info', 'sray-wp-cloner'); ?>
                    </th>
                    <td>
                        <button type="button" class="button" id="show-system-info">
                            <?php _e('Show System Information', 'sray-wp-cloner'); ?>
                        </button>
                        <p class="description">
                            <?php _e('Display technical information useful for troubleshooting.', 'sray-wp-cloner'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Save Button -->
        <p class="submit">
            <button type="submit" class="button button-primary button-hero">
                <?php _e('Save Settings', 'sray-wp-cloner'); ?>
            </button>
            <button type="button" class="button button-secondary" id="reset-settings">
                <?php _e('Reset to Defaults', 'sray-wp-cloner'); ?>
            </button>
        </p>
    </form>
</div>

<!-- Modal: System Info -->
<div id="sray-system-info-modal" class="sray-modal" style="display:none;">
    <div class="sray-modal-content" style="max-width: 700px;">
        <div class="sray-modal-header">
            <h2><?php _e('System Information', 'sray-wp-cloner'); ?></h2>
            <button type="button" class="sray-modal-close">&times;</button>
        </div>
        
        <div class="sray-modal-body">
            <div id="system-info-content">
                <?php _e('Loading...', 'sray-wp-cloner'); ?>
            </div>
        </div>
        
        <div class="sray-modal-footer">
            <button type="button" class="button button-primary" id="copy-system-info">
                <?php _e('Copy to Clipboard', 'sray-wp-cloner'); ?>
            </button>
            <button type="button" class="button sray-modal-close">
                <?php _e('Close', 'sray-wp-cloner'); ?>
            </button>
        </div>
    </div>
</div>

<style>
.sray-settings-section {
    background: #fff;
    border: 1px solid #e0e0e0;
    border-radius: 8px;
    padding: 25px;
    margin-bottom: 25px;
}

.sray-settings-section h3 {
    margin-top: 0;
    margin-bottom: 10px;
    font-size: 18px;
    border-bottom: 2px solid #0073aa;
    padding-bottom: 10px;
}

.sray-settings-section > .description {
    margin-bottom: 20px;
    color: #666;
}

.form-table th {
    width: 250px;
    font-weight: 600;
}

.form-table td {
    position: relative;
}

.form-table .description {
    margin-top: 8px;
    font-size: 13px;
}

.submit {
    margin-top: 30px;
    padding-top: 20px;
    border-top: 2px solid #e0e0e0;
}

#system-info-content {
    background: #f9f9f9;
    border: 1px solid #ddd;
    padding: 15px;
    font-family: 'Courier New', monospace;
    font-size: 12px;
    max-height: 400px;
    overflow-y: auto;
    white-space: pre-wrap;
}
</style>

<script>
jQuery(document).ready(function($) {
    // Clear old logs
    $('#clear-old-logs').on('click', function() {
        if (!confirm('<?php _e('Are you sure you want to clear old logs?', 'sray-wp-cloner'); ?>')) {
            return;
        }
        
        const $btn = $(this);
        $btn.prop('disabled', true).text('<?php _e('Clearing...', 'sray-wp-cloner'); ?>');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_clear_old_logs',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    alert('<?php _e('Old logs cleared successfully', 'sray-wp-cloner'); ?>');
                } else {
                    alert(response.data.message);
                }
            },
            complete: function() {
                $btn.prop('disabled', false).text('<?php _e('Clear Old Logs', 'sray-wp-cloner'); ?>');
            }
        });
    });
    
    // Optimize tables
    $('#optimize-tables').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).text('<?php _e('Optimizing...', 'sray-wp-cloner'); ?>');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_optimize_tables',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    alert('<?php _e('Database tables optimized successfully', 'sray-wp-cloner'); ?>');
                } else {
                    alert(response.data.message);
                }
            },
            complete: function() {
                $btn.prop('disabled', false).text('<?php _e('Optimize Database Tables', 'sray-wp-cloner'); ?>');
            }
        });
    });
    
    // Show system info
    $('#show-system-info').on('click', function() {
        $('#sray-system-info-modal').fadeIn();
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_get_system_info',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    $('#system-info-content').text(response.data.info);
                } else {
                    $('#system-info-content').text('<?php _e('Error loading system information', 'sray-wp-cloner'); ?>');
                }
            }
        });
    });
    
    // Copy system info
    $('#copy-system-info').on('click', function() {
        const text = $('#system-info-content').text();
        navigator.clipboard.writeText(text).then(function() {
            alert('<?php _e('System information copied to clipboard', 'sray-wp-cloner'); ?>');
        });
    });
    
    // Reset settings
    $('#reset-settings').on('click', function() {
        if (!confirm('<?php _e('Are you sure you want to reset all settings to defaults?', 'sray-wp-cloner'); ?>')) {
            return;
        }
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_reset_settings',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data.message);
                }
            }
        });
    });
    
    // Form validation
    $('#sray-settings-form').on('submit', function(e) {
        const rateLimit = parseInt($('#rate-limit').val());
        const tokenLifetime = parseInt($('#token-lifetime').val());
        const chunkSize = parseInt($('#chunk-size').val());
        
        if (rateLimit < 1 || rateLimit > 1000) {
            alert('<?php _e('Rate limit must be between 1 and 1000', 'sray-wp-cloner'); ?>');
            e.preventDefault();
            return false;
        }
        
        if (tokenLifetime < 300 || tokenLifetime > 86400) {
            alert('<?php _e('Token lifetime must be between 300 and 86400 seconds', 'sray-wp-cloner'); ?>');
            e.preventDefault();
            return false;
        }
        
        if (chunkSize < 1 || chunkSize > 50) {
            alert('<?php _e('Chunk size must be between 1 and 50 MB', 'sray-wp-cloner'); ?>');
            e.preventDefault();
            return false;
        }
    });
});
</script>
