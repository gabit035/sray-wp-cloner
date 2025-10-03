<?php

namespace SrayWpCloner\Modules\RemoteConnection;

use SrayWpCloner\Core\BaseModule;
use SrayWpCloner\Core\Container;

/**
 * Módulo de Conexión Remota
 * 
 * Gestiona las conexiones seguras entre instalaciones de WordPress
 * para sincronización bidireccional de datos y archivos.
 */
class RemoteConnectionModule extends BaseModule {
    
    /**
     * Flag para controlar la inicialización
     * @var bool
     */
    private $isInitialized = false;
    
    /**
     * Registered hook references for cleanup
     * @var array
     */
    private $registeredHooks = [];
    
    /**
     * AJAX action nonce name
     * @var string
     */
    private $ajaxNonceName = 'sray_wpc_nonce';
    
    /**
     * AJAX action nonce value
     * @var string
     */
    private $ajaxNonceValue = '';
    
    /**
     * Nombre del módulo
     * 
     * @return string
     */
    public function getName(): string {
        return 'remote_connection';
    }
    
    /**
     * Obtener información del módulo
     * 
     * @return array
     */
    public function getInfo(): array {
        return [
            'name' => __('Remote Connection', 'sray-wp-cloner'),
            'description' => __('Secure bidirectional connection between WordPress sites for remote synchronization', 'sray-wp-cloner'),
            'version' => '1.0.0',
            'author' => 'SRAY',
            'icon' => 'dashicons-networking',
            'category' => 'connection',
            'features' => [
                'secure_auth' => __('Secure authentication with API keys and tokens', 'sray-wp-cloner'),
                'bidirectional' => __('Push and pull data between sites', 'sray-wp-cloner'),
                'real_time' => __('Real-time sync status monitoring', 'sray-wp-cloner'),
                'scheduled' => __('Scheduled automatic synchronization', 'sray-wp-cloner'),
                'compression' => __('Compressed data transfer', 'sray-wp-cloner'),
                'encryption' => __('End-to-end encryption for sensitive data', 'sray-wp-cloner'),
                'resume' => __('Resume interrupted transfers', 'sray-wp-cloner'),
                'monitoring' => __('Connection health monitoring', 'sray-wp-cloner'),
            ],
        ];
    }
    
    /**
     * Registrar servicios del módulo
     */
    public function register(): void {
        $container = $this->container;
        
        // Gestor de conexiones
        $container->singleton('remote.connection_manager', function($c) {
            return new Services\ConnectionManager($c);
        });
        
        // Cliente de API remota
        $container->singleton('remote.api_client', function($c) {
            return new Services\RemoteApiClient($c);
        });
        
        // Servidor de API
        $container->singleton('remote.api_server', function($c) {
            return new Services\RemoteApiServer($c);
        });
        
        // Sistema de autenticación
        $container->singleton('remote.auth', function($c) {
            return new Services\RemoteAuthManager($c);
        });
        
        // Transferencia de datos
        $container->singleton('remote.transfer', function($c) {
            return new Services\DataTransferService($c);
        });
        
        // Sincronizador remoto
        $container->singleton('remote.synchronizer', function($c) {
            return new Services\RemoteSynchronizer($c);
        });
        
        // Monitor de conexiones
        $container->singleton('remote.monitor', function($c) {
            return new Services\ConnectionMonitor($c);
        });
        
        // Encriptación
        $container->singleton('remote.encryption', function($c) {
            return new Services\EncryptionService($c);
        });
        
        // Controlador principal
        $container->singleton('remote.controller', function($c) {
            return new Controllers\RemoteConnectionController($c);
        });
    }
    
    /**
     * Inicializar el módulo
     */
    public function boot(): void {
        // Evitar múltiples inicializaciones
        if ($this->isInitialized) {
            error_log('RemoteConnectionModule::boot() - Module already initialized, skipping');
            return;
        }
        
        error_log('RemoteConnectionModule::boot() - Module initializing');
        
        try {
            // Generate nonce for AJAX requests
            $this->ajaxNonceValue = wp_create_nonce($this->ajaxNonceName);
            
            // Registrar hooks
            $this->registerHooks();
            
            // Registrar rutas API
            error_log('RemoteConnectionModule::boot() - About to register API routes');
            $this->registerApiRoutes();
            
            // Inicializar sistema de autenticación
            $this->initializeAuth();
            
            // Marcar como inicializado solo si todo salió bien
            $this->isInitialized = true;
            
            error_log('RemoteConnectionModule::boot() - Module initialization complete');
        } catch (\Exception $e) {
            error_log('RemoteConnectionModule::boot() - Error during initialization: ' . $e->getMessage());
            $this->handleError($e);
            throw $e;
        }
    }
    
