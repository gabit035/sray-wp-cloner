<?php

namespace SrayWpCloner\Modules\FileSync\Services;

use SrayWpCloner\Core\Container;

/**
 * Gestor de exclusiones para sincronización de archivos
 * 
 * Maneja los patrones de exclusión y determina qué archivos
 * deben ser excluidos de la sincronización.
 */
class ExclusionManager {
    
    /** @var Container */
    private $container;
    
    /** @var array Patrones de exclusión compilados */
    private $compiledPatterns = [];
    
    /** @var array Extensiones de archivo a excluir */
    private $excludedExtensions = [
        'log', 'tmp', 'temp', 'cache', 'bak', 'swp', 'swo',
        'DS_Store', 'gitignore', 'gitkeep', 'htaccess'
    ];
    
    /** @var array Directorios a excluir siempre */
    private $excludedDirectories = [
        '.git', '.svn', '.hg', '.bzr',
        'node_modules', 'vendor', 'bower_components',
        'cache', 'temp', 'tmp', 'logs',
        '__MACOSX', '.idea', '.vscode'
    ];
    
    /** @var array Archivos específicos a excluir */
    private $excludedFiles = [
        'wp-config.php',
        'wp-config-local.php',
        '.env',
        '.htaccess',
        'robots.txt',
        'error_log',
        'debug.log',
        'Thumbs.db',
        'desktop.ini'
    ];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->loadCustomExclusions();
    }
    
    /**
     * Verificar si un archivo debe ser excluido
     * 
     * @param string $path Ruta del archivo
     * @param array $additionalPatterns Patrones adicionales
     * @return bool
     */
    public function isExcluded(string $path, array $additionalPatterns = []): bool {
        $path = wp_normalize_path($path);
        $filename = basename($path);
        $extension = pathinfo($filename, PATHINFO_EXTENSION);
        
        // Verificar archivos específicos
        if (in_array($filename, $this->excludedFiles)) {
            return true;
        }
        
        // Verificar extensiones
        if (in_array(strtolower($extension), $this->excludedExtensions)) {
            return true;
        }
        
        // Verificar directorios
        foreach ($this->excludedDirectories as $dir) {
            if (strpos($path, '/' . $dir . '/') !== false || 
                strpos($path, '/' . $dir) === strlen($path) - strlen('/' . $dir)) {
                return true;
            }
        }
        
        // Verificar patrones personalizados
        $patterns = array_merge($this->compiledPatterns, $additionalPatterns);
        foreach ($patterns as $pattern) {
            if ($this->matchesPattern($path, $pattern)) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Agregar patrón de exclusión
     * 
     * @param string $pattern
     */
    public function addPattern(string $pattern): void {
        if (!in_array($pattern, $this->compiledPatterns)) {
            $this->compiledPatterns[] = $pattern;
        }
    }
    
    /**
     * Agregar múltiples patrones
     * 
     * @param array $patterns
     */
    public function addPatterns(array $patterns): void {
        foreach ($patterns as $pattern) {
            $this->addPattern($pattern);
        }
    }
    
    /**
     * Remover patrón de exclusión
     * 
     * @param string $pattern
     */
    public function removePattern(string $pattern): void {
        $key = array_search($pattern, $this->compiledPatterns);
        if ($key !== false) {
            unset($this->compiledPatterns[$key]);
            $this->compiledPatterns = array_values($this->compiledPatterns);
        }
    }
    
    /**
     * Limpiar todos los patrones personalizados
     */
    public function clearPatterns(): void {
        $this->compiledPatterns = [];
    }
    
    /**
     * Obtener todos los patrones de exclusión
     * 
     * @return array
     */
    public function getPatterns(): array {
        return [
            'patterns' => $this->compiledPatterns,
            'extensions' => $this->excludedExtensions,
            'directories' => $this->excludedDirectories,
            'files' => $this->excludedFiles,
        ];
    }
    
    /**
     * Guardar exclusiones personalizadas
     * 
     * @param array $exclusions
     */
    public function saveCustomExclusions(array $exclusions): void {
        update_option('sray_wpc_file_exclusions', $exclusions);
        $this->loadCustomExclusions();
    }
    
    /**
     * Cargar exclusiones personalizadas
     */
    private function loadCustomExclusions(): void {
        $custom = get_option('sray_wpc_file_exclusions', []);
        
        if (!empty($custom['patterns'])) {
            $this->compiledPatterns = array_merge($this->compiledPatterns, $custom['patterns']);
        }
        
        if (!empty($custom['extensions'])) {
            $this->excludedExtensions = array_merge($this->excludedExtensions, $custom['extensions']);
        }
        
        if (!empty($custom['directories'])) {
            $this->excludedDirectories = array_merge($this->excludedDirectories, $custom['directories']);
        }
        
        if (!empty($custom['files'])) {
            $this->excludedFiles = array_merge($this->excludedFiles, $custom['files']);
        }
    }
    
    /**
     * Verificar si una ruta coincide con un patrón
     * 
     * @param string $path
     * @param string $pattern
     * @return bool
     */
    private function matchesPattern(string $path, string $pattern): bool {
        // Convertir patrón glob a regex
        $pattern = str_replace(
            ['*', '?', '[', ']'],
            ['.*', '.', '\[', '\]'],
            $pattern
        );
        
        // Agregar delimitadores de regex
        $pattern = '#' . $pattern . '#i';
        
        return (bool) preg_match($pattern, $path);
    }
    
    /**
     * Filtrar lista de archivos excluyendo los que no deben sincronizarse
     * 
     * @param array $files
     * @param array $additionalPatterns
     * @return array
     */
    public function filterFiles(array $files, array $additionalPatterns = []): array {
        $filtered = [];
        
        foreach ($files as $file) {
            $path = $file['relative_path'] ?? $file['path'] ?? '';
            
            if (!$this->isExcluded($path, $additionalPatterns)) {
                $filtered[] = $file;
            }
        }
        
        return $filtered;
    }
    
    /**
     * Obtener estadísticas de exclusión
     * 
     * @param array $files Lista de archivos antes de filtrar
     * @param array $filtered Lista de archivos después de filtrar
     * @return array
     */
    public function getExclusionStats(array $files, array $filtered): array {
        $totalFiles = count($files);
        $includedFiles = count($filtered);
        $excludedFiles = $totalFiles - $includedFiles;
        
        $totalSize = array_sum(array_column($files, 'size'));
        $includedSize = array_sum(array_column($filtered, 'size'));
        $excludedSize = $totalSize - $includedSize;
        
        return [
            'total_files' => $totalFiles,
            'included_files' => $includedFiles,
            'excluded_files' => $excludedFiles,
            'exclusion_percentage' => $totalFiles > 0 ? round(($excludedFiles / $totalFiles) * 100, 2) : 0,
            'total_size' => $totalSize,
            'included_size' => $includedSize,
            'excluded_size' => $excludedSize,
            'size_reduction' => $totalSize > 0 ? round(($excludedSize / $totalSize) * 100, 2) : 0,
        ];
    }
}
