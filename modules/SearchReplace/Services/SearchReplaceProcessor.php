<?php

namespace SrayWpCloner\Modules\SearchReplace\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Procesador principal de Search & Replace
 * 
 * Orquesta las operaciones de búsqueda y reemplazo
 * coordinando los diferentes motores y servicios.
 */
class SearchReplaceProcessor {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var array Estadísticas de la operación actual
     */
    private $stats = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Preview de búsqueda en base de datos
     * 
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    public function previewDatabase(string $search, string $replace, array $options = []): array {
        $databaseEngine = $this->container->get('search_replace.database_engine');
        $previewGenerator = $this->container->get('search_replace.preview_generator');
        
        // Configurar opciones
        $options = $this->prepareOptions($options);
        $options['limit'] = $options['limit'] ?? 100;
        $options['dry_run'] = true;
        
        // Buscar coincidencias
        $results = $databaseEngine->search($search, $options);
        
        // Generar preview
        $preview = $previewGenerator->generateDatabasePreview($results, $search, $replace, $options);
        
        return [
            'success' => true,
            'preview' => $preview,
            'stats' => [
                'total_matches' => $preview['total_matches'] ?? 0,
                'tables_affected' => count($preview['tables'] ?? []),
                'preview_limit' => $options['limit'],
            ],
        ];
    }
    
