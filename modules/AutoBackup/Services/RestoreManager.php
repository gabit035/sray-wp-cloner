<?php

namespace SrayWpCloner\Modules\AutoBackup\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Gestor de Restauración
 * 
 * Maneja la restauración de backups.
 */
class RestoreManager {
    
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
     * Restaurar backup
     * 
     * @param string $backupId
     * @param array $options
     * @return array
     */
    public function restore(string $backupId, array $options = []): array {
        $startTime = microtime(true);
        
        try {
            // Obtener información del backup
            $backup = $this->wpdb->get_row(
                $this->wpdb->prepare(
                    "SELECT * FROM {$this->backupsTable} WHERE backup_id = %s",
                    $backupId
                ),
                ARRAY_A
            );
            
            if (!$backup) {
                throw new Exception('Backup not found');
            }
            
            if (!file_exists($backup['filepath'])) {
                throw new Exception('Backup file not found');
            }
            
            $this->log('Starting restore', 'info', [
                'backup_id' => $backupId,
                'options' => $options
            ]);
            
            // Crear backup de seguridad antes de restaurar
            if ($options['create_safety_backup'] ?? true) {
                $this->log('Creating safety backup before restore', 'info');
                $backupEngine = $this->container->get('backup.engine');
                $backupEngine->createBackup([
                    'type' => 'pre_restore',
                    'description' => 'Safety backup before restore',
                ]);
            }
            
            // Descomprimir backup
            $tempDir = SRAY_WPC_PLUGIN_DIR . 'storage/backups/temp/restore_' . $backupId . '/';
            wp_mkdir_p($tempDir);
            
            $this->extractBackup($backup['filepath'], $tempDir, $backup['compression']);
            
            // Restaurar base de datos
            if ($options['restore_database'] ?? true) {
                $this->log('Restoring database', 'info');
                $this->restoreDatabase($tempDir);
            }
            
            // Restaurar archivos
            if ($options['restore_files'] ?? true) {
                $this->log('Restoring files', 'info');
                $this->restoreFiles($tempDir);
            }
            
            // Restaurar plugins
            if ($options['restore_plugins'] ?? false) {
                $this->log('Restoring plugins', 'info');
                $this->restorePlugins($tempDir);
            }
            
            // Restaurar themes
            if ($options['restore_themes'] ?? false) {
                $this->log('Restoring themes', 'info');
                $this->restoreThemes($tempDir);
            }
            
            // Limpiar archivos temporales
            $this->cleanupTempFiles($tempDir);
            
            $duration = round(microtime(true) - $startTime, 2);
            
            $this->log('Restore completed', 'info', [
                'backup_id' => $backupId,
                'duration' => $duration
            ]);
            
            return [
                'success' => true,
                'backup_id' => $backupId,
                'duration' => $duration,
                'message' => __('Backup restored successfully', 'sray-wp-cloner'),
            ];
            
        } catch (Exception $e) {
            $this->log('Restore failed', 'error', [
                'backup_id' => $backupId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            // Limpiar en caso de error
            if (isset($tempDir) && file_exists($tempDir)) {
                $this->cleanupTempFiles($tempDir);
            }
            
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * Extraer backup comprimido
     */
    private function extractBackup(string $filepath, string $targetDir, string $compression): void {
        switch ($compression) {
            case 'gzip':
                $this->extractGzip($filepath, $targetDir);
                break;
            case 'zip':
                $this->extractZip($filepath, $targetDir);
                break;
            case 'tar':
                $this->extractTar($filepath, $targetDir);
                break;
            default:
                throw new Exception('Unsupported compression format');
        }
    }
    
    private function extractZip(string $filepath, string $targetDir): void {
        $zip = new \ZipArchive();
        
        if ($zip->open($filepath) !== true) {
            throw new Exception('Failed to open zip file');
        }
        
        $zip->extractTo($targetDir);
        $zip->close();
    }
    
    private function extractGzip(string $filepath, string $targetDir): void {
        // Implementación básica con gzip
        $phar = new \PharData($filepath);
        $phar->extractTo($targetDir, null, true);
    }
    
    private function extractTar(string $filepath, string $targetDir): void {
        $phar = new \PharData($filepath);
        $phar->extractTo($targetDir, null, true);
    }
    
    /**
     * Restaurar base de datos
     */
    private function restoreDatabase(string $tempDir): void {
        $sqlFile = $tempDir . 'database.sql';
        
        if (!file_exists($sqlFile)) {
            throw new Exception('Database file not found in backup');
        }
        
        // Usar DatabaseImporter
        $dbImporter = $this->container->get('database.importer');
        $result = $dbImporter->import($sqlFile, [
            'skip_backup' => true, // Ya creamos backup de seguridad
        ]);
        
        if (!$result) {
            throw new Exception('Database restore failed');
        }
    }
    
    /**
     * Restaurar archivos
     */
    private function restoreFiles(string $tempDir): void {
        $filesArchive = $tempDir . 'files.zip';
        
        if (!file_exists($filesArchive)) {
            return; // No hay archivos en este backup
        }
        
        $uploadsDir = ABSPATH . 'wp-content/uploads';
        
        // Extraer archivos
        $zip = new \ZipArchive();
        if ($zip->open($filesArchive) === true) {
            $zip->extractTo($uploadsDir);
            $zip->close();
        }
    }
    
    /**
     * Restaurar plugins
     */
    private function restorePlugins(string $tempDir): void {
        $pluginsArchive = $tempDir . 'plugins.zip';
        
        if (!file_exists($pluginsArchive)) {
            return;
        }
        
        $zip = new \ZipArchive();
        if ($zip->open($pluginsArchive) === true) {
            $zip->extractTo(WP_PLUGIN_DIR);
            $zip->close();
        }
    }
    
    /**
     * Restaurar themes
     */
    private function restoreThemes(string $tempDir): void {
        $themesArchive = $tempDir . 'themes.zip';
        
        if (!file_exists($themesArchive)) {
            return;
        }
        
        $zip = new \ZipArchive();
        if ($zip->open($themesArchive) === true) {
            $zip->extractTo(get_theme_root());
            $zip->close();
        }
    }
    
    private function cleanupTempFiles(string $dir): void {
        if (!file_exists($dir)) {
            return;
        }
        
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        
        foreach ($files as $fileinfo) {
            $todo = ($fileinfo->isDir() ? 'rmdir' : 'unlink');
            $todo($fileinfo->getRealPath());
        }
        
        rmdir($dir);
    }
    
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'RestoreManager';
            $logger->log($level, $message, $context);
        }
    }
}
