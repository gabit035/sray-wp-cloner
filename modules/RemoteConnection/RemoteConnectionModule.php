<?php
/**
 * Remote Connection Module V2.0
 * 
 * Módulo mejorado para conexiones remotas bidireccionales entre sitios WordPress.
 * Implementa autenticación segura, sincronización de datos y monitoreo en tiempo real.
 * 
 * @package SrayWpCloner
 * @subpackage Modules\RemoteConnection
 * @version 2.0.0
 * @author SRAY
 */

namespace SrayWpCloner\Modules\RemoteConnection;

use SrayWpCloner\Core\BaseModule;
use SrayWpCloner\Modules\RemoteConnection\Controllers\RemoteConnectionController;
use SrayWpCloner\Modules\RemoteConnection\Services\ConnectionManager;
use SrayWpCloner\Modules\RemoteConnection\Services\AuthenticationService;
use SrayWpCloner\Modules\RemoteConnection\Services\ApiClientService;
use SrayWpCloner\Modules\RemoteConnection\Services\SyncService;
use SrayWpCloner\Modules\RemoteConnection\Services\EncryptionService;
use SrayWpCloner\Modules\RemoteConnection\Services\HealthMonitor;

/**
 * RemoteConnection Module
 * 
 * Gestiona conexiones remotas entre sitios WordPress de forma segura e intuitiva
 */
class RemoteConnectionModule extends BaseModule {
    
    /**
     * Nombre interno del módulo
     * 
     * @var string
     */
    protected $name = 'remote_connection';
    
    /**
     * Versión del módulo
     * 
     * @var string
     */
    protected $version = '2.0.0';
    
    /**
     * Descripción del módulo
     * 
     * @var string
     */
    protected $description = 'Secure bidirectional connection between WordPress sites';
    
    /**
     * Obtener información detallada del módulo
     * 
     * @return array
     */
    public function getInfo(): array {
        return [
            'name' => __('Remote Connection', 'sray-wp-cloner'),
            'description' => __('Connect and sync with remote WordPress sites securely', 'sray-wp-cloner'),
            'version' => $this->version,
            'author' => 'SRAY',
            'icon' => 'dashicons-networking',
            'category' => 'connection',
            'requires' => [
                'php' => '7.4',
                'wordpress' => '5.8'
            ],
            'features' => [
                __('🔐 Secure API Key authentication', 'sray-wp-cloner'),
                __('🔄 Bidirectional sync (Push & Pull)', 'sray-wp-cloner'),
                __('📊 Real-time connection monitoring', 'sray-wp-cloner'),
                __('🛡️ End-to-end encryption', 'sray-wp-cloner'),
                __('⚡ Automatic reconnection', 'sray-wp-cloner'),
                __('📈 Connection health dashboard', 'sray-wp-cloner'),
            ]
        ];
    }
    
    /**
     * Registrar servicios del módulo
     * 
     * Registra todos los servicios necesarios en el contenedor
     */
    public function register(): void {
        $container = $this->container;
        
        // 1. Servicio de encriptación (debe ser el primero)
        $container->singleton('remote.encryption', function($c) {
            return new EncryptionService($c);
        });
        
        // 2. Servicio de autenticación
        $container->singleton('remote.auth', function($c) {
            return new AuthenticationService($c);
        });
        
        // 3. Cliente API para comunicación remota
        $container->singleton('remote.api_client', function($c) {
            return new ApiClientService($c);
        });
        
        // 4. Gestor principal de conexiones
        $container->singleton('remote.connection_manager', function($c) {
            return new ConnectionManager($c);
        });
        
        // 5. Servicio de sincronización - CRÍTICO para PULL
        $container->singleton('remote.sync_service', function($c) {
            return new SyncService($c);
        });
        
        // 6. Monitor de salud de conexiones
        $container->singleton('remote.health', function($c) {
            return new HealthMonitor($c);
        });
        
        // 7. Controlador principal
        $container->singleton('remote.controller', function($c) {
            return new RemoteConnectionController($c);
        });
        
        $this->log('Services registered successfully', 'info');
    }
    
    /**
     * Inicializar el módulo
     * 
     * Configura hooks, filtros y rutas de la API
     */
    public function boot(): void {
        $this->log('Module initializing v' . $this->version, 'info');
        
        // Registrar hooks de WordPress
        $this->registerHooks();
        
        // Registrar rutas de la API REST
        $this->registerApiRoutes();
        
        // Programar health checks automáticos
        $this->scheduleHealthChecks();
        
        $this->log('Module initialized successfully', 'info');
    }
    