    /**
     * Inicializar el módulo (método legacy para compatibilidad)
     */
    public function init(): void {
        // Este método se mantiene por compatibilidad
        // pero ahora el flujo usa register() y boot()
    }
    
    /**
     * Activar el módulo
     */
    public function activate(): void {
        // Crear tablas necesarias
        $this->createTables();
        
        // Generar claves de API iniciales
        $this->generateApiKeys();
        
        // Crear directorios necesarios
        $this->createDirectories();
        
        // Establecer capacidades
        $this->setupCapabilities();
        
        // Programar tareas de monitoreo
        $this->scheduleMonitoring();
        
        // Log de activación
        $this->log('RemoteConnection module activated', 'info');
    }
    
    /**
     * Desactivar el módulo
     */
    public function deactivate(): void {
        try {
            // Remove all registered hooks
            $this->removeHooks();
            
            // Clear scheduled tasks
            wp_clear_scheduled_hook('sray_wpc_check_remote_connections');
            wp_clear_scheduled_hook('sray_wpc_sync_remote');
            
            // Close active connections
            $this->closeActiveConnections();
            
            // Log deactivation
            $this->log('RemoteConnection module deactivated', 'info');
            
        } catch (\Exception $e) {
            error_log('RemoteConnectionModule::deactivate() - Error during deactivation: ' . $e->getMessage());
            $this->handleError($e);
            throw $e;
        }
    }
    

    
    /**
     * Registrar hooks de WordPress
     */
    private function registerHooks(): void {
        try {
            // Store hook references for cleanup
            $this->registerHook('admin_menu', [$this, 'addAdminMenu'], 30);
            $this->registerHook('admin_enqueue_scripts', [$this, 'enqueueAssets']);
            
            // Register AJAX handlers with nonce verification
            $this->registerAjaxHandler('sray_wpc_test_connection', 'ajaxTestConnection');
            $this->registerAjaxHandler('sray_wpc_save_connection', 'ajaxSaveConnection');
            $this->registerAjaxHandler('sray_wpc_delete_connection', 'ajaxDeleteConnection');
            $this->registerAjaxHandler('sray_wpc_sync_remote', 'ajaxSyncRemote');
            $this->registerAjaxHandler('sray_wpc_get_sync_status', 'ajaxGetSyncStatus');
            $this->registerAjaxHandler('sray_wpc_generate_api_key', 'ajaxGenerateApiKey');
            
            // Cron hooks
            $this->registerHook('sray_wpc_check_remote_connections', [$this, 'checkConnections']);
            $this->registerHook('sray_wpc_sync_remote', [$this, 'executeScheduledSync']);
            
            // Webhook receiver (both for logged-in and non-logged-in users)
            $this->registerHook('wp_ajax_nopriv_sray_wpc_webhook', [$this, 'handleWebhook']);
            $this->registerHook('wp_ajax_sray_wpc_webhook', [$this, 'handleWebhook']);
            
            // Add nonce to admin scripts
            $this->registerHook('admin_footer', [$this, 'addNonceToScripts']);
            
        } catch (\Exception $e) {
            error_log('RemoteConnectionModule::registerHooks() - Error: ' . $e->getMessage());
            throw $e;
        }
    }
    
    /**
     * Register a hook and store the reference for cleanup
     * 
     * @param string $hook Hook name
     * @param callable $callback Callback function
     * @param int $priority Hook priority
     * @param int $acceptedArgs Number of accepted arguments
     * @return bool True if hook was added, false otherwise
     */
    private function registerHook(string $hook, $callback, int $priority = 10, int $acceptedArgs = 1): bool {
        $result = add_action($hook, $callback, $priority, $acceptedArgs);
        if ($result) {
            $this->registeredHooks[] = [
                'hook' => $hook,
                'callback' => $callback,
                'priority' => $priority
            ];
            error_log(sprintf('Registered hook: %s (priority: %d)', $hook, $priority));
        }
        return (bool)$result;
    }
    
