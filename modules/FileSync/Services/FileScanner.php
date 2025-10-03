<?php

namespace SrayWpCloner\Modules\FileSync\Services;

use SrayWpCloner\Core\Container;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Exception;

/**
 * Scanner de archivos para sincronización
 * 
 * Escanea directorios de WordPress para identificar archivos
 * a sincronizar, con soporte para exclusiones y filtros.
 */
class FileScanner {
    
    /** @var Container */
    private $container;
    
    /** @var array Directorios por defecto de WordPress */
    private $wpDirectories = [
        'uploads' => 'wp-content/uploads',
        'themes' => 'wp-content/themes',
        'plugins' => 'wp-content/plugins',
        'languages' => 'wp-content/languages',
        'mu-plugins' => 'wp-content/mu-plugins',
    ];
    
    /** @var array Patrones de exclusión por defecto */
    private $defaultExclusions = [
        '.git',
        '.svn',
        '.hg',
        'node_modules',
        'vendor',
        '.DS_Store',
        'Thumbs.db',
        '*.log',
        '*.tmp',
        '*.temp',
        '.htaccess',
        'wp-config.php',
        '*.bak',
        '*.swp',
        '~*',
        'cache',
        'backup',
        'backups',
    ];
    
    /** @var array Estadísticas del escaneo */
    private $stats = [
        'total_files' => 0,
        'total_size' => 0,
        'total_dirs' => 0,
        'scan_time' => 0,
        'excluded_files' => 0,
    ];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Escanear archivos
     * 
     * @param string $path Ruta a escanear (vacío para escanear todo)
     * @param array $options Opciones de escaneo
     * @return array Resultado del escaneo
     */
    public function scan(string $path = '', array $options = []): array {
        $startTime = microtime(true);
        $this->resetStats();
        
        // Opciones por defecto
        $options = wp_parse_args($options, [
            'type' => 'all', // all, uploads, themes, plugins, custom
            'calculate_size' => true,
            'check_modified' => true,
            'recursive' => true,
            'max_depth' => -1,
            'exclude_patterns' => $this->defaultExclusions,
            'include_hidden' => false,
            'follow_symlinks' => false,
            'group_by_type' => true,
        ]);
        
        try {
            // Determinar rutas a escanear
            $paths = $this->determinePaths($path, $options['type']);
            
            $result = [
                'paths' => [],
                'stats' => &$this->stats,
            ];
            
            foreach ($paths as $type => $scanPath) {
                if (!is_dir($scanPath)) {
                    continue;
                }
                
                $files = $this->scanDirectory($scanPath, $options);
                
                if ($options['group_by_type']) {
                    $result['paths'][$type] = $files;
                } else {
                    $result['paths'] = array_merge($result['paths'], $files);
                }
            }
            
            // Calcular tiempo total
            $this->stats['scan_time'] = microtime(true) - $startTime;
            
            // Log del escaneo
            $this->log('Files scanned successfully', 'info', $this->stats);
            
            return $result;
            
        } catch (Exception $e) {
            $this->log('File scan failed: ' . $e->getMessage(), 'error');
            throw $e;
        }
    }
    
    /**
     * Escanear directorio específico
     * 
     * @param string $path
     * @param array $options
     * @param int $currentDepth
     * @return array
     */
    private function scanDirectory(string $path, array $options, int $currentDepth = 0): array {
        $files = [];
        $exclusionManager = $this->getExclusionManager();
        
        // Verificar profundidad máxima
        if ($options['max_depth'] >= 0 && $currentDepth > $options['max_depth']) {
            return $files;
        }
        
        try {
            // Usar iterador recursivo o simple según opciones
            if ($options['recursive']) {
                $flags = RecursiveDirectoryIterator::SKIP_DOTS;
                
                if ($options['follow_symlinks']) {
                    $flags |= RecursiveDirectoryIterator::FOLLOW_SYMLINKS;
                }
                
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($path, $flags),
                    RecursiveIteratorIterator::SELF_FIRST
                );
            } else {
                $iterator = new \DirectoryIterator($path);
            }
            
            foreach ($iterator as $file) {
                // Saltar dots
                if ($file->isDot()) {
                    continue;
                }
                
                $filePath = $file->getPathname();
                $relativePath = $this->getRelativePath($filePath);
                
                // Verificar exclusiones
                if ($exclusionManager->isExcluded($relativePath, $options['exclude_patterns'])) {
                    $this->stats['excluded_files']++;
                    continue;
                }
                
                // Verificar archivos ocultos
                if (!$options['include_hidden'] && $this->isHidden($file->getFilename())) {
                    continue;
                }
                
                if ($file->isFile()) {
                    $fileInfo = [
                        'path' => $filePath,
                        'relative_path' => $relativePath,
                        'name' => $file->getFilename(),
                        'type' => 'file',
                        'extension' => pathinfo($file->getFilename(), PATHINFO_EXTENSION),
                    ];
                    
                    if ($options['calculate_size']) {
                        $fileInfo['size'] = $file->getSize();
                        $this->stats['total_size'] += $fileInfo['size'];
                    }
                    
                    if ($options['check_modified']) {
                        $fileInfo['modified'] = $file->getMTime();
                        $fileInfo['modified_date'] = date('Y-m-d H:i:s', $file->getMTime());
                    }
                    
                    // Calcular hash para detección de cambios
                    if (!empty($options['calculate_hash'])) {
                        $fileInfo['hash'] = $this->calculateFileHash($filePath);
                    }
                    
                    $files[] = $fileInfo;
                    $this->stats['total_files']++;
                    
                } elseif ($file->isDir() && !$options['recursive']) {
                    // Si no es recursivo, agregar directorios también
                    $dirInfo = [
                        'path' => $filePath,
                        'relative_path' => $relativePath,
                        'name' => $file->getFilename(),
                        'type' => 'directory',
                    ];
                    
                    if ($options['check_modified']) {
                        $dirInfo['modified'] = $file->getMTime();
                    }
                    
                    $files[] = $dirInfo;
                    $this->stats['total_dirs']++;
                }
            }
            
        } catch (Exception $e) {
            $this->log('Error scanning directory: ' . $path, 'error', [
                'error' => $e->getMessage()
            ]);
        }
        