    /**
     * Registrar hooks de WordPress
     */
    protected function registerHooks(): void {
        // Hook para menú de administración (CRÍTICO: debe registrarse ANTES de que se ejecute admin_menu)
        $this->addAction('admin_menu', [$this, 'registerAdminPages'], 20);
        
        // Hook para cargar assets en el admin
        $this->addAction('admin_enqueue_scripts', [$this, 'enqueueAdminAssets']);
        
        // Hook para AJAX
        $this->addAction('wp_ajax_sray_test_remote_connection', [$this, 'ajaxTestConnection']);
        $this->addAction('wp_ajax_sray_get_remote_connection', [$this, 'ajaxGetConnection']);
        $this->addAction('wp_ajax_sray_save_remote_connection', [$this, 'ajaxSaveConnection']);
        $this->addAction('wp_ajax_sray_delete_remote_connection', [$this, 'ajaxDeleteConnection']);
        $this->addAction('wp_ajax_sray_sync_remote_site', [$this, 'ajaxSyncRemoteSite']);
        $this->addAction('wp_ajax_sray_generate_api_key', [$this, 'ajaxGenerateApiKey']);
        $this->addAction('wp_ajax_sray_revoke_api_key', [$this, 'ajaxRevokeApiKey']);
        
        // Hook para autenticación de API REST
        $this->addFilter('determine_current_user', [$this, 'authenticateApiRequest'], 20);
        
        // Log para debugging
        $this->log('Hooks registered successfully', 'info');
    }
    
    /**
     * Registrar rutas de la API REST
     */
    protected function registerApiRoutes(): void {
        add_action('rest_api_init', function() {
            $controller = $this->container->get('remote.controller');
            
            // Verificar API key (público - sin autenticación previa)
            register_rest_route('sray-wp-cloner/v1', '/auth/verify', [
                'methods' => 'POST',
                'callback' => [$controller, 'verifyApiKey'],
                'permission_callback' => '__return_true', // Público
            ]);
            
            // Obtener información del sitio (requiere autenticación)
            register_rest_route('sray-wp-cloner/v1', '/site/info', [
                'methods' => 'GET',
                'callback' => [$controller, 'getSiteInfo'],
                'permission_callback' => [$controller, 'checkApiAuth'],
            ]);
            
            // Test de conexión (requiere autenticación)
            register_rest_route('sray-wp-cloner/v1', '/connection/test', [
                'methods' => 'POST',
                'callback' => [$controller, 'testConnectionApi'],
                'permission_callback' => [$controller, 'checkApiAuth'],
            ]);
            
            // Sincronizar datos (requiere autenticación)
            register_rest_route('sray-wp-cloner/v1', '/sync/execute', [
                'methods' => 'POST',
                'callback' => [$controller, 'executeSync'],
                'permission_callback' => [$controller, 'checkApiAuth'],
            ]);
            
            $this->log('API routes registered', 'info');
        });
    }
    
    /**
     * Registrar páginas de administración
     * 
     * Este método se ejecuta en el hook 'admin_menu' registrado en registerHooks()
     */
    public function registerAdminPages(): void {
        $this->log('Registering admin pages', 'info');
        
        add_submenu_page(
            'sray-wp-cloner',
            __('Remote Connections', 'sray-wp-cloner'),
            __('Remote Connections', 'sray-wp-cloner'),
            'manage_options',
            'sray-wpc-remote',
            [$this, 'renderPage']
        );
        
        $this->log('Admin page registered: sray-wpc-remote', 'info');
    }
    
    /**
     * Programar health checks automáticos
     */
    protected function scheduleHealthChecks(): void {
        if (!wp_next_scheduled('sray_wpc_connection_health_check')) {
            wp_schedule_event(time(), 'hourly', 'sray_wpc_connection_health_check');
        }
        
        add_action('sray_wpc_connection_health_check', function() {
            try {
                $health = $this->container->get('remote.health');
                $health->checkAllConnections();
                $this->log('Health check completed', 'info');
            } catch (\Exception $e) {
                $this->log('Health check failed: ' . $e->getMessage(), 'error');
            }
        });
    }
    