    /**
     * Register an AJAX handler with nonce verification
     * 
     * @param string $action AJAX action name (without wp_ajax_ prefix)
     * @param string $method Method name to handle the AJAX request
     * @param bool $public Whether to register for non-logged-in users
     */
    private function registerAjaxHandler(string $action, string $method, bool $public = false): void {
        $handler = function() use ($method) {
            try {
                // Verify nonce for all AJAX requests except webhooks
                if (strpos(current_action(), 'webhook') === false) {
                    check_ajax_referer($this->ajaxNonceName, 'nonce');
                }
                
                if (method_exists($this, $method)) {
                    call_user_func([$this, $method]);
                } else {
                    throw new \RuntimeException("Method {$method} does not exist");
                }
            } catch (\Exception $e) {
                $this->ajaxError($e->getMessage(), 400);
            }
            wp_die();
        };
        
        // Register for logged-in users
        $this->registerHook('wp_ajax_' . $action, $handler);
        
        // Register for non-logged-in users if needed
        if ($public) {
            $this->registerHook('wp_ajax_nopriv_' . $action, $handler);
        }
    }
    
    /**
     * Add nonce to admin scripts
     */
    public function addNonceToScripts(): void {
        ?>
        <script type="text/javascript">
            if (typeof srayWpCloner === 'undefined') {
                var srayWpCloner = {};
            }
            srayWpCloner.ajax = {
                url: '<?php echo admin_url('admin-ajax.php'); ?>',
                nonce: '<?php echo esc_js($this->ajaxNonceValue); ?>',
                actionPrefix: 'sray_wpc_'
            };
        </script>
        <?php
    }
    
    /**
     * Remove all registered hooks
     */
    private function removeHooks(): void {
        foreach ($this->registeredHooks as $hook) {
            remove_action(
                $hook['hook'],
                $hook['callback'],
                $hook['priority']
            );
            error_log(sprintf('Removed hook: %s', $hook['hook']));
        }
        $this->registeredHooks = [];
    }
    
    /**
     * Send JSON error response
     * 
     * @param string $message Error message
     * @param int $status HTTP status code
     */
    protected function ajaxError(string $message, int $status = 400): void {
        wp_send_json_error([
            'success' => false,
            'message' => $message
        ], $status);
    }
    
    /**
     * Handle errors consistently
     * 
     * @param \Exception $e Exception to handle
     */
    protected function handleError(\Exception $e): void {
        error_log(sprintf(
            'RemoteConnectionModule Error: %s in %s:%d',
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        ));
        
        // Log stack trace for debugging
        error_log('Stack trace: ' . $e->getTraceAsString());
        
        // Send error to admin email if in production
        if (defined('WP_DEBUG') && WP_DEBUG === true) {
            // In development, maybe show the error
            if (defined('WP_DEBUG_DISPLAY') && WP_DEBUG_DISPLAY) {
                wp_die(sprintf(
                    '<h1>Error in RemoteConnectionModule</h1><p>%s</p><pre>%s</pre>',
                    esc_html($e->getMessage()),
                    esc_html($e->getTraceAsString())
                ));
            }
        }
    }
    
    /**
     * Registrar rutas de la API REST
     */
    protected function registerApiRoutes(): void {
        // Verificar si rest_api_init ya se ejecutó
        if (did_action('rest_api_init')) {
            error_log('RemoteConnectionModule - rest_api_init already ran, registering routes immediately');
            $this->doRegisterRoutes();
        } else {
            error_log('RemoteConnectionModule - Waiting for rest_api_init');
            add_action('rest_api_init', [$this, 'doRegisterRoutes']);
        }
    }
    
