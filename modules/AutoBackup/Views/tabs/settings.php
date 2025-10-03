<?php
/**
 * Tab: General Settings
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="sray-wpc-settings-config">
    
    <form id="sray-wpc-settings-form" class="sray-wpc-form">
        
        <!-- Retention Policy -->
        <div class="form-section">
            <h3>
                <span class="dashicons dashicons-calendar-alt"></span>
                <?php _e('Retention Policy', 'sray-wp-cloner'); ?>
            </h3>
            <p class="section-description">
                <?php _e('Automatically delete old backups to save disk space', 'sray-wp-cloner'); ?>
            </p>
            
            <div class="form-row">
                <label for="retention-days">
                    <?php _e('Keep backups for:', 'sray-wp-cloner'); ?>
                </label>
                <input type="number" 
                       name="retention_days" 
                       id="retention-days"
                       value="<?php echo esc_attr($config['retention_days'] ?? 30); ?>"
                       min="1"
                       max="365"
                       class="small-text">
                <span><?php _e('days', 'sray-wp-cloner'); ?></span>
                <p class="description">
                    <?php _e('Backups older than this will be automatically deleted', 'sray-wp-cloner'); ?>
                </p>
            </div>
            
            <div class="form-row">
                <label for="retention-count">
                    <?php _e('Maximum number of backups:', 'sray-wp-cloner'); ?>
                </label>
                <input type="number" 
                       name="retention_count" 
                       id="retention-count"
                       value="<?php echo esc_attr($config['retention_count'] ?? 10); ?>"
                       min="1"
                       max="100"
                       class="small-text">
                <span><?php _e('backups', 'sray-wp-cloner'); ?></span>
                <p class="description">
                    <?php _e('Keep only the most recent N backups. Older ones will be deleted.', 'sray-wp-cloner'); ?>
                </p>
            </div>
            
            <div class="info-box info-box-warning">
                <span class="dashicons dashicons-info"></span>
                <div>
                    <strong><?php _e('Note:', 'sray-wp-cloner'); ?></strong>
                    <?php _e('Retention policy applies whichever limit is reached first (days OR count).', 'sray-wp-cloner'); ?>
                </div>
            </div>
        </div>

        <!-- Email Notifications -->
        <div class="form-section">
            <h3>
                <span class="dashicons dashicons-email"></span>
                <?php _e('Email Notifications', 'sray-wp-cloner'); ?>
            </h3>
            <p class="section-description">
                <?php _e('Receive email notifications about backup operations', 'sray-wp-cloner'); ?>
            </p>
            
            <div class="form-row toggle-row">
                <label class="toggle-label">
                    <input type="checkbox" 
                           name="email_notifications" 
                           id="email-notifications"
                           <?php checked($config['email_notifications'] ?? false); ?>>
                    <span class="toggle-slider"></span>
                    <span class="toggle-text">
                        <?php _e('Enable email notifications', 'sray-wp-cloner'); ?>
                    </span>
                </label>
            </div>
            
            <div id="email-options" style="<?php echo !($config['email_notifications'] ?? false) ? 'display:none;' : ''; ?>">
                
                <div class="form-row">
                    <label for="notification-email">
                        <?php _e('Notification Email:', 'sray-wp-cloner'); ?>
                    </label>
                    <input type="email" 
                           name="notification_email" 
                           id="notification-email"
                           value="<?php echo esc_attr($config['notification_email'] ?? get_option('admin_email')); ?>"
                           class="regular-text">
                    <p class="description">
                        <?php _e('Email address to receive notifications', 'sray-wp-cloner'); ?>
                    </p>
                </div>
                
                <div class="form-row">
                    <label>
                        <input type="checkbox" 
                               name="email_on_success" 
                               <?php checked($config['email_on_success'] ?? false); ?>>
                        <?php _e('Send notification on successful backup', 'sray-wp-cloner'); ?>
                    </label>
                </div>
                
                <div class="form-row">
                    <label>
                        <input type="checkbox" 
                               name="email_on_failure" 
                               <?php checked($config['email_on_failure'] ?? true); ?>>
                        <?php _e('Send notification on backup failure', 'sray-wp-cloner'); ?>
                    </label>
                </div>
                
            </div>
        </div>

        <!-- Performance Settings -->
        <div class="form-section">
            <h3>
                <span class="dashicons dashicons-performance"></span>
                <?php _e('Performance & Limits', 'sray-wp-cloner'); ?>
            </h3>
            
            <div class="form-row">
                <label for="max-execution-time">
                    <?php _e('Max Execution Time:', 'sray-wp-cloner'); ?>
                </label>
                <input type="number" 
                       name="max_execution_time" 
                       id="max-execution-time"
                       value="<?php echo esc_attr($config['max_execution_time'] ?? 300); ?>"
                       min="60"
                       max="3600"
                       class="small-text">
                <span><?php _e('seconds', 'sray-wp-cloner'); ?></span>
                <p class="description">
                    <?php _e('Maximum time allowed for backup operations', 'sray-wp-cloner'); ?>
                </p>
            </div>
            
            <div class="form-row">
                <label for="memory-limit">
                    <?php _e('Memory Limit:', 'sray-wp-cloner'); ?>
                </label>
                <input type="number" 
                       name="memory_limit" 
                       id="memory-limit"
                       value="<?php echo esc_attr($config['memory_limit'] ?? 256); ?>"
                       min="128"
                       max="1024"
                       step="64"
                       class="small-text">
                <span><?php _e('MB', 'sray-wp-cloner'); ?></span>
                <p class="description">
                    <?php _e('Memory limit for backup operations', 'sray-wp-cloner'); ?>
                </p>
            </div>
        </div>

        <!-- Database Settings -->
        <div class="form-section">
            <h3>
                <span class="dashicons dashicons-database"></span>
                <?php _e('Database Backup Options', 'sray-wp-cloner'); ?>
            </h3>
            
            <div class="form-row">
                <label>
                    <input type="checkbox" 
                           name="db_extended_insert" 
                           <?php checked($config['db_extended_insert'] ?? true); ?>>
                    <?php _e('Use extended INSERT statements', 'sray-wp-cloner'); ?>
                </label>
                <p class="description">
                    <?php _e('Faster exports but less readable SQL', 'sray-wp-cloner'); ?>
                </p>
            </div>
            
            <div class="form-row">
                <label>
                    <input type="checkbox" 
                           name="db_add_drop_table" 
                           <?php checked($config['db_add_drop_table'] ?? true); ?>>
                    <?php _e('Add DROP TABLE statements', 'sray-wp-cloner'); ?>
                </label>
                <p class="description">
                    <?php _e('Recommended for clean restores', 'sray-wp-cloner'); ?>
                </p>
            </div>
            
            <div class="form-row">
                <label>
                    <input type="checkbox" 
                           name="db_lock_tables" 
                           <?php checked($config['db_lock_tables'] ?? false); ?>>
                    <?php _e('Lock tables during backup', 'sray-wp-cloner'); ?>
                </label>
                <p class="description">
                    <?php _e('Ensures consistency but may affect performance', 'sray-wp-cloner'); ?>
                </p>
            </div>
        </div>

        <!-- Exclusions -->
        <div class="form-section">
            <h3>
                <span class="dashicons dashicons-dismiss"></span>
                <?php _e('File Exclusions', 'sray-wp-cloner'); ?>
            </h3>
            
            <div class="form-row">
                <label for="exclude-patterns">
                    <?php _e('Exclude files matching patterns:', 'sray-wp-cloner'); ?>
                </label>
                <textarea name="exclude_patterns" 
                          id="exclude-patterns"
                          rows="6"
                          class="large-text code"
                          placeholder="*.log
*.tmp
cache/*
node_modules/*"><?php echo esc_textarea($config['exclude_patterns'] ?? '*.log
*.tmp
*cache*
*backup*'); ?></textarea>
                <p class="description">
                    <?php _e('One pattern per line. Use * as wildcard.', 'sray-wp-cloner'); ?>
                </p>
            </div>
        </div>

        <!-- System Information -->
        <div class="form-section">
            <h3>
                <span class="dashicons dashicons-info"></span>
                <?php _e('System Information', 'sray-wp-cloner'); ?>
            </h3>
            
            <div class="system-info-grid">
                <div class="info-item">
                    <strong><?php _e('PHP Version:', 'sray-wp-cloner'); ?></strong>
                    <span><?php echo phpversion(); ?></span>
                </div>
                
                <div class="info-item">
                    <strong><?php _e('PHP Memory Limit:', 'sray-wp-cloner'); ?></strong>
                    <span><?php echo ini_get('memory_limit'); ?></span>
                </div>
                
                <div class="info-item">
                    <strong><?php _e('Max Execution Time:', 'sray-wp-cloner'); ?></strong>
                    <span><?php echo ini_get('max_execution_time'); ?>s</span>
                </div>
                
                <div class="info-item">
                    <strong><?php _e('Available Disk Space:', 'sray-wp-cloner'); ?></strong>
                    <span><?php echo size_format(disk_free_space(ABSPATH)); ?></span>
                </div>
                
                <div class="info-item">
                    <strong><?php _e('WP-Cron Status:', 'sray-wp-cloner'); ?></strong>
                    <span>
                        <?php 
                        if (defined('DISABLE_WP_CRON') && DISABLE_WP_CRON) {
                            echo '<span class="status-badge status-warning">' . 
                                 __('Disabled', 'sray-wp-cloner') . '</span>';
                        } else {
                            echo '<span class="status-badge status-ok">' . 
                                 __('Enabled', 'sray-wp-cloner') . '</span>';
                        }
                        ?>
                    </span>
                </div>
                
                <div class="info-item">
                    <strong><?php _e('Database Size:', 'sray-wp-cloner'); ?></strong>
                    <span>
                        <?php
                        global $wpdb;
                        $result = $wpdb->get_results("SHOW TABLE STATUS", ARRAY_A);
                        $total = 0;
                        foreach ($result as $row) {
                            $total += $row['Data_length'] + $row['Index_length'];
                        }
                        echo size_format($total);
                        ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Save Button -->
        <div class="form-actions">
            <button type="submit" class="button button-primary button-large">
                <span class="dashicons dashicons-saved"></span>
                <?php _e('Save All Settings', 'sray-wp-cloner'); ?>
            </button>
            
            <button type="button" class="button" id="reset-settings">
                <span class="dashicons dashicons-undo"></span>
                <?php _e('Reset to Defaults', 'sray-wp-cloner'); ?>
            </button>
        </div>
        
    </form>
    
</div>

<script>
jQuery(document).ready(function($) {
    
    // Toggle email options
    $('#email-notifications').on('change', function() {
        if ($(this).is(':checked')) {
            $('#email-options').slideDown();
        } else {
            $('#email-options').slideUp();
        }
    });
    
    // Reset settings
    $('#reset-settings').on('click', function() {
        if (confirm(srayAutoBackup.strings.confirmReset || 'Are you sure you want to reset all settings to defaults?')) {
            // Implementar reset
            alert('Reset functionality coming soon');
        }
    });
    
});
</script>
