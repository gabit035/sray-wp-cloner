<?php

namespace SrayWpCloner\Modules\FileSync\Services;

use SrayWpCloner\Core\Container;
use ZipArchive;
use Exception;

/**
 * Compresor de archivos
 * 
 * Maneja la compresión y descompresión de archivos
 * con soporte para múltiples formatos.
 */
class FileCompressor {
    
    /** @var Container */
    private $container;
    
    /** @var array Formatos soportados */
    private $supportedFormats = ['zip', 'tar', 'tar.gz', 'gzip'];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Comprimir archivos
     * 
     * @param array|string $files Archivos a comprimir
     * @param string $outputFile Archivo de salida
     * @param string $format Formato de compresión
     * @param array $options Opciones adicionales
     * @return array
     */
    public function compress($files, string $outputFile, string $format = 'zip', array $options = []): array {
        if (!in_array($format, $this->supportedFormats)) {
            throw new Exception('Unsupported compression format: ' . $format);
        }
        
        $options = wp_parse_args($options, [
            'compression_level' => 5,
            'remove_source' => false,
            'password' => null,
        ]);
        
        switch ($format) {
            case 'zip':
                return $this->compressToZip($files, $outputFile, $options);
                
            case 'tar':
            case 'tar.gz':
                return $this->compressToTar($files, $outputFile, $format === 'tar.gz', $options);
                
            case 'gzip':
                return $this->compressToGzip($files, $outputFile, $options);
                
            default:
                throw new Exception('Format not implemented: ' . $format);
        }
    }
    
    /**
     * Descomprimir archivo
     * 
     * @param string $file Archivo a descomprimir
     * @param string $outputDir Directorio de salida
     * @param array $options Opciones adicionales
     * @return array
     */
    public function decompress(string $file, string $outputDir, array $options = []): array {
        if (!file_exists($file)) {
            throw new Exception('File does not exist: ' . $file);
        }
        
        $format = $this->detectFormat($file);
        
        $options = wp_parse_args($options, [
            'overwrite' => false,
            'password' => null,
        ]);
        
        switch ($format) {
            case 'zip':
                return $this->decompressZip($file, $outputDir, $options);
                
            case 'tar':
            case 'tar.gz':
                return $this->decompressTar($file, $outputDir, $options);
                
            case 'gzip':
                return $this->decompressGzip($file, $outputDir, $options);
                
            default:
                throw new Exception('Unknown compression format');
        }
    }
    
