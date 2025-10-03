<?php

namespace SrayWpCloner\Modules\SearchReplace\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Gestor de historial
 * 
 * Gestiona el historial de operaciones de búsqueda y reemplazo
 * y permite realizar rollback de operaciones.
 */
class HistoryManager {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var \wpdb
     */
    private $wpdb;
    
    /**
     * @var string Nombre de la tabla de historial
     */
    private $historyTable;
    
    /**
     * @var string Directorio de backups
     */
    private $backupDir;
    
    /**
     * @var int Días para mantener historial
     */
    private $retentionDays = 30;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        global $wpdb;
        $this->container = $container;
        $this->wpdb = $wpdb;
        $this->historyTable = $wpdb->prefix . 'sray_wpc_search_replace_history';
        $this->backupDir = SRAY_WPC_PLUGIN_DIR . 'storage/search-replace-backups';
        
        // Asegurar que el directorio de backups existe
        if (!file_exists($this->backupDir)) {
            wp_mkdir_p($this->backupDir);
        }
    }
    
    /**
     * Guardar operación en el historial
     * 
     * @param string $search
     * @param string $replace
     * @param string $mode
     * @param array $options
     * @param array $results
     * @return int|false
     */
    public function saveOperation(
        string $search,
        string $replace,
        string $mode,
        array $options,
        array $results
    ) {
        // Crear backup de los datos afectados si es posible
        $backupData = null;
        if ($options['create_backup'] ?? true) {
            $backupData = $this->createBackupData($mode, $options, $results);
        }
        
        // Preparar datos para guardar
        $data = [
            'search_text' => $search,
            'replace_text' => $replace,
            'mode' => $mode,
            'options' => json_encode($options),
            'results' => json_encode($results),
            'backup_data' => $backupData ? json_encode($backupData) : null,
            'user_id' => get_current_user_id(),
            'executed_at' => current_time('mysql'),
            'status' => 'completed',
            'reversible' => !empty($backupData),
        ];
        
        $result = $this->wpdb->insert($this->historyTable, $data);
        
        if ($result === false) {
            $this->log('Failed to save operation to history', 'error', [
                'error' => $this->wpdb->last_error,
            ]);
            return false;
        }
        
        $historyId = $this->wpdb->insert_id;
        
        // Limpiar historial antiguo
        $this->cleanupOldHistory();
        
        // Log
        $this->log('Operation saved to history', 'info', [
            'history_id' => $historyId,
            'mode' => $mode,
            'replacements' => $results['stats']['total_replacements'] ?? 0,
        ]);
        
        return $historyId;
    }
    
    /**
     * Obtener historial
     * 
     * @param int $limit
     * @param int $offset
     * @param array $filters
     * @return array
     */
    public function getHistory(int $limit = 50, int $offset = 0, array $filters = []): array {
        $where = ['1=1'];
        $params = [];
        
        // Filtrar por modo
        if (!empty($filters['mode'])) {
            $where[] = 'mode = %s';
            $params[] = $filters['mode'];
        }
        
        // Filtrar por usuario
        if (!empty($filters['user_id'])) {
            $where[] = 'user_id = %d';
            $params[] = $filters['user_id'];
        }
        
        // Filtrar por fecha
        if (!empty($filters['date_from'])) {
            $where[] = 'executed_at >= %s';
            $params[] = $filters['date_from'];
        }
        
        if (!empty($filters['date_to'])) {
            $where[] = 'executed_at <= %s';
            $params[] = $filters['date_to'];
        }
        
        // Filtrar por estado
        if (!empty($filters['status'])) {
            $where[] = 'status = %s';
            $params[] = $filters['status'];
        }
        
        // Filtrar por reversible
        if (isset($filters['reversible'])) {
            $where[] = 'reversible = %d';
            $params[] = $filters['reversible'] ? 1 : 0;
        }
        
        $whereClause = implode(' AND ', $where);
        
        // Query principal
        $query = "SELECT * FROM {$this->historyTable} 
                  WHERE {$whereClause} 
                  ORDER BY executed_at DESC 
                  LIMIT %d OFFSET %d";
        
        $params[] = $limit;
        $params[] = $offset;
        
        $items = $this->wpdb->get_results(
            $this->wpdb->prepare($query, $params),
            ARRAY_A
        );
        
        // Query para contar total
        $countQuery = "SELECT COUNT(*) FROM {$this->historyTable} WHERE {$whereClause}";
        
        if (count($params) > 2) {
            $countParams = array_slice($params, 0, -2);
            $total = $this->wpdb->get_var($this->wpdb->prepare($countQuery, $countParams));
        } else {
            $total = $this->wpdb->get_var($countQuery);
        }
        
        // Procesar items
        foreach ($items as &$item) {
            $item = $this->processHistoryItem($item);
        }
        
        return [
            'items' => $items,
            'total' => (int) $total,
            'limit' => $limit,
            'offset' => $offset,
            'pages' => ceil($total / $limit),
        ];
    }
    
    /**
     * Obtener item del historial
     * 
     * @param int $id
     * @return array|null
     */
    public function getHistoryItem(int $id): ?array {
        $item = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->historyTable} WHERE id = %d",
                $id
            ),
            ARRAY_A
        );
        
        if (!$item) {
            return null;
        }
        
        return $this->processHistoryItem($item);
    }
    
    /**
     * Realizar rollback
     * 
     * @param int $historyId
     * @return array
     */
    public function rollback(int $historyId): array {
        $result = [
            'success' => false,
            'message' => '',
            'details' => [],
        ];
        
        // Obtener item del historial
        $historyItem = $this->getHistoryItem($historyId);
        
        if (!$historyItem) {
            $result['message'] = 'History item not found';
            return $result;
        }
        
        // Verificar si es reversible
        if (!$historyItem['reversible']) {
            $result['message'] = 'This operation is not reversible';
            return $result;
        }
        
        // Verificar si ya fue revertido
        if ($historyItem['status'] === 'reverted') {
            $result['message'] = 'This operation has already been reverted';
            return $result;
        }
        
        try {
            // Realizar rollback según el modo
            if ($historyItem['mode'] === 'database') {
                $result = $this->rollbackDatabase($historyItem);
            } else {
                $result = $this->rollbackFiles($historyItem);
            }
            
            // Si el rollback fue exitoso, actualizar el estado
            if ($result['success']) {
                $this->updateHistoryStatus($historyId, 'reverted');
                
                // Crear entrada de rollback
                $this->saveRollbackEntry($historyId, $result);
            }
            
        } catch (Exception $e) {
            $result['message'] = 'Rollback failed: ' . $e->getMessage();
            $this->log('Rollback failed', 'error', [
                'history_id' => $historyId,
                'error' => $e->getMessage(),
            ]);
        }
        
        return $result;
    }
    
    /**
     * Rollback de base de datos
     * 
     * @param array $historyItem
     * @return array
     */
    private function rollbackDatabase(array $historyItem): array {
        $result = [
            'success' => false,
            'message' => '',
            'replacements' => 0,
        ];
        
        $backupData = $historyItem['backup_data'];
        
        if (empty($backupData['changes'])) {
            $result['message'] = 'No backup data available';
            return $result;
        }
        
        $totalReplacements = 0;
        $errors = [];
        
        // Revertir cada cambio
        foreach ($backupData['changes'] as $change) {
            try {
                $table = $change['table'];
                $primaryKey = $change['primary_key'];
                $rowId = $change['row_id'];
                $originalValues = $change['original_values'];
                
                // Actualizar la fila con los valores originales
                $updateResult = $this->wpdb->update(
                    $table,
                    $originalValues,
                    [$primaryKey => $rowId]
                );
                
                if ($updateResult !== false) {
                    $totalReplacements++;
                } else {
                    $errors[] = "Failed to revert row $rowId in table $table";
                }
                
            } catch (Exception $e) {
                $errors[] = $e->getMessage();
            }
        }
        
        if ($totalReplacements > 0) {
            $result['success'] = true;
            $result['message'] = "Reverted $totalReplacements database changes";
            $result['replacements'] = $totalReplacements;
            
            // Limpiar caché
            wp_cache_flush();
        } else {
            $result['message'] = 'No changes were reverted';
        }
        
        if (!empty($errors)) {
            $result['errors'] = $errors;
        }
        
        return $result;
    }
    
    /**
     * Rollback de archivos
     * 
     * @param array $historyItem
     * @return array
     */
    private function rollbackFiles(array $historyItem): array {
        $result = [
            'success' => false,
            'message' => '',
            'files_restored' => 0,
        ];
        
        $backupData = $historyItem['backup_data'];
        
        // Si hay archivo de backup
        if (!empty($backupData['backup_file']) && file_exists($backupData['backup_file'])) {
            if ($this->container->has('file_sync.importer')) {
                $importer = $this->container->get('file_sync.importer');
                
                try {
                    $importResult = $importer->import($backupData['backup_file'], [
                        'overwrite' => true,
                        'backup_first' => false,
                    ]);
                    
                    if ($importResult['success']) {
                        $result['success'] = true;
                        $result['message'] = 'Files restored from backup';
                        $result['files_restored'] = $importResult['files_imported'] ?? 0;
                    } else {
                        $result['message'] = 'Failed to restore files from backup';
                    }
                    
                } catch (Exception $e) {
                    $result['message'] = 'Restore failed: ' . $e->getMessage();
                }
            }
        }
        
        // Si hay cambios individuales guardados
        elseif (!empty($backupData['file_changes'])) {
            $restoredCount = 0;
            $errors = [];
            
            foreach ($backupData['file_changes'] as $fileChange) {
                $file = $fileChange['file'];
                $originalContent = $fileChange['original_content'];
                
                try {
                    if (file_put_contents($file, $originalContent) !== false) {
                        $restoredCount++;
                    } else {
                        $errors[] = "Failed to restore: $file";
                    }
                } catch (Exception $e) {
                    $errors[] = $e->getMessage();
                }
            }
            
            if ($restoredCount > 0) {
                $result['success'] = true;
                $result['message'] = "Restored $restoredCount files";
                $result['files_restored'] = $restoredCount;
            } else {
                $result['message'] = 'No files were restored';
            }
            
            if (!empty($errors)) {
                $result['errors'] = $errors;
            }
        } else {
            $result['message'] = 'No backup data available for files';
        }
        
        return $result;
    }
    
    /**
     * Crear datos de backup
     * 
     * @param string $mode
     * @param array $options
     * @param array $results
     * @return array|null
     */
    private function createBackupData(string $mode, array $options, array $results): ?array {
        $backupData = [
            'mode' => $mode,
            'timestamp' => time(),
            'changes' => [],
        ];
        
        if ($mode === 'database') {
            // Para base de datos, guardar los cambios realizados
            if (!empty($results['details'])) {
                foreach ($results['details'] as $table => $tableResults) {
                    // Aquí deberíamos tener los valores originales
                    // Esta información debería venir del SearchReplaceProcessor
                    if (!empty($tableResults['changes'])) {
                        foreach ($tableResults['changes'] as $change) {
                            $backupData['changes'][] = [
                                'table' => $table,
                                'primary_key' => $change['primary_key'] ?? 'id',
                                'row_id' => $change['row_id'],
                                'original_values' => $change['original_values'],
                            ];
                        }
                    }
                }
            }
            
            // Si hay archivo de backup de BD
            if (!empty($results['stats']['backup_file'])) {
                $backupData['backup_file'] = $results['stats']['backup_file'];
            }
        } else {
            // Para archivos, guardar ruta del backup
            if (!empty($results['stats']['backup_file'])) {
                $backupData['backup_file'] = $results['stats']['backup_file'];
            } elseif (!empty($results['details'])) {
                // Guardar contenido original de archivos pequeños
                foreach ($results['details'] as $file => $fileResults) {
                    if (file_exists($file) && filesize($file) < 1048576) { // 1MB
                        $backupData['file_changes'][] = [
                            'file' => $file,
                            'original_content' => file_get_contents($file),
                        ];
                    }
                }
            }
        }
        
        return !empty($backupData['changes']) || !empty($backupData['backup_file']) || !empty($backupData['file_changes']) 
            ? $backupData 
            : null;
    }
    
    /**
     * Actualizar estado del historial
     * 
     * @param int $id
     * @param string $status
     * @return bool
     */
    private function updateHistoryStatus(int $id, string $status): bool {
        $result = $this->wpdb->update(
            $this->historyTable,
            [
                'status' => $status,
                'updated_at' => current_time('mysql'),
            ],
            ['id' => $id]
        );
        
        return $result !== false;
    }
    
    /**
     * Guardar entrada de rollback
     * 
     * @param int $originalId
     * @param array $rollbackResult
     * @return int|false
     */
    private function saveRollbackEntry(int $originalId, array $rollbackResult) {
        $data = [
            'search_text' => 'ROLLBACK',
            'replace_text' => "Rollback of operation #$originalId",
            'mode' => 'rollback',
            'options' => json_encode(['original_id' => $originalId]),
            'results' => json_encode($rollbackResult),
            'user_id' => get_current_user_id(),
            'executed_at' => current_time('mysql'),
            'status' => 'completed',
            'reversible' => 0,
        ];
        
        $result = $this->wpdb->insert($this->historyTable, $data);
        
        return $result !== false ? $this->wpdb->insert_id : false;
    }
    
    /**
     * Limpiar historial antiguo
     */
    private function cleanupOldHistory(): void {
        // Obtener fecha límite
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-{$this->retentionDays} days"));
        
        // Obtener items antiguos con backups
        $oldItems = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT id, backup_data FROM {$this->historyTable} 
                 WHERE executed_at < %s AND backup_data IS NOT NULL",
                $cutoffDate
            ),
            ARRAY_A
        );
        
        // Eliminar archivos de backup asociados
        foreach ($oldItems as $item) {
            $backupData = json_decode($item['backup_data'], true);
            
            if (!empty($backupData['backup_file']) && file_exists($backupData['backup_file'])) {
                @unlink($backupData['backup_file']);
            }
        }
        
        // Eliminar registros antiguos
        $this->wpdb->query(
            $this->wpdb->prepare(
                "DELETE FROM {$this->historyTable} WHERE executed_at < %s",
                $cutoffDate
            )
        );
    }
    
    /**
     * Obtener estadísticas del historial
     * 
     * @return array
     */
    public function getStatistics(): array {
        $stats = [
            'total_operations' => 0,
            'database_operations' => 0,
            'file_operations' => 0,
            'total_replacements' => 0,
            'reversible_operations' => 0,
            'reverted_operations' => 0,
            'users' => [],
        ];
        
        // Total de operaciones
        $stats['total_operations'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->historyTable}"
        );
        
        // Por tipo
        $stats['database_operations'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->historyTable} WHERE mode = 'database'"
        );
        
        $stats['file_operations'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->historyTable} WHERE mode = 'files'"
        );
        
        // Reversibles
        $stats['reversible_operations'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->historyTable} WHERE reversible = 1"
        );
        
        // Revertidas
        $stats['reverted_operations'] = $this->wpdb->get_var(
            "SELECT COUNT(*) FROM {$this->historyTable} WHERE status = 'reverted'"
        );
        
        // Por usuario
        $userStats = $this->wpdb->get_results(
            "SELECT user_id, COUNT(*) as count 
             FROM {$this->historyTable} 
             GROUP BY user_id 
             ORDER BY count DESC 
             LIMIT 10",
            ARRAY_A
        );
        
        foreach ($userStats as $userStat) {
            $user = get_userdata($userStat['user_id']);
            $stats['users'][] = [
                'id' => $userStat['user_id'],
                'name' => $user ? $user->display_name : 'Unknown',
                'operations' => $userStat['count'],
            ];
        }
        
        // Total de reemplazos (estimado)
        $results = $this->wpdb->get_col(
            "SELECT results FROM {$this->historyTable} WHERE results IS NOT NULL"
        );
        
        foreach ($results as $resultJson) {
            $result = json_decode($resultJson, true);
            $stats['total_replacements'] += $result['stats']['total_replacements'] ?? 0;
        }
        
        return $stats;
    }
    
    /**
     * Exportar historial
     * 
     * @param array $filters
     * @return array
     */
    public function exportHistory(array $filters = []): array {
        $history = $this->getHistory(9999, 0, $filters);
        
        $export = [
            'exported_at' => current_time('mysql'),
            'total_items' => $history['total'],
            'items' => [],
        ];
        
        foreach ($history['items'] as $item) {
            // Remover datos sensibles o muy grandes
            unset($item['backup_data']);
            
            $export['items'][] = $item;
        }
        
        return $export;
    }
    
    /**
     * Procesar item del historial
     * 
     * @param array $item
     * @return array
     */
    private function processHistoryItem(array $item): array {
        // Decodificar JSON
        if (is_string($item['options'])) {
            $item['options'] = json_decode($item['options'], true) ?? [];
        }
        
        if (is_string($item['results'])) {
            $item['results'] = json_decode($item['results'], true) ?? [];
        }
        
        if (is_string($item['backup_data'])) {
            $item['backup_data'] = json_decode($item['backup_data'], true) ?? [];
        }
        
        // Convertir booleanos
        $item['reversible'] = (bool) $item['reversible'];
        
        // Agregar información del usuario
        $user = get_userdata($item['user_id']);
        $item['user_name'] = $user ? $user->display_name : 'Unknown';
        $item['user_email'] = $user ? $user->user_email : '';
        
        // Formatear fecha
        $item['executed_at_formatted'] = date_i18n(
            get_option('date_format') . ' ' . get_option('time_format'),
            strtotime($item['executed_at'])
        );
        
        // Tiempo transcurrido
        $item['time_ago'] = human_time_diff(
            strtotime($item['executed_at']),
            current_time('timestamp')
        ) . ' ago';
        
        // Resumen de resultados
        $item['summary'] = $this->generateSummary($item);
        
        return $item;
    }
    
    /**
     * Generar resumen
     * 
     * @param array $item
     * @return array
     */
    private function generateSummary(array $item): array {
        $summary = [
            'replacements' => $item['results']['stats']['total_replacements'] ?? 0,
            'affected_items' => 0,
            'duration' => $item['results']['duration'] ?? 0,
        ];
        
        if ($item['mode'] === 'database') {
            $summary['affected_items'] = $item['results']['stats']['tables_affected'] ?? 0;
            $summary['item_type'] = 'tables';
        } else {
            $summary['affected_items'] = $item['results']['stats']['files_affected'] ?? 0;
            $summary['item_type'] = 'files';
        }
        
        return $summary;
    }
    
    /**
     * Establecer días de retención
     * 
     * @param int $days
     */
    public function setRetentionDays(int $days): void {
        $this->retentionDays = $days;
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
            $context['module'] = 'HistoryManager';
            $logger->log($level, $message, $context);
        }
    }
}
