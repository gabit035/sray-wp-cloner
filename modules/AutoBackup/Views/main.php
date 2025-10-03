<?php
/**
 * Vista principal de Auto Backup
 * 
 * @var array $data
 */

if (!defined('ABSPATH')) {
    exit;
}

$activeTab = $_GET['tab'] ?? 'backups';
$backups = $data['backups'] ?? [];
$config = $data['config'] ?? [];
$scheduleInfo = $data['schedule_info'] ?? [];
$storageStats = $data['storage_stats'] ?? [];
?>

<div class="wrap sray-wpc-autobackup">
    
    <!-- Header -->
    <div class="sray-wpc-header">
        <h1 class="sray-wpc-title">
            <span class="dashicons dashicons-backup"></span>
            <?php _e('Auto Backup', 'sray-wp-cloner'); ?>
        </h1>
        <p class="sray-wpc-subtitle">
            <?php _e('Automated scheduled backups with multiple storage destinations', 'sray-wp-cloner'); ?>
        </p>
    </div>

    <!-- Schedule Status Banner -->
    <div class="sray-wpc-status-banner">
        <div class="status-item">
            <span class="dashicons dashicons-clock"></span>
            <div class="status-content">
                <strong><?php _e('Schedule Status:', 'sray-wp-cloner'); ?></strong>
                <?php if ($config['enabled'] ?? false): ?>
                    <span class="status-badge status-active"><?php _e('Active', 'sray-wp-cloner'); ?></span>
                    <span class="next-run">
                        <?php _e('Next backup:', 'sray-wp-cloner'); ?> 
                        <?php echo esc_html($scheduleInfo['next_run_formatted'] ?? '-'); ?>
                    </span>
                <?php else: ?>
                    <span class="status-badge status-inactive"><?php _e('Inactive', 'sray-wp-cloner'); ?></span>
                <?php endif; ?>
            </div>
        </div>
        
        <div class="status-item">
            <span class="dashicons dashicons-database"></span>
            <div class="status-content">
                <strong><?php _e('Total Backups:', 'sray-wp-cloner'); ?></strong>
                <span class="count"><?php echo count($backups); ?></span>
            </div>
        </div>
        
        <div class="status-item">
            <span class="dashicons dashicons-admin-site"></span>
            <div class="status-content">
                <strong><?php _e('Storage Used:', 'sray-wp-cloner'); ?></strong>
                <span class="size"><?php echo size_format($storageStats['total_size'] ?? 0); ?></span>
            </div>
        </div>
        
        <div class="status-actions">
            <button type="button" class="button button-primary sray-wpc-create-backup-now">
                <span class="dashicons dashicons-plus"></span>
                <?php _e('Create Backup Now', 'sray-wp-cloner'); ?>
            </button>
        </div>
    </div>

    <!-- Tabs Navigation -->
    <nav class="nav-tab-wrapper sray-wpc-nav-tabs">
        <a href="?page=sray-wpc-autobackup&tab=backups" 
           class="nav-tab <?php echo $activeTab === 'backups' ? 'nav-tab-active' : ''; ?>">
            <span class="dashicons dashicons-portfolio"></span>
            <?php _e('Backups', 'sray-wp-cloner'); ?>
        </a>
        <a href="?page=sray-wpc-autobackup&tab=schedule" 
           class="nav-tab <?php echo $activeTab === 'schedule' ? 'nav-tab-active' : ''; ?>">
            <span class="dashicons dashicons-calendar-alt"></span>
            <?php _e('Schedule', 'sray-wp-cloner'); ?>
        </a>
        <a href="?page=sray-wpc-autobackup&tab=destinations" 
           class="nav-tab <?php echo $activeTab === 'destinations' ? 'nav-tab-active' : ''; ?>">
            <span class="dashicons dashicons-cloud"></span>
            <?php _e('Destinations', 'sray-wp-cloner'); ?>
        </a>
        <a href="?page=sray-wpc-autobackup&tab=settings" 
           class="nav-tab <?php echo $activeTab === 'settings' ? 'nav-tab-active' : ''; ?>">
            <span class="dashicons dashicons-admin-settings"></span>
            <?php _e('Settings', 'sray-wp-cloner'); ?>
        </a>
    </nav>

    <!-- Tab Content -->
    <div class="sray-wpc-tab-content">
        <?php
        $tabFile = __DIR__ . '/tabs/' . $activeTab . '.php';
        if (file_exists($tabFile)) {
            include $tabFile;
        } else {
            echo '<div class="notice notice-error"><p>' . 
                 esc_html__('Tab not found', 'sray-wp-cloner') . 
                 '</p></div>';
        }
        ?>
    </div>

    <!-- Modal: Create Backup -->
    <div id="sray-wpc-create-backup-modal" class="sray-wpc-modal" style="display:none;">
        <div class="sray-wpc-modal-content">
            <div class="sray-wpc-modal-header">
                <h2><?php _e('Create New Backup', 'sray-wp-cloner'); ?></h2>
                <button type="button" class="sray-wpc-modal-close">&times;</button>
            </div>
            <div class="sray-wpc-modal-body">
                <form id="sray-wpc-create-backup-form">
                    <div class="form-row">
                        <label>
                            <input type="checkbox" name="database" checked>
                            <span class="dashicons dashicons-database"></span>
                            <?php _e('Database', 'sray-wp-cloner'); ?>
                        </label>
                    </div>
                    
                    <div class="form-row">
                        <label>
                            <input type="checkbox" name="files" checked>
                            <span class="dashicons dashicons-media-document"></span>
                            <?php _e('Files (wp-content/uploads)', 'sray-wp-cloner'); ?>
                        </label>
                    </div>
                    
                    <div class="form-row">
                        <label>
                            <input type="checkbox" name="plugins">
                            <span class="dashicons dashicons-admin-plugins"></span>
                            <?php _e('Plugins', 'sray-wp-cloner'); ?>
                        </label>
                    </div>
                    
                    <div class="form-row">
                        <label>
                            <input type="checkbox" name="themes">
                            <span class="dashicons dashicons-admin-appearance"></span>
                            <?php _e('Themes', 'sray-wp-cloner'); ?>
                        </label>
                    </div>
                    
                    <div class="form-row">
                        <label for="backup-compression"><?php _e('Compression:', 'sray-wp-cloner'); ?></label>
                        <select id="backup-compression" name="compression">
                            <option value="gzip">GZIP</option>
                            <option value="zip">ZIP</option>
                        </select>
                    </div>
                    
                    <div class="form-row">
                        <label for="backup-description"><?php _e('Description (optional):', 'sray-wp-cloner'); ?></label>
                        <textarea id="backup-description" name="description" rows="3" 
                                  placeholder="<?php _e('Optional notes about this backup...', 'sray-wp-cloner'); ?>"></textarea>
                    </div>
                </form>
            </div>
            <div class="sray-wpc-modal-footer">
                <button type="button" class="button sray-wpc-modal-close">
                    <?php _e('Cancel', 'sray-wp-cloner'); ?>
                </button>
                <button type="button" class="button button-primary" id="sray-wpc-confirm-create-backup">
                    <span class="dashicons dashicons-backup"></span>
                    <?php _e('Create Backup', 'sray-wp-cloner'); ?>
                </button>
            </div>
        </div>
    </div>

</div>
