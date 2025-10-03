<?php
/**
 * Vista de Settings
 * 
 * @var array $settings Configuración actual
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap sray-wpc-settings-wrap">
    <h1><?php _e('SRAY WP Cloner - Settings', 'sray-wp-cloner'); ?></h1>
    
    <form method="post" action="">
        <?php wp_nonce_field('sray_wpc_settings'); ?>
        
        <div class="sray-wpc-settings-container">
            
            <!-- General Settings -->
            <div class="sray-wpc-card">
                <h2><?php _e('General Settings', 'sray-wp-cloner'); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="site_name"><?php _e('Site Name', 'sray-wp-cloner'); ?></label>
                        </th>
                        <td>
                            <input type="text" 
                                   id="site_name" 
                                   name="site_name" 
                                   value="<?php echo esc_attr($settings['general']['site_name'] ?? get_bloginfo('name')); ?>" 
                                   class="regular-text">
                            <p class="description"><?php _e('Name to identify this site in remote connections.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="admin_email"><?php _e('Admin Email', 'sray-wp-cloner'); ?></label>
                        </th>
                        <td>
                            <input type="email" 
                                   id="admin_email" 
                                   name="admin_email" 
                                   value="<?php echo esc_attr($settings['general']['admin_email'] ?? get_option('admin_email')); ?>" 
                                   class="regular-text">
                            <p class="description"><?php _e('Email for notifications and alerts.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Security Settings -->
            <div class="sray-wpc-card">
                <h2><?php _e('Security Settings', 'sray-wp-cloner'); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('API Access', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="enable_api" 
                                       value="1" 
                                       <?php checked(!empty($settings['security']['enable_api'])); ?>>
                                <?php _e('Enable REST API endpoints', 'sray-wp-cloner'); ?>
                            </label>
                            <p class="description"><?php _e('Allow remote sites to connect via API.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('SSL Requirement', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="require_ssl" 
                                       value="1" 
                                       <?php checked(!empty($settings['security']['require_ssl'])); ?>>
                                <?php _e('Require SSL/HTTPS for API connections', 'sray-wp-cloner'); ?>
                            </label>
                            <p class="description"><?php _e('Recommended for production environments.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('CORS', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="enable_cors" 
                                       value="1" 
                                       <?php checked(!empty($settings['security']['enable_cors'])); ?>>
                                <?php _e('Enable Cross-Origin Resource Sharing', 'sray-wp-cloner'); ?>
                            </label>
                            <p class="description"><?php _e('Allow API access from different domains.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Backup Settings -->
            <div class="sray-wpc-card">
                <h2><?php _e('Backup Settings', 'sray-wp-cloner'); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Auto Backup', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="auto_backup" 
                                       value="1" 
                                       <?php checked(!empty($settings['backup']['auto_backup'])); ?>>
                                <?php _e('Create automatic backup before sync operations', 'sray-wp-cloner'); ?>
                            </label>
                            <p class="description"><?php _e('Recommended to prevent data loss.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="retention_days"><?php _e('Retention Period', 'sray-wp-cloner'); ?></label>
                        </th>
                        <td>
                            <input type="number" 
                                   id="retention_days" 
                                   name="retention_days" 
                                   value="<?php echo esc_attr($settings['backup']['retention_days'] ?? 30); ?>" 
                                   min="1" 
                                   max="365" 
                                   class="small-text">
                            <?php _e('days', 'sray-wp-cloner'); ?>
                            <p class="description"><?php _e('How long to keep backup files.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- Logging Settings -->
            <div class="sray-wpc-card">
                <h2><?php _e('Logging Settings', 'sray-wp-cloner'); ?></h2>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Enable Logging', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="logs_enabled" 
                                       value="1" 
                                       <?php checked(!empty($settings['logs']['enabled'])); ?>>
                                <?php _e('Enable activity logging', 'sray-wp-cloner'); ?>
                            </label>
                            <p class="description"><?php _e('Log all plugin operations for debugging.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="log_level"><?php _e('Log Level', 'sray-wp-cloner'); ?></label>
                        </th>
                        <td>
                            <select id="log_level" name="log_level">
                                <option value="debug" <?php selected($settings['logs']['level'] ?? 'info', 'debug'); ?>>
                                    <?php _e('Debug (All messages)', 'sray-wp-cloner'); ?>
                                </option>
                                <option value="info" <?php selected($settings['logs']['level'] ?? 'info', 'info'); ?>>
                                    <?php _e('Info (Normal operations)', 'sray-wp-cloner'); ?>
                                </option>
                                <option value="warning" <?php selected($settings['logs']['level'] ?? 'info', 'warning'); ?>>
                                    <?php _e('Warning (Potential issues)', 'sray-wp-cloner'); ?>
                                </option>
                                <option value="error" <?php selected($settings['logs']['level'] ?? 'info', 'error'); ?>>
                                    <?php _e('Error (Only errors)', 'sray-wp-cloner'); ?>
                                </option>
                            </select>
                            <p class="description"><?php _e('Minimum level of messages to log.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                </table>
            </div>
            
            <!-- System Information -->
            <div class="sray-wpc-card">
                <h2><?php _e('System Information', 'sray-wp-cloner'); ?></h2>
                
                <table class="widefat">
                    <tbody>
                        <tr>
                            <td><strong><?php _e('Plugin Version:', 'sray-wp-cloner'); ?></strong></td>
                            <td><?php echo esc_html(SRAY_WPC_VERSION); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php _e('PHP Version:', 'sray-wp-cloner'); ?></strong></td>
                            <td><?php echo esc_html(PHP_VERSION); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php _e('WordPress Version:', 'sray-wp-cloner'); ?></strong></td>
                            <td><?php echo esc_html(get_bloginfo('version')); ?></td>
                        </tr>
                        <tr>
                            <td><strong><?php _e('Database Tables:', 'sray-wp-cloner'); ?></strong></td>
                            <td>
                                <?php
                                global $wpdb;
                                $tables = $wpdb->get_results("SHOW TABLES LIKE '{$wpdb->prefix}sray_wpc_%'");
                                echo count($tables) . ' ' . __('tables', 'sray-wp-cloner');
                                ?>
                            </td>
                        </tr>
                        <tr>
                            <td><strong><?php _e('Storage Path:', 'sray-wp-cloner'); ?></strong></td>
                            <td><code><?php echo esc_html(SRAY_WPC_PLUGIN_DIR . 'storage/'); ?></code></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            
        </div>
        
        <p class="submit">
            <button type="submit" name="sray_wpc_save_settings" class="button button-primary">
                <?php _e('Save Settings', 'sray-wp-cloner'); ?>
            </button>
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner'); ?>" class="button">
                <?php _e('Cancel', 'sray-wp-cloner'); ?>
            </a>
        </p>
    </form>
</div>

<style>
.sray-wpc-settings-wrap {
    margin: 20px 20px 20px 0;
}

.sray-wpc-settings-container {
    max-width: 1200px;
}

.sray-wpc-card {
    background: #fff;
    border: 1px solid #ccd0d4;
    box-shadow: 0 1px 1px rgba(0,0,0,.04);
    margin-bottom: 20px;
    padding: 20px;
}

.sray-wpc-card h2 {
    margin-top: 0;
    padding-bottom: 10px;
    border-bottom: 1px solid #ddd;
}

.form-table th {
    width: 200px;
}
</style>
