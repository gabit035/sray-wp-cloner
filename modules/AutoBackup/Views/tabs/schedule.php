<?php
/**
 * Tab: Schedule Configuration
 */

if (!defined('ABSPATH')) {
    exit;
}

$enabled = $config['enabled'] ?? false;
$schedule = $config['schedule'] ?? 'daily';
?>

<div class="sray-wpc-schedule-config">
    
    <form id="sray-wpc-schedule-form" class="sray-wpc-form">
        
        <!-- Enable/Disable Schedule -->
        <div class="form-section">
            <h3><?php _e('Automatic Backups', 'sray-wp-cloner'); ?></h3>
            
            <div class="form-row toggle-row">
                <label class="toggle-label">
                    <input type="checkbox" 
                           name="enabled" 
                           id="schedule-enabled"
                           <?php checked($enabled); ?>>
                    <span class="toggle-slider"></span>
                    <span class="toggle-text">
                        <?php _e('Enable automatic scheduled backups', 'sray-wp-cloner'); ?>
                    </span>
                </label>
                <p class="description">
                    <?php _e('When enabled, backups will be created automatically according to the schedule below.', 'sray-wp-cloner'); ?>
                </p>
            </div>
        </div>

        <!-- Schedule Configuration -->
        <div class="form-section" id="schedule-options" style="<?php echo !$enabled ? 'display:none;' : ''; ?>">
            <h3><?php _e('Schedule Settings', 'sray-wp-cloner'); ?></h3>
            
            <div class="form-row">
                <label for="schedule-frequency">
                    <?php _e('Backup Frequency:', 'sray-wp-cloner'); ?>
                </label>
                <select name="schedule" id="schedule-frequency" class="regular-text">
                    <option value="hourly" <?php selected($schedule, 'hourly'); ?>>
                        <?php _e('Every Hour', 'sray-wp-cloner'); ?>
                    </option>
                    <option value="twice_daily" <?php selected($schedule, 'twice_daily'); ?>>
                        <?php _e('Twice Daily', 'sray-wp-cloner'); ?>
                    </option>
                    <option value="daily" <?php selected($schedule, 'daily'); ?>>
                        <?php _e('Once Daily', 'sray-wp-cloner'); ?>
                    </option>
                    <option value="weekly" <?php selected($schedule, 'weekly'); ?>>
                        <?php _e('Once Weekly', 'sray-wp-cloner'); ?>
                    </option>
                    <option value="monthly" <?php selected($schedule, 'monthly'); ?>>
                        <?php _e('Once Monthly', 'sray-wp-cloner'); ?>
                    </option>
                </select>
                <p class="description">
                    <?php _e('How often should automatic backups be created?', 'sray-wp-cloner'); ?>
                </p>
            </div>
            
            <!-- Next Scheduled Run -->
            <?php if (!empty($scheduleInfo['next_run'])): ?>
            <div class="form-row info-box">
                <div class="info-icon">
                    <span class="dashicons dashicons-clock"></span>
                </div>
                <div class="info-content">
                    <strong><?php _e('Next Scheduled Backup:', 'sray-wp-cloner'); ?></strong><br>
                    <?php echo esc_html($scheduleInfo['next_run_formatted']); ?>
                    <p class="description">
                        <?php 
                        $time_diff = human_time_diff($scheduleInfo['next_run']);
                        echo sprintf(__('In %s', 'sray-wp-cloner'), $time_diff); 
                        ?>
                    </p>
                </div>
            </div>
            <?php endif; ?>
        </div>

        <!-- What to Backup -->
        <div class="form-section" id="backup-content-options" style="<?php echo !$enabled ? 'display:none;' : ''; ?>">
            <h3><?php _e('What to Backup', 'sray-wp-cloner'); ?></h3>
            
            <div class="form-row checkbox-grid">
                <label>
                    <input type="checkbox" 
                           name="backup_database" 
                           <?php checked($config['backup_database'] ?? true); ?>>
                    <span class="dashicons dashicons-database"></span>
                    <strong><?php _e('Database', 'sray-wp-cloner'); ?></strong>
                    <p class="description"><?php _e('All WordPress tables', 'sray-wp-cloner'); ?></p>
                </label>
                
                <label>
                    <input type="checkbox" 
                           name="backup_files" 
                           <?php checked($config['backup_files'] ?? true); ?>>
                    <span class="dashicons dashicons-media-document"></span>
                    <strong><?php _e('Files', 'sray-wp-cloner'); ?></strong>
                    <p class="description"><?php _e('wp-content/uploads folder', 'sray-wp-cloner'); ?></p>
                </label>
                
                <label>
                    <input type="checkbox" 
                           name="backup_plugins" 
                           <?php checked($config['backup_plugins'] ?? false); ?>>
                    <span class="dashicons dashicons-admin-plugins"></span>
                    <strong><?php _e('Plugins', 'sray-wp-cloner'); ?></strong>
                    <p class="description"><?php _e('All installed plugins', 'sray-wp-cloner'); ?></p>
                </label>
                
                <label>
                    <input type="checkbox" 
                           name="backup_themes" 
                           <?php checked($config['backup_themes'] ?? false); ?>>
                    <span class="dashicons dashicons-admin-appearance"></span>
                    <strong><?php _e('Themes', 'sray-wp-cloner'); ?></strong>
                    <p class="description"><?php _e('All installed themes', 'sray-wp-cloner'); ?></p>
                </label>
            </div>
        </div>

        <!-- Compression -->
        <div class="form-section" id="compression-options" style="<?php echo !$enabled ? 'display:none;' : ''; ?>">
            <h3><?php _e('Compression', 'sray-wp-cloner'); ?></h3>
            
            <div class="form-row">
                <label for="compression-type">
                    <?php _e('Compression Format:', 'sray-wp-cloner'); ?>
                </label>
                <select name="compression" id="compression-type">
                    <option value="gzip" <?php selected($config['compression'] ?? 'gzip', 'gzip'); ?>>
                        GZIP (.tar.gz)
                    </option>
                    <option value="zip" <?php selected($config['compression'] ?? 'gzip', 'zip'); ?>>
                        ZIP (.zip)
                    </option>
                </select>
                <p class="description">
                    <?php _e('GZIP offers better compression, ZIP is more compatible', 'sray-wp-cloner'); ?>
                </p>
            </div>
        </div>

        <!-- Save Button -->
        <div class="form-actions">
            <button type="submit" class="button button-primary button-large">
                <span class="dashicons dashicons-saved"></span>
                <?php _e('Save Schedule Settings', 'sray-wp-cloner'); ?>
            </button>
            
            <button type="button" class="button button-secondary" id="run-backup-now">
                <span class="dashicons dashicons-controls-play"></span>
                <?php _e('Run Backup Now', 'sray-wp-cloner'); ?>
            </button>
        </div>
        
    </form>
    
</div>

<script>
jQuery(document).ready(function($) {
    // Toggle schedule options visibility
    $('#schedule-enabled').on('change', function() {
        if ($(this).is(':checked')) {
            $('#schedule-options, #backup-content-options, #compression-options').slideDown();
        } else {
            $('#schedule-options, #backup-content-options, #compression-options').slideUp();
        }
    });
});
</script>
