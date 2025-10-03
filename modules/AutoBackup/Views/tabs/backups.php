<?php
/**
 * Tab: Lista de Backups
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="sray-wpc-backups-list">
    
    <!-- Filters -->
    <div class="backups-filters">
        <div class="filter-group">
            <label for="filter-type"><?php _e('Type:', 'sray-wp-cloner'); ?></label>
            <select id="filter-type">
                <option value=""><?php _e('All', 'sray-wp-cloner'); ?></option>
                <option value="manual"><?php _e('Manual', 'sray-wp-cloner'); ?></option>
                <option value="scheduled"><?php _e('Scheduled', 'sray-wp-cloner'); ?></option>
            </select>
        </div>
        
        <div class="filter-group">
            <button type="button" class="button" id="refresh-backups">
                <span class="dashicons dashicons-update"></span>
                <?php _e('Refresh', 'sray-wp-cloner'); ?>
            </button>
        </div>
    </div>

    <!-- Backups Table -->
    <?php if (empty($backups)): ?>
        
        <div class="no-backups">
            <span class="dashicons dashicons-portfolio"></span>
            <h3><?php _e('No backups found', 'sray-wp-cloner'); ?></h3>
            <p><?php _e('Create your first backup to get started', 'sray-wp-cloner'); ?></p>
            <button type="button" class="button button-primary sray-wpc-create-backup-now">
                <span class="dashicons dashicons-plus"></span>
                <?php _e('Create Backup', 'sray-wp-cloner'); ?>
            </button>
        </div>
        
    <?php else: ?>
        
        <table class="wp-list-table widefat fixed striped">
            <thead>
                <tr>
                    <th class="column-backup-id"><?php _e('Backup ID', 'sray-wp-cloner'); ?></th>
                    <th class="column-type"><?php _e('Type', 'sray-wp-cloner'); ?></th>
                    <th class="column-date"><?php _e('Created', 'sray-wp-cloner'); ?></th>
                    <th class="column-size"><?php _e('Size', 'sray-wp-cloner'); ?></th>
                    <th class="column-content"><?php _e('Content', 'sray-wp-cloner'); ?></th>
                    <th class="column-status"><?php _e('Status', 'sray-wp-cloner'); ?></th>
                    <th class="column-actions"><?php _e('Actions', 'sray-wp-cloner'); ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($backups as $backup): ?>
                <tr data-backup-id="<?php echo esc_attr($backup['backup_id']); ?>">
                    <td class="column-backup-id">
                        <strong><?php echo esc_html($backup['backup_id']); ?></strong>
                        <?php if (!empty($backup['description'])): ?>
                            <br><small><?php echo esc_html($backup['description']); ?></small>
                        <?php endif; ?>
                    </td>
                    
                    <td class="column-type">
                        <span class="backup-type backup-type-<?php echo esc_attr($backup['type']); ?>">
                            <?php echo esc_html(ucfirst($backup['type'])); ?>
                        </span>
                    </td>
                    
                    <td class="column-date">
                        <?php echo esc_html($backup['created_at_formatted']); ?>
                        <br><small><?php 
                            echo sprintf(
                                __('Duration: %ss', 'sray-wp-cloner'), 
                                number_format($backup['duration'], 2)
                            ); 
                        ?></small>
                    </td>
                    
                    <td class="column-size">
                        <strong><?php echo esc_html($backup['size_formatted']); ?></strong>
                        <br><small class="checksum" title="<?php echo esc_attr($backup['checksum']); ?>">
                            <?php echo esc_html(substr($backup['checksum'], 0, 8)); ?>...
                        </small>
                    </td>
                    
                    <td class="column-content">
                        <?php
                        $metadata = $backup['metadata'];
                        $items = [];
                        
                        if (!empty($metadata['database_tables'])) {
                            $items[] = sprintf(
                                '<span class="dashicons dashicons-database" title="%s"></span> %s',
                                __('Database', 'sray-wp-cloner'),
                                sprintf(__('%d tables', 'sray-wp-cloner'), $metadata['database_tables'])
                            );
                        }
                        
                        if (!empty($metadata['files_count'])) {
                            $items[] = sprintf(
                                '<span class="dashicons dashicons-media-document" title="%s"></span> %s',
                                __('Files', 'sray-wp-cloner'),
                                sprintf(__('%d files', 'sray-wp-cloner'), $metadata['files_count'])
                            );
                        }
                        
                        if (!empty($metadata['plugins_count'])) {
                            $items[] = sprintf(
                                '<span class="dashicons dashicons-admin-plugins" title="%s"></span> %s',
                                __('Plugins', 'sray-wp-cloner'),
                                sprintf(__('%d plugins', 'sray-wp-cloner'), $metadata['plugins_count'])
                            );
                        }
                        
                        if (!empty($metadata['active_theme'])) {
                            $items[] = sprintf(
                                '<span class="dashicons dashicons-admin-appearance" title="%s"></span> %s',
                                __('Themes', 'sray-wp-cloner'),
                                __('Yes', 'sray-wp-cloner')
                            );
                        }
                        
                        echo implode('<br>', $items);
                        ?>
                    </td>
                    
                    <td class="column-status">
                        <?php if ($backup['file_exists']): ?>
                            <span class="status-badge status-ok">
                                <span class="dashicons dashicons-yes"></span>
                                <?php _e('OK', 'sray-wp-cloner'); ?>
                            </span>
                        <?php else: ?>
                            <span class="status-badge status-missing">
                                <span class="dashicons dashicons-warning"></span>
                                <?php _e('File missing', 'sray-wp-cloner'); ?>
                            </span>
                        <?php endif; ?>
                    </td>
                    
                    <td class="column-actions">
                        <div class="backup-actions">
                            <?php if ($backup['file_exists']): ?>
                                <button type="button" 
                                        class="button button-small sray-wpc-restore-backup"
                                        data-backup-id="<?php echo esc_attr($backup['backup_id']); ?>"
                                        title="<?php _e('Restore this backup', 'sray-wp-cloner'); ?>">
                                    <span class="dashicons dashicons-update"></span>
                                    <?php _e('Restore', 'sray-wp-cloner'); ?>
                                </button>
                                
                                <a href="<?php echo esc_url($backup['filepath']); ?>" 
                                   class="button button-small"
                                   download
                                   title="<?php _e('Download backup', 'sray-wp-cloner'); ?>">
                                    <span class="dashicons dashicons-download"></span>
                                    <?php _e('Download', 'sray-wp-cloner'); ?>
                                </a>
                            <?php endif; ?>
                            
                            <button type="button" 
                                    class="button button-small button-link-delete sray-wpc-delete-backup"
                                    data-backup-id="<?php echo esc_attr($backup['backup_id']); ?>"
                                    title="<?php _e('Delete backup', 'sray-wp-cloner'); ?>">
                                <span class="dashicons dashicons-trash"></span>
                                <?php _e('Delete', 'sray-wp-cloner'); ?>
                            </button>
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        
    <?php endif; ?>
    
</div>