    public function doRegisterRoutes(): void {
        $namespace = 'sray-wp-cloner/v1';
        
        error_log('RemoteConnectionModule - Registering REST API routes for: ' . $namespace);
            
            // Autenticación
            $moduleInstance = $this;
            $registered = register_rest_route($namespace, '/auth/verify', [
                'methods' => 'POST',
                'callback' => function($request) use ($moduleInstance) {
                    error_log('CALLBACK EXECUTED FOR /auth/verify');
                    return $moduleInstance->apiVerifyAuth($request);
                },
                'permission_callback' => '__return_true',
            ]);
            
            error_log('RemoteConnectionModule - /auth/verify route registered: ' . ($registered ? 'SUCCESS' : 'FAILED'));
            
            // Debug: Verificar todas las rutas registradas
            global $wp_rest_server;
            if ($wp_rest_server) {
                $routes = $wp_rest_server->get_routes();
                error_log('RemoteConnectionModule - Available routes: ' . print_r(array_keys($routes), true));
                
                if (isset($routes['/sray-wp-cloner/v1/auth/verify'])) {
                    error_log('RemoteConnectionModule - /auth/verify route found in server routes!');
                } else {
                    error_log('RemoteConnectionModule - /auth/verify route NOT found in server routes!');
                }
            }
            
            register_rest_route($namespace, '/auth/exchange', [
                'methods' => 'POST',
                'callback' => [$this, 'apiExchangeToken'],
                'permission_callback' => '__return_true',
            ]);
            
            // Información del sitio
            register_rest_route($namespace, '/site/info', [
                'methods' => 'GET',
                'callback' => [$this, 'apiGetSiteInfo'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            register_rest_route($namespace, '/site/capabilities', [
                'methods' => 'GET',
                'callback' => [$this, 'apiGetCapabilities'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            // Transferencia de datos
            register_rest_route($namespace, '/transfer/database', [
                'methods' => 'POST',
                'callback' => [$this, 'apiTransferDatabase'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            register_rest_route($namespace, '/transfer/files', [
                'methods' => 'POST',
                'callback' => [$this, 'apiTransferFiles'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            register_rest_route($namespace, '/transfer/chunk', [
                'methods' => 'POST',
                'callback' => [$this, 'apiReceiveChunk'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            // Sincronización
            register_rest_route($namespace, '/sync/start', [
                'methods' => 'POST',
                'callback' => [$this, 'apiStartSync'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            register_rest_route($namespace, '/sync/status/(?P<task_id>[a-zA-Z0-9_-]+)', [
                'methods' => 'GET',
                'callback' => [$this, 'apiGetSyncStatus'],
                'permission_callback' => [$this, 'checkApiPermission'],
                'args' => [
                    'task_id' => [
                        'validate_callback' => function($param) {
                            return is_string($param);
                        }
                    ],
                ],
            ]);
            
            register_rest_route($namespace, '/sync/cancel/(?P<task_id>[a-zA-Z0-9_-]+)', [
                'methods' => 'POST',
                'callback' => [$this, 'apiCancelSync'],
                'permission_callback' => [$this, 'checkApiPermission'],
                'args' => [
                    'task_id' => [
                        'validate_callback' => function($param) {
                            return is_string($param);
                        }
                    ],
                ],
            ]);
            
            // Heartbeat
            register_rest_route($namespace, '/heartbeat', [
                'methods' => 'POST',
                'callback' => [$this, 'apiHeartbeat'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
    }
    
    /**
     * Inicializar sistema de autenticación
     */
    private function initializeAuth(): void {
        // Configurar headers CORS si está habilitado
        if (get_option('sray_wpc_enable_cors', false)) {
            add_action('rest_api_init', function() {
                header('Access-Control-Allow-Origin: *');
                header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
                header('Access-Control-Allow-Headers: Authorization, Content-Type, X-WP-Nonce');
            });
        }
        
        // Agregar autenticación personalizada
        add_filter('rest_authentication_errors', [$this, 'authenticateRequest'], 10, 1);
        
        // Agregar rate limiting
        add_filter('rest_pre_dispatch', [$this, 'applyRateLimit'], 10, 3);
    }
    
    /**
     * Agregar menú en el admin
     */
    public function addAdminMenu(): void {
        add_submenu_page(
            'sray-wp-cloner',
            __('Remote Connections', 'sray-wp-cloner'),
            __('Remote', 'sray-wp-cloner'),
            'manage_options',
            'sray-wpc-remote',
            [$this, 'renderAdminPage']
        );
    }
    
    /**
     * Renderizar página de administración
     */
    public function renderAdminPage(): void {
        $controller = $this->container->get('remote.controller');
        $controller->render();
    }
    
    /**
     * Encolar assets
     * 
     * @param string $hook
     */
    public function enqueueAssets(string $hook): void {
        if (strpos($hook, 'sray-wpc-remote') === false) {
            return;
        }
        
        // CSS específico del módulo
        wp_enqueue_style(
            'sray-wpc-remote-connection',
            SRAY_WPC_PLUGIN_URL . 'modules/RemoteConnection/assets/remote-connection.css',
            ['sray-wpc-admin'],
            SRAY_WPC_VERSION
        );
        
        // JavaScript específico del módulo
        wp_enqueue_script(
            'sray-wpc-remote-connection',
            SRAY_WPC_PLUGIN_URL . 'modules/RemoteConnection/assets/remote-connection.js',
            ['jquery', 'sray-wpc-admin'],
            SRAY_WPC_VERSION,
            true
        );
        
        // Localización
        wp_localize_script('sray-wpc-remote-connection', 'srayRemote', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'apiUrl' => rest_url('sray-wp-cloner/v1'),
            'nonce' => wp_create_nonce('sray_wpc_remote'),
            'siteUrl' => get_site_url(),
            'strings' => [
                'testing' => __('Testing connection...', 'sray-wp-cloner'),
                'connected' => __('Connection successful!', 'sray-wp-cloner'),
                'failed' => __('Connection failed', 'sray-wp-cloner'),
                'saving' => __('Saving...', 'sray-wp-cloner'),
                'saved' => __('Connection saved', 'sray-wp-cloner'),
                'confirmDelete' => __('Are you sure you want to delete this connection?', 'sray-wp-cloner'),
                'confirmSync' => __('Start synchronization with this site?', 'sray-wp-cloner'),
                'syncing' => __('Synchronizing...', 'sray-wp-cloner'),
                'syncComplete' => __('Synchronization complete', 'sray-wp-cloner'),
                'error' => __('An error occurred', 'sray-wp-cloner'),
            ],
        ]);
    }
    
    /**
     * AJAX: Probar conexión
     */
    public function ajaxTestConnection(): void {
        check_ajax_referer('sray_wpc_remote', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Unauthorized']);
            return;
        }
        
        try {
            $url = esc_url_raw($_POST['url'] ?? '');
            $apiKey = sanitize_text_field($_POST['api_key'] ?? '');
            
            // Log para debugging
            error_log('AJAX Test Connection - URL: ' . $url);
            error_log('AJAX Test Connection - API Key: ' . substr($apiKey, 0, 15) . '...');
            
            if (empty($url) || empty($apiKey)) {
                throw new \Exception('URL and API key are required');
            }
            
            $connectionManager = $this->container->get('remote.connection_manager');
            $result = $connectionManager->testConnection($url, $apiKey);
            
            // Log del resultado
            error_log('AJAX Test Connection - Result: ' . print_r($result, true));
            
            // Verificar formato del resultado
            if (isset($result['success']) && $result['success']) {
                // Estructurar respuesta para el frontend
                wp_send_json_success([
                    'site_info' => $result['site_info'] ?? [],
                    'latency' => $result['latency'] ?? 0,
                    'message' => 'Connection successful'
                ]);
            } else {
                // Error en la conexión
                $errorMsg = $result['error'] ?? $result['message'] ?? 'Unknown error';
                wp_send_json_error(['message' => $errorMsg]);
            }
            
        } catch (\Exception $e) {
            error_log('AJAX Test Connection - Exception: ' . $e->getMessage());
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Guardar conexión
     */
    public function ajaxSaveConnection(): void {
        check_ajax_referer('sray_wpc_remote', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $data = [
                'name' => sanitize_text_field($_POST['name'] ?? ''),
                'url' => esc_url_raw($_POST['url'] ?? ''),
                'api_key' => sanitize_text_field($_POST['api_key'] ?? ''),
                'description' => sanitize_textarea_field($_POST['description'] ?? ''),
                'sync_database' => isset($_POST['sync_database']),
                'sync_files' => isset($_POST['sync_files']),
                'sync_plugins' => isset($_POST['sync_plugins']),
                'sync_themes' => isset($_POST['sync_themes']),
                'sync_uploads' => isset($_POST['sync_uploads']),
                'auto_sync' => isset($_POST['auto_sync']),
                'sync_interval' => sanitize_text_field($_POST['sync_interval'] ?? 'daily'),
            ];
            
            $connectionManager = $this->container->get('remote.connection_manager');
            $connectionId = $connectionManager->saveConnection($data);
            
            wp_send_json_success([
                'id' => $connectionId,
                'message' => __('Connection saved successfully', 'sray-wp-cloner'),
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Eliminar conexión
     */
    public function ajaxDeleteConnection(): void {
        check_ajax_referer('sray_wpc_remote', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $connectionId = intval($_POST['connection_id'] ?? 0);
            
            if (!$connectionId) {
                throw new \Exception('Invalid connection ID');
            }
            
            $connectionManager = $this->container->get('remote.connection_manager');
            $connectionManager->deleteConnection($connectionId);
            
            wp_send_json_success([
                'message' => __('Connection deleted successfully', 'sray-wp-cloner'),
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Sincronizar con sitio remoto
     */
    public function ajaxSyncRemote(): void {
        check_ajax_referer('sray_wpc_remote', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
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
            
            $synchronizer = $this->container->get('remote.synchronizer');
            $taskId = $synchronizer->startSync($connectionId, $direction, $options);
            
            wp_send_json_success([
                'task_id' => $taskId,
                'message' => __('Synchronization started', 'sray-wp-cloner'),
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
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
        
        try {
            $taskId = sanitize_text_field($_POST['task_id'] ?? '');
            
            if (empty($taskId)) {
                throw new \Exception('Task ID is required');
            }
            
            $synchronizer = $this->container->get('remote.synchronizer');
            $status = $synchronizer->getSyncStatus($taskId);
            
            wp_send_json_success($status);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Generar nueva API key
     */
    public function ajaxGenerateApiKey(): void {
        check_ajax_referer('sray_wpc_remote', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $authManager = $this->container->get('remote.auth');
            $apiKey = $authManager->generateApiKey([
                'name' => sanitize_text_field($_POST['name'] ?? 'API Key'),
                'permissions' => $_POST['permissions'] ?? ['read', 'write'],
                'expires' => $_POST['expires'] ?? null,
            ]);
            
            wp_send_json_success([
                'api_key' => $apiKey['key'],
                'api_secret' => $apiKey['secret'],
                'message' => __('API key generated successfully', 'sray-wp-cloner'),
            ]);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * Verificar conexiones programadas
     */
    public function checkConnections(): void {
        try {
            $monitor = $this->container->get('remote.monitor');
            $monitor->checkAllConnections();
        } catch (\Exception $e) {
            $this->log('Connection check failed: ' . $e->getMessage(), 'error');
        }
    }
    
    /**
     * Ejecutar sincronización programada
     */
    public function executeScheduledSync(): void {
        try {
            $synchronizer = $this->container->get('remote.synchronizer');
            $synchronizer->executeScheduledSyncs();
        } catch (\Exception $e) {
            $this->log('Scheduled sync failed: ' . $e->getMessage(), 'error');
        }
    }
    
    /**
     * Manejar webhook
     */
    public function handleWebhook(): void {
        try {
            $apiServer = $this->container->get('remote.api_server');
            $apiServer->handleWebhook();
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * Verificar permisos de API
     * 
     * @param \WP_REST_Request $request
     * @return bool
     */
    public function checkApiPermission(\WP_REST_Request $request): bool {
        error_log('RemoteConnectionModule::checkApiPermission - Called for route: ' . $request->get_route());
        
        $authManager = $this->container->get('remote.auth');
        $result = $authManager->verifyRequest($request);
        
        error_log('RemoteConnectionModule::checkApiPermission - Result: ' . ($result ? 'TRUE' : 'FALSE'));
        return $result;
    }
    
    /**
     * Autenticar solicitud REST
     * 
     * @param mixed $result
     * @return mixed
     */
    public function authenticateRequest($result) {
        if (!empty($result)) {
            return $result;
        }
        
        // Verificar si es una solicitud a nuestra API
        if (strpos($_SERVER['REQUEST_URI'], '/wp-json/sray-wp-cloner/v1') === false) {
            return $result;
        }
        
        $authManager = $this->container->get('remote.auth');
        return $authManager->authenticate();
    }
    
    /**
     * Aplicar límite de rate
     * 
     * @param mixed $result
     * @param \WP_REST_Server $server
     * @param \WP_REST_Request $request
     * @return mixed
     */
    public function applyRateLimit($result, $server, $request) {
        // Solo aplicar a nuestra API
        if (strpos($request->get_route(), '/sray-wp-cloner/v1') === false) {
            return $result;
        }
        
        $authManager = $this->container->get('remote.auth');
        if (!$authManager->checkRateLimit($request)) {
            return new \WP_Error(
                'rate_limit_exceeded',
                __('Rate limit exceeded. Please try again later.', 'sray-wp-cloner'),
                ['status' => 429]
            );
        }
        
        return $result;
    }
    
    /**
     * API: Verificar autenticación
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiVerifyAuth(\WP_REST_Request $request): \WP_REST_Response {
        error_log('RemoteConnectionModule::apiVerifyAuth - ========== ENDPOINT CALLED ==========');
        error_log('RemoteConnectionModule::apiVerifyAuth - Method: ' . $request->get_method());
        error_log('RemoteConnectionModule::apiVerifyAuth - Route: ' . $request->get_route());
        error_log('RemoteConnectionModule::apiVerifyAuth - Params: ' . print_r($request->get_params(), true));
        
        try {
            $authManager = $this->container->get('remote.auth');
            $apiKey = $request->get_param('api_key');
            $apiSecret = $request->get_param('api_secret');
            
            error_log('RemoteConnectionModule::apiVerifyAuth - API Key: ' . substr($apiKey ?: 'NONE', 0, 15) . '...');
            error_log('RemoteConnectionModule::apiVerifyAuth - API Secret: ' . ($apiSecret ? 'PROVIDED' : 'NONE'));
            
            // Si no hay secret, intentar verificar solo con API key (para compatibilidad)
            if (empty($apiSecret)) {
                error_log('RemoteConnectionModule::apiVerifyAuth - Using verifyApiKeyOnly');
                $result = $authManager->verifyApiKeyOnly($apiKey);
            } else {
                error_log('RemoteConnectionModule::apiVerifyAuth - Using verifyCredentials');
                $result = $authManager->verifyCredentials($apiKey, $apiSecret);
            }
            
            error_log('RemoteConnectionModule::apiVerifyAuth - Success: ' . print_r($result, true));
            return new \WP_REST_Response(['success' => true, 'data' => $result], 200);
        } catch (\Exception $e) {
            error_log('RemoteConnectionModule::apiVerifyAuth - Exception: ' . $e->getMessage());
            return new \WP_REST_Response(['success' => false, 'error' => $e->getMessage()], 401);
        }
    }
    
    /**
     * API: Intercambiar token
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiExchangeToken(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $authManager = $this->container->get('remote.auth');
            $token = $authManager->exchangeToken(
                $request->get_param('api_key'),
                $request->get_param('api_secret')
            );
            
            return new \WP_REST_Response(['token' => $token], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 401);
        }
    }
    
    /**
     * API: Obtener información del sitio
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiGetSiteInfo(\WP_REST_Request $request): \WP_REST_Response {
        return new \WP_REST_Response([
            'site_name' => get_bloginfo('name'),
            'site_url' => get_site_url(),
            'wp_version' => get_bloginfo('version'),
            'plugin_version' => SRAY_WPC_VERSION,
            'php_version' => PHP_VERSION,
            'timezone' => get_option('timezone_string'),
            'language' => get_locale(),
            'multisite' => is_multisite(),
        ], 200);
    }
    
    /**
     * API: Obtener capacidades
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiGetCapabilities(\WP_REST_Request $request): \WP_REST_Response {
        return new \WP_REST_Response([
            'database' => [
                'export' => true,
                'import' => true,
                'search_replace' => true,
            ],
            'files' => [
                'export' => true,
                'import' => true,
                'sync' => true,
                'compression' => class_exists('ZipArchive'),
            ],
            'features' => [
                'incremental_sync' => true,
                'scheduled_sync' => true,
                'encryption' => extension_loaded('openssl'),
                'chunked_transfer' => true,
            ],
        ], 200);
    }
    
    /**
     * API: Iniciar sincronización
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiStartSync(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $synchronizer = $this->container->get('remote.synchronizer');
            $taskId = $synchronizer->startRemoteSync($request->get_params());
            
            return new \WP_REST_Response([
                'task_id' => $taskId,
                'status' => 'started',
            ], 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }
    
    /**
     * API: Obtener estado de sincronización
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiGetSyncStatus(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $synchronizer = $this->container->get('remote.synchronizer');
            $status = $synchronizer->getSyncStatus($request->get_param('task_id'));
            
            return new \WP_REST_Response($status, 200);
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 404);
        }
    }
    
    /**
     * API: Heartbeat
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiHeartbeat(\WP_REST_Request $request): \WP_REST_Response {
        return new \WP_REST_Response([
            'status' => 'alive',
            'timestamp' => current_time('timestamp'),
            'load' => sys_getloadavg()[0] ?? null,
        ], 200);
    }
    
    /**
     * Crear tablas del módulo
     */
    private function createTables(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        
        // Tabla de conexiones
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sray_wpc_remote_connections (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            url varchar(255) NOT NULL,
            api_key_id varchar(100) NOT NULL,
            status varchar(20) DEFAULT 'active',
            last_connected datetime DEFAULT NULL,
            last_sync datetime DEFAULT NULL,
            config longtext,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY name (name),
            KEY status (status)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        // Tabla de API keys
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sray_wpc_api_keys (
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
        
        dbDelta($sql);
        
        // Tabla de transferencias
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sray_wpc_transfers (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            task_id varchar(100) NOT NULL,
            connection_id bigint(20) unsigned DEFAULT NULL,
            type varchar(50) NOT NULL,
            direction varchar(10) NOT NULL,
            status varchar(20) NOT NULL,
            progress int(11) DEFAULT 0,
            total_size bigint(20) DEFAULT 0,
            transferred_size bigint(20) DEFAULT 0,
            started_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            error_message text,
            metadata longtext,
            PRIMARY KEY (id),
            UNIQUE KEY task_id (task_id),
            KEY connection_id (connection_id),
            KEY status (status)
        ) $charset_collate;";
        
        dbDelta($sql);
    }
    
    /**
     * Generar API keys iniciales
     */
    private function generateApiKeys(): void {
        $authManager = $this->container->get('remote.auth');
        
        // Generar key maestra si no existe
        if (!get_option('sray_wpc_master_api_key')) {
            $masterKey = $authManager->generateApiKey([
                'name' => 'Master Key',
                'permissions' => ['all'],
                'expires' => null,
            ]);
            
            update_option('sray_wpc_master_api_key', $masterKey['key']);
            update_option('sray_wpc_master_api_secret', $masterKey['secret']);
            
            $this->log('Master API key generated', 'info');
        }
    }
    
    /**
     * Crear directorios necesarios
     */
    private function createDirectories(): void {
        $dirs = [
            SRAY_WPC_PLUGIN_DIR . 'storage/transfers',
            SRAY_WPC_PLUGIN_DIR . 'storage/remote-cache',
        ];
        
        foreach ($dirs as $dir) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
                file_put_contents($dir . '/.htaccess', 'Deny from all');
            }
        }
    }
    
    /**
     * Establecer capacidades
     */
    private function setupCapabilities(): void {
        $role = get_role('administrator');
        if ($role) {
            $role->add_cap('sray_wpc_manage_connections');
            $role->add_cap('sray_wpc_sync_remote');
        }
    }
    
    /**
     * Programar monitoreo
     */
    private function scheduleMonitoring(): void {
        if (!wp_next_scheduled('sray_wpc_check_remote_connections')) {
            wp_schedule_event(time(), 'hourly', 'sray_wpc_check_remote_connections');
        }
    }
    
    /**
     * Cerrar conexiones activas
     */
    private function closeActiveConnections(): void {
        $connectionManager = $this->container->get('remote.connection_manager');
        $connectionManager->closeAll();
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    protected function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'RemoteConnection';
            $logger->log($level, $message, $context);
        }
    }
}
