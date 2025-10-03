<?php

namespace SrayWpCloner\Modules\AutoBackup\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Compresor de Backups
 * 
 * Maneja la compresión de backups en diferentes formatos.
 */
class BackupCompressor {
    
    private $container;
    
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Comprimir directorio/archivo
     * 
     * @param string $source
     * @param string $destination
     * @param string $format gzip|zip|tar
     * @return bool
     */
    public function compress(string $source, string $destination, string $format = 'gzip'): bool {
        switch ($format) {
            case 'gzip':
                return $this->compressGzip($source, $destination);
            case 'zip':
                return $this->compressZip($source, $destination);
            case 'tar':
                return $this->compressTar($source, $destination);
            default:
                throw new Exception('Unsupported compression format');
        }
    }
    
    private function compressGzip(string $source, string $destination): bool {
        // Usar FileCompressor del módulo FileSync
        if ($this->container->has('file.compressor')) {
            $fileCompressor = $this->container->get('file.compressor');
            return $fileCompressor->compress($source, $destination, 'gzip');
        }
        return false;
    }
    
    private function compressZip(string $source, string $destination): bool {
        if (!class_exists('ZipArchive')) {
            throw new Exception('ZipArchive not available');
        }
        
        $zip = new \ZipArchive();
        if ($zip->open($destination, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            return false;
        }
        
        if (is_dir($source)) {
            $this->addDirToZip($zip, $source, '');
        } else {
            $zip->addFile($source, basename($source));
        }
        
        return $zip->close();
    }
    
    private function compressTar(string $source, string $destination): bool {
        // Implementación básica de tar
        $phar = new \PharData($destination);
        $phar->buildFromDirectory($source);
        $phar->compress(\Phar::GZ);
        
        return file_exists($destination);
    }
    
    private function addDirToZip(\ZipArchive $zip, string $dir, string $zipPath): void {
        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($dir, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($files as $file) {
            $filePath = $file->getRealPath();
            $relativePath = $zipPath . substr($filePath, strlen($dir) + 1);
            
            if ($file->isDir()) {
                $zip->addEmptyDir($relativePath);
            } else {
                $zip->addFile($filePath, $relativePath);
            }
        }
    }
}
