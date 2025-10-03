<?php

namespace SrayWpCloner\Modules\AutoBackup\Controllers;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Controlador de Auto Backup
 */
class AutoBackupController {
    
    private $container;
    
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Render main view
     */
    public function render(): void {
        $data = [
            'backups' => $this->getBackupsList(),
            'config' => $this->getConfig(),
            'schedule_info' => $this->getScheduleInfo(),
            'storage_stats' => $this->getStorageStats(),
        ];
        
        require_once dirname(__DIR__) . '/Views/main.php';
    }
    
    /**
     * AJAX: Crear backup
     */
    public function ajaxCreateBackup(): void {
        try {
            $options = [
                'type' => 'manual',
                'database' => !empty($_POST['database']),
                'files' => !empty($_POST['files']),
                'plugins' => !empty($_POST['plugins']),
                'themes' => !empty($_POST['themes']),
                'compression' => sanitize_text_field($_POST['compression'] ?? 'gzip'),
                'description' => sanitize_textarea_field($_POST['description'] ?? ''),
            ];
            
            $backupEngine = $this->container->get('backup.engine');
            $result = $backupEngine->createBackup($options);
            
            wp_send_json_success($result);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Restaurar backup
     */
    public function ajaxRestoreBackup(): void {
        try {
            $backupId = sanitize_text_field($_POST['backup_id'] ?? '');
            
            if (empty($backupId)) {
                throw new Exception('Backup ID is required');
            }
            
            $options = [
                'restore_database' => !empty($_POST['restore_database']),
                'restore_files' => !empty($_POST['restore_files']),
                'restore_plugins' => !empty($_POST['restore_plugins']),
                'restore_themes' => !empty($_POST['restore_themes']),
                'create_safety_backup' => !empty($_POST['create_safety_backup']),
            ];
            
            $restoreManager = $this->container->get('backup.restore');
            $result = $restoreManager->restore($backupId, $options);
            
            wp_send_json_success($result);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Eliminar backup
     */
    public function ajaxDeleteBackup(): void {
        try {
            $backupId = sanitize_text_field($_POST['backup_id'] ?? '');
            
            if (empty($backupId)) {
                throw new Exception('Backup ID is required');
            }
            
            $backupEngine = $this->container->get('backup.engine');
            $backupEngine->deleteBackup($backupId);
            
            wp_send_json_success(['message' => 'Backup deleted successfully']);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Obtener lista de backups
     */
    public function ajaxGetBackupList(): void {
        try {
            $backups = $this->getBackupsList();
            wp_send_json_success(['backups' => $backups]);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Obtener estado del backup
     */
    public function ajaxGetBackupStatus(): void {
        try {
            $inProgress = get_transient('sray_wpc_backup_in_progress');
            
            wp_send_json_success([
                'in_progress' => $inProgress !== false,
            ]);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Guardar configuración
     */
    public function ajaxSaveBackupSettings(): void {
        try {
            $config = [
                'enabled' => !empty($_POST['enabled']),
                'schedule' => sanitize_text_field($_POST['schedule'] ?? 'daily'),
                'backup_database' => !empty($_POST['backup_database']),
                'backup_files' => !empty($_POST['backup_files']),
                'backup_plugins' => !empty($_POST['backup_plugins']),
                'backup_themes' => !empty($_POST['backup_themes']),
                'compression' => sanitize_text_field($_POST['compression'] ?? 'gzip'),
                'storage_destinations' => $_POST['storage_destinations'] ?? ['local'],
                'retention_days' => intval($_POST['retention_days'] ?? 30),
                'retention_count' => intval($_POST['retention_count'] ?? 10),
                'email_notifications' => !empty($_POST['email_notifications']),
                'email_on_success' => !empty($_POST['email_on_success']),
                'email_on_failure' => !empty($_POST['email_on_failure']),
                'notification_email' => sanitize_email($_POST['notification_email'] ?? get_option('admin_email')),
            ];
            
            update_option('sray_wpc_autobackup_settings', $config);
            
            // Reprogramar backups
            if ($this->container->has('backup.scheduler')) {
                $scheduler = $this->container->get('backup.scheduler');
                $scheduler->reschedule($config);
            }
            
            wp_send_json_success(['message' => 'Settings saved successfully']);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Probar conexión de almacenamiento
     */
    public function ajaxTestStorageConnection(): void {
        try {
            $destination = sanitize_text_field($_POST['destination'] ?? '');
            
            if (empty($destination)) {
                throw new Exception('Destination is required');
            }
            
            $storageManager = $this->container->get('backup.storage');
            $result = $storageManager->testConnection($destination);
            
            wp_send_json_success($result);
            
        } catch (Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * Obtener lista de backups
     */
    private function getBackupsList(): array {
        if (!$this->container->has('backup.engine')) {
            return [];
        }
        
        $backupEngine = $this->container->get('backup.engine');
        return $backupEngine->getBackups();
    }
    
    /**
     * Obtener configuración
     */
    private function getConfig(): array {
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
     * Obtener información del schedule
     */
    private function getScheduleInfo(): array {
        if (!$this->container->has('backup.scheduler')) {
            return [];
        }
        
        $scheduler = $this->container->get('backup.scheduler');
        return $scheduler->getScheduleInfo();
    }
    
    /**
     * Obtener estadísticas de almacenamiento
     */
    private function getStorageStats(): array {
        if (!$this->container->has('backup.retention')) {
            return [];
        }
        
        $retentionManager = $this->container->get('backup.retention');
        return $retentionManager->getStorageStats();
    }
}
