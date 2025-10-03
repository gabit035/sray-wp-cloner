<?php
/**
 * Vista Principal de Remote Connection
 * 
 * @var array $connections Lista de conexiones remotas
 * @var array $api_keys Lista de API keys activas
 * @var array $statistics Estadísticas generales
 * @var array $site_info Información del sitio actual
 * @var array $recent_syncs Sincronizaciones recientes
 * @var array $monitor_status Estado del monitor
 * @var array $messages Mensajes para mostrar
 * @var string $tab Pestaña activa actual
 */

// Prevenir acceso directo
if (!defined('ABSPATH')) {
    exit;
}
?>

<div class="wrap sray-wpc-remote-wrap">
    <h1>
        <?php _e('Remote Connections', 'sray-wp-cloner'); ?>
        <button type="button" class="page-title-action" id="sray-add-connection">
            <?php _e('Add New', 'sray-wp-cloner'); ?>
        </button>
        <button type="button" class="page-title-action" id="sray-check-connections">
            <?php _e('Check All', 'sray-wp-cloner'); ?>
        </button>
    </h1>

    <?php
    // Mostrar mensajes
    if (!empty($messages)) {
        foreach ($messages as $message) {
            printf(
                '<div class="notice notice-%s is-dismissible"><p>%s</p></div>',
                esc_attr($message['type']),
                esc_html($message['message'])
            );
        }
    }
    ?>

    <!-- Pestañas de navegación -->
    <nav class="nav-tab-wrapper wp-clearfix" aria-label="Secondary menu">
        <a href="?page=sray-wpc-remote&tab=connections" 
           class="nav-tab <?php echo $tab === 'connections' ? 'nav-tab-active' : ''; ?>">
            <?php _e('Connections', 'sray-wp-cloner'); ?>
            <span class="count">(<?php echo count($connections); ?>)</span>
        </a>
        <a href="?page=sray-wpc-remote&tab=api-keys" 
           class="nav-tab <?php echo $tab === 'api-keys' ? 'nav-tab-active' : ''; ?>">
            <?php _e('API Keys', 'sray-wp-cloner'); ?>
            <span class="count">(<?php echo count($api_keys); ?>)</span>
        </a>
        <a href="?page=sray-wpc-remote&tab=monitor" 
           class="nav-tab <?php echo $tab === 'monitor' ? 'nav-tab-active' : ''; ?>">
            <?php _e('Monitor', 'sray-wp-cloner'); ?>
        </a>
        <a href="?page=sray-wpc-remote&tab=history" 
           class="nav-tab <?php echo $tab === 'history' ? 'nav-tab-active' : ''; ?>">
            <?php _e('History', 'sray-wp-cloner'); ?>
        </a>
        <a href="?page=sray-wpc-remote&tab=settings" 
           class="nav-tab <?php echo $tab === 'settings' ? 'nav-tab-active' : ''; ?>">
            <?php _e('Settings', 'sray-wp-cloner'); ?>
        </a>
    </nav>

    <div class="sray-tab-content">
        <?php
        switch ($tab) {
            case 'connections':
                include __DIR__ . '/tabs/connections.php';
                break;
                
            case 'api-keys':
                include __DIR__ . '/tabs/api-keys.php';
                break;
                
            case 'monitor':
                include __DIR__ . '/tabs/monitor.php';
                break;
                
            case 'history':
                include __DIR__ . '/tabs/history.php';
                break;
                
            case 'settings':
                include __DIR__ . '/tabs/settings.php';
                break;
                
            default:
                include __DIR__ . '/tabs/connections.php';
        }
        ?>
    </div>
</div>

