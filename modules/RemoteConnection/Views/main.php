<?php
/**
 * Remote Connection - Vista Principal
 * 
 * Interfaz intuitiva y moderna para gestionar conexiones remotas.
 * 
 * @package SrayWpCloner
 * @var array $data Datos de la vista
 */

if (!defined('ABSPATH')) {
    exit;
}

$connections = $data['connections'] ?? [];
$api_keys = $data['api_keys'] ?? [];
$stats = $data['stats'] ?? [];
$site_url = $data['site_url'] ?? '';
?>

<div class="wrap sray-wpc-remote-wrap">
    <!-- Header -->
    <div class="sray-header">
        <h1>
            <span class="dashicons dashicons-networking"></span>
            <?php _e('Remote Connections', 'sray-wp-cloner'); ?>
        </h1>
        <div class="sray-header-actions">
            <button type="button" class="button button-primary" id="sray-add-connection">
                <span class="dashicons dashicons-plus-alt2"></span>
                <?php _e('Add New Connection', 'sray-wp-cloner'); ?>
            </button>
        </div>
    </div>

    <!-- Stats Cards -->
    <div class="sray-stats-grid">
        <div class="sray-stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-admin-links"></span>
            </div>
            <div class="stat-content">
                <div class="stat-value"><?php echo esc_html($stats['total'] ?? 0); ?></div>
                <div class="stat-label"><?php _e('Total Connections', 'sray-wp-cloner'); ?></div>
            </div>
        </div>
        
        <div class="sray-stat-card stat-success">
            <div class="stat-icon">
                <span class="dashicons dashicons-yes-alt"></span>
            </div>
            <div class="stat-content">
                <div class="stat-value"><?php echo esc_html($stats['active'] ?? 0); ?></div>
                <div class="stat-label"><?php _e('Active', 'sray-wp-cloner'); ?></div>
            </div>
        </div>
        
        <div class="sray-stat-card stat-warning">
            <div class="stat-icon">
                <span class="dashicons dashicons-clock"></span>
            </div>
            <div class="stat-content">
                <div class="stat-value"><?php echo esc_html($stats['pending'] ?? 0); ?></div>
                <div class="stat-label"><?php _e('Pending', 'sray-wp-cloner'); ?></div>
            </div>
        </div>
        
        <div class="sray-stat-card stat-error">
            <div class="stat-icon">
                <span class="dashicons dashicons-warning"></span>
            </div>
            <div class="stat-content">
                <div class="stat-value"><?php echo esc_html($stats['error'] ?? 0); ?></div>
                <div class="stat-label"><?php _e('With Errors', 'sray-wp-cloner'); ?></div>
            </div>
        </div>
    </div>

    <!-- Tabs -->
    <nav class="nav-tab-wrapper wp-clearfix">
        <a href="#connections" class="nav-tab nav-tab-active" data-tab="connections">
            <span class="dashicons dashicons-admin-site"></span>
            <?php _e('Connections', 'sray-wp-cloner'); ?>
        </a>
        <a href="#api-keys" class="nav-tab" data-tab="api-keys">
            <span class="dashicons dashicons-admin-network"></span>
            <?php _e('API Keys', 'sray-wp-cloner'); ?>
        </a>
    </nav>

    <!-- Tab: Connections -->
    <div id="tab-connections" class="sray-tab-content active">
        <?php if (empty($connections)): ?>
            <div class="sray-empty-state">
                <span class="dashicons dashicons-networking"></span>
                <h3><?php _e('No connections yet', 'sray-wp-cloner'); ?></h3>
                <p><?php _e('Create your first remote connection to start syncing data between WordPress sites.', 'sray-wp-cloner'); ?></p>
                <button type="button" class="button button-primary button-hero" id="sray-add-connection-empty">
                    <?php _e('Add First Connection', 'sray-wp-cloner'); ?>
                </button>
            </div>
        <?php else: ?>
            <div class="sray-connections-grid">
                <?php foreach ($connections as $connection): 
                    $statusClass = 'status-' . esc_attr($connection['status']);
                    $statusLabel = ucfirst($connection['status']);
                    $statusIcon = $connection['status'] === 'active' ? 'yes-alt' : ($connection['status'] === 'error' ? 'warning' : 'clock');
                ?>
                    <div class="sray-connection-card <?php echo $statusClass; ?>" data-connection-id="<?php echo esc_attr($connection['id']); ?>">
                        <div class="connection-header">
                            <h3><?php echo esc_html($connection['name']); ?></h3>
                            <span class="connection-status">
                                <span class="dashicons dashicons-<?php echo $statusIcon; ?>"></span>
                                <?php echo esc_html($statusLabel); ?>
                            </span>
                        </div>
                        
                        <div class="connection-url">
                            <span class="dashicons dashicons-admin-site"></span>
                            <?php echo esc_html($connection['url']); ?>
                        </div>
                        
                        <?php if (!empty($connection['last_checked'])): ?>
                            <div class="connection-meta">
                                <span class="dashicons dashicons-clock"></span>
                                <?php printf(
                                    __('Last checked: %s', 'sray-wp-cloner'),
                                    esc_html(human_time_diff(strtotime($connection['last_checked']))) . ' ' . __('ago', 'sray-wp-cloner')
                                ); ?>
                            </div>
                        <?php endif; ?>
                        
                        <div class="connection-actions">
                            <button type="button" class="button sray-test-connection" data-connection-id="<?php echo esc_attr($connection['id']); ?>">
                                <span class="dashicons dashicons-update"></span>
                                <?php _e('Test', 'sray-wp-cloner'); ?>
                            </button>
                            
                            <button type="button" class="button sray-edit-connection" data-connection-id="<?php echo esc_attr($connection['id']); ?>">
                                <span class="dashicons dashicons-edit"></span>
                            </button>
                            
                            <button type="button" class="button sray-delete-connection" data-connection-id="<?php echo esc_attr($connection['id']); ?>">
                                <span class="dashicons dashicons-trash"></span>
                            </button>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- Tab: API Keys -->
    <div id="tab-api-keys" class="sray-tab-content">
        <div class="sray-section-header">
            <h2><?php _e('API Keys for This Site', 'sray-wp-cloner'); ?></h2>
            <button type="button" class="button button-primary" id="sray-generate-api-key">
                <span class="dashicons dashicons-plus-alt2"></span>
                <?php _e('Generate New Key', 'sray-wp-cloner'); ?>
            </button>
        </div>

        <div class="sray-info-box">
            <span class="dashicons dashicons-info"></span>
            <p><?php _e('These API keys allow other WordPress sites to connect to this site. Share them securely with remote administrators.', 'sray-wp-cloner'); ?></p>
        </div>

        <?php if (empty($api_keys)): ?>
            <div class="sray-empty-state">
                <span class="dashicons dashicons-admin-network"></span>
                <h3><?php _e('No API keys yet', 'sray-wp-cloner'); ?></h3>
                <p><?php _e('Generate an API key to allow remote sites to connect to this WordPress installation.', 'sray-wp-cloner'); ?></p>
            </div>
        <?php else: ?>
            <table class="wp-list-table widefat fixed striped">
                <thead>
                    <tr>
                        <th><?php _e('Name', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('API Key', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Status', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Created', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Last Used', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Usage', 'sray-wp-cloner'); ?></th>
                        <th><?php _e('Actions', 'sray-wp-cloner'); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($api_keys as $key): ?>
                        <tr>
                            <td><strong><?php echo esc_html($key['name']); ?></strong></td>
                            <td>
                                <code class="sray-api-key"><?php echo esc_html(substr($key['api_key'], 0, 20) . '...'); ?></code>
                                <button type="button" class="button button-small sray-copy-key" data-key="<?php echo esc_attr($key['api_key']); ?>">
                                    <span class="dashicons dashicons-clipboard"></span>
                                    <?php _e('Copy', 'sray-wp-cloner'); ?>
                                </button>
                            </td>
                            <td>
                                <span class="sray-badge <?php echo $key['status'] === 'active' ? 'badge-success' : 'badge-error'; ?>">
                                    <?php echo esc_html(ucfirst($key['status'])); ?>
                                </span>
                            </td>
                            <td><?php echo esc_html(date_i18n(get_option('date_format'), strtotime($key['created_at']))); ?></td>
                            <td>
                                <?php echo $key['last_used_at'] 
                                    ? esc_html(human_time_diff(strtotime($key['last_used_at']))) . ' ' . __('ago', 'sray-wp-cloner')
                                    : __('Never', 'sray-wp-cloner'); 
                                ?>
                            </td>
                            <td><?php echo esc_html($key['usage_count'] ?? 0); ?></td>
                            <td>
                                <button type="button" class="button button-small sray-revoke-key" data-key-id="<?php echo esc_attr($key['id']); ?>">
                                    <span class="dashicons dashicons-no"></span>
                                    <?php _e('Revoke', 'sray-wp-cloner'); ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Modal: Add/Edit Connection -->
<div id="sray-connection-modal" class="sray-modal" style="display: none;">
    <div class="sray-modal-content">
        <div class="sray-modal-header">
            <h2><?php _e('Add Remote Connection', 'sray-wp-cloner'); ?></h2>
            <button type="button" class="sray-modal-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        
        <form id="sray-connection-form">
            <input type="hidden" name="connection_id" id="connection-id" value="">
            
            <div class="form-group">
                <label for="connection-name"><?php _e('Connection Name', 'sray-wp-cloner'); ?></label>
                <input type="text" id="connection-name" name="name" class="regular-text" required 
                       placeholder="<?php esc_attr_e('e.g., Production Server', 'sray-wp-cloner'); ?>">
                <p class="description"><?php _e('A friendly name to identify this connection', 'sray-wp-cloner'); ?></p>
            </div>
            
            <div class="form-group">
                <label for="connection-url"><?php _e('Site URL', 'sray-wp-cloner'); ?></label>
                <input type="url" id="connection-url" name="url" class="regular-text" required 
                       placeholder="https://example.com">
                <p class="description"><?php _e('The full URL of the remote WordPress site', 'sray-wp-cloner'); ?></p>
            </div>
            
            <div class="form-group">
                <label for="connection-api-key"><?php _e('API Key', 'sray-wp-cloner'); ?></label>
                <input type="text" id="connection-api-key" name="api_key" class="regular-text" required 
                       placeholder="swpc_...">
                <p class="description"><?php _e('The API key generated on the remote site', 'sray-wp-cloner'); ?></p>
            </div>
            
            <div class="sray-modal-footer">
                <button type="button" class="button" id="sray-test-before-save">
                    <span class="dashicons dashicons-update"></span>
                    <?php _e('Test Connection', 'sray-wp-cloner'); ?>
                </button>
                <button type="submit" class="button button-primary">
                    <span class="dashicons dashicons-saved"></span>
                    <?php _e('Save Connection', 'sray-wp-cloner'); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- Modal: Generate API Key -->
<div id="sray-api-key-modal" class="sray-modal" style="display: none;">
    <div class="sray-modal-content">
        <div class="sray-modal-header">
            <h2><?php _e('Generate API Key', 'sray-wp-cloner'); ?></h2>
            <button type="button" class="sray-modal-close">
                <span class="dashicons dashicons-no-alt"></span>
            </button>
        </div>
        
        <form id="sray-api-key-form">
            <div class="form-group">
                <label for="api-key-name"><?php _e('Key Name', 'sray-wp-cloner'); ?></label>
                <input type="text" id="api-key-name" name="name" class="regular-text" required 
                       placeholder="<?php esc_attr_e('e.g., Staging Server Access', 'sray-wp-cloner'); ?>">
                <p class="description"><?php _e('A descriptive name for this API key', 'sray-wp-cloner'); ?></p>
            </div>
            
            <div class="sray-modal-footer">
                <button type="submit" class="button button-primary">
                    <span class="dashicons dashicons-admin-network"></span>
                    <?php _e('Generate Key', 'sray-wp-cloner'); ?>
                </button>
            </div>
        </form>
        
        <div id="sray-generated-key-result" style="display: none;">
            <div class="sray-success-box">
                <h3><?php _e('API Key Generated Successfully!', 'sray-wp-cloner'); ?></h3>
                <p><?php _e('Copy this key now. For security reasons, it won\'t be shown again.', 'sray-wp-cloner'); ?></p>
                <div class="sray-key-display">
                    <code id="generated-api-key"></code>
                    <button type="button" class="button button-primary sray-copy-key">
                        <span class="dashicons dashicons-clipboard"></span>
                        <?php _e('Copy Key', 'sray-wp-cloner'); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
