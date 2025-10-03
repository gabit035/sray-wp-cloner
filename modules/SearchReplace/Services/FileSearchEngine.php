<?php

namespace SrayWpCloner\Modules\SearchReplace\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Motor de búsqueda y reemplazo en archivos
 * 
 * Maneja las operaciones de búsqueda y reemplazo en archivos
 * del sistema con soporte para diferentes tipos de archivo.
 */
class FileSearchEngine {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var array Extensiones de archivo permitidas
     */
    private $allowedExtensions = [
        'php', 'html', 'htm', 'css', 'js', 'json',
        'txt', 'md', 'xml', 'sql', 'htaccess',
        'yml', 'yaml', 'ini', 'conf', 'env'
    ];
    
    /**
     * @var array Directorios a excluir
     */
    private $excludeDirs = [
        '.git', '.svn', '.hg', 'node_modules', 'vendor',
        'cache', 'temp', 'tmp', 'logs', 'backups'
    ];
    
    /**
     * @var array Archivos a excluir
     */
    private $excludeFiles = [
        'error_log', 'debug.log', '.DS_Store', 'Thumbs.db'
    ];
    
    /**
     * @var int Tamaño máximo de archivo (50MB)
     */
    private $maxFileSize = 52428800;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Buscar en archivos
     * 
     * @param string $search
     * @param array $options
     * @return array
     */
    public function search(string $search, array $options = []): array {
        $results = [
            'files' => [],
            'total_matches' => 0,
            'total_files' => 0,
            'errors' => [],
        ];
        
        // Obtener rutas a buscar
        $paths = $this->getSearchPaths($options['paths'] ?? []);
        
        // Obtener tipos de archivo
        $fileTypes = $options['file_types'] ?? $this->allowedExtensions;
        
        foreach ($paths as $path) {
            try {
                $files = $this->findFiles($path, $fileTypes, $options);
                
                foreach ($files as $file) {
                    $fileResults = $this->searchInFile($file, $search, $options);
                    
                    if ($fileResults['matches'] > 0) {
                        $results['files'][$file] = $fileResults;
                        $results['total_matches'] += $fileResults['matches'];
                        $results['total_files']++;
                    }
                }
                
            } catch (Exception $e) {
                $results['errors'][] = [
                    'path' => $path,
                    'error' => $e->getMessage(),
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Reemplazar en archivos
     * 
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    public function replace(string $search, string $replace, array $options = []): array {
        $results = [
            'replacements' => 0,
            'files_affected' => 0,
            'details' => [],
            'errors' => [],
        ];
        
        // Modo dry run
        if ($options['dry_run'] ?? false) {
            return $this->dryRunReplace($search, $replace, $options);
        }
        
        // Obtener rutas
        $paths = $this->getSearchPaths($options['paths'] ?? []);
        
        // Obtener tipos de archivo
        $fileTypes = $options['file_types'] ?? $this->allowedExtensions;
        
        foreach ($paths as $path) {
            try {
                $files = $this->findFiles($path, $fileTypes, $options);
                
                foreach ($files as $file) {
                    $fileResults = $this->replaceInFile($file, $search, $replace, $options);
                    
                    if ($fileResults['replacements'] > 0) {
                        $results['details'][$file] = $fileResults;
                        $results['replacements'] += $fileResults['replacements'];
                        $results['files_affected']++;
                    }
                }
                
            } catch (Exception $e) {
                $results['errors'][] = [
                    'path' => $path,
                    'error' => $e->getMessage(),
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Buscar en un archivo
     * 
     * @param string $file
     * @param string $search
     * @param array $options
     * @return array
     */
    private function searchInFile(string $file, string $search, array $options): array {
        $results = [
            'matches' => 0,
            'lines' => [],
            'size' => filesize($file),
            'modified' => filemtime($file),
        ];
        
        // Verificar tamaño del archivo
        if ($results['size'] > $this->maxFileSize) {
            throw new Exception("File too large: {$file}");
        }
        
        // Leer contenido del archivo
        $content = file_get_contents($file);
        if ($content === false) {
            throw new Exception("Cannot read file: {$file}");
        }
        
        // Buscar coincidencias
        if ($options['use_regex'] ?? false) {
            preg_match_all($search, $content, $matches, PREG_OFFSET_CAPTURE);
            $results['matches'] = count($matches[0]);
            
            // Obtener líneas con coincidencias
            foreach ($matches[0] as $match) {
                $lineNumber = $this->getLineNumber($content, $match[1]);
                $lineContent = $this->getLineContent($content, $lineNumber);
                
                $results['lines'][] = [
                    'number' => $lineNumber,
                    'content' => $lineContent,
                    'match' => $match[0],
                    'offset' => $match[1],
                ];
            }
        } else {
            // Búsqueda normal
            if ($options['case_sensitive'] ?? false) {
                $results['matches'] = substr_count($content, $search);
                $offset = 0;
                
                while (($pos = strpos($content, $search, $offset)) !== false) {
                    $lineNumber = $this->getLineNumber($content, $pos);
                    $lineContent = $this->getLineContent($content, $lineNumber);
                    
                    $results['lines'][] = [
                        'number' => $lineNumber,
                        'content' => $lineContent,
                        'match' => $search,
                        'offset' => $pos,
                    ];
                    
                    $offset = $pos + strlen($search);
                }
            } else {
                // Case insensitive
                $results['matches'] = substr_count(strtolower($content), strtolower($search));
                $offset = 0;
                $searchLower = strtolower($search);
                $contentLower = strtolower($content);
                
                while (($pos = strpos($contentLower, $searchLower, $offset)) !== false) {
                    $lineNumber = $this->getLineNumber($content, $pos);
                    $lineContent = $this->getLineContent($content, $lineNumber);
                    $actualMatch = substr($content, $pos, strlen($search));
                    
                    $results['lines'][] = [
                        'number' => $lineNumber,
                        'content' => $lineContent,
                        'match' => $actualMatch,
                        'offset' => $pos,
                    ];
                    
                    $offset = $pos + strlen($search);
                }
            }
        }
        
        // Limitar resultados si hay límite
        if (($options['limit'] ?? 0) > 0 && count($results['lines']) > $options['limit']) {
            $results['lines'] = array_slice($results['lines'], 0, $options['limit']);
            $results['truncated'] = true;
        }
        
        return $results;
    }
    
    /**
     * Reemplazar en un archivo
     * 
     * @param string $file
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    private function replaceInFile(string $file, string $search, string $replace, array $options): array {
        $results = [
            'replacements' => 0,
            'backup_created' => false,
            'size_before' => filesize($file),
        ];
        
        // Verificar permisos de escritura
        if (!is_writable($file)) {
            throw new Exception("File not writable: {$file}");
        }
        
        // Leer contenido
        $content = file_get_contents($file);
        if ($content === false) {
            throw new Exception("Cannot read file: {$file}");
        }
        
        // Crear backup si está configurado
        if ($options['create_backup'] ?? true) {
            $backupFile = $file . '.bak-' . date('YmdHis');
            if (copy($file, $backupFile)) {
                $results['backup_created'] = true;
                $results['backup_file'] = $backupFile;
            }
        }
        
        // Realizar reemplazo
        $newContent = $content;
        
        if ($options['use_regex'] ?? false) {
            $newContent = preg_replace($search, $replace, $content, -1, $count);
            $results['replacements'] = $count;
        } elseif ($options['exact_match'] ?? false) {
            if ($content === $search) {
                $newContent = $replace;
                $results['replacements'] = 1;
            }
        } elseif ($options['case_sensitive'] ?? false) {
            $results['replacements'] = substr_count($content, $search);
            $newContent = str_replace($search, $replace, $content);
        } else {
            $results['replacements'] = substr_count(strtolower($content), strtolower($search));
            $newContent = str_ireplace($search, $replace, $content);
        }
        
        // Escribir contenido si hubo cambios
        if ($newContent !== $content) {
            if (file_put_contents($file, $newContent) === false) {
                // Intentar restaurar backup
                if ($results['backup_created'] && isset($backupFile)) {
                    copy($backupFile, $file);
                }
                throw new Exception("Cannot write to file: {$file}");
            }
            
            $results['size_after'] = strlen($newContent);
        } else {
            // No hubo cambios, eliminar backup si se creó
            if ($results['backup_created'] && isset($backupFile)) {
                unlink($backupFile);
                $results['backup_created'] = false;
            }
        }
        
        return $results;
    }
    
    /**
     * Dry run de reemplazo
     * 
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    private function dryRunReplace(string $search, string $replace, array $options): array {
        $results = [
            'replacements' => 0,
            'files_affected' => 0,
            'details' => [],
            'preview' => [],
        ];
        
        $searchResults = $this->search($search, $options);
        
        foreach ($searchResults['files'] as $file => $fileData) {
            $filePreview = [
                'file' => $file,
                'matches' => $fileData['matches'],
                'examples' => [],
            ];
            
            // Tomar algunos ejemplos para preview
            $exampleCount = 0;
            foreach ($fileData['lines'] as $line) {
                if ($exampleCount >= 3) break;
                
                $original = $line['content'];
                
                // Simular reemplazo
                if ($options['use_regex'] ?? false) {
                    $replaced = preg_replace($search, $replace, $original);
                } else {
                    $replaced = str_replace($search, $replace, $original);
                }
                
                $filePreview['examples'][] = [
                    'line' => $line['number'],
                    'original' => $this->truncateForPreview($original),
                    'replaced' => $this->truncateForPreview($replaced),
                ];
                
                $exampleCount++;
            }
            
            $results['preview'][] = $filePreview;
            $results['replacements'] += $fileData['matches'];
            $results['files_affected']++;
            $results['details'][$file] = [
                'replacements' => $fileData['matches'],
                'size' => $fileData['size'],
            ];
        }
        
        return $results;
    }
    
    /**
     * Encontrar archivos
     * 
     * @param string $path
     * @param array $fileTypes
     * @param array $options
     * @return array
     */
    private function findFiles(string $path, array $fileTypes, array $options): array {
        $files = [];
        
        if (!is_dir($path)) {
            // Si es un archivo individual
            if (is_file($path) && $this->isAllowedFile($path, $fileTypes)) {
                return [$path];
            }
            return [];
        }
        
        // Recursivamente buscar archivos
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($path, \RecursiveDirectoryIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::SELF_FIRST
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $filePath = $file->getPathname();
                
                // Verificar si el archivo debe ser incluido
                if ($this->shouldIncludeFile($filePath, $fileTypes, $options)) {
                    $files[] = str_replace('\\', '/', $filePath);
                }
            }
        }
        
        return $files;
    }
    
    /**
     * Verificar si un archivo debe ser incluido
     * 
     * @param string $file
     * @param array $fileTypes
     * @param array $options
     * @return bool
     */
    private function shouldIncludeFile(string $file, array $fileTypes, array $options): bool {
        $filename = basename($file);
        $extension = pathinfo($file, PATHINFO_EXTENSION);
        
        // Verificar extensión
        if (!in_array($extension, $fileTypes)) {
            return false;
        }
        
        // Verificar archivos excluidos
        if (in_array($filename, $this->excludeFiles)) {
            return false;
        }
        
        // Verificar directorios excluidos
        foreach ($this->excludeDirs as $excludeDir) {
            if (strpos($file, DIRECTORY_SEPARATOR . $excludeDir . DIRECTORY_SEPARATOR) !== false) {
                return false;
            }
        }
        
        // Verificar patrones de exclusión personalizados
        if (!empty($options['exclude_patterns'])) {
            foreach ($options['exclude_patterns'] as $pattern) {
                if (fnmatch($pattern, $file)) {
                    return false;
                }
            }
        }
        
        // Verificar tamaño
        if (filesize($file) > $this->maxFileSize) {
            return false;
        }
        
        return true;
    }
    
    /**
     * Verificar si es un archivo permitido
     * 
     * @param string $file
     * @param array $fileTypes
     * @return bool
     */
    private function isAllowedFile(string $file, array $fileTypes): bool {
        $extension = pathinfo($file, PATHINFO_EXTENSION);
        return in_array($extension, $fileTypes);
    }
    
    /**
     * Obtener rutas de búsqueda
     * 
     * @param array $paths
     * @return array
     */
    private function getSearchPaths(array $paths): array {
        if (empty($paths)) {
            // Por defecto buscar en el directorio de WordPress
            return [
                ABSPATH . 'wp-content/themes',
                ABSPATH . 'wp-content/plugins',
                ABSPATH . 'wp-content/uploads',
            ];
        }
        
        // Convertir rutas relativas a absolutas
        $absolutePaths = [];
        foreach ($paths as $path) {
            if (!path_is_absolute($path)) {
                $path = ABSPATH . $path;
            }
            
            if (file_exists($path)) {
                $absolutePaths[] = $path;
            }
        }
        
        return $absolutePaths;
    }
    
    /**
     * Obtener número de línea
     * 
     * @param string $content
     * @param int $offset
     * @return int
     */
    private function getLineNumber(string $content, int $offset): int {
        return substr_count(substr($content, 0, $offset), "\n") + 1;
    }
    
    /**
     * Obtener contenido de línea
     * 
     * @param string $content
     * @param int $lineNumber
     * @return string
     */
    private function getLineContent(string $content, int $lineNumber): string {
        $lines = explode("\n", $content);
        return isset($lines[$lineNumber - 1]) ? $lines[$lineNumber - 1] : '';
    }
    
    /**
     * Truncar para preview
     * 
     * @param string $text
     * @param int $length
     * @return string
     */
    private function truncateForPreview(string $text, int $length = 100): string {
        if (strlen($text) <= $length) {
            return $text;
        }
        return substr($text, 0, $length) . '...';
    }
    
    /**
     * Obtener información del archivo
     * 
     * @param string $file
     * @return array
     */
    public function getFileInfo(string $file): array {
        $info = [
            'path' => $file,
            'name' => basename($file),
            'extension' => pathinfo($file, PATHINFO_EXTENSION),
            'size' => filesize($file),
            'modified' => filemtime($file),
            'readable' => is_readable($file),
            'writable' => is_writable($file),
            'lines' => 0,
        ];
        
        // Contar líneas si el archivo es legible
        if ($info['readable'] && $info['size'] < $this->maxFileSize) {
            $content = file_get_contents($file);
            if ($content !== false) {
                $info['lines'] = substr_count($content, "\n") + 1;
            }
        }
        
        return $info;
    }
    
    /**
     * Establecer extensiones permitidas
     * 
     * @param array $extensions
     */
    public function setAllowedExtensions(array $extensions): void {
        $this->allowedExtensions = $extensions;
    }
    
    /**
     * Establecer directorios excluidos
     * 
     * @param array $dirs
     */
    public function setExcludeDirs(array $dirs): void {
        $this->excludeDirs = $dirs;
    }
    
    /**
     * Establecer tamaño máximo de archivo
     * 
     * @param int $size
     */
    public function setMaxFileSize(int $size): void {
        $this->maxFileSize = $size;
    }
}
