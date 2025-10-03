<?php
/**
 * Remote Connection Controller
 * 
 * Controlador principal para el módulo de conexiones remotas.
 * Maneja las requests tanto del frontend como de la API REST.
 * 
 * @package SrayWpCloner
 * @subpackage Modules\RemoteConnection\Controllers
 */

namespace SrayWpCloner\Modules\RemoteConnection\Controllers;

use SrayWpCloner\Core\Container;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

/**
 * Controlador de Remote Connection
 */
class RemoteConnectionController {
    
    /** @var Container */
    private $container;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Renderizar vista principal
     */
    public function renderMainView(): void {
        $connManager = $this->container->get('remote.connection_manager');
        $authService = $this->container->get('remote.auth');
        $healthMonitor = $this->container->get('remote.health');
        
        // Obtener datos para la vista
        $data = [
            'connections' => $connManager->list(),
            'api_keys' => $authService->listApiKeys(['status' => 'active']),
            'stats' => $healthMonitor->getStats(),
            'site_url' => get_site_url(),
        ];
        
        // Incluir vista
        include SRAY_WPC_PLUGIN_DIR . 'modules/RemoteConnection/Views/main.php';
    }
    
    // ==================== REST API ENDPOINTS ====================
    
    /**
     * Verificar API key (endpoint público)
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function verifyApiKey(WP_REST_Request $request) {
        try {
            $apiKey = $request->get_param('api_key');
            
            if (empty($apiKey)) {
                return new WP_Error(
                    'missing_api_key',
                    __('API key is required', 'sray-wp-cloner'),
                    ['status' => 400]
                );
            }
            
            $authService = $this->container->get('remote.auth');
            $result = $authService->verifyApiKey($apiKey);
            
            if (is_wp_error($result)) {
                return $result;
            }
            
            return new WP_REST_Response([
                'success' => true,
                'data' => [
                    'valid' => true,
                    'key_id' => $result['id'],
                    'name' => $result['name'],
                    'permissions' => json_decode($result['permissions'], true),
                    'expires' => $result['expires_at']
                ]
            ], 200);
            
        } catch (\Exception $e) {
            return new WP_Error(
                'verification_error',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Obtener información del sitio
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function getSiteInfo(WP_REST_Request $request) {
        try {
            global $wp_version;
            
            $info = [
                'site_name' => get_bloginfo('name'),
                'site_url' => get_site_url(),
                'wp_version' => $wp_version,
                'plugin_version' => SRAY_WPC_VERSION,
                'php_version' => PHP_VERSION,
                'server_time' => current_time('mysql'),
                'timezone' => wp_timezone_string(),
            ];
            
            return new WP_REST_Response([
                'success' => true,
                'data' => $info
            ], 200);
            
        } catch (\Exception $e) {
            return new WP_Error(
                'info_error',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Test de conexión (API REST endpoint)
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function testConnectionApi(WP_REST_Request $request) {
        try {
            $test = $request->get_param('test');
            $timestamp = $request->get_param('timestamp');
            
            return new WP_REST_Response([
                'success' => true,
                'data' => [
                    'message' => __('Connection test successful', 'sray-wp-cloner'),
                    'test' => $test,
                    'server_time' => current_time('mysql'),
                    'request_time' => $timestamp ? date('Y-m-d H:i:s', $timestamp) : null,
                    'latency_ms' => $timestamp ? round((time() - $timestamp) * 1000) : null
                ]
            ], 200);
            
        } catch (\Exception $e) {
            return new WP_Error(
                'test_error',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Ejecutar sincronización
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function executeSync(WP_REST_Request $request) {
        try {
            $type = $request->get_param('type'); // 'database' o 'files'
            $direction = $request->get_param('direction'); // 'push' o 'pull'
            $options = $request->get_param('options') ?? [];
            
            $syncService = $this->container->get('remote.sync');
            
            // Ejecutar según tipo
            if ($type === 'database') {
                if ($direction === 'push') {
                    $result = $syncService->pushDatabase(0, $options); // 0 porque viene de remote
                } else {
                    $result = $syncService->pullDatabase(0, $options);
                }
            } elseif ($type === 'files') {
                if ($direction === 'push') {
                    $result = $syncService->pushFiles(0, $options);
                } else {
                    $result = $syncService->pullFiles(0, $options);
                }
            } else {
                throw new \Exception('Invalid sync type');
            }
            
            if (is_wp_error($result)) {
                return $result;
            }
            
            return new WP_REST_Response([
                'success' => true,
                'data' => $result
            ], 200);
            
        } catch (\Exception $e) {
            return new WP_Error(
                'sync_error',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Verificar autenticación de API
     * 
     * @param WP_REST_Request $request
     * @return bool
     */
    public function checkApiAuth(WP_REST_Request $request): bool {
        // La autenticación ya se maneja en el hook determine_current_user
        // Aquí solo verificamos que el usuario tenga permisos
        return current_user_can('manage_options');
    }
    
    // ==================== AJAX HANDLERS ====================
    
