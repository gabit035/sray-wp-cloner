<?php

namespace SrayWpCloner\Modules\AutoBackup\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Motor de Backup
 * 
 * Orquesta la creación de backups completos o incrementales
 * del sitio WordPress.
 */
class BackupEngine {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var \wpdb
     */
    private $wpdb;
    
    /**
     * @var string Directorio de backups
     */
    private $backupDir;
    
    /**
     * @var string Tabla de backups
     */
    private $backupsTable;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        global $wpdb;
        $this->container = $container;
        $this->wpdb = $wpdb;
        $this->backupDir = SRAY_WPC_PLUGIN_DIR . 'storage/backups/';
        $this->backupsTable = $wpdb->prefix . 'sray_wpc_backups';
        
        // Crear directorio de backups si no existe
        if (!file_exists($this->backupDir)) {
            wp_mkdir_p($this->backupDir);
        }
    }
    
    /**
     * Crear backup completo
     * 
     * @param array $options
     * @return array
     * @throws Exception
     */
    public function createBackup(array $options = []): array {
        $startTime = microtime(true);
        
        // Opciones por defecto
        $defaults = [
            'type' => 'manual',
            'database' => true,
            'files' => true,
            'plugins' => false,
            'themes' => false,
            'compression' => 'gzip',
            'description' => '',
        ];
        
        $options = array_merge($defaults, $options);
        
        // Marcar backup en progreso
        set_transient('sray_wpc_backup_in_progress', true, HOUR_IN_SECONDS);
        
        try {
            // Generar ID único para el backup
            $backupId = $this->generateBackupId();
            
            // Crear directorio temporal para el backup
            $tempDir = $this->backupDir . 'temp/' . $backupId . '/';
            wp_mkdir_p($tempDir);
            
            $this->log('Starting backup creation', 'info', [
                'backup_id' => $backupId,
                'type' => $options['type'],
                'options' => $options
            ]);
            
            $backupFiles = [];
            $metadata = [
                'backup_id' => $backupId,
                'site_url' => get_site_url(),
                'site_name' => get_bloginfo('name'),
                'wp_version' => get_bloginfo('version'),
                'plugin_version' => SRAY_WPC_VERSION,
                'created_at' => current_time('mysql'),
                'created_by' => get_current_user_id(),
                'options' => $options,
            ];
            
            // Backup de base de datos
            if ($options['database']) {
                $this->log('Backing up database', 'info', ['backup_id' => $backupId]);
                $dbFile = $this->backupDatabase($tempDir, $metadata);
                $backupFiles['database'] = $dbFile;
                $metadata['database_size'] = filesize($tempDir . $dbFile);
            }
            
            // Backup de archivos
            if ($options['files']) {
                $this->log('Backing up files', 'info', ['backup_id' => $backupId]);
                $filesArchive = $this->backupFiles($tempDir, $metadata, $options);
                $backupFiles['files'] = $filesArchive;
                $metadata['files_size'] = filesize($tempDir . $filesArchive);
            }
            
            // Backup de plugins
            if ($options['plugins']) {
                $this->log('Backing up plugins', 'info', ['backup_id' => $backupId]);
                $pluginsArchive = $this->backupPlugins($tempDir, $metadata);
                $backupFiles['plugins'] = $pluginsArchive;
                $metadata['plugins_size'] = filesize($tempDir . $pluginsArchive);
            }
            
            // Backup de themes
            if ($options['themes']) {
                $this->log('Backing up themes', 'info', ['backup_id' => $backupId]);
                $themesArchive = $this->backupThemes($tempDir, $metadata);
                $backupFiles['themes'] = $themesArchive;
                $metadata['themes_size'] = filesize($tempDir . $themesArchive);
            }
            
            // Guardar metadata
            file_put_contents(
                $tempDir . 'metadata.json',
                json_encode($metadata, JSON_PRETTY_PRINT)
            );
            $backupFiles['metadata'] = 'metadata.json';
            
            // Comprimir todo
            $compressor = $this->container->get('backup.compressor');
            $finalArchive = $backupId . '.' . $options['compression'];
            $finalPath = $this->backupDir . $finalArchive;
            
            $this->log('Compressing backup', 'info', [
                'backup_id' => $backupId,
                'format' => $options['compression']
            ]);
            
            $compressor->compress($tempDir, $finalPath, $options['compression']);
            
            // Calcular checksum
            $checksum = md5_file($finalPath);
            $filesize = filesize($finalPath);
            
            // Limpiar archivos temporales
            $this->cleanupTempFiles($tempDir);
            
            // Guardar registro en BD
            $duration = round(microtime(true) - $startTime, 2);
            
            $backupRecord = [
                'backup_id' => $backupId,
                'type' => $options['type'],
                'filename' => $finalArchive,
                'filepath' => $finalPath,
                'size' => $filesize,
                'checksum' => $checksum,
                'compression' => $options['compression'],
                'description' => sanitize_text_field($options['description']),
                'metadata' => json_encode($metadata),
                'created_at' => current_time('mysql'),
                'duration' => $duration,
                'status' => 'completed',
            ];
            
            $this->wpdb->insert($this->backupsTable, $backupRecord);
            
            // Subir a destinos remotos si está configurado
            $this->uploadToRemoteDestinations($finalPath, $backupId);
            
            // Validar integridad del backup
            if ($this->container->has('backup.validator')) {
                $validator = $this->container->get('backup.validator');
                $validator->validate($finalPath, $checksum);
            }
            
            delete_transient('sray_wpc_backup_in_progress');
            
            $this->log('Backup created successfully', 'info', [
                'backup_id' => $backupId,
                'size' => $filesize,
                'duration' => $duration
            ]);
            
            return [
                'success' => true,
                'backup_id' => $backupId,
                'filename' => $finalArchive,
                'size' => $filesize,
                'size_formatted' => size_format($filesize),
                'duration' => $duration,
                'checksum' => $checksum,
                'message' => __('Backup created successfully', 'sray-wp-cloner'),
            ];
            
        } catch (Exception $e) {
            delete_transient('sray_wpc_backup_in_progress');
            
            // Limpiar archivos temporales en caso de error
            if (isset($tempDir) && file_exists($tempDir)) {
                $this->cleanupTempFiles($tempDir);
            }
            
            $this->log('Backup creation failed', 'error', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * Backup de base de datos
     * 
     * @param string $targetDir
     * @param array $metadata
     * @return string Nombre del archivo
     * @throws Exception
     */
    private function backupDatabase(string $targetDir, array &$metadata): string {
        // Usar el DatabaseExporter del módulo DatabaseSync
        $dbExporter = $this->container->get('database.exporter');
        
        $filename = 'database.sql';
        $filepath = $targetDir . $filename;
        
        // Obtener todas las tablas
        $tables = $this->wpdb->get_results('SHOW TABLES', ARRAY_N);
        $tableNames = array_column($tables, 0);
        
        // Exportar
        $result = $dbExporter->export($tableNames, $filepath);
        
        if (!$result) {
            throw new Exception('Database export failed');
        }
        
        // Agregar metadata
        $metadata['database_tables'] = count($tableNames);
        $metadata['table_names'] = $tableNames;
        
        return $filename;
    }
    
    /**
     * Backup de archivos
     * 
     * @param string $targetDir
     * @param array $metadata
     * @param array $options
     * @return string Nombre del archivo
     * @throws Exception
     */
    private function backupFiles(string $targetDir, array &$metadata, array $options): string {
        $filename = 'files.zip';
        $filepath = $targetDir . $filename;
        
        // Usar FileCompressor del módulo FileSync
        $compressor = $this->container->get('file.compressor');
        
        // Directorios a incluir
        $dirsToBackup = [
            ABSPATH . 'wp-content/uploads',
        ];
        
        // Exclusiones
        $exclusions = $this->getFileExclusions();
        
        $result = $compressor->compressMultiple(
            $dirsToBackup,
            $filepath,
            'zip',
            $exclusions
        );
        
        if (!$result) {
            throw new Exception('Files backup failed');
        }
        
        // Contar archivos
        $fileCount = 0;
        foreach ($dirsToBackup as $dir) {
            if (file_exists($dir)) {
                $fileCount += $this->countFiles($dir, $exclusions);
            }
        }
        
        $metadata['files_count'] = $fileCount;
        
        return $filename;
    }
    
    /**
     * Backup de plugins
     * 
     * @param string $targetDir
     * @param array $metadata
     * @return string Nombre del archivo
     * @throws Exception
     */
    private function backupPlugins(string $targetDir, array &$metadata): string {
        $filename = 'plugins.zip';
        $filepath = $targetDir . $filename;
        
        $pluginsDir = WP_PLUGIN_DIR;
        
        $compressor = $this->container->get('file.compressor');
        $result = $compressor->compress($pluginsDir, $filepath, 'zip');
        
        if (!$result) {
            throw new Exception('Plugins backup failed');
        }
        
        // Obtener lista de plugins activos
        $activePlugins = get_option('active_plugins', []);
        $metadata['active_plugins'] = $activePlugins;
        $metadata['plugins_count'] = count($activePlugins);
        
        return $filename;
    }
    
    /**
     * Backup de temas
     * 
     * @param string $targetDir
     * @param array $metadata
     * @return string Nombre del archivo
     * @throws Exception
     */
    private function backupThemes(string $targetDir, array &$metadata): string {
        $filename = 'themes.zip';
        $filepath = $targetDir . $filename;
        
        $themesDir = get_theme_root();
        
        $compressor = $this->container->get('file.compressor');
        $result = $compressor->compress($themesDir, $filepath, 'zip');
        
        if (!$result) {
            throw new Exception('Themes backup failed');
        }
        
        // Obtener tema activo
        $activeTheme = wp_get_theme();
        $metadata['active_theme'] = [
            'name' => $activeTheme->get('Name'),
            'version' => $activeTheme->get('Version'),
            'template' => $activeTheme->get_template(),
            'stylesheet' => $activeTheme->get_stylesheet(),
        ];
        
        return $filename;
    }
    
    /**
     * Subir backup a destinos remotos
     * 
     * @param string $filepath
     * @param string $backupId
     */
    private function uploadToRemoteDestinations(string $filepath, string $backupId): void {
        $config = get_option('sray_wpc_autobackup_settings', []);
        $destinations = $config['storage_destinations'] ?? ['local'];
        
        // Si solo es local, no hacer nada
        if ($destinations === ['local']) {
            return;
        }
        
        if ($this->container->has('backup.storage')) {
            $storageManager = $this->container->get('backup.storage');
            
            foreach ($destinations as $destination) {
                if ($destination === 'local') {
                    continue;
                }
                
                try {
                    $this->log('Uploading backup to ' . $destination, 'info', [
                        'backup_id' => $backupId
                    ]);
                    
                    $storageManager->upload($filepath, $destination, $backupId);
                    
                } catch (Exception $e) {
                    $this->log('Failed to upload to ' . $destination, 'error', [
                        'backup_id' => $backupId,
                        'error' => $e->getMessage()
                    ]);
                }
            }
        }
    }
    
    /**
     * Generar ID único para el backup
     * 
     * @return string
     */
    private function generateBackupId(): string {
        return sprintf(
            'backup-%s-%s',
            date('Y-m-d-His'),
            substr(md5(uniqid(rand(), true)), 0, 8)
        );
    }
    
    /**
     * Obtener exclusiones de archivos
     * 
     * @return array
     */
    private function getFileExclusions(): array {
        return [
            '*.log',
            '*.tmp',
            '*cache*',
            '*backup*',
            '*.sql',
            '*.sql.gz',
        ];
    }
    
    /**
     * Contar archivos en un directorio
     * 
     * @param string $dir
     * @param array $exclusions
     * @return int
     */
    private function countFiles(string $dir, array $exclusions = []): int {
        $count = 0;
        
        if (!file_exists($dir)) {
            return 0;
        }
        
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $count++;
            }
        }
        
        return $count;
    }
    
    /**
     * Limpiar archivos temporales
     * 
     * @param string $dir
     */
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
    
    /**
     * Obtener lista de backups
     * 
     * @param array $filters
     * @return array
     */
    public function getBackups(array $filters = []): array {
        $where = ['1=1'];
        $params = [];
        
        // Filtrar por tipo
        if (!empty($filters['type'])) {
            $where[] = 'type = %s';
            $params[] = $filters['type'];
        }
        
        // Filtrar por estado
        if (!empty($filters['status'])) {
            $where[] = 'status = %s';
            $params[] = $filters['status'];
        }
        
        // Límite
        $limit = !empty($filters['limit']) ? intval($filters['limit']) : 50;
        
        $whereClause = implode(' AND ', $where);
        
        $query = "SELECT * FROM {$this->backupsTable} WHERE {$whereClause} ORDER BY created_at DESC LIMIT {$limit}";
        
        if (!empty($params)) {
            $query = $this->wpdb->prepare($query, $params);
        }
        
        $backups = $this->wpdb->get_results($query, ARRAY_A);
        
        // Procesar backups
        foreach ($backups as &$backup) {
            $backup['metadata'] = json_decode($backup['metadata'], true);
            $backup['size_formatted'] = size_format($backup['size']);
            $backup['created_at_formatted'] = date_i18n(
                get_option('date_format') . ' ' . get_option('time_format'),
                strtotime($backup['created_at'])
            );
            $backup['file_exists'] = file_exists($backup['filepath']);
        }
        
        return $backups;
    }
    
    /**
     * Obtener un backup específico
     * 
     * @param string $backupId
     * @return array|null
     */
    public function getBackup(string $backupId): ?array {
        $backup = $this->wpdb->get_row(
            $this->wpdb->prepare(
                "SELECT * FROM {$this->backupsTable} WHERE backup_id = %s",
                $backupId
            ),
            ARRAY_A
        );
        
        if (!$backup) {
            return null;
        }
        
        $backup['metadata'] = json_decode($backup['metadata'], true);
        $backup['size_formatted'] = size_format($backup['size']);
        $backup['file_exists'] = file_exists($backup['filepath']);
        
        return $backup;
    }
    
    /**
     * Eliminar un backup
     * 
     * @param string $backupId
     * @return bool
     * @throws Exception
     */
    public function deleteBackup(string $backupId): bool {
        $backup = $this->getBackup($backupId);
        
        if (!$backup) {
            throw new Exception('Backup not found');
        }
        
        // Eliminar archivo
        if (file_exists($backup['filepath'])) {
            if (!unlink($backup['filepath'])) {
                throw new Exception('Failed to delete backup file');
            }
        }
        
        // Eliminar de BD
        $result = $this->wpdb->delete(
            $this->backupsTable,
            ['backup_id' => $backupId]
        );
        
        if ($result === false) {
            throw new Exception('Failed to delete backup record');
        }
        
        $this->log('Backup deleted', 'info', ['backup_id' => $backupId]);
        
        return true;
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
            $context['module'] = 'BackupEngine';
            $logger->log($level, $message, $context);
        }
    }
}
