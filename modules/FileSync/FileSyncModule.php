<?php

namespace SrayWpCloner\Modules\FileSync;

use SrayWpCloner\Core\BaseModule;
use SrayWpCloner\Core\Container;

/**
 * Módulo de sincronización de archivos
 * 
 * Gestiona la sincronización de archivos entre instalaciones de WordPress:
 * - Media files (uploads)
 * - Themes
 * - Plugins  
 * - Archivos personalizados
 */
class FileSyncModule extends BaseModule {
    
    /**
     * Nombre del módulo
     * 
     * @return string
     */
    public function getName(): string {
        return 'file_sync';
    }
    
    /**
     * Obtener información del módulo
     * 
     * @return array
     */
    public function getInfo(): array {
        return [
            'name' => __('File Sync', 'sray-wp-cloner'),
            'description' => __('Synchronize files, media, themes and plugins between WordPress installations', 'sray-wp-cloner'),
            'version' => '1.0.0',
            'author' => 'SRAY',
            'icon' => 'dashicons-cloud-upload',
            'category' => 'sync',
            'features' => [
                'export_files' => __('Export files and media', 'sray-wp-cloner'),
                'import_files' => __('Import files and media', 'sray-wp-cloner'),
                'selective_sync' => __('Select specific folders to sync', 'sray-wp-cloner'),
                'compression' => __('Compress files for faster transfer', 'sray-wp-cloner'),
                'incremental' => __('Incremental sync (only changed files)', 'sray-wp-cloner'),
                'exclusion_rules' => __('Exclude files by pattern', 'sray-wp-cloner'),
            ],
        ];
    }
    
    /**
     * Registrar servicios del módulo
     */
    public function register(): void {
        $container = $this->container;
        
        // Scanner de archivos
        $container->singleton('file_sync.scanner', function($c) {
            return new Services\FileScanner($c);
        });
        
        // Exportador de archivos
        $container->singleton('file_sync.exporter', function($c) {
            return new Services\FileExporter($c);
        });
        
        // Importador de archivos
        $container->singleton('file_sync.importer', function($c) {
            return new Services\FileImporter($c);
        });
        
        // Sincronizador
        $container->singleton('file_sync.synchronizer', function($c) {
            return new Services\FileSynchronizer($c);
        });
        
        // Compresor
        $container->singleton('file_sync.compressor', function($c) {
            return new Services\FileCompressor($c);
        });
        
        // Manejador de exclusiones
        $container->singleton('file_sync.exclusions', function($c) {
            return new Services\ExclusionManager($c);
        });
        
        // Controlador principal
        $container->singleton('file_sync.controller', function($c) {
            return new Controllers\FileSyncController($c);
        });
    }
    
    /**
     * Inicializar el módulo
     */
    public function boot(): void {
        // Registrar hooks
        $this->registerHooks();
        
        // Registrar rutas API
        $this->registerApiRoutes();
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
        // Crear directorios necesarios
        $this->createDirectories();
        
        // Crear tablas si es necesario
        $this->createTables();
        
        // Establecer capacidades
        $this->setupCapabilities();
        
        // Log de activación
        $this->log('FileSync module activated', 'info');
    }
    
    /**
     * Desactivar el módulo
     */
    public function deactivate(): void {
        // Limpiar archivos temporales
        $this->cleanupTempFiles();
        
        // Log de desactivación
        $this->log('FileSync module deactivated', 'info');
    }
    

    
    /**
     * Registrar hooks de WordPress
     */
    private function registerHooks(): void {
        // Agregar menú en admin
        add_action('admin_menu', [$this, 'addAdminMenu'], 20);
        
        // Encolar scripts y estilos
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        
        // AJAX handlers
        add_action('wp_ajax_sray_wpc_scan_files', [$this, 'ajaxScanFiles']);
        add_action('wp_ajax_sray_wpc_export_files', [$this, 'ajaxExportFiles']);
        add_action('wp_ajax_sray_wpc_import_files', [$this, 'ajaxImportFiles']);
        add_action('wp_ajax_sray_wpc_sync_status', [$this, 'ajaxSyncStatus']);
        
        // Cron para sincronización programada
        add_action('sray_wpc_scheduled_file_sync', [$this, 'executeScheduledSync']);
    }
    
