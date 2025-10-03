<?php

namespace SrayWpCloner\Modules\RemoteConnection;

use SrayWpCloner\Core\BaseModule;
use SrayWpCloner\Core\Container;

/**
 * Módulo de Conexión Remota - VERSIÓN CORREGIDA
 * 
 * Gestiona las conexiones seguras entre instalaciones de WordPress
 * para sincronización bidireccional de datos y archivos.
 * 
 * CORRECCIÓN: El endpoint /auth/verify ahora no requiere autenticación previa
 */
class RemoteConnectionModule extends BaseModule {
    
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
            'version' => '1.0.1', // Versión incrementada por corrección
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
        error_log('RemoteConnectionModule::boot() - Module initializing v1.0.1');
        
        // Registrar hooks
        $this->registerHooks();
        
        // Registrar rutas API
        error_log('RemoteConnectionModule::boot() - About to register API routes');
        $this->registerApiRoutes();
        
        // Inicializar sistema de autenticación
        $this->initializeAuth();
        
        error_log('RemoteConnectionModule::boot() - Module initialization complete');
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
        // Desprogramar tareas
        wp_clear_scheduled_hook('sray_wpc_check_remote_connections');
        wp_clear_scheduled_hook('sray_wpc_sync_remote');
        
        // Cerrar conexiones activas
        $this->closeActiveConnections();
        
        // Log de desactivación
        $this->log('RemoteConnection module deactivated', 'info');
    }
    
    /**
     * Registrar hooks de WordPress
     */
    private function registerHooks(): void {
        // Agregar menú en admin
        add_action('admin_menu', [$this, 'addAdminMenu'], 30);
        
        // Encolar scripts y estilos
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        
        // AJAX handlers
        add_action('wp_ajax_sray_wpc_test_connection', [$this, 'ajaxTestConnection']);
        add_action('wp_ajax_sray_wpc_save_connection', [$this, 'ajaxSaveConnection']);
        add_action('wp_ajax_sray_wpc_delete_connection', [$this, 'ajaxDeleteConnection']);
        add_action('wp_ajax_sray_wpc_sync_remote', [$this, 'ajaxSyncRemote']);
        add_action('wp_ajax_sray_wpc_get_sync_status', [$this, 'ajaxGetSyncStatus']);
        add_action('wp_ajax_sray_wpc_generate_api_key', [$this, 'ajaxGenerateApiKey']);
        
        // Cron hooks
        add_action('sray_wpc_check_remote_connections', [$this, 'checkConnections']);
        add_action('sray_wpc_sync_remote', [$this, 'executeScheduledSync']);
        
        // Webhook receiver
        add_action('wp_ajax_nopriv_sray_wpc_webhook', [$this, 'handleWebhook']);
        add_action('wp_ajax_sray_wpc_webhook', [$this, 'handleWebhook']);
    }
    
    /**
     * Registrar rutas de la API REST - VERSIÓN CORREGIDA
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
            
        $moduleInstance = $this;
        
        // ============================================================
        // CORRECCIÓN CRÍTICA: Endpoints de autenticación NO requieren autenticación previa
        // ============================================================
        
        // Autenticación - Verificar credenciales (NO REQUIERE AUTH PREVIA)
        $registered = register_rest_route($namespace, '/auth/verify', [
            'methods' => 'POST',
            'callback' => function($request) use ($moduleInstance) {
                error_log('CALLBACK EXECUTED FOR /auth/verify');
                return $moduleInstance->apiVerifyAuth($request);
            },
            'permission_callback' => '__return_true', // ✅ CORRECCIÓN: Permitir sin autenticación
        ]);
        
        error_log('RemoteConnectionModule - /auth/verify route registered: ' . ($registered ? 'SUCCESS' : 'FAILED'));
        
        // Autenticación - Intercambiar token (NO REQUIERE AUTH PREVIA)
        register_rest_route($namespace, '/auth/exchange', [
            'methods' => 'POST',
            'callback' => [$this, 'apiExchangeToken'],
            'permission_callback' => '__return_true', // ✅ CORRECCIÓN: Permitir sin autenticación
        ]);
        
        // ============================================================
        // Endpoints que SÍ requieren autenticación
        // ============================================================
        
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
    
    // ... (resto de métodos sin cambios - continuaré con los métodos de API)
    
    /**
     * API: Verificar autenticación - VERSIÓN CORREGIDA
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiVerifyAuth(\WP_REST_Request $request): \WP_REST_Response {
        error_log('RemoteConnectionModule::apiVerifyAuth - ========== ENDPOINT CALLED ==========');
        error_log('RemoteConnectionModule::apiVerifyAuth - Method: ' . $request->get_method());
        error_log('RemoteConnectionModule::apiVerifyAuth - Route: ' . $request->get_route());
        
        try {
            $authManager = $this->container->get('remote.auth');
            
            // ✅ CORRECCIÓN: Obtener API key y secret del BODY, no del header
            $apiKey = $request->get_param('api_key');
            $apiSecret = $request->get_param('api_secret');
            
            error_log('RemoteConnectionModule::apiVerifyAuth - API Key from body: ' . substr($apiKey ?: 'NONE', 0, 15) . '...');
            error_log('RemoteConnectionModule::apiVerifyAuth - API Secret from body: ' . ($apiSecret ? 'PROVIDED' : 'NONE'));
            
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
    
    // ... (continuar con el resto de los métodos del archivo original)
    // Resto del código idéntico al archivo original...
}