    /**
     * AJAX: Obtener datos de conexión
     */
    public function ajaxGetConnection(): void {
        try {
            $connectionId = intval($_POST['connection_id'] ?? 0);
            
            if (!$connectionId) {
                wp_send_json_error(['message' => __('Connection ID is required', 'sray-wp-cloner')]);
            }
            
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true); // true = decrypt API key
            
            if (!$connection) {
                wp_send_json_error(['message' => __('Connection not found', 'sray-wp-cloner')]);
            }
            
            wp_send_json_success([
                'id' => $connection['id'],
                'name' => $connection['name'],
                'url' => $connection['url'],
                'api_key' => $connection['api_key_decrypted'] ?? '',
                'status' => $connection['status']
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Test de conexión
     */
    public function ajaxTestConnection(): void {
        try {
            // Caso 1: Test de conexión existente (con connection_id)
            $connectionId = intval($_POST['connection_id'] ?? 0);
            
            if ($connectionId > 0) {
                // Obtener datos de la conexión desde la BD
                $connManager = $this->container->get('remote.connection_manager');
                $result = $connManager->testConnection($connectionId);
                
                if ($result['success']) {
                    wp_send_json_success($result);
                } else {
                    wp_send_json_error($result);
                }
                return;
            }
            
            // Caso 2: Test con URL y API key directos (test antes de guardar)
            $url = sanitize_text_field($_POST['url'] ?? '');
            $apiKey = sanitize_text_field($_POST['api_key'] ?? '');
            
            if (empty($url) || empty($apiKey)) {
                wp_send_json_error(['message' => __('URL and API key are required', 'sray-wp-cloner')]);
            }
            
            $apiClient = $this->container->get('remote.api_client');
            $result = $apiClient->testConnection($url, $apiKey);
            
            if ($result['success']) {
                wp_send_json_success($result);
            } else {
                wp_send_json_error($result);
            }
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Guardar conexión
     */
    public function ajaxSaveConnection(): void {
        try {
            $data = [
                'name' => sanitize_text_field($_POST['name'] ?? ''),
                'url' => esc_url_raw($_POST['url'] ?? ''),
                'api_key' => sanitize_text_field($_POST['api_key'] ?? ''),
            ];
            
            $connManager = $this->container->get('remote.connection_manager');
            
            // Actualizar o crear
            if (!empty($_POST['connection_id'])) {
                $result = $connManager->update(intval($_POST['connection_id']), $data);
            } else {
                $result = $connManager->create($data);
            }
            
            if (is_wp_error($result)) {
                wp_send_json_error(['message' => $result->get_error_message()]);
            }
            
            wp_send_json_success([
                'message' => __('Connection saved successfully', 'sray-wp-cloner'),
                'connection' => $result
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Eliminar conexión
     */
    public function ajaxDeleteConnection(): void {
        try {
            $connectionId = intval($_POST['connection_id'] ?? 0);
            
            if (!$connectionId) {
                wp_send_json_error(['message' => __('Connection ID is required', 'sray-wp-cloner')]);
            }
            
            $connManager = $this->container->get('remote.connection_manager');
            $result = $connManager->delete($connectionId);
            
            if (is_wp_error($result)) {
                wp_send_json_error(['message' => $result->get_error_message()]);
            }
            
            wp_send_json_success([
                'message' => __('Connection deleted successfully', 'sray-wp-cloner')
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Sincronizar sitio remoto
     */
    public function ajaxSyncRemoteSite(): void {
        try {
            $connectionId = intval($_POST['connection_id'] ?? 0);
            $type = sanitize_text_field($_POST['sync_type'] ?? 'database');
            $direction = sanitize_text_field($_POST['direction'] ?? 'pull');
            
            if (!$connectionId) {
                wp_send_json_error(['message' => __('Connection ID is required', 'sray-wp-cloner')]);
            }
            
            $syncService = $this->container->get('remote.sync');
            
            // Ejecutar sincronización
            if ($type === 'all') {
                $result = $syncService->syncAll($connectionId, $direction);
            } elseif ($type === 'database') {
                $result = $direction === 'push' 
                    ? $syncService->pushDatabase($connectionId)
                    : $syncService->pullDatabase($connectionId);
            } elseif ($type === 'files') {
                $result = $direction === 'push'
                    ? $syncService->pushFiles($connectionId)
                    : $syncService->pullFiles($connectionId);
            } else {
                wp_send_json_error(['message' => __('Invalid sync type', 'sray-wp-cloner')]);
            }
            
            if (is_wp_error($result)) {
                wp_send_json_error(['message' => $result->get_error_message()]);
            }
            
            wp_send_json_success($result);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Generar API key
     */
    public function ajaxGenerateApiKey(): void {
        try {
            $name = sanitize_text_field($_POST['name'] ?? '');
            
            if (empty($name)) {
                wp_send_json_error(['message' => __('Name is required', 'sray-wp-cloner')]);
            }
            
            $authService = $this->container->get('remote.auth');
            $result = $authService->generateApiKey(['name' => $name]);
            
            if (is_wp_error($result)) {
                wp_send_json_error(['message' => $result->get_error_message()]);
            }
            
            wp_send_json_success($result);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Revocar API key
     */
    public function ajaxRevokeApiKey(): void {
        try {
            $keyId = intval($_POST['key_id'] ?? 0);
            
            if (!$keyId) {
                wp_send_json_error(['message' => __('Key ID is required', 'sray-wp-cloner')]);
            }
            
            $authService = $this->container->get('remote.auth');
            $result = $authService->revokeApiKey($keyId);
            
            if (is_wp_error($result)) {
                wp_send_json_error(['message' => $result->get_error_message()]);
            }
            
            wp_send_json_success(['message' => __('API key revoked successfully', 'sray-wp-cloner')]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
}