    /**
     * Comprimir a ZIP
     * 
     * @param array|string $files
     * @param string $outputFile
     * @param array $options
     * @return array
     */
    private function compressToZip($files, string $outputFile, array $options): array {
        $zip = new ZipArchive();
        
        if ($zip->open($outputFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new Exception('Cannot create ZIP file: ' . $outputFile);
        }
        
        // Establecer nivel de compresión
        if (method_exists($zip, 'setCompressionLevel')) {
            $zip->setCompressionLevel($options['compression_level']);
        }
        
        // Establecer contraseña si está configurada
        if (!empty($options['password']) && method_exists($zip, 'setPassword')) {
            $zip->setPassword($options['password']);
        }
        
        $filesAdded = 0;
        $totalSize = 0;
        
        // Convertir a array si es string
        if (is_string($files)) {
            $files = [$files];
        }
        
        foreach ($files as $file) {
            if (is_string($file)) {
                $filePath = $file;
                $archiveName = basename($file);
            } else {
                $filePath = $file['path'] ?? null;
                $archiveName = $file['archive_name'] ?? basename($filePath);
            }
            
            if (!$filePath || !file_exists($filePath)) {
                continue;
            }
            
            if (is_file($filePath)) {
                $zip->addFile($filePath, $archiveName);
                $filesAdded++;
                $totalSize += filesize($filePath);
            } elseif (is_dir($filePath)) {
                $this->addDirectoryToZip($zip, $filePath, $archiveName);
                $filesAdded++; // Contar como 1 aunque sea directorio
            }
        }
        
        $zip->close();
        
        $compressedSize = filesize($outputFile);
        
        // Eliminar archivos origen si está configurado
        if ($options['remove_source']) {
            $this->removeSourceFiles($files);
        }
        
        return [
            'success' => true,
            'output_file' => $outputFile,
            'files_compressed' => $filesAdded,
            'original_size' => $totalSize,
            'compressed_size' => $compressedSize,
            'compression_ratio' => $totalSize > 0 ? round((1 - ($compressedSize / $totalSize)) * 100, 2) : 0,
        ];
    }
    
    /**
     * Comprimir a TAR
     * 
     * @param array|string $files
     * @param string $outputFile
     * @param bool $gzip
     * @param array $options
     * @return array
     */
    private function compressToTar($files, string $outputFile, bool $gzip, array $options): array {
        if (!class_exists('PharData')) {
            throw new Exception('PharData class not available');
        }
        
        try {
            $tar = new \PharData($outputFile);
            
            $filesAdded = 0;
            $totalSize = 0;
            
            if (is_string($files)) {
                $files = [$files];
            }
            
            foreach ($files as $file) {
                if (is_string($file)) {
                    $filePath = $file;
                } else {
                    $filePath = $file['path'] ?? null;
                }
                
                if (!$filePath || !file_exists($filePath)) {
                    continue;
                }
                
                if (is_file($filePath)) {
                    $tar->addFile($filePath);
                    $filesAdded++;
                    $totalSize += filesize($filePath);
                } elseif (is_dir($filePath)) {
                    $tar->buildFromDirectory($filePath);
                    $filesAdded++;
                }
            }
            
            // Comprimir con gzip si está configurado
            if ($gzip) {
                $tar->compress(\Phar::GZ);
                unlink($outputFile);
                $outputFile .= '.gz';
            }
            
            $compressedSize = filesize($outputFile);
            
            // Eliminar archivos origen si está configurado
            if ($options['remove_source']) {
                $this->removeSourceFiles($files);
            }
            
            return [
                'success' => true,
                'output_file' => $outputFile,
                'files_compressed' => $filesAdded,
                'original_size' => $totalSize,
                'compressed_size' => $compressedSize,
                'compression_ratio' => $totalSize > 0 ? round((1 - ($compressedSize / $totalSize)) * 100, 2) : 0,
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to create TAR archive: ' . $e->getMessage());
        }
    }
    
    /**
     * Comprimir a GZIP
     * 
     * @param string $file
     * @param string $outputFile
     * @param array $options
     * @return array
     */
    private function compressToGzip($file, string $outputFile, array $options): array {
        if (is_array($file)) {
            throw new Exception('GZIP can only compress single files');
        }
        
        if (!file_exists($file)) {
            throw new Exception('Source file does not exist');
        }
        
        $originalSize = filesize($file);
        
        $fp = fopen($file, 'rb');
        if (!$fp) {
            throw new Exception('Cannot open source file');
        }
        
        $gz = gzopen($outputFile, 'wb' . $options['compression_level']);
        if (!$gz) {
            fclose($fp);
            throw new Exception('Cannot create GZIP file');
        }
        
        while (!feof($fp)) {
            gzwrite($gz, fread($fp, 1024 * 512));
        }
        
        fclose($fp);
        gzclose($gz);
        
        $compressedSize = filesize($outputFile);
        
        // Eliminar archivo origen si está configurado
        if ($options['remove_source']) {
            unlink($file);
        }
        
        return [
            'success' => true,
            'output_file' => $outputFile,
            'files_compressed' => 1,
            'original_size' => $originalSize,
            'compressed_size' => $compressedSize,
            'compression_ratio' => round((1 - ($compressedSize / $originalSize)) * 100, 2),
        ];
    }
    
    /**
     * Descomprimir ZIP
     * 
     * @param string $file
     * @param string $outputDir
     * @param array $options
     * @return array
     */
    private function decompressZip(string $file, string $outputDir, array $options): array {
        $zip = new ZipArchive();
        
        if ($zip->open($file) !== true) {
            throw new Exception('Cannot open ZIP file');
        }
        
        // Establecer contraseña si está configurada
        if (!empty($options['password']) && method_exists($zip, 'setPassword')) {
            $zip->setPassword($options['password']);
        }
        
        // Crear directorio de salida si no existe
        if (!file_exists($outputDir)) {
            wp_mkdir_p($outputDir);
        }
        
        $extractedFiles = [];
        
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $filename = $zip->getNameIndex($i);
            $targetFile = $outputDir . '/' . $filename;
            
            // Verificar si debe sobrescribir
            if (!$options['overwrite'] && file_exists($targetFile)) {
                continue;
            }
            
            $zip->extractTo($outputDir, $filename);
            $extractedFiles[] = $filename;
        }
        
        $zip->close();
        
        return [
            'success' => true,
            'output_dir' => $outputDir,
            'files_extracted' => count($extractedFiles),
            'files' => $extractedFiles,
        ];
    }
    
    /**
     * Descomprimir TAR
     * 
     * @param string $file
     * @param string $outputDir
     * @param array $options
     * @return array
     */
    private function decompressTar(string $file, string $outputDir, array $options): array {
        if (!class_exists('PharData')) {
            throw new Exception('PharData class not available');
        }
        
        try {
            $tar = new \PharData($file);
            
            // Crear directorio de salida si no existe
            if (!file_exists($outputDir)) {
                wp_mkdir_p($outputDir);
            }
            
            $tar->extractTo($outputDir, null, $options['overwrite']);
            
            // Contar archivos extraídos
            $extractedFiles = [];
            $iterator = new \RecursiveIteratorIterator($tar);
            
            foreach ($iterator as $file) {
                $extractedFiles[] = $file->getFilename();
            }
            
            return [
                'success' => true,
                'output_dir' => $outputDir,
                'files_extracted' => count($extractedFiles),
                'files' => $extractedFiles,
            ];
            
        } catch (Exception $e) {
            throw new Exception('Failed to extract TAR archive: ' . $e->getMessage());
        }
    }
    
    /**
     * Descomprimir GZIP
     * 
     * @param string $file
     * @param string $outputDir
     * @param array $options
     * @return array
     */
    private function decompressGzip(string $file, string $outputDir, array $options): array {
        $outputFile = $outputDir . '/' . basename($file, '.gz');
        
        // Verificar si debe sobrescribir
        if (!$options['overwrite'] && file_exists($outputFile)) {
            throw new Exception('Output file already exists');
        }
        
        // Crear directorio de salida si no existe
        if (!file_exists($outputDir)) {
            wp_mkdir_p($outputDir);
        }
        
        $gz = gzopen($file, 'rb');
        if (!$gz) {
            throw new Exception('Cannot open GZIP file');
        }
        
        $fp = fopen($outputFile, 'wb');
        if (!$fp) {
            gzclose($gz);
            throw new Exception('Cannot create output file');
        }
        
        while (!gzeof($gz)) {
            fwrite($fp, gzread($gz, 1024 * 512));
        }
        
        gzclose($gz);
        fclose($fp);
        
        return [
            'success' => true,
            'output_dir' => $outputDir,
            'files_extracted' => 1,
            'files' => [basename($outputFile)],
        ];
    }
    
    /**
     * Detectar formato de compresión
     * 
     * @param string $file
     * @return string
     */
    private function detectFormat(string $file): string {
        $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
        
        if ($extension === 'zip') {
            return 'zip';
        } elseif ($extension === 'tar') {
            return 'tar';
        } elseif ($extension === 'gz') {
            if (substr($file, -7) === '.tar.gz') {
                return 'tar.gz';
            }
            return 'gzip';
        }
        
        // Detectar por mime type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file);
        finfo_close($finfo);
        
        switch ($mimeType) {
            case 'application/zip':
                return 'zip';
            case 'application/x-tar':
                return 'tar';
            case 'application/gzip':
            case 'application/x-gzip':
                return pathinfo($file, PATHINFO_EXTENSION) === 'tar' ? 'tar.gz' : 'gzip';
        }
        
        throw new Exception('Unknown compression format');
    }
    
    /**
     * Agregar directorio a ZIP recursivamente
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
            $relativePath = str_replace($dir, '', $filePath);
            $relativePath = ltrim($relativePath, '/\\');
            
            $zip->addFile($filePath, $baseInZip . '/' . $relativePath);
        }
    }
    
    /**
     * Eliminar archivos origen
     * 
     * @param array $files
     */
    private function removeSourceFiles($files): void {
        foreach ($files as $file) {
            if (is_string($file)) {
                $filePath = $file;
            } else {
                $filePath = $file['path'] ?? null;
            }
            
            if ($filePath && file_exists($filePath)) {
                if (is_file($filePath)) {
                    unlink($filePath);
                } elseif (is_dir($filePath)) {
                    $this->removeDirectory($filePath);
                }
            }
        }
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
                unlink($path);
            }
        }
        
        rmdir($dir);
    }
    
    /**
     * Obtener información sobre formatos soportados
     * 
     * @return array
     */
    public function getSupportedFormats(): array {
        $formats = [];
        
        // ZIP
        $formats['zip'] = [
            'name' => 'ZIP',
            'extension' => '.zip',
            'available' => class_exists('ZipArchive'),
            'features' => ['compression', 'password', 'multi-file'],
        ];
        
        // TAR
        $formats['tar'] = [
            'name' => 'TAR',
            'extension' => '.tar',
            'available' => class_exists('PharData'),
            'features' => ['multi-file'],
        ];
        
        // TAR.GZ
        $formats['tar.gz'] = [
            'name' => 'TAR.GZ',
            'extension' => '.tar.gz',
            'available' => class_exists('PharData') && function_exists('gzopen'),
            'features' => ['compression', 'multi-file'],
        ];
        
        // GZIP
        $formats['gzip'] = [
            'name' => 'GZIP',
            'extension' => '.gz',
            'available' => function_exists('gzopen'),
            'features' => ['compression', 'single-file'],
        ];
        
        return $formats;
    }
}
