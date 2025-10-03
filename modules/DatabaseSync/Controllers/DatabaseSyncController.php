<?php

namespace SrayWpCloner\Modules\DatabaseSync\Controllers;

use SrayWpCloner\Core\Container;

/**
 * Controlador para la interfaz de administración del módulo Database Sync
 * 
 * Maneja la renderización de vistas y el procesamiento de formularios
 * para la sincronización de base de datos.
 */
class DatabaseSyncController {
    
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
     * Renderizar la página principal del módulo
     */
    public function render(): void {
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'sray-wp-cloner'));
        }
        
        // Procesar formulario si se envió
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handleFormSubmission();
        }
        
        // Obtener datos necesarios para la vista
        $viewData = $this->prepareViewData();
        
        // Incluir la vista
        $this->loadView('main', $viewData);
    }
    
    /**
     * Preparar datos para la vista
     * 
     * @return array
     */
    private function prepareViewData(): array {
        global $wpdb;
        
        // Obtener lista de tablas
        $tables = $this->getDatabaseTables();
        
        // Obtener configuración del módulo
        $module = $this->container->get('module_manager')->get('database_sync');
        $config = $module->getConfig();
        
        // Obtener historial de sincronizaciones
        $syncHistory = $this->getSyncHistory();
        
        // Obtener conexiones remotas disponibles
        $remoteConnections = $this->getRemoteConnections();
        
        return [
            'tables' => $tables,
            'config' => $config,
            'sync_history' => $syncHistory,
            'database_size' => $this->getTotalDatabaseSize(),
            'table_prefix' => $wpdb->prefix,
            'remote_connections' => $remoteConnections,
        ];
    }
    
    /**
     * Obtener conexiones remotas activas
     * 
     * @return array
     */
    private function getRemoteConnections(): array {
        try {
            // Intentar obtener el ConnectionManager del módulo RemoteConnection
            if ($this->container->has('remote.connection_manager')) {
                $connectionManager = $this->container->get('remote.connection_manager');
                return $connectionManager->list(['status' => 'active']);
            }
        } catch (\Exception $e) {
            // Si el módulo no está disponible, retornar array vacío
        }
        
        return [];
    }
    
    /**
     * Obtener lista de tablas de la base de datos
     * 
     * @return array
     */
    private function getDatabaseTables(): array {
        global $wpdb;
        
        $tables = [];
        $results = $wpdb->get_results("SHOW TABLE STATUS", ARRAY_A);
        
        foreach ($results as $table) {
            $tables[] = [
                'name' => $table['Name'],
                'rows' => $table['Rows'],
                'size' => $this->formatBytes($table['Data_length'] + $table['Index_length']),
                'engine' => $table['Engine'],
                'collation' => $table['Collation'],
                'is_core' => $this->isCoreTable($table['Name']),
            ];
        }
        
        return $tables;
    }
    
    /**
     * Verificar si es una tabla del core de WordPress
     * 
     * @param string $tableName
     * @return bool
     */
    private function isCoreTable(string $tableName): bool {
        global $wpdb;
        
        $coreTables = [
            'commentmeta', 'comments', 'links', 'options',
            'postmeta', 'posts', 'term_relationships', 'term_taxonomy',
            'termmeta', 'terms', 'usermeta', 'users'
        ];
        
        foreach ($coreTables as $coreTable) {
            if ($tableName === $wpdb->prefix . $coreTable) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Obtener tamaño total de la base de datos
     * 
     * @return string
     */
    private function getTotalDatabaseSize(): string {
        global $wpdb;
        
        $result = $wpdb->get_row("
            SELECT 
                SUM(data_length + index_length) as total_size
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE()
        ");
        
        return $this->formatBytes($result->total_size ?? 0);
    }
    
    /**
     * Formatear bytes a formato legible
     * 
     * @param int $bytes
     * @return string
     */
    private function formatBytes(int $bytes): string {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $factor = floor((strlen($bytes) - 1) / 3);
        
        return sprintf("%.2f %s", $bytes / pow(1024, $factor), $units[$factor]);
    }
    
    /**
     * Obtener historial de sincronizaciones
     * 
     * @return array
     */
    private function getSyncHistory(): array {
        $history = get_option('sray_wpc_sync_history', []);
        
        // Limitar a las últimas 10 sincronizaciones
        return array_slice($history, -10);
    }
    
    /**
     * Manejar envío de formulario
     */
    private function handleFormSubmission(): void {
        // Verificar nonce
        if (!isset($_POST['_wpnonce']) || !wp_verify_nonce($_POST['_wpnonce'], 'sray_wpc_database_sync')) {
            wp_die(__('Security check failed', 'sray-wp-cloner'));
        }
        
        $action = $_POST['action'] ?? '';
        
        switch ($action) {
            case 'export':
                $this->handleExport();
                break;
            case 'import':
                $this->handleImport();
                break;
            case 'sync_database':
                $this->handleDatabaseSync();
                break;
            case 'save_settings':
                $this->handleSaveSettings();
                break;
        }
    }
    
    /**
     * Manejar exportación de base de datos
     */
    private function handleExport(): void {
        try {
            $exporter = $this->container->get('database_sync.exporter');
            
            $options = [
                'tables' => $_POST['tables'] ?? [],
                'compress' => isset($_POST['compress']),
                'exclude_spam' => isset($_POST['exclude_spam']),
                'exclude_transients' => isset($_POST['exclude_transients']),
            ];
            
            $result = $exporter->export($options);
            
            // Agregar al historial
            $this->addToHistory('export', $result);
            
            // Mostrar mensaje de éxito
            add_settings_error(
                'sray_wpc_messages',
                'export_success',
                __('Database exported successfully!', 'sray-wp-cloner'),
                'success'
            );
            
        } catch (\Exception $e) {
            add_settings_error(
                'sray_wpc_messages',
                'export_error',
                sprintf(__('Export failed: %s', 'sray-wp-cloner'), $e->getMessage()),
                'error'
            );
        }
    }
    
    /**
     * Manejar importación de base de datos
     */
    private function handleImport(): void {
        try {
            // Verificar archivo subido
            if (!isset($_FILES['import_file']) || $_FILES['import_file']['error'] !== UPLOAD_ERR_OK) {
                throw new \Exception(__('Please select a valid file to import', 'sray-wp-cloner'));
            }
            
            $uploadedFile = $_FILES['import_file'];
            
            // Validar extensión
            $extension = pathinfo($uploadedFile['name'], PATHINFO_EXTENSION);
            if (!in_array($extension, ['sql', 'gz'])) {
                throw new \Exception(__('Invalid file type. Only .sql and .sql.gz files are allowed', 'sray-wp-cloner'));
            }
            
            // Validar tamaño (max 100MB por defecto)
            $maxSize = 100 * 1024 * 1024; // 100MB
            if ($uploadedFile['size'] > $maxSize) {
                throw new \Exception(__('File too large. Maximum size is 100MB', 'sray-wp-cloner'));
            }
            
            $importer = $this->container->get('database_sync.importer');
            
            $options = [
                'create_backup' => isset($_POST['backup_first']),
                'update_urls' => isset($_POST['update_urls']),
                'old_url' => sanitize_text_field($_POST['old_url'] ?? ''),
                'new_url' => get_site_url(),
                'preserve_users' => isset($_POST['preserve_users']),
                'preserve_options' => isset($_POST['preserve_options']),
            ];
            
            $result = $importer->import($uploadedFile, $options);
            
            // Agregar al historial
            $this->addToHistory('import', $result);
            
            // Actualizar última importación
            update_option('sray_wpc_last_import', current_time('mysql'));
            
            // Mostrar mensaje de éxito
            add_settings_error(
                'sray_wpc_messages',
                'import_success',
                sprintf(
                    __('Database imported successfully! Tables: %d, Queries: %d, Time: %.2fs', 'sray-wp-cloner'),
                    $result['stats']['tables_processed'],
                    $result['stats']['queries_executed'],
                    $result['execution_time']
                ),
                'success'
            );
            
        } catch (\Exception $e) {
            add_settings_error(
                'sray_wpc_messages',
                'import_error',
                sprintf(__('Import failed: %s', 'sray-wp-cloner'), $e->getMessage()),
                'error'
            );
        }
    }
    
    /**
     * Manejar sincronización de base de datos con conexión remota
     */
    private function handleDatabaseSync(): void {
        try {
            // Validar datos del formulario
            if (empty($_POST['connection_id'])) {
                throw new \Exception(__('Please select a remote connection', 'sray-wp-cloner'));
            }
            
            if (empty($_POST['sync_direction'])) {
                throw new \Exception(__('Please select a sync direction', 'sray-wp-cloner'));
            }
            
            $connectionId = intval($_POST['connection_id']);
            $direction = sanitize_text_field($_POST['sync_direction']);
            $createBackup = isset($_POST['backup_first']);
            $updateUrls = isset($_POST['update_urls']);
            
            // Validar dirección
            if (!in_array($direction, ['push', 'pull'])) {
                throw new \Exception(__('Invalid sync direction', 'sray-wp-cloner'));
            }
            
            // Obtener el sincronizador del módulo RemoteConnection
            if (!$this->container->has('remote.sync')) {
                throw new \Exception(__('Remote synchronization service not available', 'sray-wp-cloner'));
            }
            
            $synchronizer = $this->container->get('remote.sync');
            
            // Ejecutar sincronización
            $options = [
                'backup_first' => $createBackup,
                'update_urls' => $updateUrls,
                'components' => ['database'], // Solo sincronizar base de datos
            ];
            
            if ($direction === 'push') {
                $result = $synchronizer->pushDatabase($connectionId, $options);
                $successMessage = __('Database pushed successfully to remote site!', 'sray-wp-cloner');
            } else {
                $result = $synchronizer->pullDatabase($connectionId, $options);
                $successMessage = __('Database pulled successfully from remote site!', 'sray-wp-cloner');
            }
            
            if (is_wp_error($result)) {
                throw new \Exception($result->get_error_message());
            }
            
            // Agregar al historial
            $this->addToHistory('sync_' . $direction, [
                'connection_id' => $connectionId,
                'direction' => $direction,
                'success' => true,
                'details' => $result,
            ]);
            
            // Mostrar mensaje de éxito
            add_settings_error(
                'sray_wpc_messages',
                'sync_success',
                $successMessage,
                'success'
            );
            
        } catch (\Exception $e) {
            add_settings_error(
                'sray_wpc_messages',
                'sync_error',
                sprintf(__('Synchronization failed: %s', 'sray-wp-cloner'), $e->getMessage()),
                'error'
            );
        }
    }
    
    /**
     * Guardar configuración del módulo
     */
    private function handleSaveSettings(): void {
        $module = $this->container->get('module_manager')->get('database_sync');
        
        $settings = [
            'batch_size' => intval($_POST['batch_size'] ?? 1000),
            'compression' => isset($_POST['compression']),
            'exclude_transients' => isset($_POST['exclude_transients']),
            'exclude_cache' => isset($_POST['exclude_cache']),
            'backup_before_import' => isset($_POST['backup_before_import']),
            'max_execution_time' => intval($_POST['max_execution_time'] ?? 300),
        ];
        
        foreach ($settings as $key => $value) {
            $module->setConfig($key, $value);
        }
        
        add_settings_error(
            'sray_wpc_messages',
            'settings_saved',
            __('Settings saved successfully!', 'sray-wp-cloner'),
            'success'
        );
    }
    
    /**
     * Agregar entrada al historial
     * 
     * @param string $type Tipo de operación
     * @param array $data Datos de la operación
     */
    private function addToHistory(string $type, array $data): void {
        $history = get_option('sray_wpc_sync_history', []);
        
        $history[] = [
            'type' => $type,
            'timestamp' => current_time('timestamp'),
            'user' => wp_get_current_user()->display_name,
            'data' => $data,
        ];
        
        // Mantener solo las últimas 50 entradas
        $history = array_slice($history, -50);
        
        update_option('sray_wpc_sync_history', $history);
    }
    
    /**
     * Cargar una vista
     * 
     * @param string $view Nombre de la vista
     * @param array $data Datos para la vista
     */
    private function loadView(string $view, array $data = []): void {
        extract($data);
        
        $viewFile = SRAY_WPC_PLUGIN_DIR . "modules/DatabaseSync/Views/{$view}.php";
        
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            echo '<div class="notice notice-error"><p>' . 
                 sprintf(__('View file not found: %s', 'sray-wp-cloner'), $view) . 
                 '</p></div>';
        }
    }
}
