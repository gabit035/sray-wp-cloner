<?php
/**
 * Vista principal del módulo FileSync
 * 
 * @package SrayWpCloner
 * @subpackage FileSync
 */

// No acceso directo
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap sray-wpc-file-sync">
    <h1>
        <span class="dashicons dashicons-cloud-upload"></span>
        <?php _e('File Synchronization', 'sray-wp-cloner'); ?>
    </h1>

    <?php
    // Mostrar mensajes
    if (!empty($messages)) {
        foreach ($messages as $message) {
            echo '<div class="notice notice-' . esc_attr($message['type']) . ' is-dismissible">';
            echo '<p>' . esc_html($message['message']) . '</p>';
            echo '</div>';
        }
    }
    ?>

    <!-- Tabs de navegación -->
    <div class="sray-wpc-tabs">
        <ul>
            <li><a href="#scan" class="active"><?php _e('Scan Files', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#export"><?php _e('Export', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#import"><?php _e('Import', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#sync"><?php _e('Sync', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#history"><?php _e('History', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#settings"><?php _e('Settings', 'sray-wp-cloner'); ?></a></li>
        </ul>
    </div>

    <!-- Tab: Scan -->
    <div id="scan" class="sray-wpc-tab-content">
        <div class="sray-wpc-card">
            <h2><?php _e('Scan Files', 'sray-wp-cloner'); ?></h2>
            
            <!-- Estadísticas de espacio -->
            <div class="sray-wpc-stats-grid">
                <?php foreach ($space_usage as $type => $usage): ?>
                    <?php if ($type === 'total') continue; ?>
                    <div class="stat-card">
                        <h3><?php echo ucfirst($type); ?></h3>
                        <div class="stat-value"><?php echo esc_html($usage['size_formatted']); ?></div>
                        <div class="stat-label"><?php echo number_format((int)($usage['file_count'] ?? 0)); ?> files</div>
                    </div>
                <?php endforeach; ?>
                
                <div class="stat-card total">
                    <h3><?php _e('Total', 'sray-wp-cloner'); ?></h3>
                    <div class="stat-value"><?php echo esc_html($space_usage['total']['size_formatted']); ?></div>
                    <div class="stat-label"><?php echo number_format((int)($space_usage['total']['file_count'] ?? 0)); ?> files</div>
                </div>
            </div>

            <form method="post" class="sray-wpc-scan-form">
                <?php wp_nonce_field('sray_wpc_file_sync'); ?>
                <input type="hidden" name="action" value="scan">
                
                <h3><?php _e('Scan Options', 'sray-wp-cloner'); ?></h3>
                
                <p>
                    <label><?php _e('Scan Type:', 'sray-wp-cloner'); ?></label><br>
                    <select name="scan_type" class="regular-text">
                        <option value="all"><?php _e('All Files', 'sray-wp-cloner'); ?></option>
                        <option value="uploads"><?php _e('Media Uploads', 'sray-wp-cloner'); ?></option>
                        <option value="themes"><?php _e('Themes', 'sray-wp-cloner'); ?></option>
                        <option value="plugins"><?php _e('Plugins', 'sray-wp-cloner'); ?></option>
                    </select>
                </p>
                
                <p class="submit">
                    <button type="submit" class="sray-wpc-btn primary">
                        <span class="dashicons dashicons-search"></span>
                        <?php _e('Start Scan', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>

            <!-- Lista de archivos grandes -->
            <?php if (!empty($large_files)): ?>
                <h3><?php _e('Large Files (>10MB)', 'sray-wp-cloner'); ?></h3>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php _e('File', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Size', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Modified', 'sray-wp-cloner'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($large_files as $file): ?>
                            <tr>
                                <td><?php echo esc_html($file['relative_path']); ?></td>
                                <td><?php echo esc_html($file['size_formatted']); ?></td>
                                <td><?php echo esc_html($file['modified']); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tab: Export -->
    <div id="export" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('Export Files', 'sray-wp-cloner'); ?></h2>
            
            <form method="post" class="sray-wpc-export-form">
                <?php wp_nonce_field('sray_wpc_file_sync'); ?>
                <input type="hidden" name="action" value="export">
                <input type="hidden" name="selected_files" id="selected-files-export" value="">
                
                <h3><?php _e('Export Options', 'sray-wp-cloner'); ?></h3>
                
                <p>
                    <label><?php _e('Format:', 'sray-wp-cloner'); ?></label><br>
                    <select name="export_format" class="regular-text">
                        <?php foreach ($compression_formats as $format => $info): ?>
                            <?php if ($info['available']): ?>
                                <option value="<?php echo esc_attr($format); ?>">
                                    <?php echo esc_html($info['name']); ?>
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="compress" value="1" checked>
                        <?php _e('Compress files', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="split_archives" value="1">
                        <?php _e('Split large archives (50MB chunks)', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <div class="file-selector">
                    <h4><?php _e('Select Files to Export', 'sray-wp-cloner'); ?></h4>
                    <div class="file-tree" id="export-file-tree">
                        <!-- Populated by JavaScript -->
                        <p class="description"><?php _e('Run a scan first to see available files', 'sray-wp-cloner'); ?></p>
                    </div>
                </div>
                
                <p class="submit">
                    <button type="submit" class="sray-wpc-btn primary">
                        <span class="dashicons dashicons-download"></span>
                        <?php _e('Export Files', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>

    <!-- Tab: Import -->
    <div id="import" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('Import Files', 'sray-wp-cloner'); ?></h2>
            
            <form method="post" enctype="multipart/form-data" class="sray-wpc-import-form">
                <?php wp_nonce_field('sray_wpc_file_sync'); ?>
                <input type="hidden" name="action" value="import">
                
                <h3><?php _e('Select Import File', 'sray-wp-cloner'); ?></h3>
                
                <div class="upload-area" id="file-upload-area">
                    <p>
                        <label><?php _e('Archive file (.zip, .tar, .tar.gz):', 'sray-wp-cloner'); ?></label><br>
                        <input type="file" 
                               name="import_file" 
                               accept=".zip,.tar,.gz"
                               id="import-file-input"
                               required>
                    </p>
                    
                    <div class="drop-zone">
                        <span class="dashicons dashicons-cloud-upload"></span>
                        <p><?php _e('Or drag and drop file here', 'sray-wp-cloner'); ?></p>
                    </div>
                </div>
                
                <h3><?php _e('Import Options', 'sray-wp-cloner'); ?></h3>
                
                <p>
                    <label>
                        <input type="checkbox" name="overwrite_existing" value="1">
                        <?php _e('Overwrite existing files', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="backup_first" value="1" checked>
                        <?php _e('Create backup before importing', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="dry_run" value="1">
                        <?php _e('Dry run (simulate only)', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p class="submit">
                    <button type="submit" class="sray-wpc-btn primary">
                        <span class="dashicons dashicons-upload"></span>
                        <?php _e('Import Files', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>

    <!-- Tab: Sync -->
    <div id="sync" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('Synchronization', 'sray-wp-cloner'); ?></h2>
            
            <?php if ($last_sync): ?>
                <div class="sray-wpc-alert info">
                    <?php printf(
                        __('Last sync: %s (%d files, %s)', 'sray-wp-cloner'),
                        human_time_diff(strtotime($last_sync['completed_at']), current_time('timestamp')) . ' ago',
                        $last_sync['files_count'],
                        size_format($last_sync['files_size'])
                    ); ?>
                </div>
            <?php endif; ?>
            
            <form method="post" class="sray-wpc-sync-form">
                <?php wp_nonce_field('sray_wpc_file_sync'); ?>
                <input type="hidden" name="action" value="sync">
                
                <h3><?php _e('Sync Settings', 'sray-wp-cloner'); ?></h3>
                
                <p>
                    <label><?php _e('Direction:', 'sray-wp-cloner'); ?></label><br>
                    <select name="sync_direction" class="regular-text">
                        <option value="push"><?php _e('Push (Send files)', 'sray-wp-cloner'); ?></option>
                        <option value="pull"><?php _e('Pull (Receive files)', 'sray-wp-cloner'); ?></option>
                        <option value="bidirectional"><?php _e('Bidirectional', 'sray-wp-cloner'); ?></option>
                    </select>
                </p>
                
                <p>
                    <label><?php _e('Mode:', 'sray-wp-cloner'); ?></label><br>
                    <select name="sync_mode" class="regular-text">
                        <option value="incremental"><?php _e('Incremental (only changes)', 'sray-wp-cloner'); ?></option>
                        <option value="full"><?php _e('Full (all files)', 'sray-wp-cloner'); ?></option>
                        <option value="mirror"><?php _e('Mirror (exact copy)', 'sray-wp-cloner'); ?></option>
                    </select>
                </p>
                
                <p>
                    <label><?php _e('Paths to sync:', 'sray-wp-cloner'); ?></label><br>
                    <label><input type="checkbox" name="sync_paths[]" value="uploads" checked> <?php _e('Uploads', 'sray-wp-cloner'); ?></label><br>
                    <label><input type="checkbox" name="sync_paths[]" value="themes"> <?php _e('Themes', 'sray-wp-cloner'); ?></label><br>
                    <label><input type="checkbox" name="sync_paths[]" value="plugins"> <?php _e('Plugins', 'sray-wp-cloner'); ?></label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="overwrite" value="1">
                        <?php _e('Overwrite newer files', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="delete_missing" value="1">
                        <?php _e('Delete files that don\'t exist in source', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="compress" value="1" checked>
                        <?php _e('Compress during transfer', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p class="submit">
                    <button type="submit" class="sray-wpc-btn primary">
                        <span class="dashicons dashicons-update"></span>
                        <?php _e('Start Synchronization', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>

    <!-- Tab: History -->
    <div id="history" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('Sync History', 'sray-wp-cloner'); ?></h2>
            
            <?php if (!empty($history)): ?>
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th><?php _e('Date', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Type', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Direction', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Files', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Size', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Status', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Duration', 'sray-wp-cloner'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($history as $entry): ?>
                            <tr>
                                <td><?php echo esc_html($entry['started_at']); ?></td>
                                <td><?php echo esc_html($entry['sync_type']); ?></td>
                                <td><?php echo esc_html($entry['direction']); ?></td>
                                <td><?php echo number_format((int)($entry['files_count'] ?? 0)); ?></td>
                                <td><?php echo size_format($entry['files_size'] ?? 0); ?></td>
                                <td>
                                    <span class="status-badge <?php echo esc_attr($entry['status']); ?>">
                                        <?php echo esc_html($entry['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php 
                                    if ($entry['completed_at']) {
                                        $duration = strtotime($entry['completed_at']) - strtotime($entry['started_at']);
                                        echo $duration . 's';
                                    } else {
                                        echo '-';
                                    }
                                    ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php else: ?>
                <p><?php _e('No sync history found.', 'sray-wp-cloner'); ?></p>
            <?php endif; ?>
        </div>
    </div>

    <!-- Tab: Settings -->
    <div id="settings" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('File Sync Settings', 'sray-wp-cloner'); ?></h2>
            
            <form method="post">
                <?php wp_nonce_field('sray_wpc_file_sync'); ?>
                <input type="hidden" name="action" value="save_settings">
                
                <h3><?php _e('General Settings', 'sray-wp-cloner'); ?></h3>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Auto Backup', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="auto_backup" 
                                       value="1" 
                                       <?php checked($config['auto_backup'] ?? true); ?>>
                                <?php _e('Create automatic backups before sync operations', 'sray-wp-cloner'); ?>
                            </label>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Compression', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="compress_exports" 
                                       value="1" 
                                       <?php checked($config['compress_exports'] ?? true); ?>>
                                <?php _e('Compress exports by default', 'sray-wp-cloner'); ?>
                            </label>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Chunk Size', 'sray-wp-cloner'); ?></th>
                        <td>
                            <input type="number" 
                                   name="chunk_size" 
                                   value="<?php echo esc_attr($config['chunk_size'] ?? 50); ?>" 
                                   min="10" 
                                   max="500"
                                   class="small-text"> MB
                            <p class="description"><?php _e('Size for splitting large archives', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Max File Size', 'sray-wp-cloner'); ?></th>
                        <td>
                            <input type="number" 
                                   name="max_file_size" 
                                   value="<?php echo esc_attr($config['max_file_size'] ?? 100); ?>" 
                                   min="1" 
                                   max="1000"
                                   class="small-text"> MB
                            <p class="description"><?php _e('Maximum size for individual files', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Notification Email', 'sray-wp-cloner'); ?></th>
                        <td>
                            <input type="email" 
                                   name="notification_email" 
                                   value="<?php echo esc_attr($config['notification_email'] ?? ''); ?>" 
                                   class="regular-text">
                            <p class="description"><?php _e('Email for sync notifications', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                </table>
                
                <h3><?php _e('Default Exclusions', 'sray-wp-cloner'); ?></h3>
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Exclude Cache', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="exclude_cache" 
                                       value="1" 
                                       <?php checked($config['exclude_cache'] ?? true); ?>>
                                <?php _e('Exclude cache directories', 'sray-wp-cloner'); ?>
                            </label>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Exclude Temp', 'sray-wp-cloner'); ?></th>
                        <td>
                            <label>
                                <input type="checkbox" 
                                       name="exclude_temp" 
                                       value="1" 
                                       <?php checked($config['exclude_temp'] ?? true); ?>>
                                <?php _e('Exclude temporary files', 'sray-wp-cloner'); ?>
                            </label>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <button type="submit" class="sray-wpc-btn primary">
                        <?php _e('Save Settings', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>
            
            <hr>
            
            <h3><?php _e('Custom Exclusions', 'sray-wp-cloner'); ?></h3>
            
            <form method="post">
                <?php wp_nonce_field('sray_wpc_file_sync'); ?>
                <input type="hidden" name="action" value="save_exclusions">
                
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php _e('Exclusion Patterns', 'sray-wp-cloner'); ?></th>
                        <td>
                            <textarea name="exclusion_patterns" 
                                      rows="5" 
                                      class="large-text code"><?php echo esc_textarea(implode("\n", $exclusions['patterns'] ?? [])); ?></textarea>
                            <p class="description"><?php _e('One pattern per line. Use * as wildcard.', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Excluded Extensions', 'sray-wp-cloner'); ?></th>
                        <td>
                            <input type="text" 
                                   name="excluded_extensions" 
                                   value="<?php echo esc_attr(implode(', ', $exclusions['extensions'] ?? [])); ?>" 
                                   class="regular-text">
                            <p class="description"><?php _e('Comma-separated list (e.g., log, tmp, bak)', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Excluded Directories', 'sray-wp-cloner'); ?></th>
                        <td>
                            <textarea name="excluded_directories" 
                                      rows="5" 
                                      class="large-text code"><?php echo esc_textarea(implode("\n", $exclusions['directories'] ?? [])); ?></textarea>
                            <p class="description"><?php _e('One directory name per line', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Excluded Files', 'sray-wp-cloner'); ?></th>
                        <td>
                            <textarea name="excluded_files" 
                                      rows="5" 
                                      class="large-text code"><?php echo esc_textarea(implode("\n", $exclusions['files'] ?? [])); ?></textarea>
                            <p class="description"><?php _e('One filename per line', 'sray-wp-cloner'); ?></p>
                        </td>
                    </tr>
                </table>
                
                <p class="submit">
                    <button type="submit" class="sray-wpc-btn secondary">
                        <?php _e('Save Exclusions', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>
</div>
