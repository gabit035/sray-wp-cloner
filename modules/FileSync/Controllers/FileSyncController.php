<?php

namespace SrayWpCloner\Modules\FileSync\Controllers;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Controlador principal del módulo FileSync
 * 
 * Maneja la interfaz de usuario y las acciones del módulo
 * de sincronización de archivos.
 */
class FileSyncController {
    
    /** @var Container */
    private $container;
    
    /** @var array Datos para la vista */
    private $viewData = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->processActions();
    }
    
    /**
     * Renderizar página principal
     */
    public function render(): void {
        // Preparar datos para la vista
        $this->prepareViewData();
        
        // Incluir la vista
        $this->includeView('main');
    }
    
    /**
     * Procesar acciones POST
     */
    private function processActions(): void {
        if (!isset($_POST['action']) || !check_admin_referer('sray_wpc_file_sync')) {
            return;
        }
        
        $action = sanitize_text_field($_POST['action']);
        
        try {
            switch ($action) {
                case 'scan':
                    $this->handleScan();
                    break;
                    
                case 'export':
                    $this->handleExport();
                    break;
                    
                case 'import':
                    $this->handleImport();
                    break;
                    
                case 'sync':
                    $this->handleSync();
                    break;
                    
                case 'save_settings':
                    $this->handleSaveSettings();
                    break;
                    
                case 'save_exclusions':
                    $this->handleSaveExclusions();
                    break;
            }
        } catch (Exception $e) {
            add_settings_error(
                'sray_wpc_messages',
                'action_error',
                $e->getMessage(),
                'error'
            );
        }
    }
    
    /**
     * Preparar datos para la vista
     */
    private function prepareViewData(): void {
        // Obtener estadísticas generales
        $scanner = $this->container->get('file_sync.scanner');
        $spaceUsage = $scanner->getSpaceUsage('all');
        
        // Obtener historial de sincronización
        $history = $this->getSyncHistory();
        
        // Obtener configuración
        $config = get_option('sray_wpc_file_sync_config', [
            'auto_backup' => true,
            'compress_exports' => true,
            'chunk_size' => 50,
            'exclude_cache' => true,
            'exclude_temp' => true,
        ]);
        
        // Obtener exclusiones
        $exclusions = get_option('sray_wpc_file_exclusions', []);
        
        // Obtener formatos de compresión disponibles
        $compressor = $this->container->get('file_sync.compressor');
        $compressionFormats = $compressor->getSupportedFormats();
        
        // Obtener última sincronización
        $lastSync = $this->getLastSync();
        
        // Obtener archivos grandes
        $largeFiles = $scanner->findLargeFiles(10 * 1024 * 1024); // > 10MB
        
        // Asignar datos a la vista
        $this->viewData = [
            'space_usage' => $spaceUsage,
            'history' => $history,
            'config' => $config,
            'exclusions' => $exclusions,
            'compression_formats' => $compressionFormats,
            'last_sync' => $lastSync,
            'large_files' => array_slice($largeFiles, 0, 10), // Top 10
            'messages' => settings_errors('sray_wpc_messages'),
        ];
    }
    
    /**
     * Manejar escaneo de archivos
     */
    private function handleScan(): void {
        $scanner = $this->container->get('file_sync.scanner');
        
        $type = sanitize_text_field($_POST['scan_type'] ?? 'all');
        $options = [
            'calculate_size' => true,
            'check_modified' => true,
        ];
        
        $result = $scanner->scan('', ['type' => $type] + $options);
        
        // Guardar resultado en transient para uso posterior
        set_transient('sray_wpc_last_scan', $result, HOUR_IN_SECONDS);
        
        add_settings_error(
            'sray_wpc_messages',
            'scan_success',
            sprintf(
                __('Scan completed: %d files found, total size: %s', 'sray-wp-cloner'),
                $result['stats']['total_files'],
                size_format($result['stats']['total_size'])
            ),
            'success'
        );
    }
    
    /**
     * Manejar exportación
     */
    private function handleExport(): void {
        $exporter = $this->container->get('file_sync.exporter');
        
        // Obtener archivos seleccionados o usar último escaneo
        $files = [];
        if (isset($_POST['selected_files'])) {
            $files = json_decode(stripslashes($_POST['selected_files']), true);
        } else {
            $lastScan = get_transient('sray_wpc_last_scan');
            if ($lastScan) {
                $files = $lastScan['paths'];
            }
        }
        
        if (empty($files)) {
            throw new Exception(__('No files selected for export', 'sray-wp-cloner'));
        }
        
        $options = [
            'format' => sanitize_text_field($_POST['export_format'] ?? 'zip'),
            'compress' => isset($_POST['compress']),
            'chunk_size' => isset($_POST['split_archives']) ? 50 * 1024 * 1024 : 0,
        ];
        
        $result = $exporter->export($files, $options);
        
        // Guardar información de exportación
        $this->saveExportInfo($result);
        
        add_settings_error(
            'sray_wpc_messages',
            'export_success',
            sprintf(
                __('Export completed: %d files exported, size: %s', 'sray-wp-cloner'),
                $result['stats']['files_exported'],
                size_format($result['stats']['total_size'])
            ),
            'success'
        );
    }
    
    /**
     * Manejar importación
     */
    private function handleImport(): void {
        $importer = $this->container->get('file_sync.importer');
        
        // Verificar archivo subido
        if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
            throw new Exception(__('Please select a valid file to import', 'sray-wp-cloner'));
        }
        
        $options = [
            'overwrite' => isset($_POST['overwrite_existing']),
            'backup_first' => isset($_POST['backup_first']),
            'dry_run' => isset($_POST['dry_run']),
        ];
        
        $result = $importer->importFromFile($_FILES['import_file'], $options);
        
        add_settings_error(
            'sray_wpc_messages',
            'import_success',
            sprintf(
                __('Import completed: %d files imported, %d skipped', 'sray-wp-cloner'),
                $result['stats']['files_imported'],
                $result['stats']['files_skipped']
            ),
            'success'
        );
    }
    
    /**
     * Manejar sincronización
     */
    private function handleSync(): void {
        $synchronizer = $this->container->get('file_sync.synchronizer');
        
        $paths = isset($_POST['sync_paths']) ? array_map('sanitize_text_field', $_POST['sync_paths']) : [];
        
        $options = [
            'direction' => sanitize_text_field($_POST['sync_direction'] ?? 'push'),
            'mode' => sanitize_text_field($_POST['sync_mode'] ?? 'incremental'),
            'overwrite' => isset($_POST['overwrite']),
            'delete_missing' => isset($_POST['delete_missing']),
            'compress' => isset($_POST['compress']),
        ];
        
        $result = $synchronizer->sync($paths, $options);
        
        add_settings_error(
            'sray_wpc_messages',
            'sync_success',
            sprintf(
                __('Synchronization completed: %d files processed in %.2fs', 'sray-wp-cloner'),
                $result['stats']['files_processed'],
                $result['stats']['duration']
            ),
            'success'
        );
    }
    
    /**
     * Manejar guardado de configuración
     */
    private function handleSaveSettings(): void {
        $config = [
            'auto_backup' => isset($_POST['auto_backup']),
            'compress_exports' => isset($_POST['compress_exports']),
            'chunk_size' => intval($_POST['chunk_size'] ?? 50),
            'exclude_cache' => isset($_POST['exclude_cache']),
            'exclude_temp' => isset($_POST['exclude_temp']),
            'max_file_size' => intval($_POST['max_file_size'] ?? 100),
            'notification_email' => sanitize_email($_POST['notification_email'] ?? ''),
        ];
        
        update_option('sray_wpc_file_sync_config', $config);
        
        add_settings_error(
            'sray_wpc_messages',
            'settings_saved',
            __('Settings saved successfully', 'sray-wp-cloner'),
            'success'
        );
    }
    
    /**
     * Manejar guardado de exclusiones
     */
    private function handleSaveExclusions(): void {
        $exclusionManager = $this->container->get('file_sync.exclusions');
        
        $exclusions = [
            'patterns' => array_filter(array_map('trim', explode("\n", $_POST['exclusion_patterns'] ?? ''))),
            'extensions' => array_filter(array_map('trim', explode(',', $_POST['excluded_extensions'] ?? ''))),
            'directories' => array_filter(array_map('trim', explode("\n", $_POST['excluded_directories'] ?? ''))),
            'files' => array_filter(array_map('trim', explode("\n", $_POST['excluded_files'] ?? ''))),
        ];
        
        $exclusionManager->saveCustomExclusions($exclusions);
        
        add_settings_error(
            'sray_wpc_messages',
            'exclusions_saved',
            __('Exclusion rules saved successfully', 'sray-wp-cloner'),
            'success'
        );
    }
    
    /**
     * Obtener historial de sincronización
     * 
     * @return array
     */
    private function getSyncHistory(): array {
        global $wpdb;
        
        $table = $wpdb->prefix . 'sray_wpc_file_sync_history';
        
        // Verificar si la tabla existe
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return [];
        }
        
        return $wpdb->get_results("
            SELECT *
            FROM {$table}
            ORDER BY started_at DESC
            LIMIT 20
        ", ARRAY_A);
    }
    
    /**
     * Obtener última sincronización
     * 
     * @return array|null
     */
    private function getLastSync(): ?array {
        $history = $this->getSyncHistory();
        return !empty($history) ? $history[0] : null;
    }
    
    /**
     * Guardar información de exportación
     * 
     * @param array $result
     */
    private function saveExportInfo(array $result): void {
        global $wpdb;
        
        $table = $wpdb->prefix . 'sray_wpc_file_sync_history';
        
        // Verificar si la tabla existe
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return;
        }
        
        $wpdb->insert($table, [
            'sync_type' => 'export',
            'direction' => 'push',
            'files_count' => $result['stats']['files_exported'] ?? 0,
            'files_size' => $result['stats']['total_size'] ?? 0,
            'status' => 'completed',
            'started_at' => current_time('mysql'),
            'completed_at' => current_time('mysql'),
            'details' => json_encode($result),
            'user_id' => get_current_user_id(),
        ]);
    }
    
    /**
     * Incluir vista
     * 
     * @param string $view Nombre de la vista
     */
    private function includeView(string $view): void {
        $viewFile = dirname(__DIR__) . '/Views/' . $view . '.php';
        
        if (!file_exists($viewFile)) {
            echo '<div class="error"><p>' . 
                 sprintf(__('View file not found: %s', 'sray-wp-cloner'), $view) . 
                 '</p></div>';
            return;
        }
        
        // Extraer datos para la vista
        extract($this->viewData);
        
        // Incluir el archivo de vista
        include $viewFile;
    }
}
