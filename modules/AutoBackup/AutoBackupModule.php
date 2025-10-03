<?php

namespace SrayWpCloner\Modules\AutoBackup;

use SrayWpCloner\Core\BaseModule;
use SrayWpCloner\Core\Container;

/**
 * Módulo de Backup Automático
 * 
 * Gestiona backups automáticos programados del sitio WordPress,
 * con múltiples destinos y políticas de retención.
 * 
 * @package SrayWpCloner\Modules\AutoBackup
 */
class AutoBackupModule extends BaseModule {
    
    /**
     * @var array Servicios del módulo
     */
    protected $services = [
        'backup.scheduler' => 'SrayWpCloner\\Modules\\AutoBackup\\Services\\BackupScheduler',
        'backup.engine' => 'SrayWpCloner\\Modules\\AutoBackup\\Services\\BackupEngine',
        'backup.compressor' => 'SrayWpCloner\\Modules\\AutoBackup\\Services\\BackupCompressor',
        'backup.storage' => 'SrayWpCloner\\Modules\\AutoBackup\\Services\\StorageManager',
        'backup.retention' => 'SrayWpCloner\\Modules\\AutoBackup\\Services\\RetentionManager',
        'backup.restore' => 'SrayWpCloner\\Modules\\AutoBackup\\Services\\RestoreManager',
        'backup.validator' => 'SrayWpCloner\\Modules\\AutoBackup\\Services\\BackupValidator',
        'backup.notifier' => 'SrayWpCloner\\Modules\\AutoBackup\\Services\\BackupNotifier',
    ];
    
    /**
     * Obtener ID único del módulo
     * 
     * @return string
     */
    public function getId(): string {
        return 'auto_backup';
    }
    
    /**
     * Obtener nombre del módulo
     * 
     * @return string
     */
    public function getName(): string {
        return __('Auto Backup', 'sray-wp-cloner');
    }
    
    /**
     * Obtener descripción del módulo
     * 
     * @return string
     */
    public function getDescription(): string {
        return __('Automated scheduled backups with multiple storage destinations and retention policies.', 'sray-wp-cloner');
    }
    
    /**
     * Obtener versión del módulo
     * 
     * @return string
     */
    public function getVersion(): string {
        return '1.0.0';
    }
    
    /**
     * Registrar servicios del módulo
     */
    public function register(): void {
        foreach ($this->services as $key => $class) {
            if (class_exists($class)) {
                $this->container->singleton($key, function() use ($class) {
                    return new $class($this->container);
                });
            }
        }
    }
    
    /**
     * Inicializar el módulo
     */
    public function boot(): void {
        // Registrar página de administración
        add_action('admin_menu', [$this, 'registerAdminPage'], 20);
        
        // Registrar assets
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        
        // Registrar AJAX handlers
        $this->registerAjaxHandlers();
        
        // Inicializar scheduler
        if ($this->container->has('backup.scheduler')) {
            $scheduler = $this->container->get('backup.scheduler');
            $scheduler->init();
        }
        
        // Hook para después de la inicialización
        do_action('sray_wpc_autobackup_init', $this);
        
        $this->log('AutoBackup module initialized', 'info');
    }
    
    /**
     * Inicializar el módulo (método legacy para compatibilidad)
     */
    public function init(): void {
        // Este método se mantiene por compatibilidad
        // pero ahora el flujo usa register() y boot()
    }
    

    
    /**
     * Registrar página de administración
     */
    public function registerAdminPage(): void {
        add_submenu_page(
            'sray-wp-cloner',
            __('Auto Backup', 'sray-wp-cloner'),
            __('Auto Backup', 'sray-wp-cloner'),
            'manage_options',
            'sray-wpc-autobackup',
            [$this, 'renderAdminPage']
        );
    }
    
    /**
     * Renderizar página de administración
     */
    public function renderAdminPage(): void {
        $controller = new \SrayWpCloner\Modules\AutoBackup\Controllers\AutoBackupController($this->container);
        $controller->render();
    }
    
