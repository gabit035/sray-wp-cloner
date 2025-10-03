<?php
/**
 * Tab: Storage Destinations
 */

if (!defined('ABSPATH')) {
    exit;
}

$storageConfig = get_option('sray_wpc_autobackup_storage', []);
$selectedDestinations = $config['storage_destinations'] ?? ['local'];
?>

<div class="sray-wpc-destinations-config">
    
    <div class="destinations-intro">
        <p>
            <?php _e('Configure where your backups should be stored. You can enable multiple destinations for redundancy.', 'sray-wp-cloner'); ?>
        </p>
    </div>

    <!-- Destination Selection -->
    <div class="form-section">
        <h3><?php _e('Active Storage Destinations', 'sray-wp-cloner'); ?></h3>
        
        <div class="destinations-grid">
            
            <!-- Local Storage -->
            <div class="destination-card destination-local active">
                <div class="destination-header">
                    <input type="checkbox" 
                           name="destination[]" 
                           value="local" 
                           checked 
                           disabled>
                    <span class="dashicons dashicons-admin-site"></span>
                    <strong><?php _e('Local Storage', 'sray-wp-cloner'); ?></strong>
                    <span class="badge badge-required"><?php _e('Required', 'sray-wp-cloner'); ?></span>
                </div>
                <div class="destination-body">
                    <p class="description">
                        <?php _e('Backups are stored on your server', 'sray-wp-cloner'); ?>
                    </p>
                    <div class="destination-stats">
                        <span class="stat-item">
                            <strong><?php _e('Path:', 'sray-wp-cloner'); ?></strong>
                            <code><?php echo esc_html(SRAY_WPC_PLUGIN_DIR . 'storage/backups/'); ?></code>
                        </span>
                    </div>
                </div>
            </div>

            <!-- FTP Storage -->
            <div class="destination-card destination-ftp <?php echo in_array('ftp', $selectedDestinations) ? 'active' : ''; ?>">
                <div class="destination-header">
                    <input type="checkbox" 
                           name="destination[]" 
                           value="ftp" 
                           id="dest-ftp"
                           <?php checked(in_array('ftp', $selectedDestinations)); ?>>
                    <span class="dashicons dashicons-admin-site-alt3"></span>
                    <strong><?php _e('FTP/SFTP', 'sray-wp-cloner'); ?></strong>
                </div>
                <div class="destination-body" style="<?php echo !in_array('ftp', $selectedDestinations) ? 'display:none;' : ''; ?>">
                    <form class="destination-config-form" data-destination="ftp">
                        <div class="form-row">
                            <label><?php _e('FTP Host:', 'sray-wp-cloner'); ?></label>
                            <input type="text" 
                                   name="ftp_host" 
                                   value="<?php echo esc_attr($storageConfig['ftp']['host'] ?? ''); ?>"
                                   placeholder="ftp.example.com">
                        </div>
                        
                        <div class="form-row">
                            <label><?php _e('Port:', 'sray-wp-cloner'); ?></label>
                            <input type="number" 
                                   name="ftp_port" 
                                   value="<?php echo esc_attr($storageConfig['ftp']['port'] ?? '21'); ?>">
                        </div>
                        
                        <div class="form-row">
                            <label><?php _e('Username:', 'sray-wp-cloner'); ?></label>
                            <input type="text" 
                                   name="ftp_username" 
                                   value="<?php echo esc_attr($storageConfig['ftp']['username'] ?? ''); ?>">
                        </div>
                        
                        <div class="form-row">
                            <label><?php _e('Password:', 'sray-wp-cloner'); ?></label>
                            <input type="password" 
                                   name="ftp_password" 
                                   value="<?php echo esc_attr($storageConfig['ftp']['password'] ?? ''); ?>"
                                   autocomplete="new-password">
                        </div>
                        
                        <div class="form-row">
                            <label><?php _e('Remote Path:', 'sray-wp-cloner'); ?></label>
                            <input type="text" 
                                   name="ftp_path" 
                                   value="<?php echo esc_attr($storageConfig['ftp']['path'] ?? '/backups'); ?>"
                                   placeholder="/backups">
                        </div>
                        
                        <div class="form-row">
                            <label>
                                <input type="checkbox" 
                                       name="ftp_passive" 
                                       <?php checked($storageConfig['ftp']['passive'] ?? false); ?>>
                                <?php _e('Use Passive Mode', 'sray-wp-cloner'); ?>
                            </label>
                        </div>
                        
                        <div class="form-actions">
                            <button type="button" 
                                    class="button test-connection" 
                                    data-destination="ftp">
                                <span class="dashicons dashicons-yes"></span>
                                <?php _e('Test Connection', 'sray-wp-cloner'); ?>
                            </button>
                            <button type="submit" class="button button-primary">
                                <span class="dashicons dashicons-saved"></span>
                                <?php _e('Save FTP Settings', 'sray-wp-cloner'); ?>
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Amazon S3 -->
            <div class="destination-card destination-s3 <?php echo in_array('s3', $selectedDestinations) ? 'active' : ''; ?>">
                <div class="destination-header">
                    <input type="checkbox" 
                           name="destination[]" 
                           value="s3" 
                           id="dest-s3"
                           disabled
                           <?php checked(in_array('s3', $selectedDestinations)); ?>>
                    <span class="dashicons dashicons-cloud"></span>
                    <strong><?php _e('Amazon S3', 'sray-wp-cloner'); ?></strong>
                    <span class="badge badge-pro"><?php _e('Requires AWS SDK', 'sray-wp-cloner'); ?></span>
                </div>
                <div class="destination-body">
                    <p class="description">
                        <?php _e('Requires AWS SDK for PHP. Install via Composer:', 'sray-wp-cloner'); ?><br>
                        <code>composer require aws/aws-sdk-php</code>
                    </p>
                </div>
            </div>

            <!-- Google Drive -->
            <div class="destination-card destination-gdrive <?php echo in_array('google_drive', $selectedDestinations) ? 'active' : ''; ?>">
                <div class="destination-header">
                    <input type="checkbox" 
                           name="destination[]" 
                           value="google_drive" 
                           id="dest-gdrive"
                           disabled
                           <?php checked(in_array('google_drive', $selectedDestinations)); ?>>
                    <span class="dashicons dashicons-google"></span>
                    <strong><?php _e('Google Drive', 'sray-wp-cloner'); ?></strong>
                    <span class="badge badge-pro"><?php _e('Requires API', 'sray-wp-cloner'); ?></span>
                </div>
                <div class="destination-body">
                    <p class="description">
                        <?php _e('Requires Google API Client. Install via Composer:', 'sray-wp-cloner'); ?><br>
                        <code>composer require google/apiclient</code>
                    </p>
                </div>
            </div>

            <!-- Dropbox -->
            <div class="destination-card destination-dropbox <?php echo in_array('dropbox', $selectedDestinations) ? 'active' : ''; ?>">
                <div class="destination-header">
                    <input type="checkbox" 
                           name="destination[]" 
                           value="dropbox" 
                           id="dest-dropbox"
                           disabled
                           <?php checked(in_array('dropbox', $selectedDestinations)); ?>>
                    <span class="dashicons dashicons-share-alt2"></span>
                    <strong><?php _e('Dropbox', 'sray-wp-cloner'); ?></strong>
                    <span class="badge badge-pro"><?php _e('Requires SDK', 'sray-wp-cloner'); ?></span>
                </div>
                <div class="destination-body">
                    <p class="description">
                        <?php _e('Requires Dropbox SDK. Install via Composer:', 'sray-wp-cloner'); ?><br>
                        <code>composer require kunalvarma05/dropbox-php-sdk</code>
                    </p>
                </div>
            </div>

        </div>
    </div>

    <!-- Save Global Destinations -->
    <form id="sray-wpc-destinations-form">
        <input type="hidden" name="action" value="save_destinations">
        <div class="form-actions">
            <button type="submit" class="button button-primary button-large">
                <span class="dashicons dashicons-saved"></span>
                <?php _e('Save Destination Settings', 'sray-wp-cloner'); ?>
            </button>
        </div>
    </form>

</div>

<script>
jQuery(document).ready(function($) {
    
    // Toggle destination config visibility
    $('.destination-card input[type="checkbox"]').on('change', function() {
        const card = $(this).closest('.destination-card');
        const body = card.find('.destination-body');
        
        if ($(this).is(':checked')) {
            card.addClass('active');
            body.slideDown();
        } else {
            card.removeClass('active');
            body.slideUp();
        }
    });
    
    // Test connection
    $('.test-connection').on('click', function() {
        const btn = $(this);
        const destination = btn.data('destination');
        const originalText = btn.html();
        
        btn.prop('disabled', true).html('<span class="dashicons dashicons-update spin"></span> ' + srayAutoBackup.strings.testing);
        
        $.ajax({
            url: srayAutoBackup.ajaxUrl,
            method: 'POST',
            data: {
                action: 'sray_wpc_test_storage_connection',
                nonce: srayAutoBackup.nonce,
                destination: destination
            },
            success: function(response) {
                if (response.success) {
                    alert('✓ ' + response.data.message);
                } else {
                    alert('✗ ' + response.data.message);
                }
            },
            complete: function() {
                btn.prop('disabled', false).html(originalText);
            }
        });
    });
    
});
</script>
