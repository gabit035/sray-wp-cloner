<?php

namespace SrayWpCloner\Modules\FileSync\Services;

use SrayWpCloner\Core\Container;
use ZipArchive;
use Exception;

/**
 * Exportador de archivos
 * 
 * Maneja la exportación de archivos y directorios de WordPress
 * con soporte para compresión y división en chunks.
 */
class FileExporter {
    
    /** @var Container */
    private $container;
    
    /** @var string Directorio de exportación */
    private $exportDir;
    
    /** @var array Estadísticas de exportación */
    private $stats = [
        'files_exported' => 0,
        'total_size' => 0,
        'compression_ratio' => 0,
        'chunks_created' => 0,
        'export_time' => 0,
    ];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->exportDir = SRAY_WPC_PLUGIN_DIR . 'storage/file-exports';
        $this->ensureExportDirectory();
    }
    
    /**
     * Exportar archivos
     * 
     * @param array $files Lista de archivos a exportar
     * @param array $options Opciones de exportación
     * @return array Resultado de la exportación
     */
    public function export(array $files, array $options = []): array {
        $startTime = microtime(true);
        $this->resetStats();
        
        // Opciones por defecto
        $options = wp_parse_args($options, [
            'format' => 'zip', // zip, tar, tar.gz
            'compress' => true,
            'compression_level' => 5,
            'chunk_size' => 0, // 0 = sin dividir
            'filename_prefix' => 'file_export_',
            'include_manifest' => true,
            'preserve_structure' => true,
        ]);
        
        try {
            // Generar nombre de archivo
            $exportFile = $this->generateExportFilename($options);
            
            // Crear manifest si está configurado
            $manifest = null;
            if ($options['include_manifest']) {
                $manifest = $this->createManifest($files, $options);
            }
            
            // Exportar según formato
            switch ($options['format']) {
                case 'zip':
                    $result = $this->exportToZip($files, $exportFile, $options, $manifest);
                    break;
                    
                case 'tar':
                case 'tar.gz':
                    $result = $this->exportToTar($files, $exportFile, $options, $manifest);
                    break;
                    
                default:
                    throw new Exception('Unsupported export format: ' . $options['format']);
            }
            
            $this->stats['export_time'] = microtime(true) - $startTime;
            
            // Log de exportación exitosa
            $this->log('Files exported successfully', 'info', $this->stats);
            
            return array_merge($result, [
                'stats' => $this->stats,
            ]);
            
        } catch (Exception $e) {
            $this->log('Export failed: ' . $e->getMessage(), 'error');
            
            // Limpiar archivos parciales
            $this->cleanup($exportFile ?? null);
            
            throw $e;
        }
    }
    
    /**
     * Exportar a ZIP
     * 
     * @param array $files
     * @param string $exportFile
     * @param array $options
     * @param array|null $manifest
     * @return array
     */
    private function exportToZip(array $files, string $exportFile, array $options, ?array $manifest): array {
        $zip = new ZipArchive();
        
        // Si hay chunk_size, preparar para división
        if ($options['chunk_size'] > 0) {
            return $this->exportToZipChunks($files, $exportFile, $options, $manifest);
        }
        
        if ($zip->open($exportFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Cannot create ZIP file: ' . $exportFile);
        }
        
        // Establecer nivel de compresión
        if (method_exists($zip, 'setCompressionLevel')) {
            $zip->setCompressionLevel($options['compression_level']);
        }
        
        // Agregar manifest si existe
        if ($manifest) {
            $zip->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
        }
        
        // Agregar archivos
        foreach ($files as $file) {
            if (!isset($file['path']) || !file_exists($file['path'])) {
                continue;
            }
            
            $filePath = $file['path'];
            $relativePath = $file['relative_path'] ?? basename($filePath);
            
            if ($options['preserve_structure']) {
                $archivePath = $relativePath;
            } else {
                $archivePath = basename($filePath);
            }
            
            if (is_file($filePath)) {
                $zip->addFile($filePath, $archivePath);
                $this->stats['files_exported']++;
                $this->stats['total_size'] += filesize($filePath);
            } elseif (is_dir($filePath)) {
                $this->addDirectoryToZip($zip, $filePath, $archivePath);
            }
        }
        
        $zip->close();
        
        // Calcular ratio de compresión
        $compressedSize = filesize($exportFile);
        if ($this->stats['total_size'] > 0) {
            $this->stats['compression_ratio'] = round(
                (1 - ($compressedSize / $this->stats['total_size'])) * 100,
                2
            );
        }
        
        return [
            'success' => true,
            'file' => $exportFile,
            'filename' => basename($exportFile),
            'size' => $compressedSize,
            'size_formatted' => size_format($compressedSize),
            'download_url' => $this->getDownloadUrl($exportFile),
        ];
    }
    
    /**
     * Exportar a ZIP en chunks
     * 
     * @param array $files
     * @param string $baseFile
     * @param array $options
     * @param array|null $manifest
     * @return array
     */
    private function exportToZipChunks(array $files, string $baseFile, array $options, ?array $manifest): array {
        $chunks = [];
        $currentChunk = 0;
        $currentSize = 0;
        $chunkFiles = [];
        
        // Dividir archivos en chunks por tamaño
        foreach ($files as $file) {
            if (!file_exists($file['path'])) {
                continue;
            }
            
            $fileSize = is_file($file['path']) ? filesize($file['path']) : $this->getDirectorySize($file['path']);
            
            if ($currentSize + $fileSize > $options['chunk_size'] && !empty($chunkFiles)) {
                // Crear chunk actual
                $chunkFile = $this->createZipChunk($chunkFiles, $baseFile, $currentChunk, $options);
                $chunks[] = $chunkFile;
                
                // Reiniciar para siguiente chunk
                $currentChunk++;
                $currentSize = 0;
                $chunkFiles = [];
                $this->stats['chunks_created']++;
            }
            
            $chunkFiles[] = $file;
            $currentSize += $fileSize;
        }
        
        // Crear último chunk
        if (!empty($chunkFiles)) {
            $chunkFile = $this->createZipChunk($chunkFiles, $baseFile, $currentChunk, $options);
            $chunks[] = $chunkFile;
            $this->stats['chunks_created']++;
        }
        
        // Crear archivo de información de chunks
        $infoFile = $this->createChunkInfo($chunks, $baseFile, $manifest);
        
        return [
            'success' => true,
            'chunks' => $chunks,
            'info_file' => $infoFile,
            'total_chunks' => count($chunks),
            'total_size' => array_sum(array_column($chunks, 'size')),
        ];
    }
    
    /**
     * Crear un chunk ZIP
     * 
     * @param array $files
     * @param string $baseFile
     * @param int $chunkIndex
     * @param array $options
     * @return array
     */
    private function createZipChunk(array $files, string $baseFile, int $chunkIndex, array $options): array {
        $chunkFile = str_replace(
            '.' . pathinfo($baseFile, PATHINFO_EXTENSION),
            sprintf('.part%03d.zip', $chunkIndex + 1),
            $baseFile
        );
        
        $zip = new ZipArchive();
        
        if ($zip->open($chunkFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Cannot create chunk file: ' . $chunkFile);
        }
        
        $chunkSize = 0;
        
        foreach ($files as $file) {
            $filePath = $file['path'];
            $relativePath = $file['relative_path'] ?? basename($filePath);
            
            if (is_file($filePath)) {
                $zip->addFile($filePath, $relativePath);
                $chunkSize += filesize($filePath);
                $this->stats['files_exported']++;
                $this->stats['total_size'] += filesize($filePath);
            }
        }
        
        $zip->close();
        
        return [
            'index' => $chunkIndex,
            'file' => $chunkFile,
            'filename' => basename($chunkFile),
            'size' => filesize($chunkFile),
            'size_formatted' => size_format(filesize($chunkFile)),
            'files_count' => count($files),
        ];
    }
    
    /**
     * Agregar directorio al ZIP
     * 
     * @param ZipArchive $zip
     * @param string $dir
     * @param string $baseInZip
     */
    private function addDirectoryToZip(ZipArchive $zip, string $dir, string $baseInZip): void {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($files as $file) {
            if (!$file->isFile()) {
                continue;
            }
            
            $filePath = $file->getPathname();
            $relativePath = str_replace($dir . '/', '', $filePath);
            $zipPath = $baseInZip . '/' . $relativePath;
            
            $zip->addFile($filePath, $zipPath);
            $this->stats['files_exported']++;
            $this->stats['total_size'] += filesize($filePath);
        }
    }
    
    /**
     * Exportar a TAR
     * 
     * @param array $files
     * @param string $exportFile
     * @param array $options
     * @param array|null $manifest
     * @return array
     */
    private function exportToTar(array $files, string $exportFile, array $options, ?array $manifest): array {
        // Verificar si la clase PharData está disponible
        if (!class_exists('PharData')) {
            throw new Exception('PharData class not available. Cannot create TAR archives.');
        }
        
        $tarFile = str_replace('.tar.gz', '.tar', $exportFile);
        
        try {
            $tar = new \PharData($tarFile);
            
            // Agregar manifest
            if ($manifest) {
                $tar->addFromString('manifest.json', json_encode($manifest, JSON_PRETTY_PRINT));
            }
            
            // Agregar archivos
            foreach ($files as $file) {
                if (!file_exists($file['path'])) {
                    continue;
                }
                
                $filePath = $file['path'];
                $relativePath = $file['relative_path'] ?? basename($filePath);
                
                if (is_file($filePath)) {
                    $tar->addFile($filePath, $relativePath);
                    $this->stats['files_exported']++;
                    $this->stats['total_size'] += filesize($filePath);
                } elseif (is_dir($filePath)) {
                    $tar->buildFromDirectory($filePath);
                }
            }
            
            // Comprimir si es tar.gz
            if ($options['format'] === 'tar.gz' && $options['compress']) {
                $tar->compress(\Phar::GZ);
                unlink($tarFile); // Eliminar archivo TAR sin comprimir
                $exportFile = $tarFile . '.gz';
            } else {
                $exportFile = $tarFile;
            }
            
        } catch (Exception $e) {
            throw new Exception('Failed to create TAR archive: ' . $e->getMessage());
        }
        
        return [
            'success' => true,
            'file' => $exportFile,
            'filename' => basename($exportFile),
            'size' => filesize($exportFile),
            'size_formatted' => size_format(filesize($exportFile)),
            'download_url' => $this->getDownloadUrl($exportFile),
        ];
    }
    
    /**
     * Crear manifest de exportación
     * 
     * @param array $files
     * @param array $options
     * @return array
     */
    private function createManifest(array $files, array $options): array {
        $manifest = [
            'version' => '1.0',
            'created_at' => current_time('mysql'),
            'created_by' => wp_get_current_user()->user_login,
            'site_url' => get_site_url(),
            'wordpress_version' => get_bloginfo('version'),
            'plugin_version' => SRAY_WPC_VERSION,
            'export_options' => $options,
            'files_count' => count($files),
            'files' => [],
        ];
        
        foreach ($files as $file) {
            $manifest['files'][] = [
                'path' => $file['relative_path'] ?? $file['path'],
                'size' => $file['size'] ?? 0,
                'modified' => $file['modified'] ?? null,
                'hash' => $file['hash'] ?? null,
            ];
        }
        
        return $manifest;
    }
    
    /**
     * Crear archivo de información de chunks
     * 
     * @param array $chunks
     * @param string $baseFile
     * @param array|null $manifest
     * @return string
     */
    private function createChunkInfo(array $chunks, string $baseFile, ?array $manifest): string {
        $infoFile = str_replace(
            '.' . pathinfo($baseFile, PATHINFO_EXTENSION),
            '.info.json',
            $baseFile
        );
        
        $info = [
            'version' => '1.0',
            'created_at' => current_time('mysql'),
            'total_chunks' => count($chunks),
            'chunks' => $chunks,
            'manifest' => $manifest,
        ];
        
        file_put_contents($infoFile, json_encode($info, JSON_PRETTY_PRINT));
        
        return $infoFile;
    }
    
    /**
     * Generar nombre de archivo de exportación
     * 
     * @param array $options
     * @return string
     */
    private function generateExportFilename(array $options): string {
        $filename = $options['filename_prefix'];
        $filename .= date('Y-m-d_His');
        $filename .= '.' . $options['format'];
        
        return $this->exportDir . '/' . $filename;
    }
    
    /**
     * Obtener URL de descarga
     * 
     * @param string $file
     * @return string
     */
    private function getDownloadUrl(string $file): string {
        // Crear URL de descarga con nonce
        $nonce = wp_create_nonce('download_file_export');
        
        return add_query_arg([
            'action' => 'sray_wpc_download_file_export',
            'file' => basename($file),
            'nonce' => $nonce,
        ], admin_url('admin-ajax.php'));
    }
    
    /**
     * Obtener tamaño de directorio
     * 
     * @param string $dir
     * @return int
     */
    private function getDirectorySize(string $dir): int {
        $size = 0;
        
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($files as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }
        
        return $size;
    }
    
    /**
     * Asegurar que existe el directorio de exportación
     */
    private function ensureExportDirectory(): void {
        if (!file_exists($this->exportDir)) {
            wp_mkdir_p($this->exportDir);
            file_put_contents($this->exportDir . '/.htaccess', 'Deny from all');
        }
    }
    
    /**
     * Limpiar archivos temporales
     * 
     * @param string|null $file
     */
    private function cleanup(?string $file): void {
        if ($file && file_exists($file)) {
            @unlink($file);
        }
        
        // Limpiar archivos antiguos (más de 24 horas)
        $this->cleanOldExports();
    }
    
    /**
     * Limpiar exportaciones antiguas
     */
    private function cleanOldExports(): void {
        $maxAge = 24 * 60 * 60; // 24 horas
        
        $files = glob($this->exportDir . '/*');
        foreach ($files as $file) {
            if (is_file($file) && (time() - filemtime($file) > $maxAge)) {
                @unlink($file);
            }
        }
    }
    
    /**
     * Reiniciar estadísticas
     */
    private function resetStats(): void {
        $this->stats = [
            'files_exported' => 0,
            'total_size' => 0,
            'compression_ratio' => 0,
            'chunks_created' => 0,
            'export_time' => 0,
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
            $context['component'] = 'FileExporter';
            $logger->log($level, $message, $context);
        }
    }
}