    /**
     * Cargar assets
     */
    public function enqueueAssets($hook): void {
        if ($hook !== 'wp-cloner_page_sray-wpc-autobackup') {
            return;
        }
        
        wp_enqueue_style(
            'sray-wpc-autobackup',
            SRAY_WPC_PLUGIN_URL . 'modules/AutoBackup/assets/autobackup.css',
            [],
            $this->getVersion()
        );
        
        wp_enqueue_script(
            'sray-wpc-autobackup',
            SRAY_WPC_PLUGIN_URL . 'modules/AutoBackup/assets/autobackup-enhanced.js',
            ['jquery'],
            $this->getVersion(),
            true
        );
        
        wp_localize_script('sray-wpc-autobackup', 'srayAutoBackup', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('sray_wpc_autobackup_nonce'),
            'strings' => [
                'confirmBackup' => __('Are you sure you want to create a backup now?', 'sray-wp-cloner'),
                'confirmRestore' => __('WARNING: This will restore your site to a previous state. Are you sure?', 'sray-wp-cloner'),
                'confirmDelete' => __('Are you sure you want to delete this backup?', 'sray-wp-cloner'),
                'backupInProgress' => __('Backup in progress...', 'sray-wp-cloner'),
                'backupComplete' => __('Backup completed successfully!', 'sray-wp-cloner'),
                'backupError' => __('Backup failed. Check logs for details.', 'sray-wp-cloner'),
            ]
        ]);
    }
    
    /**
     * Registrar manejadores AJAX
     */
    protected function registerAjaxHandlers(): void {
        $actions = [
            'create_backup',
            'restore_backup',
            'delete_backup',
            'get_backup_list',
            'get_backup_status',
            'save_backup_settings',
            'test_storage_connection',
        ];
        
        foreach ($actions as $action) {
            add_action('wp_ajax_sray_wpc_' . $action, function() use ($action) {
                $this->handleAjaxRequest($action);
            });
        }
    }
    
    /**
     * Manejar peticiones AJAX
     * 
     * @param string $action
     */
    protected function handleAjaxRequest(string $action): void {
        // Verificar nonce
        if (!check_ajax_referer('sray_wpc_autobackup_nonce', 'nonce', false)) {
            wp_send_json_error(['message' => 'Invalid nonce']);
            return;
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error(['message' => 'Insufficient permissions']);
            return;
        }
        
        try {
            $controller = new \SrayWpCloner\Modules\AutoBackup\Controllers\AutoBackupController($this->container);
            $method = 'ajax' . str_replace('_', '', ucwords($action, '_'));
            
            if (method_exists($controller, $method)) {
                $controller->$method();
            } else {
                wp_send_json_error(['message' => 'Unknown action']);
            }
            
        } catch (\Exception $e) {
            $this->log('AJAX error: ' . $action, 'error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * Obtener configuración del módulo
     * 
     * @return array
     */
    public function getModuleConfig(): array {
        return get_option('sray_wpc_autobackup_settings', [
            'enabled' => false,
            'schedule' => 'daily',
            'backup_database' => true,
            'backup_files' => true,
            'backup_plugins' => false,
            'backup_themes' => false,
            'compression' => 'gzip',
            'storage_destinations' => ['local'],
            'retention_days' => 30,
            'retention_count' => 10,
            'email_notifications' => false,
            'email_on_success' => false,
            'email_on_failure' => true,
            'notification_email' => get_option('admin_email'),
        ]);
    }
    
    /**
     * Guardar configuración del módulo
     * 
     * @param array $config
     * @return bool
     */
    public function updateModuleConfig(array $config): bool {
        $currentConfig = $this->getModuleConfig();
        $newConfig = array_merge($currentConfig, $config);
        
        $result = update_option('sray_wpc_autobackup_settings', $newConfig);
        
        if ($result) {
            // Reprogramar backups si cambió la configuración
            if ($this->container->has('backup.scheduler')) {
                $scheduler = $this->container->get('backup.scheduler');
                $scheduler->reschedule($newConfig);
            }
            
            do_action('sray_wpc_autobackup_config_saved', $newConfig);
        }
        
        return $result;
    }
}
