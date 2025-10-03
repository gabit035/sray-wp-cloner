<?php

namespace SrayWpCloner\Modules\FileSync\Services;

use SrayWpCloner\Core\Container;
use ZipArchive;
use Exception;

/**
 * Importador de archivos
 * 
 * Maneja la importación de archivos y directorios exportados,
 * con soporte para múltiples formatos y restauración segura.
 */
class FileImporter {
    
    /** @var Container */
    private $container;
    
    /** @var string Directorio de importación */
    private $importDir;
    
    /** @var string Directorio temporal */
    private $tempDir;
    
    /** @var array Estadísticas de importación */
    private $stats = [
        'files_imported' => 0,
        'files_skipped' => 0,
        'files_overwritten' => 0,
        'total_size' => 0,
        'import_time' => 0,
        'errors' => [],
    ];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->importDir = SRAY_WPC_PLUGIN_DIR . 'storage/file-imports';
        $this->tempDir = SRAY_WPC_PLUGIN_DIR . 'storage/file-temp';
        $this->ensureDirectories();
    }
    
    /**
     * Importar desde archivo
     * 
     * @param array $file Archivo subido ($_FILES)
     * @param array $options Opciones de importación
     * @return array
     */
    public function importFromFile(array $file, array $options = []): array {
        // Validar archivo subido
        if ($file['error'] !== UPLOAD_ERR_OK) {
            throw new Exception('File upload failed with error code: ' . $file['error']);
        }
        
        // Mover archivo a directorio de importación
        $importFile = $this->importDir . '/' . uniqid('import_') . '_' . $file['name'];
        
        if (!move_uploaded_file($file['tmp_name'], $importFile)) {
            throw new Exception('Failed to move uploaded file');
        }
        
        try {
            return $this->import($importFile, $options);
        } finally {
            // Limpiar archivo temporal
            @unlink($importFile);
        }
    }
    
    /**
     * Importar desde URL
     * 
     * @param string $url URL del archivo
     * @param array $options Opciones de importación
     * @return array
     */
    public function importFromUrl(string $url, array $options = []): array {
        // Descargar archivo
        $importFile = $this->downloadFile($url);
        
        try {
            return $this->import($importFile, $options);
        } finally {
            // Limpiar archivo temporal
            @unlink($importFile);
        }
    }
    
    /**
     * Importar archivo
     * 
     * @param string $file Ruta del archivo
     * @param array $options Opciones
     * @return array
     */
    public function import(string $file, array $options = []): array {
        $startTime = microtime(true);
        $this->resetStats();
        
        // Opciones por defecto
        $options = wp_parse_args($options, [
            'overwrite' => false,
            'backup_first' => true,
            'preserve_permissions' => true,
            'validate_files' => true,
            'dry_run' => false,
            'target_path' => null, // null = ubicación original
            'skip_errors' => true,
        ]);
        
        try {
            // Validar archivo
            if (!file_exists($file)) {
                throw new Exception('Import file does not exist: ' . $file);
            }
            
            // Detectar formato
            $format = $this->detectFormat($file);
            
            // Crear backup si está configurado
            if ($options['backup_first'] && !$options['dry_run']) {
                $this->createBackup($options);
            }
            
            // Extraer archivos según formato
            $extractedFiles = $this->extractFiles($file, $format, $options);
            
            // Procesar manifest si existe
            $manifest = $this->processManifest($extractedFiles);
            
            // Importar archivos extraídos
            $result = $this->processExtractedFiles($extractedFiles, $manifest, $options);
            
            $this->stats['import_time'] = microtime(true) - $startTime;
            
            // Log de importación exitosa
            $this->log('Files imported successfully', 'info', $this->stats);
            
            return [
                'success' => true,
                'message' => 'Files imported successfully',
                'stats' => $this->stats,
                'manifest' => $manifest,
            ];
            
        } catch (Exception $e) {
            $this->stats['errors'][] = $e->getMessage();
            $this->log('Import failed: ' . $e->getMessage(), 'error');
            
            // Intentar restaurar backup si falló
            if ($options['backup_first'] && !$options['dry_run']) {
                $this->attemptRestore();
            }
            
            throw $e;
        } finally {
            // Limpiar archivos temporales
            $this->cleanup($extractedFiles ?? []);
        }
    }
    
    /**
     * Extraer archivos del archivo comprimido
     * 
     * @param string $file
     * @param string $format
     * @param array $options
     * @return array
     */
    private function extractFiles(string $file, string $format, array $options): array {
        $extractDir = $this->tempDir . '/' . uniqid('extract_');
        wp_mkdir_p($extractDir);
        
        switch ($format) {
            case 'zip':
                $files = $this->extractZip($file, $extractDir);
                break;
                
            case 'tar':
            case 'tar.gz':
                $files = $this->extractTar($file, $extractDir);
                break;
                
            default:
                throw new Exception('Unsupported file format: ' . $format);
        }
        
        return [
            'directory' => $extractDir,
            'files' => $files,
        ];
    }
    
    /**
     * Extraer archivo ZIP
     * 
     * @param string $zipFile
     * @param string $extractDir
     * @return array
     */
    private function extractZip(string $zipFile, string $extractDir): array {
        $zip = new ZipArchive();
        
        if ($zip->open($zipFile) !== true) {
            throw new Exception('Cannot open ZIP file: ' . $zipFile);
        }
        
        $files = [];
        
        // Obtener lista de archivos
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $files[] = [
                'name' => $stat['name'],
                'size' => $stat['size'],
                'modified' => $stat['mtime'],
            ];
        }
        
        // Extraer todos los archivos
        if (!$zip->extractTo($extractDir)) {
            throw new Exception('Failed to extract ZIP file');
        }
        
        $zip->close();
        
        return $files;
    }
    
    /**
     * Extraer archivo TAR
     * 
     * @param string $tarFile
     * @param string $extractDir
     * @return array
     */
    private function extractTar(string $tarFile, string $extractDir): array {
        if (!class_exists('PharData')) {
            throw new Exception('PharData class not available. Cannot extract TAR archives.');
        }
        
        try {
            $tar = new \PharData($tarFile);
            $tar->extractTo($extractDir);
            
            $files = [];
            $iterator = new \RecursiveIteratorIterator($tar);
            
            foreach ($iterator as $file) {
                $files[] = [
                    'name' => $file->getFilename(),
                    'size' => $file->getSize(),
                    'modified' => $file->getMTime(),
                ];
            }
            
            return $files;
            
        } catch (Exception $e) {
            throw new Exception('Failed to extract TAR file: ' . $e->getMessage());
        }
    }
    
    /**
     * Procesar archivos extraídos
     * 
     * @param array $extracted
     * @param array|null $manifest
     * @param array $options
     * @return array
     */
    private function processExtractedFiles(array $extracted, ?array $manifest, array $options): array {
        $extractDir = $extracted['directory'];
        $result = [
            'imported' => [],
            'skipped' => [],
            'errors' => [],
        ];
        
        // Obtener lista de archivos a procesar
        $filesToProcess = $this->getFilesToProcess($extractDir, $manifest);
        
        foreach ($filesToProcess as $file) {
            try {
                $sourcePath = $extractDir . '/' . $file['relative_path'];
                $targetPath = $this->determineTargetPath($file, $options);
                
                // Verificar si debe ser procesado
                if (!$this->shouldProcessFile($sourcePath, $targetPath, $options)) {
                    $result['skipped'][] = $file['relative_path'];
                    $this->stats['files_skipped']++;
                    continue;
                }
                
                // Si es dry run, solo simular
                if ($options['dry_run']) {
                    $result['imported'][] = $file['relative_path'];
                    $this->stats['files_imported']++;
                    continue;
                }
                
                // Copiar archivo
                if ($this->copyFile($sourcePath, $targetPath, $options)) {
                    $result['imported'][] = $file['relative_path'];
                    $this->stats['files_imported']++;
                    
                    if (file_exists($targetPath)) {
                        $this->stats['total_size'] += filesize($targetPath);
                    }
                } else {
                    throw new Exception('Failed to copy file');
                }
                
            } catch (Exception $e) {
                $error = sprintf('Failed to import %s: %s', $file['relative_path'], $e->getMessage());
                $result['errors'][] = $error;
                $this->stats['errors'][] = $error;
                
                if (!$options['skip_errors']) {
                    throw new Exception($error);
                }
            }
        }
        
        return $result;
    }
    
    /**
     * Obtener archivos a procesar
     * 
     * @param string $extractDir
     * @param array|null $manifest
     * @return array
     */
    private function getFilesToProcess(string $extractDir, ?array $manifest): array {
        $files = [];
        
        if ($manifest && isset($manifest['files'])) {
            // Usar manifest si está disponible
            foreach ($manifest['files'] as $file) {
                $files[] = [
                    'relative_path' => $file['path'],
                    'size' => $file['size'] ?? 0,
                    'modified' => $file['modified'] ?? null,
                ];
            }
        } else {
            // Escanear directorio extraído
            $iterator = new \RecursiveIteratorIterator(
                new \RecursiveDirectoryIterator($extractDir, \RecursiveDirectoryIterator::SKIP_DOTS),
                \RecursiveIteratorIterator::LEAVES_ONLY
            );
            
            foreach ($iterator as $file) {
                if (!$file->isFile()) {
                    continue;
                }
                
                $relativePath = str_replace($extractDir . '/', '', $file->getPathname());
                
                // Saltar manifest.json
                if ($relativePath === 'manifest.json') {
                    continue;
                }
                
                $files[] = [
                    'relative_path' => $relativePath,
                    'size' => $file->getSize(),
                    'modified' => $file->getMTime(),
                ];
            }
        }
        
        return $files;
    }
    
    /**
     * Determinar ruta de destino
     * 
     * @param array $file
     * @param array $options
     * @return string
     */
    private function determineTargetPath(array $file, array $options): string {
        if (!empty($options['target_path'])) {
            // Usar ruta personalizada
            return rtrim($options['target_path'], '/') . '/' . basename($file['relative_path']);
        }
        
        // Usar ruta original
        $relativePath = $file['relative_path'];
        
        // Determinar base path según el tipo de archivo
        if (strpos($relativePath, 'wp-content/uploads/') === 0) {
            $uploadDir = wp_upload_dir();
            $basePath = $uploadDir['basedir'];
            $relativePath = str_replace('wp-content/uploads/', '', $relativePath);
        } elseif (strpos($relativePath, 'wp-content/themes/') === 0) {
            $basePath = get_theme_root();
            $relativePath = str_replace('wp-content/themes/', '', $relativePath);
        } elseif (strpos($relativePath, 'wp-content/plugins/') === 0) {
            $basePath = WP_PLUGIN_DIR;
            $relativePath = str_replace('wp-content/plugins/', '', $relativePath);
        } else {
            $basePath = ABSPATH;
        }
        
        return $basePath . '/' . $relativePath;
    }
    
    /**
     * Verificar si un archivo debe ser procesado
     * 
     * @param string $source
     * @param string $target
     * @param array $options
     * @return bool
     */
    private function shouldProcessFile(string $source, string $target, array $options): bool {
        // Verificar que el archivo origen existe
        if (!file_exists($source)) {
            return false;
        }
        
        // Si no existe el destino, procesar
        if (!file_exists($target)) {
            return true;
        }
        
        // Si overwrite está activado, procesar
        if ($options['overwrite']) {
            $this->stats['files_overwritten']++;
            return true;
        }
        
        // Comparar por fecha o tamaño si es necesario
        if (filesize($source) !== filesize($target)) {
            return true;
        }
        
        if (filemtime($source) > filemtime($target)) {
            return true;
        }
        
        return false;
    }
    
    /**
     * Copiar archivo
     * 
     * @param string $source
     * @param string $target
     * @param array $options
     * @return bool
     */
    private function copyFile(string $source, string $target, array $options): bool {
        // Crear directorio si no existe
        $targetDir = dirname($target);
        if (!file_exists($targetDir)) {
            wp_mkdir_p($targetDir);
        }
        
        // Hacer backup del archivo existente si es necesario
        if (file_exists($target) && $options['overwrite']) {
            $this->backupFile($target);
        }
        
        // Copiar archivo
        if (!copy($source, $target)) {
            return false;
        }
        
        // Preservar permisos si está configurado
        if ($options['preserve_permissions'] && file_exists($source)) {
            @chmod($target, fileperms($source));
        }
        
        return true;
    }
    
    /**
     * Procesar manifest
     * 
     * @param array $extracted
     * @return array|null
     */
    private function processManifest(array $extracted): ?array {
        $manifestFile = $extracted['directory'] . '/manifest.json';
        
        if (!file_exists($manifestFile)) {
            return null;
        }
        
        $content = file_get_contents($manifestFile);
        $manifest = json_decode($content, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            return null;
        }
        
        // Validar versión del manifest
        if (isset($manifest['version']) && version_compare($manifest['version'], '1.0', '<')) {
            $this->log('Old manifest version detected', 'warning', ['version' => $manifest['version']]);
        }
        
        return $manifest;
    }
    
    /**
     * Detectar formato del archivo
     * 
     * @param string $file
     * @return string
     */
    private function detectFormat(string $file): string {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        
        // Verificar por extensión
        if ($extension === 'zip') {
            return 'zip';
        } elseif ($extension === 'tar') {
            return 'tar';
        } elseif ($extension === 'gz') {
            // Verificar si es tar.gz
            if (substr($file, -7) === '.tar.gz') {
                return 'tar.gz';
            }
            return 'gz';
        }
        
        // Verificar por mime type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file);
        finfo_close($finfo);
        
        switch ($mimeType) {
            case 'application/zip':
                return 'zip';
            case 'application/x-tar':
                return 'tar';
            case 'application/gzip':
                return 'tar.gz';
            default:
                throw new Exception('Unknown file format: ' . $mimeType);
        }
    }
    
    /**
     * Descargar archivo desde URL
     * 
     * @param string $url
     * @return string
     */
    private function downloadFile(string $url): string {
        $tempFile = $this->tempDir . '/' . uniqid('download_') . '_' . basename($url);
        
        // Usar wp_remote_get para descargar
        $response = wp_remote_get($url, [
            'timeout' => 300,
            'stream' => true,
            'filename' => $tempFile,
        ]);
        
        if (is_wp_error($response)) {
            throw new Exception('Download failed: ' . $response->get_error_message());
        }
        
        if (!file_exists($tempFile)) {
            throw new Exception('Downloaded file not found');
        }
        
        return $tempFile;
    }
    
    /**
     * Crear backup antes de importar
     * 
     * @param array $options
     */
    private function createBackup(array $options): void {
        $this->log('Creating backup before import', 'info');
        
        // Usar FileExporter para crear backup
        $exporter = $this->container->get('file_sync.exporter');
        $scanner = $this->container->get('file_sync.scanner');
        
        // Escanear archivos actuales
        $scan = $scanner->scan('', ['type' => 'all']);
        
        // Crear backup
        $result = $exporter->export($scan['paths'], [
            'filename_prefix' => 'backup_before_import_',
            'compress' => true,
        ]);
        
        if ($result['success']) {
            set_transient('sray_wpc_file_backup', $result['file'], DAY_IN_SECONDS);
            $this->log('Backup created successfully', 'info', ['file' => $result['file']]);
        }
    }
    
    /**
     * Hacer backup de un archivo individual
     * 
     * @param string $file
     */
    private function backupFile(string $file): void {
        $backupDir = SRAY_WPC_PLUGIN_DIR . 'storage/file-backups';
        wp_mkdir_p($backupDir);
        
        $backupFile = $backupDir . '/' . basename($file) . '.' . time() . '.bak';
        copy($file, $backupFile);
    }
    
    /**
     * Intentar restaurar desde backup
     */
    private function attemptRestore(): void {
        $backupFile = get_transient('sray_wpc_file_backup');
        
        if ($backupFile && file_exists($backupFile)) {
            $this->log('Attempting to restore from backup', 'warning');
            
            try {
                // Importar el backup sin crear otro backup
                $this->import($backupFile, [
                    'backup_first' => false,
                    'overwrite' => true,
                ]);
                
                $this->log('Backup restored successfully', 'info');
            } catch (Exception $e) {
                $this->log('Backup restoration failed', 'error', ['error' => $e->getMessage()]);
            }
        }
    }
    
    /**
     * Limpiar archivos temporales
     * 
     * @param array $extracted
     */
    private function cleanup(array $extracted): void {
        // Limpiar directorio de extracción
        if (!empty($extracted['directory']) && file_exists($extracted['directory'])) {
            $this->removeDirectory($extracted['directory']);
        }
        
        // Limpiar archivos temporales antiguos
        $this->cleanOldTempFiles();
    }
    
    /**
     * Eliminar directorio recursivamente
     * 
     * @param string $dir
     */
    private function removeDirectory(string $dir): void {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }
        
        @rmdir($dir);
    }
    
    /**
     * Limpiar archivos temporales antiguos
     */
    private function cleanOldTempFiles(): void {
        $maxAge = 24 * 60 * 60; // 24 horas
        
        $dirs = [$this->tempDir, $this->importDir];
        
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) {
                continue;
            }
            
            $files = glob($dir . '/*');
            foreach ($files as $file) {
                if (is_file($file) && (time() - filemtime($file) > $maxAge)) {
                    @unlink($file);
                }
            }
        }
    }
    
    /**
     * Asegurar que existen los directorios necesarios
     */
    private function ensureDirectories(): void {
        $dirs = [$this->importDir, $this->tempDir];
        
        foreach ($dirs as $dir) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
                file_put_contents($dir . '/.htaccess', 'Deny from all');
            }
        }
    }
    
    /**
     * Reiniciar estadísticas
     */
    private function resetStats(): void {
        $this->stats = [
            'files_imported' => 0,
            'files_skipped' => 0,
            'files_overwritten' => 0,
            'total_size' => 0,
            'import_time' => 0,
            'errors' => [],
        ];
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
            $context['component'] = 'FileImporter';
            $logger->log($level, $message, $context);
        }
    }
}