<!-- Modal: Añadir/Editar Conexión -->
<div id="sray-connection-modal" class="sray-modal" style="display:none;">
    <div class="sray-modal-content">
        <div class="sray-modal-header">
            <h2 id="sray-modal-title"><?php _e('Add New Connection', 'sray-wp-cloner'); ?></h2>
            <button type="button" class="sray-modal-close">&times;</button>
        </div>
        
        <form method="post" id="sray-connection-form">
            <?php wp_nonce_field('sray_wpc_remote'); ?>
            <input type="hidden" name="action" value="save_connection">
            <input type="hidden" name="connection_id" id="connection-id" value="0">
            
            <div class="sray-modal-body">
                <!-- Información básica -->
                <div class="sray-form-section">
                    <h3><?php _e('Basic Information', 'sray-wp-cloner'); ?></h3>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row">
                                <label for="connection-name">
                                    <?php _e('Connection Name', 'sray-wp-cloner'); ?>
                                    <span class="required">*</span>
                                </label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="connection-name" 
                                       name="name" 
                                       class="regular-text" 
                                       required>
                                <p class="description">
                                    <?php _e('A friendly name for this connection', 'sray-wp-cloner'); ?>
                                </p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="connection-url">
                                    <?php _e('Site URL', 'sray-wp-cloner'); ?>
                                    <span class="required">*</span>
                                </label>
                            </th>
                            <td>
                                <input type="url" 
                                       id="connection-url" 
                                       name="url" 
                                       class="regular-text" 
                                       placeholder="https://example.com" 
                                       required>
                                <p class="description">
                                    <?php _e('Full URL of the remote WordPress site', 'sray-wp-cloner'); ?>
                                </p>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="connection-api-key">
                                    <?php _e('API Key', 'sray-wp-cloner'); ?>
                                    <span class="required">*</span>
                                </label>
                            </th>
                            <td>
                                <input type="text" 
                                       id="connection-api-key" 
                                       name="api_key" 
                                       class="regular-text" 
                                       required>
                                <p class="description">
                                    <?php _e('API key from the remote site', 'sray-wp-cloner'); ?>
                                </p>
                                <button type="button" 
                                        class="button button-secondary" 
                                        id="test-connection-btn">
                                    <?php _e('Test Connection', 'sray-wp-cloner'); ?>
                                </button>
                                <span id="test-connection-result"></span>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="connection-description">
                                    <?php _e('Description', 'sray-wp-cloner'); ?>
                                </label>
                            </th>
                            <td>
                                <textarea id="connection-description" 
                                          name="description" 
                                          class="large-text" 
                                          rows="3"></textarea>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Opciones de sincronización -->
                <div class="sray-form-section">
                    <h3><?php _e('Sync Options', 'sray-wp-cloner'); ?></h3>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php _e('What to Sync', 'sray-wp-cloner'); ?></th>
                            <td>
                                <fieldset>
                                    <label>
                                        <input type="checkbox" name="sync_database" value="1" checked>
                                        <?php _e('Database', 'sray-wp-cloner'); ?>
                                    </label><br>
                                    <label>
                                        <input type="checkbox" name="sync_files" value="1" checked>
                                        <?php _e('Files', 'sray-wp-cloner'); ?>
                                    </label><br>
                                    <label>
                                        <input type="checkbox" name="sync_plugins" value="1">
                                        <?php _e('Plugins', 'sray-wp-cloner'); ?>
                                    </label><br>
                                    <label>
                                        <input type="checkbox" name="sync_themes" value="1">
                                        <?php _e('Themes', 'sray-wp-cloner'); ?>
                                    </label><br>
                                    <label>
                                        <input type="checkbox" name="sync_uploads" value="1" checked>
                                        <?php _e('Uploads', 'sray-wp-cloner'); ?>
                                    </label>
                                </fieldset>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label>
                                    <?php _e('Auto Sync', 'sray-wp-cloner'); ?>
                                </label>
                            </th>
                            <td>
                                <label>
                                    <input type="checkbox" name="auto_sync" value="1" id="auto-sync-toggle">
                                    <?php _e('Enable automatic synchronization', 'sray-wp-cloner'); ?>
                                </label>
                            </td>
                        </tr>
                        
                        <tr id="sync-interval-row" style="display:none;">
                            <th scope="row">
                                <label for="sync-interval">
                                    <?php _e('Sync Interval', 'sray-wp-cloner'); ?>
                                </label>
                            </th>
                            <td>
                                <select name="sync_interval" id="sync-interval">
                                    <option value="hourly"><?php _e('Hourly', 'sray-wp-cloner'); ?></option>
                                    <option value="twicedaily"><?php _e('Twice Daily', 'sray-wp-cloner'); ?></option>
                                    <option value="daily" selected><?php _e('Daily', 'sray-wp-cloner'); ?></option>
                                    <option value="weekly"><?php _e('Weekly', 'sray-wp-cloner'); ?></option>
                                </select>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row">
                                <label for="notification-email">
                                    <?php _e('Notification Email', 'sray-wp-cloner'); ?>
                                </label>
                            </th>
                            <td>
                                <input type="email" 
                                       id="notification-email" 
                                       name="notification_email" 
                                       class="regular-text" 
                                       value="<?php echo esc_attr(get_option('admin_email')); ?>">
                                <p class="description">
                                    <?php _e('Email to receive sync notifications', 'sray-wp-cloner'); ?>
                                </p>
                            </td>
                        </tr>
                    </table>
                </div>
                
                <!-- Opciones avanzadas -->
                <div class="sray-form-section">
                    <h3><?php _e('Advanced Options', 'sray-wp-cloner'); ?></h3>
                    
                    <table class="form-table">
                        <tr>
                            <th scope="row"><?php _e('Compression', 'sray-wp-cloner'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="compression" value="1" checked>
                                    <?php _e('Enable compression for data transfer', 'sray-wp-cloner'); ?>
                                </label>
                            </td>
                        </tr>
                        
                        <tr>
                            <th scope="row"><?php _e('Encryption', 'sray-wp-cloner'); ?></th>
                            <td>
                                <label>
                                    <input type="checkbox" name="encryption" value="1" checked>
                                    <?php _e('Enable encryption for sensitive data', 'sray-wp-cloner'); ?>
                                </label>
                            </td>
                        </tr>
                    </table>
                </div>
            </div>
            
            <div class="sray-modal-footer">
                <button type="submit" class="button button-primary">
                    <?php _e('Save Connection', 'sray-wp-cloner'); ?>
                </button>
                <button type="button" class="button sray-modal-close">
                    <?php _e('Cancel', 'sray-wp-cloner'); ?>
                </button>
            </div>
        </form>
    </div>
</div>

<style>
/* Estilos para el módulo Remote Connection */
.sray-wpc-remote-wrap {
    margin: 20px 20px 20px 0;
}

.nav-tab-wrapper {
    margin: 20px 0;
}

.nav-tab .count {
    font-size: 0.9em;
    color: #666;
}

.sray-tab-content {
    background: #fff;
    padding: 20px;
    border: 1px solid #ccd0d4;
    border-top: none;
    box-shadow: 0 1px 1px rgba(0,0,0,.04);
}

/* Modal */
.sray-modal {
    display: none;
    position: fixed;
    z-index: 100000;
    left: 0;
    top: 0;
    width: 100%;
    height: 100%;
    overflow: auto;
    background-color: rgba(0,0,0,0.5);
}

.sray-modal-content {
    position: relative;
    background-color: #fff;
    margin: 50px auto;
    padding: 0;
    border: 1px solid #888;
    width: 90%;
    max-width: 800px;
    box-shadow: 0 5px 15px rgba(0,0,0,0.3);
    max-height: calc(100vh - 100px);
    display: flex;
    flex-direction: column;
}

.sray-modal-header {
    padding: 20px;
    border-bottom: 1px solid #ddd;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.sray-modal-header h2 {
    margin: 0;
}

.sray-modal-close {
    color: #aaa;
    font-size: 28px;
    font-weight: bold;
    border: none;
    background: none;
    cursor: pointer;
    padding: 0;
    width: 30px;
    height: 30px;
    line-height: 1;
}

.sray-modal-close:hover,
.sray-modal-close:focus {
    color: #000;
}

.sray-modal-body {
    padding: 20px;
    overflow-y: auto;
    flex: 1;
}

.sray-modal-footer {
    padding: 20px;
    border-top: 1px solid #ddd;
    text-align: right;
}

.sray-form-section {
    margin-bottom: 30px;
}

.sray-form-section h3 {
    margin-top: 0;
    padding-bottom: 10px;
    border-bottom: 1px solid #ddd;
}

.required {
    color: #d63638;
}

/* Estilos responsivos */
@media screen and (max-width: 782px) {
    .sray-modal-content {
        width: 95%;
        margin: 20px auto;
        max-height: calc(100vh - 40px);
    }
    
    .form-table th,
    .form-table td {
        display: block;
        width: 100%;
    }
    
    .form-table th {
        padding-bottom: 0;
    }
}
</style>

<script>
jQuery(document).ready(function($) {
    'use strict';
    
    // Abrir modal de nueva conexión
    $('#sray-add-connection').on('click', function() {
        $('#sray-modal-title').text('<?php _e('Add New Connection', 'sray-wp-cloner'); ?>');
        $('#sray-connection-form')[0].reset();
        $('#connection-id').val('0');
        $('#sray-connection-modal').fadeIn();
    });
    
    // Cerrar modal
    $('.sray-modal-close').on('click', function() {
        $('#sray-connection-modal').fadeOut();
    });
    
    // Cerrar modal al hacer clic fuera
    $(window).on('click', function(e) {
        if ($(e.target).is('.sray-modal')) {
            $('.sray-modal').fadeOut();
        }
    });
    
    // Toggle auto sync interval
    $('#auto-sync-toggle').on('change', function() {
        if ($(this).is(':checked')) {
            $('#sync-interval-row').show();
        } else {
            $('#sync-interval-row').hide();
        }
    });
    
    // Test connection
    $('#test-connection-btn').on('click', function() {
        const $btn = $(this);
        const $result = $('#test-connection-result');
        const url = $('#connection-url').val();
        const apiKey = $('#connection-api-key').val();
        
        if (!url || !apiKey) {
            $result.html('<span style="color:#d63638;">⚠ <?php _e('URL and API Key are required', 'sray-wp-cloner'); ?></span>');
            return;
        }
        
        $btn.prop('disabled', true).text('<?php _e('Testing...', 'sray-wp-cloner'); ?>');
        $result.html('<span style="color:#666;">⏳ <?php _e('Testing connection...', 'sray-wp-cloner'); ?></span>');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_test_connection',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>',
                url: url,
                api_key: apiKey
            },
            success: function(response) {
                if (response.success) {
                    $result.html('<span style="color:#46b450;">✓ <?php _e('Connection successful!', 'sray-wp-cloner'); ?></span>');
                } else {
                    $result.html('<span style="color:#d63638;">✗ ' + response.data.message + '</span>');
                }
            },
            error: function() {
                $result.html('<span style="color:#d63638;">✗ <?php _e('Connection failed', 'sray-wp-cloner'); ?></span>');
            },
            complete: function() {
                $btn.prop('disabled', false).text('<?php _e('Test Connection', 'sray-wp-cloner'); ?>');
            }
        });
    });
    
    // Check all connections
    $('#sray-check-connections').on('click', function() {
        const $btn = $(this);
        $btn.prop('disabled', true).text('<?php _e('Checking...', 'sray-wp-cloner'); ?>');
        
        $.ajax({
            url: ajaxurl,
            type: 'POST',
            data: {
                action: 'sray_check_all_connections',
                nonce: '<?php echo wp_create_nonce('sray_wpc_remote'); ?>'
            },
            success: function(response) {
                if (response.success) {
                    location.reload();
                } else {
                    alert(response.data.message);
                }
            },
            error: function() {
                alert('<?php _e('Error checking connections', 'sray-wp-cloner'); ?>');
            },
            complete: function() {
                $btn.prop('disabled', false).text('<?php _e('Check All', 'sray-wp-cloner'); ?>');
            }
        });
    });
});
</script>