    /**
     * Registrar rutas de la API REST
     */
    protected function registerApiRoutes(): void {
        add_action('rest_api_init', function() {
            // Escanear archivos
            register_rest_route('sray-wp-cloner/v1', '/files/scan', [
                'methods' => 'POST',
                'callback' => [$this, 'apiScanFiles'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            // Exportar archivos
            register_rest_route('sray-wp-cloner/v1', '/files/export', [
                'methods' => 'POST',
                'callback' => [$this, 'apiExportFiles'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            // Importar archivos
            register_rest_route('sray-wp-cloner/v1', '/files/import', [
                'methods' => 'POST',
                'callback' => [$this, 'apiImportFiles'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
            
            // Estado de sincronización
            register_rest_route('sray-wp-cloner/v1', '/files/sync-status', [
                'methods' => 'GET',
                'callback' => [$this, 'apiSyncStatus'],
                'permission_callback' => [$this, 'checkApiPermission'],
            ]);
        });
    }
    
    /**
     * Agregar menú en el admin
     */
    public function addAdminMenu(): void {
        add_submenu_page(
            'sray-wp-cloner',
            __('File Sync', 'sray-wp-cloner'),
            __('Files', 'sray-wp-cloner'),
            'manage_options',
            'sray-wp-cloner-files',
            [$this, 'renderAdminPage']
        );
    }
    
    /**
     * Renderizar página de administración
     */
    public function renderAdminPage(): void {
        $controller = $this->container->get('file_sync.controller');
        $controller->render();
    }
    
    /**
     * Encolar assets
     * 
     * @param string $hook
     */
    public function enqueueAssets(string $hook): void {
        if (strpos($hook, 'sray-wp-cloner-files') === false) {
            return;
        }
        
        // CSS específico del módulo
        wp_enqueue_style(
            'sray-wpc-file-sync',
            SRAY_WPC_PLUGIN_URL . 'modules/FileSync/assets/file-sync.css',
            ['sray-wpc-admin'],
            SRAY_WPC_VERSION
        );
        
        // JavaScript específico del módulo
        wp_enqueue_script(
            'sray-wpc-file-sync',
            SRAY_WPC_PLUGIN_URL . 'modules/FileSync/assets/file-sync.js',
            ['jquery', 'sray-wpc-admin'],
            SRAY_WPC_VERSION,
            true
        );
        
        // Localización
        wp_localize_script('sray-wpc-file-sync', 'srayFileSync', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('sray_wpc_file_sync'),
            'strings' => [
                'scanning' => __('Scanning files...', 'sray-wp-cloner'),
                'exporting' => __('Exporting files...', 'sray-wp-cloner'),
                'importing' => __('Importing files...', 'sray-wp-cloner'),
                'completed' => __('Operation completed', 'sray-wp-cloner'),
                'error' => __('An error occurred', 'sray-wp-cloner'),
                'confirmExport' => __('Are you sure you want to export selected files?', 'sray-wp-cloner'),
                'confirmImport' => __('This will overwrite existing files. Continue?', 'sray-wp-cloner'),
                'noFilesSelected' => __('Please select files to sync', 'sray-wp-cloner'),
            ],
            'maxFileSize' => wp_max_upload_size(),
            'chunkSize' => 2 * 1024 * 1024, // 2MB chunks
        ]);
    }
    
    /**
     * AJAX: Escanear archivos
     */
    public function ajaxScanFiles(): void {
        check_ajax_referer('sray_wpc_file_sync', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $scanner = $this->container->get('file_sync.scanner');
            
            $path = sanitize_text_field($_POST['path'] ?? '');
            $type = sanitize_text_field($_POST['type'] ?? 'all'); // all, uploads, themes, plugins
            
            $result = $scanner->scan($path, [
                'type' => $type,
                'calculate_size' => true,
                'check_modified' => true,
            ]);
            
            wp_send_json_success($result);
            
        } catch (\Exception $e) {
            wp_send_json_error([
                'message' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * AJAX: Exportar archivos
     */
    public function ajaxExportFiles(): void {
        check_ajax_referer('sray_wpc_file_sync', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $exporter = $this->container->get('file_sync.exporter');
            
            $files = json_decode(stripslashes($_POST['files'] ?? '[]'), true);
            $compress = isset($_POST['compress']) && $_POST['compress'] === 'true';
            $format = sanitize_text_field($_POST['format'] ?? 'zip'); // zip, tar, tar.gz
            
            $result = $exporter->export($files, [
                'compress' => $compress,
                'format' => $format,
                'chunk_size' => 50 * 1024 * 1024, // 50MB chunks
            ]);
            
            wp_send_json_success($result);
            
        } catch (\Exception $e) {
            wp_send_json_error([
                'message' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * AJAX: Importar archivos
     */
    public function ajaxImportFiles(): void {
        check_ajax_referer('sray_wpc_file_sync', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $importer = $this->container->get('file_sync.importer');
            
            // Manejar archivo subido o URL
            if (isset($_FILES['import_file'])) {
                $file = $_FILES['import_file'];
                $result = $importer->importFromFile($file, [
                    'overwrite' => isset($_POST['overwrite']),
                    'backup_first' => isset($_POST['backup_first']),
                ]);
            } elseif (isset($_POST['import_url'])) {
                $url = esc_url_raw($_POST['import_url']);
                $result = $importer->importFromUrl($url, [
                    'overwrite' => isset($_POST['overwrite']),
                    'backup_first' => isset($_POST['backup_first']),
                ]);
            } else {
                throw new \Exception('No import source specified');
            }
            
            wp_send_json_success($result);
            
        } catch (\Exception $e) {
            wp_send_json_error([
                'message' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * AJAX: Estado de sincronización
     */
    public function ajaxSyncStatus(): void {
        check_ajax_referer('sray_wpc_file_sync', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $synchronizer = $this->container->get('file_sync.synchronizer');
            
            $taskId = sanitize_text_field($_POST['task_id'] ?? '');
            
            if (empty($taskId)) {
                // Obtener estado general
                $status = $synchronizer->getOverallStatus();
            } else {
                // Obtener estado de tarea específica
                $status = $synchronizer->getTaskStatus($taskId);
            }
            
            wp_send_json_success($status);
            
        } catch (\Exception $e) {
            wp_send_json_error([
                'message' => $e->getMessage()
            ]);
        }
    }
    
    /**
     * Ejecutar sincronización programada
     */
    public function executeScheduledSync(): void {
        try {
            $synchronizer = $this->container->get('file_sync.synchronizer');
            $config = get_option('sray_wpc_file_sync_schedule', []);
            
            if (empty($config['enabled'])) {
                return;
            }
            
            $result = $synchronizer->sync($config['paths'] ?? [], [
                'direction' => $config['direction'] ?? 'push',
                'overwrite' => $config['overwrite'] ?? false,
                'delete_missing' => $config['delete_missing'] ?? false,
            ]);
            
            // Log resultado
            $this->log('Scheduled file sync completed', 'info', $result);
            
            // Enviar notificación si está configurado
            if (!empty($config['notify_email'])) {
                $this->sendSyncNotification($config['notify_email'], $result);
            }
            
        } catch (\Exception $e) {
            $this->log('Scheduled file sync failed: ' . $e->getMessage(), 'error');
        }
    }
    
    /**
     * Crear directorios necesarios
     */
    private function createDirectories(): void {
        $dirs = [
            SRAY_WPC_PLUGIN_DIR . 'storage/file-exports',
            SRAY_WPC_PLUGIN_DIR . 'storage/file-imports',
            SRAY_WPC_PLUGIN_DIR . 'storage/file-temp',
            SRAY_WPC_PLUGIN_DIR . 'storage/file-backups',
        ];
        
        foreach ($dirs as $dir) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
                
                // Agregar .htaccess para protección
                file_put_contents($dir . '/.htaccess', 'Deny from all');
            }
        }
    }
    
    /**
     * Crear tablas del módulo
     */
    private function createTables(): void {
        $database = $this->container->get('database');
        
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        
        // Tabla de historial de sincronización de archivos
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sray_wpc_file_sync_history (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            sync_type varchar(20) NOT NULL,
            direction varchar(10) NOT NULL,
            source_path text,
            destination_path text,
            files_count int(11) DEFAULT 0,
            files_size bigint(20) DEFAULT 0,
            status varchar(20) NOT NULL,
            started_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            details longtext,
            error_message text,
            user_id bigint(20) unsigned DEFAULT NULL,
            PRIMARY KEY (id),
            KEY sync_type (sync_type),
            KEY status (status),
            KEY started_at (started_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        // Tabla de archivos sincronizados
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sray_wpc_synced_files (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            file_path varchar(500) NOT NULL,
            file_hash varchar(64) DEFAULT NULL,
            file_size bigint(20) DEFAULT 0,
            last_modified datetime DEFAULT NULL,
            sync_status varchar(20) DEFAULT NULL,
            last_sync datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY file_path (file_path),
            KEY file_hash (file_hash),
            KEY sync_status (sync_status)
        ) $charset_collate;";
        
        dbDelta($sql);
    }
    
    /**
     * Configurar capacidades
     */
    private function setupCapabilities(): void {
        $role = get_role('administrator');
        if ($role) {
            $role->add_cap('sray_wpc_sync_files');
        }
    }
    
    /**
     * Limpiar archivos temporales
     */
    private function cleanupTempFiles(): void {
        $tempDir = SRAY_WPC_PLUGIN_DIR . 'storage/file-temp';
        
        if (file_exists($tempDir)) {
            $files = glob($tempDir . '/*');
            foreach ($files as $file) {
                if (is_file($file) && (time() - filemtime($file) > 86400)) {
                    @unlink($file);
                }
            }
        }
    }
    
    /**
     * Enviar notificación de sincronización
     * 
     * @param string $email
     * @param array $result
     */
    private function sendSyncNotification(string $email, array $result): void {
        $subject = __('File Sync Report - SRAY WP Cloner', 'sray-wp-cloner');
        
        $message = sprintf(
            __("File synchronization completed.\n\n" .
               "Status: %s\n" .
               "Files processed: %d\n" .
               "Total size: %s\n" .
               "Duration: %s seconds\n\n" .
               "Details:\n%s", 'sray-wp-cloner'),
            $result['status'] ?? 'Unknown',
            $result['files_count'] ?? 0,
            size_format($result['files_size'] ?? 0),
            $result['duration'] ?? 0,
            json_encode($result['details'] ?? [], JSON_PRETTY_PRINT)
        );
        
        wp_mail($email, $subject, $message);
    }
    
    /**
     * Verificar permisos de API
     * 
     * @return bool
     */
    public function checkApiPermission(): bool {
        // Verificar autenticación de API o capacidad de usuario
        $authManager = $this->container->get('auth');
        
        if ($authManager->isAuthenticated()) {
            return true;
        }
        
        return current_user_can('manage_options');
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
            $context['module'] = 'FileSync';
            $logger->log($level, $message, $context);
        }
    }
}