    /**
     * Cargar assets del administrador
     */
    public function enqueueAdminAssets($hook): void {
        if ($hook !== 'wp-cloner_page_sray-wpc-remote') {
            return;
        }
        
        // CSS
        wp_enqueue_style(
            'sray-wpc-remote-connection',
            SRAY_WPC_PLUGIN_URL . 'modules/RemoteConnection/assets/remote-connection.css',
            [],
            $this->version
        );
        
        // JavaScript
        wp_enqueue_script(
            'sray-wpc-remote-connection',
            SRAY_WPC_PLUGIN_URL . 'modules/RemoteConnection/assets/remote-connection.js',
            ['jquery'],
            $this->version,
            true
        );
        
        // Localizar script
        wp_localize_script('sray-wpc-remote-connection', 'srayRemote', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'apiUrl' => rest_url('sray-wp-cloner/v1'),
            'nonce' => wp_create_nonce('sray_wpc_remote_nonce'),
            'strings' => [
                'testing' => __('Testing connection...', 'sray-wp-cloner'),
                'success' => __('Connection successful!', 'sray-wp-cloner'),
                'failed' => __('Connection failed', 'sray-wp-cloner'),
                'confirm_delete' => __('Are you sure you want to delete this connection?', 'sray-wp-cloner'),
                'syncing' => __('Syncing data...', 'sray-wp-cloner'),
            ]
        ]);
    }
    
    /**
     * Renderizar página de administración
     */
    public function renderPage(): void {
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'sray-wp-cloner'));
        }
        
        $controller = $this->container->get('remote.controller');
        $controller->renderMainView();
    }
    
    /**
     * Autenticar request de API
     */
    public function authenticateApiRequest($user) {
        // Solo para requests de API REST de nuestro plugin
        $rest_route = $_SERVER['REQUEST_URI'] ?? '';
        
        if (strpos($rest_route, '/sray-wp-cloner/v1/') === false) {
            return $user;
        }
        
        // Permitir /auth/verify sin autenticación
        if (strpos($rest_route, '/auth/verify') !== false) {
            return $user;
        }
        
        try {
            $auth = $this->container->get('remote.auth');
            $authenticated_user = $auth->authenticateRequest();
            
            if ($authenticated_user && !is_wp_error($authenticated_user)) {
                return $authenticated_user->ID;
            }
        } catch (\Exception $e) {
            $this->log('Authentication error: ' . $e->getMessage(), 'error');
        }
        
        return $user;
    }
    
    /**
     * AJAX: Obtener conexión
     */
    public function ajaxGetConnection(): void {
        check_ajax_referer('sray_wpc_remote_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'sray-wp-cloner')]);
        }
        
        $controller = $this->container->get('remote.controller');
        $controller->ajaxGetConnection();
    }
    
    /**
     * AJAX: Test de conexión
     */
    public function ajaxTestConnection(): void {
        check_ajax_referer('sray_wpc_remote_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'sray-wp-cloner')]);
        }
        
        $controller = $this->container->get('remote.controller');
        $controller->ajaxTestConnection();
    }
    
    /**
     * AJAX: Guardar conexión
     */
    public function ajaxSaveConnection(): void {
        check_ajax_referer('sray_wpc_remote_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'sray-wp-cloner')]);
        }
        
        $controller = $this->container->get('remote.controller');
        $controller->ajaxSaveConnection();
    }
    
    /**
     * AJAX: Eliminar conexión
     */
    public function ajaxDeleteConnection(): void {
        check_ajax_referer('sray_wpc_remote_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'sray-wp-cloner')]);
        }
        
        $controller = $this->container->get('remote.controller');
        $controller->ajaxDeleteConnection();
    }
    
    /**
     * AJAX: Sincronizar sitio remoto
     */
    public function ajaxSyncRemoteSite(): void {
        check_ajax_referer('sray_wpc_remote_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'sray-wp-cloner')]);
        }
        
        $controller = $this->container->get('remote.controller');
        $controller->ajaxSyncRemoteSite();
    }
    
    /**
     * AJAX: Generar API key
     */
    public function ajaxGenerateApiKey(): void {
        check_ajax_referer('sray_wpc_remote_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'sray-wp-cloner')]);
        }
        
        $controller = $this->container->get('remote.controller');
        $controller->ajaxGenerateApiKey();
    }
    
    /**
     * AJAX: Revocar API key
     */
    public function ajaxRevokeApiKey(): void {
        check_ajax_referer('sray_wpc_remote_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'sray-wp-cloner')]);
        }
        
        $controller = $this->container->get('remote.controller');
        $controller->ajaxRevokeApiKey();
    }
    
    /**
     * Obtener configuración por defecto del módulo
     * 
     * @return array
     */
    protected function getDefaultConfig(): array {
        return [
            'connection_timeout' => 30,
            'auto_retry' => true,
            'max_retries' => 3,
            'encryption_enabled' => true,
            'health_check_interval' => 3600, // 1 hora
            'api_rate_limit' => 100, // requests por hora
        ];
    }
}
