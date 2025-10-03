<?php

namespace SrayWpCloner\Modules\AutoBackup\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Gestor de Retención de Backups
 * 
 * Aplica políticas de retención para mantener solo los backups necesarios.
 */
class RetentionManager {
    
    private $container;
    private $wpdb;
    private $backupsTable;
    
    public function __construct(Container $container) {
        global $wpdb;
        $this->container = $container;
        $this->wpdb = $wpdb;
        $this->backupsTable = $wpdb->prefix . 'sray_wpc_backups';
    }
    
    /**
     * Aplicar política de retención
     * 
     * @return array
     */
    public function applyPolicy(): array {
        $config = $this->getConfig();
        $deleted = [];
        
        // Política por días
        if (!empty($config['retention_days'])) {
            $deleted = array_merge($deleted, $this->deleteOldBackups($config['retention_days']));
        }
        
        // Política por cantidad
        if (!empty($config['retention_count'])) {
            $deleted = array_merge($deleted, $this->deleteExcessBackups($config['retention_count']));
        }
        
        $this->log('Retention policy applied', 'info', [
            'deleted_count' => count($deleted),
            'deleted_backups' => $deleted
        ]);
        
        return $deleted;
    }
    
    /**
     * Eliminar backups antiguos
     * 
     * @param int $days
     * @return array IDs de backups eliminados
     */
    private function deleteOldBackups(int $days): array {
        $cutoffDate = date('Y-m-d H:i:s', strtotime("-$days days"));
        
        $oldBackups = $this->wpdb->get_results(
            $this->wpdb->prepare(
                "SELECT backup_id, filepath FROM {$this->backupsTable} 
                 WHERE created_at < %s AND type = 'scheduled'",
                $cutoffDate
            ),
            ARRAY_A
        );
        
        $deleted = [];
        
        foreach ($oldBackups as $backup) {
            try {
                // Eliminar archivo
                if (file_exists($backup['filepath'])) {
                    unlink($backup['filepath']);
                }
                
                // Eliminar registro
                $this->wpdb->delete(
                    $this->backupsTable,
                    ['backup_id' => $backup['backup_id']]
                );
                
                $deleted[] = $backup['backup_id'];
                
            } catch (Exception $e) {
                $this->log('Failed to delete old backup', 'error', [
                    'backup_id' => $backup['backup_id'],
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return $deleted;
    }
    
    /**
     * Eliminar backups excedentes
     * 
     * @param int $keepCount
     * @return array IDs de backups eliminados
     */
    private function deleteExcessBackups(int $keepCount): array {
        // Obtener backups programados ordenados por fecha
        $backups = $this->wpdb->get_results(
            "SELECT backup_id, filepath FROM {$this->backupsTable} 
             WHERE type = 'scheduled'
             ORDER BY created_at DESC",
            ARRAY_A
        );
        
        // Si tenemos menos de los requeridos, no eliminar nada
        if (count($backups) <= $keepCount) {
            return [];
        }
        
        // Eliminar los más antiguos
        $toDelete = array_slice($backups, $keepCount);
        $deleted = [];
        
        foreach ($toDelete as $backup) {
            try {
                if (file_exists($backup['filepath'])) {
                    unlink($backup['filepath']);
                }
                
                $this->wpdb->delete(
                    $this->backupsTable,
                    ['backup_id' => $backup['backup_id']]
                );
                
                $deleted[] = $backup['backup_id'];
                
            } catch (Exception $e) {
                $this->log('Failed to delete excess backup', 'error', [
                    'backup_id' => $backup['backup_id'],
                    'error' => $e->getMessage()
                ]);
            }
        }
        
        return $deleted;
    }
    
    /**
     * Calcular espacio usado por backups
     * 
     * @return array
     */
    public function getStorageStats(): array {
        $backups = $this->wpdb->get_results(
            "SELECT size FROM {$this->backupsTable}",
            ARRAY_A
        );
        
        $totalSize = array_sum(array_column($backups, 'size'));
        
        return [
            'total_backups' => count($backups),
            'total_size' => $totalSize,
            'total_size_formatted' => size_format($totalSize),
        ];
    }
    
    private function getConfig(): array {
        return get_option('sray_wpc_autobackup_settings', [
            'retention_days' => 30,
            'retention_count' => 10,
        ]);
    }
    
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'RetentionManager';
            $logger->log($level, $message, $context);
        }
    }
}
