<?php
/**
 * Vista principal del módulo Search & Replace
 * 
 * @package SrayWpCloner
 * @subpackage SearchReplace
 */

if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap sray-wpc-search-replace">
    <h1 class="wp-heading-inline">
        <span class="dashicons dashicons-search"></span>
        <?php _e('Search & Replace', 'sray-wp-cloner'); ?>
    </h1>
    
    <?php if (isset($_GET['message'])): ?>
        <?php if ($_GET['message'] === 'success'): ?>
            <div class="notice notice-success is-dismissible">
                <p><?php _e('Operation completed successfully!', 'sray-wp-cloner'); ?></p>
            </div>
        <?php elseif ($_GET['message'] === 'error'): ?>
            <div class="notice notice-error is-dismissible">
                <p><?php _e('An error occurred. Please check the logs.', 'sray-wp-cloner'); ?></p>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    
    <!-- Tabs -->
    <nav class="nav-tab-wrapper wp-clearfix">
        <?php foreach ($tabs as $tab => $label): ?>
            <a href="?page=sray-wp-cloner-search-replace&tab=<?php echo esc_attr($tab); ?>" 
               class="nav-tab <?php echo $activeTab === $tab ? 'nav-tab-active' : ''; ?>">
                <?php echo esc_html($label); ?>
            </a>
        <?php endforeach; ?>
    </nav>
    
    <div class="sray-wpc-content">
        <?php if ($activeTab === 'search'): ?>
            <!-- Search & Replace Tab -->
            <div class="sray-wpc-search-tab">
                <form id="search-replace-form" method="post" action="">
                    <?php wp_nonce_field('sray_wpc_search_replace', 'nonce'); ?>
                    
                    <div class="sray-wpc-row">
                        <div class="sray-wpc-col-8">
                            <!-- Search and Replace Fields -->
                            <div class="sray-wpc-card">
                                <h2><?php _e('Search and Replace', 'sray-wp-cloner'); ?></h2>
                                
                                <table class="form-table">
                                    <tr>
                                        <th scope="row">
                                            <label for="search-text"><?php _e('Search for', 'sray-wp-cloner'); ?></label>
                                        </th>
                                        <td>
                                            <textarea name="search" id="search-text" class="large-text" rows="3" required></textarea>
                                            <p class="description">
                                                <?php _e('Enter the text or pattern you want to search for.', 'sray-wp-cloner'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    
                                    <tr>
                                        <th scope="row">
                                            <label for="replace-text"><?php _e('Replace with', 'sray-wp-cloner'); ?></label>
                                        </th>
                                        <td>
                                            <textarea name="replace" id="replace-text" class="large-text" rows="3"></textarea>
                                            <p class="description">
                                                <?php _e('Enter the replacement text (leave empty to delete matches).', 'sray-wp-cloner'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                </table>
                                
                                <!-- Search Mode -->
                                <h3><?php _e('Search Mode', 'sray-wp-cloner'); ?></h3>
                                
                                <div class="search-mode-selector">
                                    <label>
                                        <input type="radio" name="mode" value="database" checked>
                                        <span class="mode-option">
                                            <span class="dashicons dashicons-database"></span>
                                            <?php _e('Database', 'sray-wp-cloner'); ?>
                                        </span>
                                    </label>
                                    
                                    <label>
                                        <input type="radio" name="mode" value="files">
                                        <span class="mode-option">
                                            <span class="dashicons dashicons-media-code"></span>
                                            <?php _e('Files', 'sray-wp-cloner'); ?>
                                        </span>
                                    </label>
                                </div>
                                
                                <!-- Database Options -->
                                <div id="database-options" class="mode-options">
                                    <h4><?php _e('Select Tables', 'sray-wp-cloner'); ?></h4>
                                    
                                    <div class="table-selection">
                                        <div class="selection-actions">
                                            <button type="button" class="button" id="select-all-tables">
                                                <?php _e('Select All', 'sray-wp-cloner'); ?>
                                            </button>
                                            <button type="button" class="button" id="select-wp-tables">
                                                <?php _e('Select WordPress', 'sray-wp-cloner'); ?>
                                            </button>
                                            <button type="button" class="button" id="deselect-all-tables">
                                                <?php _e('Deselect All', 'sray-wp-cloner'); ?>
                                            </button>
                                        </div>
                                        
                                        <div class="tables-grid">
                                            <?php foreach ($tables as $table): ?>
                                                <label class="table-option <?php echo $table['is_core'] ? 'core-table' : ''; ?>">
                                                    <input type="checkbox" 
                                                           name="tables[]" 
                                                           value="<?php echo esc_attr($table['name']); ?>"
                                                           <?php echo $table['is_wp'] ? 'checked' : ''; ?>>
                                                    <span class="table-info">
                                                        <span class="table-name"><?php echo esc_html($table['display_name']); ?></span>
                                                        <span class="table-meta">
                                                            <?php echo esc_html($table['rows']); ?> rows • <?php echo esc_html($table['size']); ?>
                                                        </span>
                                                    </span>
                                                </label>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- File Options -->
                                <div id="file-options" class="mode-options" style="display: none;">
                                    <h4><?php _e('Search Paths', 'sray-wp-cloner'); ?></h4>
                                    
                                    <div class="path-selection">
                                        <?php foreach ($search_paths as $group => $paths): ?>
                                            <div class="path-group">
                                                <h5><?php echo esc_html($group); ?></h5>
                                                <?php foreach ($paths as $path => $label): ?>
                                                    <label class="path-option">
                                                        <input type="checkbox" 
                                                               name="paths[]" 
                                                               value="<?php echo esc_attr($path); ?>">
                                                        <span><?php echo esc_html($label); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                    
                                    <h4><?php _e('File Types', 'sray-wp-cloner'); ?></h4>
                                    
                                    <div class="file-type-selection">
                                        <?php foreach ($file_types as $group => $types): ?>
                                            <div class="type-group">
                                                <h5><?php echo esc_html($group); ?></h5>
                                                <?php foreach ($types as $ext => $label): ?>
                                                    <label class="type-option">
                                                        <input type="checkbox" 
                                                               name="file_types[]" 
                                                               value="<?php echo esc_attr($ext); ?>"
                                                               checked>
                                                        <span>.<?php echo esc_html($ext); ?> - <?php echo esc_html($label); ?></span>
                                                    </label>
                                                <?php endforeach; ?>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>
                                
                                <!-- Advanced Options -->
                                <div class="advanced-options">
                                    <h3><?php _e('Options', 'sray-wp-cloner'); ?></h3>
                                    
                                    <label>
                                        <input type="checkbox" name="use_regex" id="use-regex">
                                        <?php _e('Use Regular Expression', 'sray-wp-cloner'); ?>
                                    </label>
                                    
                                    <label>
                                        <input type="checkbox" name="case_sensitive" id="case-sensitive">
                                        <?php _e('Case Sensitive', 'sray-wp-cloner'); ?>
                                    </label>
                                    
                                    <label>
                                        <input type="checkbox" name="exact_match" id="exact-match">
                                        <?php _e('Exact Match Only', 'sray-wp-cloner'); ?>
                                    </label>
                                    
                                    <label>
                                        <input type="checkbox" name="create_backup" id="create-backup" checked>
                                        <?php _e('Create Backup Before Replace', 'sray-wp-cloner'); ?>
                                    </label>
                                </div>
                                
                                <!-- Action Buttons -->
                                <div class="action-buttons">
                                    <button type="button" class="button button-secondary" id="preview-btn">
                                        <span class="dashicons dashicons-visibility"></span>
                                        <?php _e('Preview Changes', 'sray-wp-cloner'); ?>
                                    </button>
                                    
                                    <button type="submit" class="button button-primary" id="replace-btn" disabled>
                                        <span class="dashicons dashicons-update"></span>
                                        <?php _e('Execute Replace', 'sray-wp-cloner'); ?>
                                    </button>
                                    
                                    <input type="hidden" name="action" value="search_replace">
                                    <input type="hidden" name="dry_run" id="dry-run" value="1">
                                </div>
                            </div>
                            
                            <!-- Preview Results -->
                            <div id="preview-results" class="sray-wpc-card" style="display: none;">
                                <h2><?php _e('Preview Results', 'sray-wp-cloner'); ?></h2>
                                <div class="preview-content"></div>
                            </div>
                        </div>
                        
                        <div class="sray-wpc-col-4">
                            <!-- Recent Searches -->
                            <?php if (!empty($recent_searches)): ?>
                                <div class="sray-wpc-card">
                                    <h3><?php _e('Recent Searches', 'sray-wp-cloner'); ?></h3>
                                    
                                    <ul class="recent-searches">
                                        <?php foreach ($recent_searches as $recent): ?>
                                            <li>
                                                <a href="#" class="use-recent" 
                                                   data-search="<?php echo esc_attr($recent['search']); ?>"
                                                   data-replace="<?php echo esc_attr($recent['replace']); ?>">
                                                    <strong><?php _e('Search:', 'sray-wp-cloner'); ?></strong> 
                                                    <?php echo esc_html($this->truncate($recent['search'], 30)); ?><br>
                                                    <strong><?php _e('Replace:', 'sray-wp-cloner'); ?></strong> 
                                                    <?php echo esc_html($this->truncate($recent['replace'], 30)); ?><br>
                                                    <small><?php echo human_time_diff(strtotime($recent['date'])); ?> ago</small>
                                                </a>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </div>
                            <?php endif; ?>
                            
                            <!-- Quick Templates -->
                            <div class="sray-wpc-card">
                                <h3><?php _e('Quick Templates', 'sray-wp-cloner'); ?></h3>
                                
                                <div class="quick-templates">
                                    <button type="button" class="button button-small template-btn" 
                                            data-search="http://" data-replace="https://">
                                        HTTP to HTTPS
                                    </button>
                                    
                                    <button type="button" class="button button-small template-btn"
                                            data-search="www." data-replace="">
                                        Remove WWW
                                    </button>
                                    
                                    <button type="button" class="button button-small template-btn"
                                            data-search="://" data-replace="://www.">
                                        Add WWW
                                    </button>
                                    
                                    <button type="button" class="button button-small template-btn"
                                            data-search="/wp-content/uploads/2023/" data-replace="/wp-content/uploads/2024/">
                                        Update Year in Paths
                                    </button>
                                </div>
                            </div>
                            
                            <!-- Help -->
                            <div class="sray-wpc-card">
                                <h3><?php _e('Help & Tips', 'sray-wp-cloner'); ?></h3>
                                
                                <div class="help-content">
                                    <h4><?php _e('Regular Expressions', 'sray-wp-cloner'); ?></h4>
                                    <p><?php _e('When using regex mode, remember to include delimiters (e.g., /pattern/i)', 'sray-wp-cloner'); ?></p>
                                    
                                    <h4><?php _e('Serialized Data', 'sray-wp-cloner'); ?></h4>
                                    <p><?php _e('The system automatically handles serialized data in the database.', 'sray-wp-cloner'); ?></p>
                                    
                                    <h4><?php _e('Backups', 'sray-wp-cloner'); ?></h4>
                                    <p><?php _e('Always preview changes before executing. Backups are stored for 30 days.', 'sray-wp-cloner'); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            
        <?php elseif ($activeTab === 'templates'): ?>
            <!-- Templates Tab -->
            <div class="sray-wpc-templates-tab">
                <div class="sray-wpc-row">
                    <div class="sray-wpc-col-8">
                        <div class="sray-wpc-card">
                            <h2><?php _e('Search & Replace Templates', 'sray-wp-cloner'); ?></h2>
                            
                            <div class="templates-list">
                                <?php if (!empty($templates)): ?>
                                    <table class="wp-list-table widefat fixed striped">
                                        <thead>
                                            <tr>
                                                <th><?php _e('Name', 'sray-wp-cloner'); ?></th>
                                                <th><?php _e('Description', 'sray-wp-cloner'); ?></th>
                                                <th><?php _e('Category', 'sray-wp-cloner'); ?></th>
                                                <th><?php _e('Actions', 'sray-wp-cloner'); ?></th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($templates as $template): ?>
                                                <tr>
                                                    <td>
                                                        <strong><?php echo esc_html($template['name']); ?></strong>
                                                        <?php if ($template['is_system']): ?>
                                                            <span class="badge badge-system">System</span>
                                                        <?php endif; ?>
                                                    </td>
                                                    <td><?php echo esc_html($template['description']); ?></td>
                                                    <td><?php echo esc_html($categories[$template['category']] ?? $template['category']); ?></td>
                                                    <td>
                                                        <button type="button" class="button button-small use-template"
                                                                data-template-id="<?php echo esc_attr($template['id']); ?>">
                                                            <?php _e('Use', 'sray-wp-cloner'); ?>
                                                        </button>
                                                        
                                                        <?php if ($template['can_edit']): ?>
                                                            <button type="button" class="button button-small edit-template"
                                                                    data-template-id="<?php echo esc_attr($template['id']); ?>">
                                                                <?php _e('Edit', 'sray-wp-cloner'); ?>
                                                            </button>
                                                        <?php endif; ?>
                                                        
                                                        <?php if ($template['can_delete']): ?>
                                                            <button type="button" class="button button-small delete-template"
                                                                    data-template-id="<?php echo esc_attr($template['id']); ?>">
                                                                <?php _e('Delete', 'sray-wp-cloner'); ?>
                                                            </button>
                                                        <?php endif; ?>
                                                    </td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                <?php else: ?>
                                    <p><?php _e('No templates available.', 'sray-wp-cloner'); ?></p>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    
                    <div class="sray-wpc-col-4">
                        <div class="sray-wpc-card">
                            <h3><?php _e('Create Template', 'sray-wp-cloner'); ?></h3>
                            
                            <form id="create-template-form">
                                <table class="form-table">
                                    <tr>
                                        <th><label for="template-name"><?php _e('Name', 'sray-wp-cloner'); ?></label></th>
                                        <td><input type="text" id="template-name" class="regular-text" required></td>
                                    </tr>
                                    <tr>
                                        <th><label for="template-description"><?php _e('Description', 'sray-wp-cloner'); ?></label></th>
                                        <td><textarea id="template-description" class="regular-text" rows="3"></textarea></td>
                                    </tr>
                                    <tr>
                                        <th><label for="template-search"><?php _e('Search Pattern', 'sray-wp-cloner'); ?></label></th>
                                        <td><input type="text" id="template-search" class="regular-text" required></td>
                                    </tr>
                                    <tr>
                                        <th><label for="template-replace"><?php _e('Replace Pattern', 'sray-wp-cloner'); ?></label></th>
                                        <td><input type="text" id="template-replace" class="regular-text"></td>
                                    </tr>
                                    <tr>
                                        <th><label for="template-category"><?php _e('Category', 'sray-wp-cloner'); ?></label></th>
                                        <td>
                                            <select id="template-category">
                                                <?php foreach ($categories as $key => $label): ?>
                                                    <option value="<?php echo esc_attr($key); ?>">
                                                        <?php echo esc_html($label); ?>
                                                    </option>
                                                <?php endforeach; ?>
                                            </select>
                                        </td>
                                    </tr>
                                </table>
                                
                                <button type="submit" class="button button-primary">
                                    <?php _e('Save Template', 'sray-wp-cloner'); ?>
                                </button>
                            </form>
                        </div>
                        
                        <div class="sray-wpc-card">
                            <h3><?php _e('Available Variables', 'sray-wp-cloner'); ?></h3>
                            
                            <div class="variables-list">
                                <?php foreach ($variables as $type => $vars): ?>
                                    <h4><?php echo ucfirst($type); ?></h4>
                                    <ul>
                                        <?php foreach ($vars as $var => $desc): ?>
                                            <li>
                                                <code><?php echo esc_html($var); ?></code>
                                                <small><?php echo esc_html($desc); ?></small>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
        <?php elseif ($activeTab === 'history'): ?>
            <!-- History Tab -->
            <div class="sray-wpc-history-tab">
                <div class="sray-wpc-card">
                    <h2><?php _e('Search & Replace History', 'sray-wp-cloner'); ?></h2>
                    
                    <!-- Statistics -->
                    <div class="statistics-grid">
                        <div class="stat-box">
                            <span class="stat-value"><?php echo number_format((int)($statistics['total_operations'] ?? 0)); ?></span>
                            <span class="stat-label"><?php _e('Total Operations', 'sray-wp-cloner'); ?></span>
                        </div>
                        <div class="stat-box">
                            <span class="stat-value"><?php echo number_format((int)($statistics['total_replacements'] ?? 0)); ?></span>
                            <span class="stat-label"><?php _e('Total Replacements', 'sray-wp-cloner'); ?></span>
                        </div>
                        <div class="stat-box">
                            <span class="stat-value"><?php echo number_format((int)($statistics['reversible_operations'] ?? 0)); ?></span>
                            <span class="stat-label"><?php _e('Reversible', 'sray-wp-cloner'); ?></span>
                        </div>
                        <div class="stat-box">
                            <span class="stat-value"><?php echo number_format((int)($statistics['reverted_operations'] ?? 0)); ?></span>
                            <span class="stat-label"><?php _e('Reverted', 'sray-wp-cloner'); ?></span>
                        </div>
                    </div>
                    
                    <!-- History Table -->
                    <?php if (!empty($history)): ?>
                        <table class="wp-list-table widefat fixed striped">
                            <thead>
                                <tr>
                                    <th><?php _e('Date', 'sray-wp-cloner'); ?></th>
                                    <th><?php _e('Search', 'sray-wp-cloner'); ?></th>
                                    <th><?php _e('Replace', 'sray-wp-cloner'); ?></th>
                                    <th><?php _e('Mode', 'sray-wp-cloner'); ?></th>
                                    <th><?php _e('Results', 'sray-wp-cloner'); ?></th>
                                    <th><?php _e('User', 'sray-wp-cloner'); ?></th>
                                    <th><?php _e('Status', 'sray-wp-cloner'); ?></th>
                                    <th><?php _e('Actions', 'sray-wp-cloner'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($history as $item): ?>
                                    <tr>
                                        <td>
                                            <?php echo esc_html($item['executed_at_formatted']); ?><br>
                                            <small><?php echo esc_html($item['time_ago']); ?></small>
                                        </td>
                                        <td>
                                            <code><?php echo esc_html($this->truncate($item['search_text'], 50)); ?></code>
                                        </td>
                                        <td>
                                            <code><?php echo esc_html($this->truncate($item['replace_text'], 50)); ?></code>
                                        </td>
                                        <td>
                                            <span class="badge badge-<?php echo esc_attr($item['mode']); ?>">
                                                <?php echo esc_html(ucfirst($item['mode'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <?php echo number_format((int)($item['summary']['replacements'] ?? 0)); ?> replacements<br>
                                            <?php echo number_format((int)($item['summary']['affected_items'] ?? 0)); ?> 
                                            <?php echo esc_html($item['summary']['item_type'] ?? 'items'); ?>
                                        </td>
                                        <td><?php echo esc_html($item['user_name']); ?></td>
                                        <td>
                                            <span class="status-<?php echo esc_attr($item['status']); ?>">
                                                <?php echo esc_html(ucfirst($item['status'])); ?>
                                            </span>
                                        </td>
                                        <td>
                                            <button type="button" class="button button-small view-details"
                                                    data-history-id="<?php echo esc_attr($item['id']); ?>">
                                                <?php _e('Details', 'sray-wp-cloner'); ?>
                                            </button>
                                            
                                            <?php if ($item['reversible'] && $item['status'] !== 'reverted'): ?>
                                                <button type="button" class="button button-small rollback-operation"
                                                        data-history-id="<?php echo esc_attr($item['id']); ?>">
                                                    <?php _e('Rollback', 'sray-wp-cloner'); ?>
                                                </button>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        
                        <!-- Pagination -->
                        <?php if ($pages > 1): ?>
                            <div class="tablenav">
                                <div class="tablenav-pages">
                                    <?php
                                    echo paginate_links([
                                        'base' => add_query_arg('paged', '%#%'),
                                        'format' => '',
                                        'prev_text' => '&laquo;',
                                        'next_text' => '&raquo;',
                                        'total' => $pages,
                                        'current' => $current_page,
                                    ]);
                                    ?>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php else: ?>
                        <p><?php _e('No history records found.', 'sray-wp-cloner'); ?></p>
                    <?php endif; ?>
                    
                    <div class="history-actions">
                        <button type="button" class="button" id="export-history">
                            <?php _e('Export History', 'sray-wp-cloner'); ?>
                        </button>
                    </div>
                </div>
            </div>
            
        <?php elseif ($activeTab === 'settings'): ?>
            <!-- Settings Tab -->
            <div class="sray-wpc-settings-tab">
                <div class="sray-wpc-row">
                    <div class="sray-wpc-col-8">
                        <div class="sray-wpc-card">
                            <h2><?php _e('Search & Replace Settings', 'sray-wp-cloner'); ?></h2>
                            
                            <form method="post" action="" id="settings-form">
                                <?php wp_nonce_field('sray_wpc_save_settings', 'settings_nonce'); ?>
                                
                                <table class="form-table">
                                    <tr>
                                        <th scope="row"><?php _e('Default Options', 'sray-wp-cloner'); ?></th>
                                        <td>
                                            <label>
                                                <input type="checkbox" name="settings[create_backup]" 
                                                       <?php checked($settings['create_backup']); ?>>
                                                <?php _e('Always create backup before replacing', 'sray-wp-cloner'); ?>
                                            </label><br>
                                            
                                            <label>
                                                <input type="checkbox" name="settings[auto_serialize]"
                                                       <?php checked($settings['auto_serialize']); ?>>
                                                <?php _e('Automatically handle serialized data', 'sray-wp-cloner'); ?>
                                            </label><br>
                                            
                                            <label>
                                                <input type="checkbox" name="settings[confirm_before_replace]"
                                                       <?php checked($settings['confirm_before_replace']); ?>>
                                                <?php _e('Require confirmation before replace', 'sray-wp-cloner'); ?>
                                            </label>
                                        </td>
                                    </tr>
                                    
                                    <tr>
                                        <th scope="row"><?php _e('Features', 'sray-wp-cloner'); ?></th>
                                        <td>
                                            <label>
                                                <input type="checkbox" name="settings[enable_regex]"
                                                       <?php checked($settings['enable_regex']); ?>>
                                                <?php _e('Enable regular expressions', 'sray-wp-cloner'); ?>
                                            </label><br>
                                            
                                            <label>
                                                <input type="checkbox" name="settings[enable_file_search]"
                                                       <?php checked($settings['enable_file_search']); ?>>
                                                <?php _e('Enable file search', 'sray-wp-cloner'); ?>
                                            </label><br>
                                            
                                            <label>
                                                <input type="checkbox" name="settings[show_advanced_options]"
                                                       <?php checked($settings['show_advanced_options']); ?>>
                                                <?php _e('Show advanced options', 'sray-wp-cloner'); ?>
                                            </label>
                                        </td>
                                    </tr>
                                    
                                    <tr>
                                        <th scope="row">
                                            <label for="max_file_size"><?php _e('Max File Size', 'sray-wp-cloner'); ?></label>
                                        </th>
                                        <td>
                                            <input type="number" id="max_file_size" name="settings[max_file_size]" 
                                                   value="<?php echo esc_attr($settings['max_file_size']); ?>" 
                                                   min="1" max="500" class="small-text"> MB
                                            <p class="description">
                                                <?php _e('Maximum file size to process', 'sray-wp-cloner'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    
                                    <tr>
                                        <th scope="row">
                                            <label for="batch_size"><?php _e('Batch Size', 'sray-wp-cloner'); ?></label>
                                        </th>
                                        <td>
                                            <input type="number" id="batch_size" name="settings[batch_size]" 
                                                   value="<?php echo esc_attr($settings['batch_size']); ?>" 
                                                   min="100" max="10000" class="small-text">
                                            <p class="description">
                                                <?php _e('Number of records to process per batch', 'sray-wp-cloner'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    
                                    <tr>
                                        <th scope="row">
                                            <label for="history_retention"><?php _e('History Retention', 'sray-wp-cloner'); ?></label>
                                        </th>
                                        <td>
                                            <input type="number" id="history_retention" name="settings[history_retention]" 
                                                   value="<?php echo esc_attr($settings['history_retention']); ?>" 
                                                   min="1" max="365" class="small-text"> days
                                            <p class="description">
                                                <?php _e('How long to keep history records', 'sray-wp-cloner'); ?>
                                            </p>
                                        </td>
                                    </tr>
                                    
                                    <tr>
                                        <th scope="row"><?php _e('Notifications', 'sray-wp-cloner'); ?></th>
                                        <td>
                                            <label>
                                                <input type="checkbox" name="settings[email_notifications]" 
                                                       id="email_notifications"
                                                       <?php checked($settings['email_notifications']); ?>>
                                                <?php _e('Send email notifications for operations', 'sray-wp-cloner'); ?>
                                            </label><br>
                                            
                                            <div id="notification_email_field" style="<?php echo $settings['email_notifications'] ? '' : 'display:none;'; ?>">
                                                <label for="notification_email"><?php _e('Notification Email:', 'sray-wp-cloner'); ?></label>
                                                <input type="email" id="notification_email" name="settings[notification_email]" 
                                                       value="<?php echo esc_attr($settings['notification_email']); ?>" 
                                                       class="regular-text">
                                            </div>
                                        </td>
                                    </tr>
                                </table>
                                
                                <p class="submit">
                                    <button type="submit" name="save_settings" class="button button-primary">
                                        <?php _e('Save Settings', 'sray-wp-cloner'); ?>
                                    </button>
                                </p>
                            </form>
                        </div>
                    </div>
                    
                    <div class="sray-wpc-col-4">
                        <div class="sray-wpc-card">
                            <h3><?php _e('System Information', 'sray-wp-cloner'); ?></h3>
                            
                            <table class="system-info">
                                <tr>
                                    <td><?php _e('PHP Version:', 'sray-wp-cloner'); ?></td>
                                    <td><?php echo esc_html($performance_info['php_version']); ?></td>
                                </tr>
                                <tr>
                                    <td><?php _e('MySQL Version:', 'sray-wp-cloner'); ?></td>
                                    <td><?php echo esc_html($performance_info['mysql_version']); ?></td>
                                </tr>
                                <tr>
                                    <td><?php _e('WordPress Version:', 'sray-wp-cloner'); ?></td>
                                    <td><?php echo esc_html($performance_info['wp_version']); ?></td>
                                </tr>
                                <tr>
                                    <td><?php _e('Memory Limit:', 'sray-wp-cloner'); ?></td>
                                    <td><?php echo esc_html($performance_info['memory_limit']); ?></td>
                                </tr>
                                <tr>
                                    <td><?php _e('Max Execution Time:', 'sray-wp-cloner'); ?></td>
                                    <td><?php echo esc_html($performance_info['max_execution_time']); ?> seconds</td>
                                </tr>
                                <tr>
                                    <td><?php _e('Upload Max Size:', 'sray-wp-cloner'); ?></td>
                                    <td><?php echo esc_html($performance_info['upload_max_filesize']); ?></td>
                                </tr>
                            </table>
                        </div>
                        
                        <div class="sray-wpc-card">
                            <h3><?php _e('Exclude Patterns', 'sray-wp-cloner'); ?></h3>
                            
                            <div class="exclude-patterns">
                                <p class="description">
                                    <?php _e('Files and directories matching these patterns will be excluded from file search.', 'sray-wp-cloner'); ?>
                                </p>
                                
                                <ul>
                                    <?php foreach ($exclude_patterns as $pattern): ?>
                                        <li><code><?php echo esc_html($pattern); ?></code></li>
                                    <?php endforeach; ?>
                                </ul>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Modal for details -->
<div id="details-modal" class="sray-modal" style="display: none;">
    <div class="sray-modal-content">
        <span class="sray-modal-close">&times;</span>
        <h2><?php _e('Operation Details', 'sray-wp-cloner'); ?></h2>
        <div class="modal-body"></div>
    </div>
</div>

<?php
// Helper function to truncate text
if (!function_exists('truncate')) {
    function truncate($text, $length = 50) {
        if (strlen($text) <= $length) {
            return $text;
        }
        return substr($text, 0, $length) . '...';
    }
}
$this->truncate = 'truncate';
?>