    /**
     * Preview de búsqueda en archivos
     * 
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    public function previewFiles(string $search, string $replace, array $options = []): array {
        $fileEngine = $this->container->get('search_replace.file_engine');
        $previewGenerator = $this->container->get('search_replace.preview_generator');
        
        // Configurar opciones
        $options = $this->prepareOptions($options);
        $options['limit'] = $options['limit'] ?? 100;
        $options['dry_run'] = true;
        
        // Buscar coincidencias
        $results = $fileEngine->search($search, $options);
        
        // Generar preview
        $preview = $previewGenerator->generateFilePreview($results, $search, $replace, $options);
        
        return [
            'success' => true,
            'preview' => $preview,
            'stats' => [
                'total_matches' => $preview['total_matches'] ?? 0,
                'files_affected' => count($preview['files'] ?? []),
                'preview_limit' => $options['limit'],
            ],
        ];
    }
    
    /**
     * Ejecutar reemplazo en base de datos
     * 
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    public function replaceInDatabase(string $search, string $replace, array $options = []): array {
        $startTime = microtime(true);
        
        // Inicializar estadísticas
        $this->stats = [
            'total_replacements' => 0,
            'tables_affected' => 0,
            'errors' => [],
            'backup_created' => false,
        ];
        
        try {
            // Configurar opciones
            $options = $this->prepareOptions($options);
            
            // Crear backup si está configurado
            if ($options['create_backup'] ?? true) {
                $this->createDatabaseBackup();
                $this->stats['backup_created'] = true;
            }
            
            // Obtener motor de base de datos
            $databaseEngine = $this->container->get('search_replace.database_engine');
            
            // Ejecutar reemplazo
            $results = $databaseEngine->replace($search, $replace, $options);
            
            // Actualizar estadísticas
            $this->stats['total_replacements'] = $results['replacements'] ?? 0;
            $this->stats['tables_affected'] = $results['tables_affected'] ?? 0;
            $this->stats['details'] = $results['details'] ?? [];
            
            // Limpiar caché si hay reemplazos
            if ($this->stats['total_replacements'] > 0) {
                $this->clearCache();
            }
            
            $duration = microtime(true) - $startTime;
            
            return [
                'success' => true,
                'stats' => $this->stats,
                'duration' => round($duration, 2),
                'message' => sprintf(
                    'Replaced %d occurrences in %d tables',
                    $this->stats['total_replacements'],
                    $this->stats['tables_affected']
                ),
            ];
            
        } catch (Exception $e) {
            $this->stats['errors'][] = $e->getMessage();
            
            // Intentar rollback si hay backup
            if ($this->stats['backup_created']) {
                $this->attemptRollback();
            }
            
            throw $e;
        }
    }
    
    /**
     * Ejecutar reemplazo en archivos
     * 
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    public function replaceInFiles(string $search, string $replace, array $options = []): array {
        $startTime = microtime(true);
        
        // Inicializar estadísticas
        $this->stats = [
            'total_replacements' => 0,
            'files_affected' => 0,
            'errors' => [],
            'backup_created' => false,
        ];
        
        try {
            // Configurar opciones
            $options = $this->prepareOptions($options);
            
            // Crear backup si está configurado
            if ($options['create_backup'] ?? true) {
                $this->createFileBackup($options['paths'] ?? []);
                $this->stats['backup_created'] = true;
            }
            
            // Obtener motor de archivos
            $fileEngine = $this->container->get('search_replace.file_engine');
            
            // Ejecutar reemplazo
            $results = $fileEngine->replace($search, $replace, $options);
            
            // Actualizar estadísticas
            $this->stats['total_replacements'] = $results['replacements'] ?? 0;
            $this->stats['files_affected'] = $results['files_affected'] ?? 0;
            $this->stats['details'] = $results['details'] ?? [];
            
            $duration = microtime(true) - $startTime;
            
            return [
                'success' => true,
                'stats' => $this->stats,
                'duration' => round($duration, 2),
                'message' => sprintf(
                    'Replaced %d occurrences in %d files',
                    $this->stats['total_replacements'],
                    $this->stats['files_affected']
                ),
            ];
            
        } catch (Exception $e) {
            $this->stats['errors'][] = $e->getMessage();
            
            // Intentar rollback si hay backup
            if ($this->stats['backup_created']) {
                $this->attemptFileRollback();
            }
            
            throw $e;
        }
    }
    
    /**
     * Ejecutar reemplazo masivo
     * 
     * @param array $replacements Array de [search => replace]
     * @param array $options
     * @return array
     */
    public function bulkReplace(array $replacements, array $options = []): array {
        $results = [
            'success' => true,
            'operations' => [],
            'total_replacements' => 0,
            'errors' => [],
        ];
        
        foreach ($replacements as $search => $replace) {
            try {
                $mode = $options['mode'] ?? 'database';
                
                if ($mode === 'database') {
                    $result = $this->replaceInDatabase($search, $replace, $options);
                } else {
                    $result = $this->replaceInFiles($search, $replace, $options);
                }
                
                $results['operations'][] = [
                    'search' => $search,
                    'replace' => $replace,
                    'result' => $result,
                ];
                
                $results['total_replacements'] += $result['stats']['total_replacements'] ?? 0;
                
            } catch (Exception $e) {
                $results['errors'][] = [
                    'search' => $search,
                    'replace' => $replace,
                    'error' => $e->getMessage(),
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Preparar opciones
     * 
     * @param array $options
     * @return array
     */
    private function prepareOptions(array $options): array {
        // Opciones por defecto
        $defaults = [
            'use_regex' => false,
            'case_sensitive' => false,
            'exact_match' => false,
            'tables' => [],
            'columns' => [],
            'paths' => [],
            'file_types' => ['php', 'html', 'css', 'js', 'txt'],
            'exclude_patterns' => [],
            'create_backup' => true,
            'dry_run' => false,
            'limit' => 0,
        ];
        
        $options = array_merge($defaults, $options);
        
        // Validar regex si está habilitado
        if ($options['use_regex']) {
            $regexEngine = $this->container->get('search_replace.regex_engine');
            if (!$regexEngine->validate($options['search'] ?? '')['valid']) {
                throw new Exception('Invalid regular expression');
            }
        }
        
        return $options;
    }
    
    /**
     * Crear backup de base de datos
     */
    private function createDatabaseBackup(): void {
        if ($this->container->has('database_sync.exporter')) {
            $exporter = $this->container->get('database_sync.exporter');
            $result = $exporter->export([
                'filename' => 'search-replace-backup-' . date('Y-m-d-His'),
                'path' => SRAY_WPC_PLUGIN_DIR . 'storage/search-replace-backups',
            ]);
            
            $this->stats['backup_file'] = $result['file'] ?? null;
        }
    }
    
    /**
     * Crear backup de archivos
     * 
     * @param array $paths
     */
    private function createFileBackup(array $paths): void {
        if ($this->container->has('file_sync.exporter')) {
            $exporter = $this->container->get('file_sync.exporter');
            
            // Escanear archivos en las rutas especificadas
            $scanner = $this->container->get('file_sync.scanner');
            $scanResult = $scanner->scan('', ['paths' => $paths]);
            
            $result = $exporter->export($scanResult['files'] ?? [], [
                'filename' => 'search-replace-files-backup-' . date('Y-m-d-His'),
                'path' => SRAY_WPC_PLUGIN_DIR . 'storage/search-replace-backups',
                'format' => 'zip',
            ]);
            
            $this->stats['backup_file'] = $result['file'] ?? null;
        }
    }
    
    /**
     * Intentar rollback de base de datos
     */
    private function attemptRollback(): void {
        if (!empty($this->stats['backup_file']) && file_exists($this->stats['backup_file'])) {
            if ($this->container->has('database_sync.importer')) {
                try {
                    $importer = $this->container->get('database_sync.importer');
                    $importer->import($this->stats['backup_file']);
                    $this->stats['rollback_successful'] = true;
                } catch (Exception $e) {
                    $this->stats['rollback_error'] = $e->getMessage();
                }
            }
        }
    }
    
    /**
     * Intentar rollback de archivos
     */
    private function attemptFileRollback(): void {
        if (!empty($this->stats['backup_file']) && file_exists($this->stats['backup_file'])) {
            if ($this->container->has('file_sync.importer')) {
                try {
                    $importer = $this->container->get('file_sync.importer');
                    $importer->import($this->stats['backup_file'], ['overwrite' => true]);
                    $this->stats['rollback_successful'] = true;
                } catch (Exception $e) {
                    $this->stats['rollback_error'] = $e->getMessage();
                }
            }
        }
    }
    
    /**
     * Limpiar caché
     */
    private function clearCache(): void {
        // Limpiar caché de WordPress
        wp_cache_flush();
        
        // Limpiar caché de plugins populares
        if (function_exists('w3tc_flush_all')) {
            w3tc_flush_all();
        }
        
        if (function_exists('wp_cache_clear_cache')) {
            wp_cache_clear_cache();
        }
        
        if (class_exists('WP_Rocket')) {
            rocket_clean_domain();
        }
        
        // Limpiar transients
        global $wpdb;
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%'");
        $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_site_transient_%'");
    }
    
    /**
     * Obtener estadísticas actuales
     * 
     * @return array
     */
    public function getStats(): array {
        return $this->stats;
    }
}
