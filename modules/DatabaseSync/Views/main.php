<?php
/**
 * Vista principal del módulo Database Sync
 * 
 * Variables disponibles:
 * @var array $tables Lista de tablas de la base de datos
 * @var array $config Configuración del módulo
 * @var array $sync_history Historial de sincronizaciones
 * @var string $database_size Tamaño total de la base de datos
 * @var string $table_prefix Prefijo de las tablas
 */

// Evitar acceso directo
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap sray-wpc-admin-wrap">
    <div class="sray-wpc-header">
        <h1><?php _e('Database Synchronization', 'sray-wp-cloner'); ?></h1>
        <p class="description">
            <?php _e('Export, import and synchronize your WordPress database between installations.', 'sray-wp-cloner'); ?>
        </p>
    </div>

    <?php settings_errors('sray_wpc_messages'); ?>

    <!-- Tabs de navegación -->
    <div class="sray-wpc-tabs">
        <ul>
            <li><a href="#export" class="active"><?php _e('Export', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#import"><?php _e('Import', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#sync"><?php _e('Live Sync', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#settings"><?php _e('Settings', 'sray-wp-cloner'); ?></a></li>
            <li><a href="#history"><?php _e('History', 'sray-wp-cloner'); ?></a></li>
        </ul>
    </div>

    <!-- Tab: Export -->
    <div id="export" class="sray-wpc-tab-content">
        <div class="sray-wpc-card">
            <h2><?php _e('Export Database', 'sray-wp-cloner'); ?></h2>
            
            <div class="sray-wpc-alert info">
                <?php printf(
                    __('Database Size: %s | Tables: %d | Prefix: %s', 'sray-wp-cloner'),
                    $database_size,
                    count($tables),
                    $table_prefix
                ); ?>
            </div>

            <form method="post" class="sray-wpc-export-form">
                <?php wp_nonce_field('sray_wpc_database_sync'); ?>
                <input type="hidden" name="action" value="export">

                <h3><?php _e('Select Tables to Export', 'sray-wp-cloner'); ?></h3>
                <p class="sray-wpc-table-count"></p>

                <table class="sray-wpc-table">
                    <thead>
                        <tr>
                            <th width="30">
                                <input type="checkbox" id="select-all-tables" checked>
                            </th>
                            <th><?php _e('Table Name', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Rows', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Size', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Type', 'sray-wp-cloner'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tables as $table): ?>
                        <tr>
                            <td>
                                <input type="checkbox" 
                                       name="tables[]" 
                                       value="<?php echo esc_attr($table['name']); ?>"
                                       checked>
                            </td>
                            <td>
                                <strong><?php echo esc_html($table['name']); ?></strong>
                                <?php if ($table['is_core']): ?>
                                    <span class="badge"><?php _e('Core', 'sray-wp-cloner'); ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?php echo number_format($table['rows']); ?></td>
                            <td><?php echo esc_html($table['size']); ?></td>
                            <td><?php echo esc_html($table['engine']); ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>

                <h3><?php _e('Export Options', 'sray-wp-cloner'); ?></h3>
                
                <p>
                    <label>
                        <input type="checkbox" name="compress" value="1" checked>
                        <?php _e('Compress export file (recommended)', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="exclude_spam" value="1" checked>
                        <?php _e('Exclude spam comments', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="exclude_transients" value="1" checked>
                        <?php _e('Exclude transients', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="exclude_cache" value="1" checked>
                        <?php _e('Exclude cache tables', 'sray-wp-cloner'); ?>
                    </label>
                </p>

                <h3><?php _e('Search & Replace', 'sray-wp-cloner'); ?></h3>
                <p class="description">
                    <?php _e('Optional: Replace URLs or paths during export', 'sray-wp-cloner'); ?>
                </p>
                
                <div class="search-replace-fields">
                    <p>
                        <label><?php _e('Search for:', 'sray-wp-cloner'); ?></label>
                        <input type="text" 
                               name="search_for" 
                               class="regular-text"
                               placeholder="https://oldsite.com">
                    </p>
                    <p>
                        <label><?php _e('Replace with:', 'sray-wp-cloner'); ?></label>
                        <input type="text" 
                               name="replace_with" 
                               class="regular-text"
                               placeholder="https://newsite.com">
                    </p>
                </div>

                <p class="submit">
                    <button type="submit" 
                            class="sray-wpc-btn sray-wpc-sync-btn" 
                            data-module="database"
                            data-action="export">
                        <?php _e('Export Database', 'sray-wp-cloner'); ?>
                    </button>
                    
                    <button type="button" 
                            class="sray-wpc-btn secondary"
                            onclick="SrayWpCloner.estimateExportSize()">
                        <?php _e('Estimate Size', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>

    <!-- Tab: Import -->
    <div id="import" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('Import Database', 'sray-wp-cloner'); ?></h2>
            
            <div class="sray-wpc-alert warning">
                <strong><?php _e('Warning:', 'sray-wp-cloner'); ?></strong>
                <?php _e('Importing will replace your current database. Always create a backup first!', 'sray-wp-cloner'); ?>
            </div>

            <form method="post" enctype="multipart/form-data" class="sray-wpc-import-form">
                <?php wp_nonce_field('sray_wpc_database_sync'); ?>
                <input type="hidden" name="action" value="import">

                <h3><?php _e('Select Import File', 'sray-wp-cloner'); ?></h3>
                
                <p>
                    <label><?php _e('Database file (.sql or .sql.gz):', 'sray-wp-cloner'); ?></label><br>
                    <input type="file" 
                           name="import_file" 
                           accept=".sql,.gz"
                           id="import-file-input"
                           required>
                </p>
                
                <div id="file-info" style="display: none; margin: 15px 0; padding: 10px; background: #f0f0f1; border-radius: 3px;">
                    <strong><?php _e('File selected:', 'sray-wp-cloner'); ?></strong>
                    <span id="file-name"></span> (<span id="file-size"></span>)
                </div>

                <h3><?php _e('Import Options', 'sray-wp-cloner'); ?></h3>
                
                <p>
                    <label>
                        <input type="checkbox" name="backup_first" value="1" checked>
                        <?php _e('Create backup before importing (strongly recommended)', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <div class="url-replacement-section">
                    <p>
                        <label>
                            <input type="checkbox" 
                                   name="update_urls" 
                                   value="1" 
                                   id="update-urls-checkbox"
                                   checked>
                            <?php _e('Update URLs in database', 'sray-wp-cloner'); ?>
                        </label>
                    </p>
                    
                    <div id="url-fields" style="margin-left: 25px;">
                        <p>
                            <label><?php _e('Old URL (from source site):', 'sray-wp-cloner'); ?></label><br>
                            <input type="url" 
                                   name="old_url" 
                                   class="regular-text"
                                   placeholder="https://old-site.com"
                                   id="old-url-input">
                            <br>
                            <small class="description">
                                <?php _e('Leave empty to skip URL replacement', 'sray-wp-cloner'); ?>
                            </small>
                        </p>
                        
                        <p>
                            <label><?php _e('New URL (current site):', 'sray-wp-cloner'); ?></label><br>
                            <input type="url" 
                                   name="new_url" 
                                   class="regular-text"
                                   value="<?php echo esc_attr(get_site_url()); ?>"
                                   readonly
                                   style="background: #f0f0f1;">
                        </p>
                    </div>
                </div>
                
                <p>
                    <label>
                        <input type="checkbox" name="preserve_users" value="1">
                        <?php _e('Preserve existing users and user data', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <p>
                    <label>
                        <input type="checkbox" name="preserve_options" value="1">
                        <?php _e('Preserve current site options/settings', 'sray-wp-cloner'); ?>
                    </label>
                </p>
                
                <div class="sray-wpc-alert info" style="margin-top: 20px;">
                    <strong><?php _e('Tips:', 'sray-wp-cloner'); ?></strong>
                    <ul style="margin: 5px 0 0 20px;">
                        <li><?php _e('Maximum file size: 100MB', 'sray-wp-cloner'); ?></li>
                        <li><?php _e('Supported formats: .sql, .sql.gz', 'sray-wp-cloner'); ?></li>
                        <li><?php _e('The import process may take several minutes for large databases', 'sray-wp-cloner'); ?></li>
                    </ul>
                </div>

                <p class="submit">
                    <button type="submit" 
                            class="sray-wpc-btn danger sray-wpc-confirm"
                            data-confirm="<?php esc_attr_e('This will replace your database. Are you absolutely sure?', 'sray-wp-cloner'); ?>">
                        <?php _e('Import Database', 'sray-wp-cloner'); ?>
                    </button>
                    
                    <button type="button" 
                            class="sray-wpc-btn secondary"
                            onclick="jQuery('#import-file-input').val(''); jQuery('#file-info').hide();">
                        <?php _e('Clear', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>

    <!-- Tab: Live Sync -->
    <div id="sync" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('Live Synchronization', 'sray-wp-cloner'); ?></h2>
            
            <p class="description">
                <?php _e('Synchronize database with a configured remote WordPress site in real-time.', 'sray-wp-cloner'); ?>
            </p>

            <?php if (empty($remote_connections)): ?>
                <div class="sray-wpc-alert warning">
                    <strong><?php _e('No remote connections available', 'sray-wp-cloner'); ?></strong>
                    <p>
                        <?php _e('You need to configure at least one remote connection first.', 'sray-wp-cloner'); ?>
                        <a href="<?php echo admin_url('admin.php?page=sray-wpc-remote'); ?>" class="button button-primary">
                            <?php _e('Go to Remote Connections', 'sray-wp-cloner'); ?>
                        </a>
                    </p>
                </div>
            <?php else: ?>
            
            <!-- Wizard de Sincronización -->
            <div id="sync-wizard-container" data-status="idle">

                <!-- 1. Selector de Conexión -->
                <div class="sync-connection-selector">
                    <label for="sync-connection-select">
                        <strong><?php _e('Select Remote Connection:', 'sray-wp-cloner'); ?></strong>
                    </label>
                    <select id="sync-connection-select" class="regular-text">
                        <option value=""><?php _e('-- Select a connection --', 'sray-wp-cloner'); ?></option>
                        <?php foreach ($remote_connections as $connection): ?>
                            <option value="<?php echo esc_attr($connection['id']); ?>">
                                <?php echo esc_html($connection['name']); ?> 
                                (<?php echo esc_html($connection['url']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <!-- 2. Selección de Componentes -->
                <div id="sync-components-container"></div>
                
                <!-- 3. Gestión de URLs -->
                <div id="url-replacements-container"></div>
                
                <!-- 4. Dirección de Sincronización -->
                <div class="sray-wpc-card sync-direction-card">
                    <h3>
                        <span class="dashicons dashicons-randomize"></span>
                        <?php _e('Sync Direction', 'sray-wp-cloner'); ?>
                    </h3>
                    
                    <div class="sray-wpc-alert info">
                        <p><strong><?php _e('Important:', 'sray-wp-cloner'); ?></strong></p>
                        <ul style="margin: 5px 0 0 20px;">
                            <li><strong>Push:</strong> <?php _e('Sends your LOCAL database to the remote site (overwrites remote)', 'sray-wp-cloner'); ?></li>
                            <li><strong>Pull:</strong> <?php _e('Gets the REMOTE database to your local site (overwrites local)', 'sray-wp-cloner'); ?></li>
                        </ul>
                    </div>
                    
                    <div class="sync-direction-options">
                        <label class="sync-direction-option push-option">
                            <input type="radio" name="sync_direction" value="push" checked id="sync-direction-push">
                            <div class="option-content">
                                <div class="option-header">
                                    <span class="option-icon">⬆️</span>
                                    <strong><?php _e('Push', 'sray-wp-cloner'); ?></strong>
                                </div>
                                <div class="option-description">
                                    <?php _e('Send local database to remote', 'sray-wp-cloner'); ?>
                                </div>
                                <div class="option-flow">
                                    <span class="flow-local">Local</span>
                                    <span class="flow-arrow">→</span>
                                    <span class="flow-remote">Remote</span>
                                </div>
                            </div>
                        </label>
                        
                        <label class="sync-direction-option pull-option">
                            <input type="radio" name="sync_direction" value="pull" id="sync-direction-pull">
                            <div class="option-content">
                                <div class="option-header">
                                    <span class="option-icon">⬇️</span>
                                    <strong><?php _e('Pull', 'sray-wp-cloner'); ?></strong>
                                </div>
                                <div class="option-description">
                                    <?php _e('Get remote database to local', 'sray-wp-cloner'); ?>
                                </div>
                                <div class="option-flow">
                                    <span class="flow-remote">Remote</span>
                                    <span class="flow-arrow">→</span>
                                    <span class="flow-local">Local</span>
                                </div>
                            </div>
                        </label>
                    </div>
                    
                    <div class="sync-direction-warning" id="sync-direction-warning" style="display: none;">
                        <div class="sray-wpc-alert warning">
                            <p><strong>⚠️ <?php _e('Warning:', 'sray-wp-cloner'); ?></strong></p>
                            <p id="warning-message"></p>
                        </div>
                    </div>
                </div>
                
                <!-- 5. Opciones Adicionales -->
                <div class="sray-wpc-card">
                    <h3><?php _e('Sync Options', 'sray-wp-cloner'); ?></h3>
                    
                    <p>
                        <label>
                            <input type="checkbox" name="backup_first" value="1" checked id="sync-backup-checkbox">
                            <?php _e('Create backup before synchronization (strongly recommended)', 'sray-wp-cloner'); ?>
                        </label>
                    </p>
                </div>
                
                <!-- 6. Barra de Progreso -->
                <div class="sync-progress-container">
                    <div class="sync-progress-header">
                        <div class="sync-status-text">
                            <span class="status-icon">⏸️</span>
                            <span class="status-label"><?php _e('Ready to start', 'sray-wp-cloner'); ?></span>
                        </div>
                        <div class="sync-progress-text">0%</div>
                    </div>
                    
                    <div class="sync-progress-bar">
                        <div class="sync-progress-fill" style="width: 0%;"></div>
                    </div>
                    
                    <div class="sync-current-step"></div>
                </div>
                
                <!-- 7. Console de Logs en Tiempo Real -->
                <div class="sync-log-container">
                    <div class="sync-log-entry log-info">
                        <span class="log-time">[<?php echo date('H:i:s'); ?>]</span>
                        <span class="log-icon">ℹ️</span>
                        <span class="log-message"><?php _e('Wizard ready. Select a connection and configure options, then click Start.', 'sray-wp-cloner'); ?></span>
                    </div>
                </div>
                
                <div class="sray-wpc-alert warning" style="margin-top: 20px;">
                    <strong><?php _e('Warning:', 'sray-wp-cloner'); ?></strong>
                    <?php _e('This operation will replace the target database. Make sure you have a backup!', 'sray-wp-cloner'); ?>
                </div>
                
                <!-- 8. Botones de Acción -->
                <div class="sync-actions">
                    <button type="button" class="sync-start-button">
                        🚀 <?php _e('Start Synchronization', 'sray-wp-cloner'); ?>
                    </button>
                    
                    <button type="button" class="sync-cancel-button" style="display: none;">
                        ⛔ <?php _e('Cancel', 'sray-wp-cloner'); ?>
                    </button>
                </div>
            </div>
            <!-- Fin Wizard -->

            
            <?php endif; ?>
        </div>
    </div>

    <!-- Tab: Settings -->
    <div id="settings" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('Module Settings', 'sray-wp-cloner'); ?></h2>
            
            <form method="post">
                <?php wp_nonce_field('sray_wpc_database_sync'); ?>
                <input type="hidden" name="action" value="save_settings">

                <table class="form-table">
                    <tr>
                        <th scope="row">
                            <label for="batch_size">
                                <?php _e('Batch Size', 'sray-wp-cloner'); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number" 
                                   name="batch_size" 
                                   id="batch_size"
                                   value="<?php echo esc_attr($config['batch_size']); ?>"
                                   min="100"
                                   max="10000">
                            <p class="description">
                                <?php _e('Number of rows to process at once', 'sray-wp-cloner'); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row">
                            <label for="max_execution_time">
                                <?php _e('Max Execution Time', 'sray-wp-cloner'); ?>
                            </label>
                        </th>
                        <td>
                            <input type="number" 
                                   name="max_execution_time" 
                                   id="max_execution_time"
                                   value="<?php echo esc_attr($config['max_execution_time']); ?>"
                                   min="30"
                                   max="3600"> <?php _e('seconds', 'sray-wp-cloner'); ?>
                            <p class="description">
                                <?php _e('Maximum time for database operations', 'sray-wp-cloner'); ?>
                            </p>
                        </td>
                    </tr>
                    
                    <tr>
                        <th scope="row"><?php _e('Default Options', 'sray-wp-cloner'); ?></th>
                        <td>
                            <fieldset>
                                <label>
                                    <input type="checkbox" 
                                           name="compression" 
                                           value="1"
                                           <?php checked($config['compression'], true); ?>>
                                    <?php _e('Enable compression by default', 'sray-wp-cloner'); ?>
                                </label><br>
                                
                                <label>
                                    <input type="checkbox" 
                                           name="exclude_transients" 
                                           value="1"
                                           <?php checked($config['exclude_transients'], true); ?>>
                                    <?php _e('Exclude transients by default', 'sray-wp-cloner'); ?>
                                </label><br>
                                
                                <label>
                                    <input type="checkbox" 
                                           name="exclude_cache" 
                                           value="1"
                                           <?php checked($config['exclude_cache'], true); ?>>
                                    <?php _e('Exclude cache tables by default', 'sray-wp-cloner'); ?>
                                </label><br>
                                
                                <label>
                                    <input type="checkbox" 
                                           name="backup_before_import" 
                                           value="1"
                                           <?php checked($config['backup_before_import'], true); ?>>
                                    <?php _e('Always backup before import', 'sray-wp-cloner'); ?>
                                </label>
                            </fieldset>
                        </td>
                    </tr>
                </table>

                <p class="submit">
                    <button type="submit" class="sray-wpc-btn">
                        <?php _e('Save Settings', 'sray-wp-cloner'); ?>
                    </button>
                </p>
            </form>
        </div>
    </div>

    <!-- Tab: History -->
    <div id="history" class="sray-wpc-tab-content" style="display: none;">
        <div class="sray-wpc-card">
            <h2><?php _e('Synchronization History', 'sray-wp-cloner'); ?></h2>
            
            <?php if (empty($sync_history)): ?>
                <p><?php _e('No synchronization history available.', 'sray-wp-cloner'); ?></p>
            <?php else: ?>
                <table class="sray-wpc-table">
                    <thead>
                        <tr>
                            <th><?php _e('Date', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Type', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('User', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Details', 'sray-wp-cloner'); ?></th>
                            <th><?php _e('Actions', 'sray-wp-cloner'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach (array_reverse($sync_history) as $entry): ?>
                        <tr data-timestamp="<?php echo esc_attr($entry['timestamp']); ?>">
                            <td><?php echo esc_html(date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $entry['timestamp'])); ?></td>
                            <td>
                                <span class="badge <?php echo esc_attr($entry['type']); ?>">
                                    <?php echo esc_html(ucfirst($entry['type'])); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html($entry['user']); ?></td>
                            <td>
                                <?php if (!empty($entry['data']['file_size'])): ?>
                                    <?php printf(__('Size: %s', 'sray-wp-cloner'), $entry['data']['file_size']); ?>
                                <?php endif; ?>
                                <?php if (!empty($entry['data']['tables_exported'])): ?>
                                    <br><small><?php printf(__('Tables: %d', 'sray-wp-cloner'), $entry['data']['tables_exported']); ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display: flex; gap: 5px; flex-wrap: wrap;">
                                    <?php if (!empty($entry['data']['file_path']) && file_exists($entry['data']['file_path'])): ?>
                                        <a href="#" class="button button-small sray-wpc-download" data-file="<?php echo esc_attr($entry['data']['file_path']); ?>" title="<?php _e('Download file', 'sray-wp-cloner'); ?>">
                                            <span class="dashicons dashicons-download" style="font-size: 13px;"></span>
                                        </a>
                                    <?php endif; ?>
                                    
                                    <button type="button" class="button button-small history-details" title="<?php _e('View details', 'sray-wp-cloner'); ?>">
                                        <span class="dashicons dashicons-info" style="font-size: 13px;"></span>
                                    </button>
                                    
                                    <button type="button" class="button button-small history-delete" title="<?php _e('Delete entry', 'sray-wp-cloner'); ?>" style="color: #a00;">
                                        <span class="dashicons dashicons-trash" style="font-size: 13px;"></span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
    </div>
</div>
