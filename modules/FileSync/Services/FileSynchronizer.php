<?php

namespace SrayWpCloner\Modules\FileSync\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Sincronizador de archivos
 * 
 * Orquesta la sincronización de archivos entre instalaciones,
 * coordinando scanner, exportador e importador.
 */
class FileSynchronizer {
    
    /** @var Container */
    private $container;
    
    /** @var array Tareas de sincronización activas */
    private $activeTasks = [];
    
    /** @var array Configuración de sincronización */
    private $config = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->loadConfig();
    }
    
    /**
     * Sincronizar archivos
     * 
     * @param array $paths Rutas a sincronizar
     * @param array $options Opciones de sincronización
     * @return array
     */
    public function sync(array $paths, array $options = []): array {
        $taskId = $this->generateTaskId();
        $startTime = microtime(true);
        
        // Opciones por defecto
        $options = wp_parse_args($options, [
            'direction' => 'push', // push, pull, bidirectional
            'mode' => 'incremental', // full, incremental, mirror
            'overwrite' => false,
            'delete_missing' => false,
            'backup_first' => true,
            'compress' => true,
            'exclude_patterns' => [],
            'dry_run' => false,
        ]);
        
        // Registrar tarea
        $this->activeTasks[$taskId] = [
            'id' => $taskId,
            'status' => 'running',
            'started_at' => current_time('mysql'),
            'progress' => 0,
            'message' => 'Initializing sync...',
        ];
        
        try {
            // Escanear archivos
            $scanResult = $this->scanFiles($paths, $options);
            $this->updateTaskProgress($taskId, 20, 'Files scanned');
            
            // Detectar cambios si es incremental
            if ($options['mode'] === 'incremental') {
                $changes = $this->detectChanges($scanResult, $options);
                $this->updateTaskProgress($taskId, 40, 'Changes detected');
            } else {
                $changes = ['all' => $scanResult['files']];
            }
            
            // Ejecutar sincronización según dirección
            switch ($options['direction']) {
                case 'push':
                    $result = $this->pushSync($changes, $options, $taskId);
                    break;
                    
                case 'pull':
                    $result = $this->pullSync($changes, $options, $taskId);
                    break;
                    
                case 'bidirectional':
                    $result = $this->bidirectionalSync($changes, $options, $taskId);
                    break;
                    
                default:
                    throw new Exception('Invalid sync direction: ' . $options['direction']);
            }
            
            // Actualizar registros de sincronización
            $this->updateSyncRecords($result, $options);
            $this->updateTaskProgress($taskId, 100, 'Sync completed');
            
            // Calcular estadísticas finales
            $duration = microtime(true) - $startTime;
            $stats = $this->calculateStats($result, $duration);
            
            // Marcar tarea como completada
            $this->activeTasks[$taskId]['status'] = 'completed';
            $this->activeTasks[$taskId]['completed_at'] = current_time('mysql');
            $this->activeTasks[$taskId]['stats'] = $stats;
            
            // Log de sincronización exitosa
            $this->log('Sync completed successfully', 'info', [
                'task_id' => $taskId,
                'stats' => $stats,
            ]);
            
            // Guardar en historial
            $this->saveToHistory($taskId, $result, $stats, $options);
            
            return [
                'success' => true,
                'task_id' => $taskId,
                'stats' => $stats,
                'details' => $result,
            ];
            
        } catch (Exception $e) {
            $this->activeTasks[$taskId]['status'] = 'failed';
            $this->activeTasks[$taskId]['error'] = $e->getMessage();
            
            $this->log('Sync failed', 'error', [
                'task_id' => $taskId,
                'error' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }
    
    /**
     * Push sync (enviar archivos)
     * 
     * @param array $changes
     * @param array $options
     * @param string $taskId
     * @return array
     */
    private function pushSync(array $changes, array $options, string $taskId): array {
        $this->updateTaskProgress($taskId, 50, 'Preparing files for push');
        
        $exporter = $this->container->get('file_sync.exporter');
        $result = [];
        
        // Preparar archivos para exportar
        $filesToExport = [];
        
        if (isset($changes['new'])) {
            $filesToExport = array_merge($filesToExport, $changes['new']);
        }
        
        if (isset($changes['modified'])) {
            $filesToExport = array_merge($filesToExport, $changes['modified']);
        }
        
        if (empty($filesToExport) && !$options['delete_missing']) {
            return ['message' => 'No files to sync'];
        }
        
        // Exportar archivos
        if (!empty($filesToExport)) {
            $this->updateTaskProgress($taskId, 60, 'Exporting files');
            
            $exportResult = $exporter->export($filesToExport, [
                'compress' => $options['compress'],
                'format' => 'zip',
            ]);
            
            $result['exported'] = $exportResult;
            $this->updateTaskProgress($taskId, 80, 'Files exported');
        }
        
        // Manejar archivos eliminados si está configurado
        if ($options['delete_missing'] && !empty($changes['deleted'])) {
            $result['to_delete'] = $changes['deleted'];
            $this->updateTaskProgress($taskId, 90, 'Marking files for deletion');
        }
        
        return $result;
    }
    
    /**
     * Pull sync (recibir archivos)
     * 
     * @param array $changes
     * @param array $options
     * @param string $taskId
     * @return array
     */
    private function pullSync(array $changes, array $options, string $taskId): array {
        $this->updateTaskProgress($taskId, 50, 'Preparing to receive files');
        
        $importer = $this->container->get('file_sync.importer');
        
        // Aquí normalmente se conectaría con un servidor remoto
        // Por ahora, simulamos con un archivo local
        
        if (isset($options['import_file'])) {
            $this->updateTaskProgress($taskId, 60, 'Importing files');
            
            $importResult = $importer->import($options['import_file'], [
                'overwrite' => $options['overwrite'],
                'backup_first' => $options['backup_first'],
            ]);
            
            $this->updateTaskProgress($taskId, 90, 'Files imported');
            
            return ['imported' => $importResult];
        }
        
        return ['message' => 'No import source specified'];
    }
    
    /**
     * Bidirectional sync
     * 
     * @param array $changes
     * @param array $options
     * @param string $taskId
     * @return array
     */
    private function bidirectionalSync(array $changes, array $options, string $taskId): array {
        $result = [];
        
        // Primero push
        $this->updateTaskProgress($taskId, 30, 'Pushing local changes');
        $pushResult = $this->pushSync($changes, $options, $taskId . '_push');
        $result['push'] = $pushResult;
        
        // Luego pull
        $this->updateTaskProgress($taskId, 60, 'Pulling remote changes');
        $pullResult = $this->pullSync($changes, $options, $taskId . '_pull');
        $result['pull'] = $pullResult;
        
        $this->updateTaskProgress($taskId, 90, 'Merging changes');
        
        return $result;
    }
    
    /**
     * Escanear archivos
     * 
     * @param array $paths
     * @param array $options
     * @return array
     */
    private function scanFiles(array $paths, array $options): array {
        $scanner = $this->container->get('file_sync.scanner');
        
        $scanOptions = [
            'calculate_size' => true,
            'check_modified' => true,
            'exclude_patterns' => $options['exclude_patterns'],
        ];
        
        if (empty($paths)) {
            // Escanear todo
            return $scanner->scan('', array_merge($scanOptions, ['type' => 'all']));
        }
        
        $result = ['files' => []];
        
        foreach ($paths as $path) {
            $scan = $scanner->scan($path, $scanOptions);
            $result['files'] = array_merge($result['files'], $scan['paths']);
        }
        
        return $result;
    }
    
    /**
     * Detectar cambios
     * 
     * @param array $scanResult
     * @param array $options
     * @return array
     */
    private function detectChanges(array $scanResult, array $options): array {
        $scanner = $this->container->get('file_sync.scanner');
        
        // Obtener estado anterior
        $previousState = $this->getPreviousSyncState();
        
        if (empty($previousState)) {
            // Primera sincronización, todos son nuevos
            return ['new' => $scanResult['files']];
        }
        
        // Comparar estados
        return $scanner->scanForChanges($scanResult['files'], $previousState);
    }
    
    /**
     * Obtener estado de sincronización anterior
     * 
     * @return array
     */
    private function getPreviousSyncState(): array {
        global $wpdb;
        
        $table = $wpdb->prefix . 'sray_wpc_synced_files';
        
        // Verificar si la tabla existe
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return [];
        }
        
        $results = $wpdb->get_results("
            SELECT file_path, file_hash, file_size, last_modified
            FROM {$table}
            WHERE sync_status = 'synced'
        ", ARRAY_A);
        
        $state = [];
        foreach ($results as $row) {
            $state[] = [
                'path' => $row['file_path'],
                'hash' => $row['file_hash'],
                'size' => (int) $row['file_size'],
                'modified' => strtotime($row['last_modified']),
            ];
        }
        
        return $state;
    }
    
    /**
     * Actualizar registros de sincronización
     * 
     * @param array $result
     * @param array $options
     */
    private function updateSyncRecords(array $result, array $options): void {
        global $wpdb;
        
        $table = $wpdb->prefix . 'sray_wpc_synced_files';
        
        // Verificar si la tabla existe
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return;
        }
        
        $now = current_time('mysql');
        
        // Actualizar archivos sincronizados
        if (isset($result['exported']['stats']['files_exported'])) {
            // Aquí se actualizarían los registros de archivos exportados
            // Por simplicidad, solo actualizamos el timestamp
            $wpdb->query("
                UPDATE {$table}
                SET last_sync = '{$now}',
                    sync_status = 'synced'
                WHERE sync_status = 'pending'
            ");
        }
    }
    
    /**
     * Calcular estadísticas
     * 
     * @param array $result
     * @param float $duration
     * @return array
     */
    private function calculateStats(array $result, float $duration): array {
        $stats = [
            'duration' => round($duration, 2),
            'files_processed' => 0,
            'total_size' => 0,
            'errors' => 0,
        ];
        
        // Calcular desde resultado de exportación
        if (isset($result['exported']['stats'])) {
            $stats['files_processed'] += $result['exported']['stats']['files_exported'];
            $stats['total_size'] += $result['exported']['stats']['total_size'];
        }
        
        // Calcular desde resultado de importación
        if (isset($result['imported']['stats'])) {
            $stats['files_processed'] += $result['imported']['stats']['files_imported'];
            $stats['total_size'] += $result['imported']['stats']['total_size'];
        }
        
        return $stats;
    }
    
    /**
     * Guardar en historial
     * 
     * @param string $taskId
     * @param array $result
     * @param array $stats
     * @param array $options
     */
    private function saveToHistory(string $taskId, array $result, array $stats, array $options): void {
        global $wpdb;
        
        $table = $wpdb->prefix . 'sray_wpc_file_sync_history';
        
        // Verificar si la tabla existe
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return;
        }
        
        $wpdb->insert($table, [
            'sync_type' => $options['mode'] ?? 'full',
            'direction' => $options['direction'] ?? 'push',
            'files_count' => $stats['files_processed'] ?? 0,
            'files_size' => $stats['total_size'] ?? 0,
            'status' => 'completed',
            'started_at' => $this->activeTasks[$taskId]['started_at'],
            'completed_at' => $this->activeTasks[$taskId]['completed_at'],
            'details' => json_encode($result),
            'user_id' => get_current_user_id(),
        ]);
    }
    
    /**
     * Obtener estado de tarea
     * 
     * @param string $taskId
     * @return array|null
     */
    public function getTaskStatus(string $taskId): ?array {
        return $this->activeTasks[$taskId] ?? null;
    }
    
    /**
     * Obtener estado general
     * 
     * @return array
     */
    public function getOverallStatus(): array {
        return [
            'active_tasks' => count($this->activeTasks),
            'tasks' => $this->activeTasks,
            'last_sync' => $this->getLastSyncInfo(),
            'config' => $this->config,
        ];
    }
    
    /**
     * Obtener información de última sincronización
     * 
     * @return array|null
     */
    private function getLastSyncInfo(): ?array {
        global $wpdb;
        
        $table = $wpdb->prefix . 'sray_wpc_file_sync_history';
        
        // Verificar si la tabla existe
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") !== $table) {
            return null;
        }
        
        $result = $wpdb->get_row("
            SELECT *
            FROM {$table}
            ORDER BY started_at DESC
            LIMIT 1
        ", ARRAY_A);
        
        return $result;
    }
    
    /**
     * Actualizar progreso de tarea
     * 
     * @param string $taskId
     * @param int $progress
     * @param string $message
     */
    private function updateTaskProgress(string $taskId, int $progress, string $message): void {
        if (isset($this->activeTasks[$taskId])) {
            $this->activeTasks[$taskId]['progress'] = $progress;
            $this->activeTasks[$taskId]['message'] = $message;
            $this->activeTasks[$taskId]['updated_at'] = current_time('mysql');
        }
    }
    
    /**
     * Generar ID de tarea único
     * 
     * @return string
     */
    private function generateTaskId(): string {
        return 'sync_' . uniqid() . '_' . time();
    }
    
    /**
     * Cargar configuración
     */
    private function loadConfig(): void {
        $this->config = get_option('sray_wpc_file_sync_config', [
            'auto_backup' => true,
            'compress_exports' => true,
            'chunk_size' => 50 * 1024 * 1024, // 50MB
            'max_retries' => 3,
            'timeout' => 300,
        ]);
    }
    
    /**
     * Guardar configuración
     * 
     * @param array $config
     */
    public function saveConfig(array $config): void {
        $this->config = array_merge($this->config, $config);
        update_option('sray_wpc_file_sync_config', $this->config);
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['component'] = 'FileSynchronizer';
            $logger->log($level, $message, $context);
        }
    }
}
