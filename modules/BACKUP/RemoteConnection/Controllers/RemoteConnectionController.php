<?php

namespace SrayWpCloner\Modules\RemoteConnection\Controllers;

use SrayWpCloner\Core\Container;

/**
 * Controlador de Conexiones Remotas
 * 
 * Maneja la interfaz de administración y las acciones
 * del usuario para gestionar conexiones remotas.
 */
class RemoteConnectionController {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var array Mensajes para mostrar
     */
    private $messages = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Renderizar página principal
     */
    public function render(): void {
        // Procesar acciones POST
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
            $this->handleAction($_POST['action']);
        }
        
        // Obtener datos necesarios
        $data = $this->prepareViewData();
        
        // Incluir vista
        $this->loadView('main', $data);
    }
    
    /**
     * Preparar datos para la vista
     * 
     * @return array
     */
    private function prepareViewData(): array {
        $connectionManager = $this->container->get('remote.connection_manager');
        $authManager = $this->container->get('remote.auth');
        $monitor = $this->container->get('remote.monitor');
        
        // Obtener conexiones
        $connections = $connectionManager->getAllConnections();
        
        // Agregar información de monitoreo a cada conexión
        foreach ($connections as &$connection) {
            $connection['uptime_stats'] = $monitor->getUptimeStats($connection['id']);
            $connection['health_score'] = $connection['uptime_stats']['average_health'] ?? 0;
        }
        
        // Verificar que las tablas existan
        $this->ensureTablesExist();
        
        // Obtener API keys (temporalmente sin filtros para debug)
        try {
            $apiKeys = $authManager->listApiKeys();
        } catch (Exception $e) {
            // Si hay error, mostrar mensaje y crear tabla si no existe
            $this->messages[] = [
                'type' => 'error',
                'message' => 'Error loading API keys: ' . $e->getMessage()
            ];
            $apiKeys = [];
        }
        
        // Obtener estadísticas
        $statistics = $connectionManager->getStatistics();
        
        // Información del sitio actual
        $siteInfo = [
            'site_url' => get_site_url(),
            'site_name' => get_bloginfo('name'),
            'api_endpoint' => rest_url('sray-wp-cloner/v1'),
            'master_key' => get_option('sray_wpc_master_api_key'),
            'master_secret' => get_option('sray_wpc_master_api_secret'),
        ];
        
        // Últimas sincronizaciones
        $recentSyncs = $this->getRecentSyncs();
        
        // Monitor status
        $monitorStatus = get_option('sray_wpc_monitor_last_check', []);
        
        return [
            'connections' => $connections,
            'api_keys' => $apiKeys,
            'statistics' => $statistics,
            'site_info' => $siteInfo,
            'recent_syncs' => $recentSyncs,
            'monitor_status' => $monitorStatus,
            'messages' => $this->messages,
            'tab' => $_GET['tab'] ?? 'connections',
        ];
    }
    
    /**
     * Manejar acción POST
     * 
     * @param string $action
     */
    private function handleAction(string $action): void {
        // Verificar nonce
        if (!check_admin_referer('sray_wpc_remote')) {
            wp_die('Security check failed');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions');
        }
        
        try {
            switch ($action) {
                case 'save_connection':
                    $this->saveConnection();
                    break;
                    
                case 'delete_connection':
                    $this->deleteConnection();
                    break;
                    
                case 'test_connection':
                    $this->testConnection();
                    break;
                    
                case 'generate_api_key':
                    $this->generateApiKey();
                    break;
                    
                case 'generate_master_key':
                    $this->generateMasterKey();
                    break;
                    
                case 'revoke_api_key':
                    $this->revokeApiKey();
                    break;
                    
                case 'delete_api_key':
                    $this->deleteApiKey();
                    break;
                    
                case 'cleanup_api_keys':
                    $this->cleanupApiKeys();
                    break;
                    
                case 'save_settings':
                    $this->saveSettings();
                    break;
                    
                case 'run_sync':
                    $this->runSync();
                    break;
                    
                case 'check_connections':
                    $this->checkConnections();
                    break;
                    
                default:
                    throw new \Exception('Unknown action: ' . $action);
            }
        } catch (\Exception $e) {
            $this->messages[] = [
                'type' => 'error',
                'message' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * Guardar conexión
     */
    private function saveConnection(): void {
        $connectionManager = $this->container->get('remote.connection_manager');
        
        $data = [
            'id' => intval($_POST['connection_id'] ?? 0),
            'name' => sanitize_text_field($_POST['name']),
            'url' => esc_url_raw($_POST['url']),
            'api_key' => sanitize_text_field($_POST['api_key']),
            'description' => sanitize_textarea_field($_POST['description'] ?? ''),
            'sync_database' => isset($_POST['sync_database']),
            'sync_files' => isset($_POST['sync_files']),
            'sync_plugins' => isset($_POST['sync_plugins']),
            'sync_themes' => isset($_POST['sync_themes']),
            'sync_uploads' => isset($_POST['sync_uploads']),
            'auto_sync' => isset($_POST['auto_sync']),
            'sync_interval' => sanitize_text_field($_POST['sync_interval'] ?? 'daily'),
            'notification_email' => sanitize_email($_POST['notification_email'] ?? ''),
            'compression' => isset($_POST['compression']),
            'encryption' => isset($_POST['encryption']),
        ];
        
        $connectionId = $connectionManager->saveConnection($data);
        
        $this->messages[] = [
            'type' => 'success',
            'message' => __('Connection saved successfully', 'sray-wp-cloner'),
        ];
    }
    
    /**
     * Eliminar conexión
     */
    private function deleteConnection(): void {
        $connectionManager = $this->container->get('remote.connection_manager');
        
        $connectionId = intval($_POST['connection_id'] ?? 0);
        
        if (!$connectionId) {
            throw new \Exception('Invalid connection ID');
        }
        
        $connectionManager->deleteConnection($connectionId);
        
        $this->messages[] = [
            'type' => 'success',
            'message' => __('Connection deleted successfully', 'sray-wp-cloner'),
        ];
    }
    
    /**
     * Probar conexión
     */
    private function testConnection(): void {
        $connectionManager = $this->container->get('remote.connection_manager');
        
        $url = esc_url_raw($_POST['url'] ?? '');
        $apiKey = sanitize_text_field($_POST['api_key'] ?? '');
        
        $result = $connectionManager->testConnection($url, $apiKey);
        
        if ($result['success']) {
            $this->messages[] = [
                'type' => 'success',
                'message' => sprintf(
                    __('Connection successful! Site: %s, Latency: %dms', 'sray-wp-cloner'),
                    $result['site_info']['site_name'] ?? 'Unknown',
                    $result['latency'] ?? 0
                ),
            ];
        } else {
            // Debug más detallado
            $errorDetails = [
                'URL' => $url,
                'API Key' => substr($apiKey, 0, 10) . '...',
                'Error' => $result['error'] ?? 'Unknown error',
                'Full Result' => $result
            ];
            error_log('Connection test failed: ' . print_r($errorDetails, true));
            
            // Mostrar más detalles del error
            $errorMessage = $result['error'] ?? $result['message'] ?? 'Unknown error';
            
            $this->messages[] = [
                'type' => 'error',
                'message' => __('Connection failed: ', 'sray-wp-cloner') . $errorMessage . 
                           '<br><small>URL: ' . esc_html($url) . '<br>API Key: ' . esc_html(substr($apiKey, 0, 15)) . '...</small>',
            ];
        }
    }
    
    /**
     * Generar API key
     */
    private function generateApiKey(): void {
        $authManager = $this->container->get('remote.auth');
        
        // Process expiration date
        $expires = null;
        if (!empty($_POST['expires'])) {
            $expires = date('Y-m-d H:i:s', strtotime($_POST['expires']));
        }
        
        $apiKey = $authManager->generateApiKey([
            'name' => sanitize_text_field($_POST['key_name'] ?? 'API Key'),
            'permissions' => $_POST['permissions'] ?? ['read', 'write'],
            'expires' => $expires,
        ]);
        
        $this->messages[] = [
            'type' => 'success',
            'message' => sprintf(
                __('API key generated successfully. Key: %s, Secret: %s (Save this secret, it won\'t be shown again)', 'sray-wp-cloner'),
                $apiKey['key'],
                $apiKey['secret']
            ),
        ];
    }
    
    /**
     * Generar Master API Key
     */
    private function generateMasterKey(): void {
        $authManager = $this->container->get('remote.auth');
        
        // Verificar si ya existe una master key
        $existingKey = get_option('sray_wpc_master_api_key');
        
        if ($existingKey) {
            throw new \Exception(__('Master API Key already exists. Revoke it first if you want to generate a new one.', 'sray-wp-cloner'));
        }
        
        // Generar nueva master key
        $masterKey = $authManager->generateApiKey([
            'name' => 'Master Key',
            'permissions' => ['all'],
            'expires' => null,
        ]);
        
        // Guardar en opciones
        update_option('sray_wpc_master_api_key', $masterKey['key']);
        
        if (isset($masterKey['secret'])) {
            update_option('sray_wpc_master_api_secret', $masterKey['secret']);
        }
        
        $this->messages[] = [
            'type' => 'success',
            'message' => sprintf(
                __('Master API Key generated successfully! Key: %s (Copy this key now, you won\'t be able to see it again)', 'sray-wp-cloner'),
                $masterKey['key']
            ),
        ];
    }
    
    /**
     * Revocar API key
     */
    private function revokeApiKey(): void {
        $authManager = $this->container->get('remote.auth');
        
        $keyId = intval($_POST['key_id'] ?? 0);
        
        if (!$keyId) {
            throw new \Exception('Invalid API key ID');
        }
        
        $authManager->revokeApiKey($keyId);
        
        $this->messages[] = [
            'type' => 'success',
            'message' => __('API key revoked successfully', 'sray-wp-cloner'),
        ];
    }
    
    /**
     * Eliminar API key permanentemente
     */
    private function deleteApiKey(): void {
        $authManager = $this->container->get('remote.auth');
        
        $keyId = intval($_POST['key_id'] ?? 0);
        
        if (!$keyId) {
            throw new \Exception('Invalid API key ID');
        }
        
        $authManager->deleteApiKey($keyId);
        
        $this->messages[] = [
            'type' => 'success',
            'message' => __('API key deleted permanently', 'sray-wp-cloner'),
        ];
    }
    
    /**
     * Limpiar API keys expiradas y revocadas
     */
    private function cleanupApiKeys(): void {
        $authManager = $this->container->get('remote.auth');
        
        $deleted = $authManager->cleanupExpiredKeys();
        
        $this->messages[] = [
            'type' => 'success',
            'message' => sprintf(
                __('Cleanup completed. %d expired/revoked API keys were deleted', 'sray-wp-cloner'),
                $deleted
            ),
        ];
    }
    
    /**
     * Guardar configuración
     */
    private function saveSettings(): void {
        $settings = [
            'enable_cors' => isset($_POST['enable_cors']),
            'rate_limit' => intval($_POST['rate_limit'] ?? 60),
            'token_lifetime' => intval($_POST['token_lifetime'] ?? 3600),
            'monitor_interval' => intval($_POST['monitor_interval'] ?? 300),
            'monitor_email' => sanitize_email($_POST['monitor_email'] ?? ''),
            'chunk_size' => intval($_POST['chunk_size'] ?? 5),
            'enable_encryption' => isset($_POST['enable_encryption']),
            'enable_compression' => isset($_POST['enable_compression']),
            'auto_backup' => isset($_POST['auto_backup']),
        ];
        
        foreach ($settings as $key => $value) {
            update_option('sray_wpc_' . $key, $value);
        }
        
        $this->messages[] = [
            'type' => 'success',
            'message' => __('Settings saved successfully', 'sray-wp-cloner'),
        ];
    }
    
    /**
     * Ejecutar sincronización
     */
    private function runSync(): void {
        $synchronizer = $this->container->get('remote.synchronizer');
        
        $connectionId = intval($_POST['connection_id'] ?? 0);
        $direction = sanitize_text_field($_POST['direction'] ?? 'push');
        
        $options = [
            'sync_database' => isset($_POST['sync_database']),
            'sync_files' => isset($_POST['sync_files']),
            'sync_plugins' => isset($_POST['sync_plugins']),
            'sync_themes' => isset($_POST['sync_themes']),
            'sync_uploads' => isset($_POST['sync_uploads']),
            'backup_first' => isset($_POST['backup_first']),
            'dry_run' => isset($_POST['dry_run']),
        ];
        
        $taskId = $synchronizer->startSync($connectionId, $direction, $options);
        
        $this->messages[] = [
            'type' => 'info',
            'message' => sprintf(
                __('Synchronization started. Task ID: %s', 'sray-wp-cloner'),
                $taskId
            ),
        ];
    }
    
    /**
     * Verificar conexiones
     */
    private function checkConnections(): void {
        $monitor = $this->container->get('remote.monitor');
        
        $results = $monitor->checkAllConnections();
        
        $online = 0;
        $offline = 0;
        
        foreach ($results as $result) {
            if ($result['online']) {
                $online++;
            } else {
                $offline++;
            }
        }
        
        $this->messages[] = [
            'type' => 'info',
            'message' => sprintf(
                __('Connection check complete. Online: %d, Offline: %d', 'sray-wp-cloner'),
                $online,
                $offline
            ),
        ];
    }
    
    /**
     * Obtener sincronizaciones recientes
     * 
     * @return array
     */
    private function getRecentSyncs(): array {
        global $wpdb;
        
        $results = $wpdb->get_results("
            SELECT t.*, c.name as connection_name
            FROM {$wpdb->prefix}sray_wpc_transfers t
            LEFT JOIN {$wpdb->prefix}sray_wpc_remote_connections c ON t.connection_id = c.id
            WHERE t.type = 'sync'
            ORDER BY t.started_at DESC
            LIMIT 10
        ", ARRAY_A);
        
        foreach ($results as &$result) {
            if ($result['metadata']) {
                $result['metadata'] = json_decode($result['metadata'], true);
            }
        }
        
        return $results;
    }
    
    /**
     * Cargar vista
     * 
     * @param string $view
     * @param array $data
     */
    private function loadView(string $view, array $data = []): void {
        // Extraer variables para la vista
        extract($data);
        
        // Incluir archivo de vista
        $viewFile = dirname(__DIR__) . '/Views/' . $view . '.php';
        
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            echo '<div class="error"><p>View file not found: ' . esc_html($view) . '</p></div>';
        }
    }
    
    /**
     * AJAX: Obtener estado de sincronización
     */
    public function ajaxGetSyncStatus(): void {
        check_ajax_referer('sray_wpc_remote', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $taskId = sanitize_text_field($_POST['task_id'] ?? '');
        
        if (empty($taskId)) {
            wp_send_json_error(['message' => 'Task ID is required']);
        }
        
        $synchronizer = $this->container->get('remote.synchronizer');
        $status = $synchronizer->getSyncStatus($taskId);
        
        wp_send_json_success($status);
    }
    
    /**
     * AJAX: Cancelar sincronización
     */
    public function ajaxCancelSync(): void {
        check_ajax_referer('sray_wpc_remote', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $taskId = sanitize_text_field($_POST['task_id'] ?? '');
        
        if (empty($taskId)) {
            wp_send_json_error(['message' => 'Task ID is required']);
        }
        
        $transferService = $this->container->get('remote.transfer');
        $result = $transferService->cancelTransfer($taskId);
        
        wp_send_json_success(['cancelled' => $result]);
    }
    
    /**
     * Asegurar que las tablas necesarias existan
     */
    private function ensureTablesExist(): void {
        global $wpdb;
        
        // Verificar si la tabla de API keys existe
        $apiKeysTable = $wpdb->prefix . 'sray_wpc_api_keys';
        $tableExists = $wpdb->get_var("SHOW TABLES LIKE '$apiKeysTable'");
        
        if (!$tableExists) {
            // Crear tabla de API keys
            $charset_collate = $wpdb->get_charset_collate();
            $sql = "CREATE TABLE IF NOT EXISTS $apiKeysTable (
                id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
                name varchar(100) NOT NULL,
                api_key varchar(64) NOT NULL,
                api_secret varchar(128) NOT NULL,
                permissions text,
                last_used_at datetime DEFAULT NULL,
                expires_at datetime DEFAULT NULL,
                status varchar(20) DEFAULT 'active',
                created_at datetime NOT NULL,
                PRIMARY KEY (id),
                UNIQUE KEY api_key (api_key),
                KEY status (status)
            ) $charset_collate;";
            
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
            
            $this->messages[] = [
                'type' => 'info',
                'message' => 'API Keys database table created successfully.'
            ];
        }
    }
}