        return $files;
    }
    
    /**
     * Escanear para comparación (detectar cambios)
     * 
     * @param array $sourcePaths Archivos origen
     * @param array $targetPaths Archivos destino
     * @return array Cambios detectados
     */
    public function scanForChanges(array $sourcePaths, array $targetPaths): array {
        $changes = [
            'new' => [],      // Archivos nuevos en origen
            'modified' => [], // Archivos modificados
            'deleted' => [],  // Archivos eliminados en origen
            'identical' => [], // Archivos sin cambios
        ];
        
        // Crear índices por path relativo
        $sourceIndex = $this->createPathIndex($sourcePaths);
        $targetIndex = $this->createPathIndex($targetPaths);
        
        // Buscar archivos nuevos y modificados
        foreach ($sourceIndex as $relativePath => $sourceFile) {
            if (!isset($targetIndex[$relativePath])) {
                // Archivo nuevo
                $changes['new'][] = $sourceFile;
            } else {
                $targetFile = $targetIndex[$relativePath];
                
                // Comparar por fecha de modificación o hash
                if ($this->hasFileChanged($sourceFile, $targetFile)) {
                    $changes['modified'][] = $sourceFile;
                } else {
                    $changes['identical'][] = $sourceFile;
                }
                
                // Marcar como procesado
                unset($targetIndex[$relativePath]);
            }
        }
        
        // Los archivos restantes en target son eliminados
        foreach ($targetIndex as $relativePath => $targetFile) {
            $changes['deleted'][] = $targetFile;
        }
        
        return $changes;
    }
    
    /**
     * Obtener información de uso de espacio
     * 
     * @param string $type Tipo de contenido (uploads, themes, plugins, all)
     * @return array
     */
    public function getSpaceUsage(string $type = 'all'): array {
        $usage = [];
        
        $paths = $this->determinePaths('', $type);
        
        foreach ($paths as $pathType => $path) {
            if (!is_dir($path)) {
                continue;
            }
            
            $size = $this->calculateDirectorySize($path);
            $fileCount = $this->countFiles($path);
            
            $usage[$pathType] = [
                'path' => $path,
                'size' => $size,
                'size_formatted' => size_format($size),
                'file_count' => $fileCount,
            ];
        }
        
        // Calcular totales
        $usage['total'] = [
            'size' => array_sum(array_column($usage, 'size')),
            'file_count' => array_sum(array_column($usage, 'file_count')),
        ];
        $usage['total']['size_formatted'] = size_format($usage['total']['size']);
        
        return $usage;
    }
    
    /**
     * Buscar archivos grandes
     * 
     * @param int $minSize Tamaño mínimo en bytes
     * @param string $path Ruta a buscar
     * @return array
     */
    public function findLargeFiles(int $minSize = 10485760, string $path = ''): array {
        $largeFiles = [];
        
        if (empty($path)) {
            $path = WP_CONTENT_DIR;
        }
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getSize() >= $minSize) {
                $largeFiles[] = [
                    'path' => $file->getPathname(),
                    'relative_path' => $this->getRelativePath($file->getPathname()),
                    'name' => $file->getFilename(),
                    'size' => $file->getSize(),
                    'size_formatted' => size_format($file->getSize()),
                    'modified' => date('Y-m-d H:i:s', $file->getMTime()),
                ];
            }
        }
        
        // Ordenar por tamaño descendente
        usort($largeFiles, function($a, $b) {
            return $b['size'] <=> $a['size'];
        });
        
        return $largeFiles;
    }
    
    /**
     * Determinar rutas a escanear
     * 
     * @param string $path
     * @param string $type
     * @return array
     */
    private function determinePaths(string $path, string $type): array {
        $paths = [];
        
        if (!empty($path)) {
            // Ruta personalizada
            $paths['custom'] = $path;
        } else {
            // Rutas basadas en tipo
            $basePath = ABSPATH;
            
            switch ($type) {
                case 'uploads':
                    $uploadDir = wp_upload_dir();
                    $paths['uploads'] = $uploadDir['basedir'];
                    break;
                    
                case 'themes':
                    $paths['themes'] = get_theme_root();
                    break;
                    
                case 'plugins':
                    $paths['plugins'] = WP_PLUGIN_DIR;
                    break;
                    
                case 'all':
                default:
                    $uploadDir = wp_upload_dir();
                    $paths = [
                        'uploads' => $uploadDir['basedir'],
                        'themes' => get_theme_root(),
                        'plugins' => WP_PLUGIN_DIR,
                        'languages' => WP_CONTENT_DIR . '/languages',
                    ];
                    
                    // Agregar mu-plugins si existe
                    if (is_dir(WPMU_PLUGIN_DIR)) {
                        $paths['mu-plugins'] = WPMU_PLUGIN_DIR;
                    }
                    break;
            }
        }
        
        return $paths;
    }
    
    /**
     * Calcular hash de archivo
     * 
     * @param string $filePath
     * @return string
     */
    private function calculateFileHash(string $filePath): string {
        if (!file_exists($filePath) || !is_readable($filePath)) {
            return '';
        }
        
        // Para archivos grandes, usar hash parcial
        $fileSize = filesize($filePath);
        
        if ($fileSize > 50 * 1024 * 1024) { // 50MB
            // Hash de los primeros y últimos 1MB
            $handle = fopen($filePath, 'rb');
            $beginning = fread($handle, 1024 * 1024);
            fseek($handle, -1024 * 1024, SEEK_END);
            $end = fread($handle, 1024 * 1024);
            fclose($handle);
            
            return md5($beginning . $end . $fileSize);
        } else {
            // Hash completo para archivos pequeños
            return md5_file($filePath);
        }
    }
    
    /**
     * Verificar si un archivo ha cambiado
     * 
     * @param array $sourceFile
     * @param array $targetFile
     * @return bool
     */
    private function hasFileChanged(array $sourceFile, array $targetFile): bool {
        // Primero comparar por tamaño (rápido)
        if (isset($sourceFile['size']) && isset($targetFile['size'])) {
            if ($sourceFile['size'] !== $targetFile['size']) {
                return true;
            }
        }
        
        // Luego por fecha de modificación
        if (isset($sourceFile['modified']) && isset($targetFile['modified'])) {
            if ($sourceFile['modified'] > $targetFile['modified']) {
                return true;
            }
        }
        
        // Finalmente por hash si está disponible
        if (isset($sourceFile['hash']) && isset($targetFile['hash'])) {
            return $sourceFile['hash'] !== $targetFile['hash'];
        }
        
        // Si no hay suficiente información, asumir que cambió
        return true;
    }
    
    /**
     * Crear índice de paths
     * 
     * @param array $files
     * @return array
     */
    private function createPathIndex(array $files): array {
        $index = [];
        
        foreach ($files as $file) {
            if (isset($file['relative_path'])) {
                $index[$file['relative_path']] = $file;
            }
        }
        
        return $index;
    }
    
    /**
     * Obtener ruta relativa
     * 
     * @param string $path
     * @return string
     */
    private function getRelativePath(string $path): string {
        $path = wp_normalize_path($path);
        $abspath = wp_normalize_path(ABSPATH);
        
        if (strpos($path, $abspath) === 0) {
            return substr($path, strlen($abspath));
        }
        
        return $path;
    }
    
    /**
     * Verificar si un archivo está oculto
     * 
     * @param string $filename
     * @return bool
     */
    private function isHidden(string $filename): bool {
        return strpos($filename, '.') === 0;
    }
    
    /**
     * Calcular tamaño de directorio
     * 
     * @param string $path
     * @return int
     */
    private function calculateDirectorySize(string $path): int {
        $size = 0;
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS)
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += $file->getSize();
            }
        }
        
        return $size;
    }
    
    /**
     * Contar archivos en directorio
     * 
     * @param string $path
     * @return int
     */
    private function countFiles(string $path): int {
        $count = 0;
        
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::LEAVES_ONLY
        );
        
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $count++;
            }
        }
        
        return $count;
    }
    
    /**
     * Reiniciar estadísticas
     */
    private function resetStats(): void {
        $this->stats = [
            'total_files' => 0,
            'total_size' => 0,
            'total_dirs' => 0,
            'scan_time' => 0,
            'excluded_files' => 0,
        ];
    }
    
    /**
     * Obtener gestor de exclusiones
     * 
     * @return ExclusionManager
     */
    private function getExclusionManager(): ExclusionManager {
        if (!$this->container->has('file_sync.exclusions')) {
            // Crear uno temporal si no existe
            return new ExclusionManager($this->container);
        }
        
        return $this->container->get('file_sync.exclusions');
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
            $context['component'] = 'FileScanner';
            $logger->log($level, $message, $context);
        }
    }
}
