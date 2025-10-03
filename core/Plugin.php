<?php

namespace SrayWpCloner\Core;

use SrayWpCloner\Core\Container;
use SrayWpCloner\Core\ServiceProvider;
use SrayWpCloner\Core\ModuleManager;

/**
 * Clase principal del plugin
 * 
 * Maneja la inicialización, el contenedor de servicios y el registro de módulos.
 * Implementa el patrón Singleton para asegurar una única instancia.
 */
class Plugin {
    
    /** @var self|null Instancia única del plugin */
    private static $instance = null;
    
    /** @var Container Contenedor de servicios */
    private $container;
    
    /** @var ModuleManager Gestor de módulos */
    private $moduleManager;
    
    /** @var array Módulos registrados */
    private $modules = [];
    
    /** @var bool Estado de inicialización */
    private $initialized = false;
    
    /**
     * Constructor privado - Singleton pattern
     */
    private function __construct() {
        $this->container = new Container();
        $this->moduleManager = new ModuleManager($this->container);
    }
    
    /**
     * Obtener la instancia única del plugin
     * 
     * @return self
     */
    public static function getInstance(): self {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Inicializar el plugin
     * 
     * Registra los servicios, carga los módulos y configura los hooks
     */
    public function init(): void {
        if ($this->initialized) {
            return;
        }
        
        // Registrar servicios base
        $this->registerCoreServices();
        
        // Registrar el module manager después de los servicios base
        $this->container->singleton('module_manager', function() {
            return $this->moduleManager;
        });
        
        // Cargar módulos
        $this->loadModules();
        
        // Registrar hooks de WordPress
        $this->registerHooks();
        
        // Inicializar la API REST
        $this->initRestApi();
        
        $this->initialized = true;
        
        // Hook para permitir extensiones
        do_action('sray_wpc_init', $this);
    }
    
    /**
     * Registrar servicios del núcleo
     */
    private function registerCoreServices(): void {
        // Registrar logger
        $this->container->singleton('logger', function() {
            return new Logger(SRAY_WPC_PLUGIN_DIR . 'storage/logs');
        });
        
        // Registrar manejador de configuración
        $this->container->singleton('config', function() {
            return new Config();
        });
        
        // Registrar manejador de base de datos
        $this->container->singleton('database', function() {
            return new Database();
        });
        
        // Registrar sistema de autenticación
        $this->container->singleton('auth', function() {
            return new AuthManager();
        });
    }
    
    /**
     * Cargar módulos disponibles
     */
    private function loadModules(): void {
        // Módulos disponibles con su configuración
        $availableModules = [
            'database_sync' => [
                'class' => 'SrayWpCloner\\Modules\\DatabaseSync\\DatabaseSyncModule',
                'enabled' => true,
                'priority' => 10
            ],
            'file_sync' => [
                'class' => 'SrayWpCloner\\Modules\\FileSync\\FileSyncModule',
                'enabled' => true,
                'priority' => 20
            ],
            'remote_connection' => [
                'class' => 'SrayWpCloner\\Modules\\RemoteConnection\\RemoteConnectionModule',
                'enabled' => true,
                'priority' => 5
            ],
            'search_replace' => [
                'class' => 'SrayWpCloner\\Modules\\SearchReplace\\SearchReplaceModule',
                'enabled' => true,
                'priority' => 30
            ],
            'auto_backup' => [
                'class' => 'SrayWpCloner\\Modules\\AutoBackup\\AutoBackupModule',
                'enabled' => true,
                'priority' => 15
            ]
        ];
        
        // Filtrar módulos habilitados
        $enabledModules = array_filter($availableModules, function($module) {
            return $module['enabled'];
        });
        
        // Ordenar por prioridad
        uasort($enabledModules, function($a, $b) {
            return $a['priority'] <=> $b['priority'];
        });
        
        // Registrar cada módulo
        foreach ($enabledModules as $key => $moduleConfig) {
            if (class_exists($moduleConfig['class'])) {
                $this->moduleManager->register($key, $moduleConfig['class']);
            }
        }
        
        // Permitir registro de módulos externos
        do_action('sray_wpc_register_modules', $this->moduleManager);
        
        // Inicializar todos los módulos
        $this->moduleManager->initializeAll();
    }
    
    /**
     * Registrar hooks de WordPress
     */
    private function registerHooks(): void {
        // Cargar traducciones en el momento correcto
        add_action('init', function() {
            load_plugin_textdomain('sray-wp-cloner', false, dirname(plugin_basename(SRAY_WPC_PLUGIN_FILE)) . '/languages');
        });
        
        // Admin hooks
        if (is_admin()) {
            add_action('admin_menu', [$this, 'registerAdminMenu']);
            add_action('admin_enqueue_scripts', [$this, 'enqueueAdminAssets']);
        }
        
        // AJAX hooks
        add_action('wp_ajax_sray_wpc_sync', [$this, 'handleAjaxSync']);
        
        // Cron hooks
        add_action('sray_wpc_scheduled_sync', [$this, 'runScheduledSync']);
    }
    
    /**
     * Inicializar la API REST
     */
    private function initRestApi(): void {
        add_action('rest_api_init', function() {
            $apiController = new \SrayWpCloner\App\Controllers\ApiController($this->container);
            $apiController->registerRoutes();
        });
    }
    
    /**
     * Registrar menú de administración
     */
    public function registerAdminMenu(): void {
        // Menú principal
        add_menu_page(
            __('WP Cloner', 'sray-wp-cloner'),
            __('WP Cloner', 'sray-wp-cloner'),
            'manage_options',
            'sray-wp-cloner',
            [$this, 'renderDashboard'],
            'dashicons-migrate',
            80
        );
        
        // Cambiar el título del primer submenú (Dashboard)
        add_submenu_page(
            'sray-wp-cloner',
            __('Dashboard', 'sray-wp-cloner'),
            __('Dashboard', 'sray-wp-cloner'),
            'manage_options',
            'sray-wp-cloner'
        );
        
        // Permitir que los módulos registren sus submenús
        do_action('sray_wpc_register_submenus', 'sray-wp-cloner');
        
        // Agregar página de Settings al final
        add_submenu_page(
            'sray-wp-cloner',
            __('Settings', 'sray-wp-cloner'),
            __('Settings', 'sray-wp-cloner'),
            'manage_options',
            'sray-wp-cloner-settings',
            [$this, 'renderSettings']
        );
    }
    
    /**
     * Renderizar el dashboard principal
     */
    public function renderDashboard(): void {
        $dashboardController = new \SrayWpCloner\App\Controllers\DashboardController($this->container);
        $dashboardController->render();
    }
    
    /**
     * Renderizar página de Settings
     */
    public function renderSettings(): void {
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'sray-wp-cloner'));
        }
        
        // Guardar configuración si se envió el formulario
        if (isset($_POST['sray_wpc_save_settings']) && check_admin_referer('sray_wpc_settings')) {
            $this->saveSettings($_POST);
            echo '<div class="notice notice-success"><p>' . __('Settings saved successfully.', 'sray-wp-cloner') . '</p></div>';
        }
        
        $config = $this->container->get('config');
        $settings = $config->all();
        
        include SRAY_WPC_PLUGIN_DIR . 'app/Views/settings.php';
    }
    
    /**
     * Guardar configuración
     */
    private function saveSettings(array $post): void {
        $config = $this->container->get('config');
        
        // Configuración general
        $config->set('general.site_name', sanitize_text_field($post['site_name'] ?? ''));
        $config->set('general.admin_email', sanitize_email($post['admin_email'] ?? ''));
        
        // Configuración de seguridad
        $config->set('security.enable_api', !empty($post['enable_api']));
        $config->set('security.require_ssl', !empty($post['require_ssl']));
        $config->set('security.enable_cors', !empty($post['enable_cors']));
        
        // Configuración de backups
        $config->set('backup.auto_backup', !empty($post['auto_backup']));
        $config->set('backup.retention_days', absint($post['retention_days'] ?? 30));
        
        // Configuración de logs
        $config->set('logs.enabled', !empty($post['logs_enabled']));
        $config->set('logs.level', sanitize_text_field($post['log_level'] ?? 'info'));
        
        $config->save();
    }
    
    /**
     * Cargar assets del admin
     */
    public function enqueueAdminAssets($hook): void {
        if (strpos($hook, 'sray-wp-cloner') === false) {
            return;
        }
        
        wp_enqueue_style(
            'sray-wpc-admin',
            SRAY_WPC_PLUGIN_URL . 'assets/css/admin.css',
            [],
            SRAY_WPC_VERSION
        );
        
        wp_enqueue_script(
            'sray-wpc-admin',
            SRAY_WPC_PLUGIN_URL . 'assets/js/admin.js',
            ['jquery'],
            SRAY_WPC_VERSION,
            true
        );
        
        wp_localize_script('sray-wpc-admin', 'srayWpc', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'apiUrl' => rest_url('sray-wpc/v1'),
            'nonce' => wp_create_nonce('sray_wpc_nonce'),
            'strings' => [
                'confirmSync' => __('Are you sure you want to start the sync process?', 'sray-wp-cloner'),
                'syncInProgress' => __('Sync in progress...', 'sray-wp-cloner'),
                'syncComplete' => __('Sync completed successfully!', 'sray-wp-cloner'),
                'syncError' => __('An error occurred during sync.', 'sray-wp-cloner')
            ]
        ]);
    }
    
    /**
     * Manejar AJAX de sincronización
     */
    public function handleAjaxSync(): void {
        check_ajax_referer('sray_wpc_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => __('Insufficient permissions', 'sray-wp-cloner')]);
        }
        
        // Implementar lógica de sincronización
        wp_send_json_success(['message' => __('Sync started', 'sray-wp-cloner')]);
    }
    
    /**
     * Ejecutar sincronización programada
     */
    public function runScheduledSync(): void {
        // Este método se ejecuta via WP Cron
        $logger = $this->container->get('logger');
        $logger->log('info', '[Cron] Scheduled sync check started');
        
        // Por ahora solo logueamos, la sincronización programada se implementará después
        // TODO: Implementar lógica de sincronización automática
    }
    
    /**
     * Obtener el contenedor de servicios
     * 
     * @return Container
     */
    public function getContainer(): Container {
        return $this->container;
    }
    
    /**
     * Obtener el gestor de módulos
     * 
     * @return ModuleManager
     */
    public function getModuleManager(): ModuleManager {
        return $this->moduleManager;
    }
    
    /**
     * Hook de activación del plugin
     */
    public static function activate(): void {
        // Crear tablas necesarias
        require_once SRAY_WPC_PLUGIN_DIR . 'core/Installer.php';
        $installer = new Installer();
        $installer->install();
        
        // Programar tareas cron
        if (!wp_next_scheduled('sray_wpc_scheduled_sync')) {
            wp_schedule_event(time(), 'daily', 'sray_wpc_scheduled_sync');
        }
        
        // Limpiar caché de rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Hook de desactivación del plugin
     */
    public static function deactivate(): void {
        // Limpiar tareas cron
        wp_clear_scheduled_hook('sray_wpc_scheduled_sync');
        
        // Limpiar caché de rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Hook de desinstalación del plugin
     */
    public static function uninstall(): void {
        // Solo ejecutar si es una desinstalación real
        if (!defined('WP_UNINSTALL_PLUGIN')) {
            return;
        }
        
        // Eliminar tablas del plugin
        require_once SRAY_WPC_PLUGIN_DIR . 'core/Installer.php';
        $installer = new Installer();
        $installer->uninstall();
        
        // Eliminar opciones
        delete_option('sray_wpc_settings');
        delete_option('sray_wpc_version');
        
        // Eliminar archivos de logs
        $logsDir = SRAY_WPC_PLUGIN_DIR . 'storage/logs';
        if (is_dir($logsDir)) {
            array_map('unlink', glob("$logsDir/*"));
        }
    }
}
