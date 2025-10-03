<?php

namespace SrayWpCloner\Modules\SearchReplace\Services;

use SrayWpCloner\Core\Container;

/**
 * Generador de vistas previas
 * 
 * Genera vistas previas de los cambios que se realizarán
 * antes de ejecutar el reemplazo real.
 */
class PreviewGenerator {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var int Número máximo de ejemplos por tabla/archivo
     */
    private $maxExamples = 5;
    
    /**
     * @var int Longitud máxima de contexto
     */
    private $contextLength = 150;
    
    /**
     * @var array Colores para resaltado HTML
     */
    private $highlightColors = [
        'match' => '#ffeb3b',
        'replace' => '#4caf50',
        'removed' => '#f44336',
        'added' => '#2196f3',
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
     * Generar preview de base de datos
     * 
     * @param array $searchResults
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    public function generateDatabasePreview(array $searchResults, string $search, string $replace, array $options = []): array {
        $preview = [
            'summary' => [
                'total_matches' => $searchResults['total_matches'] ?? 0,
                'tables_affected' => count($searchResults['tables'] ?? []),
                'search_term' => $search,
                'replace_term' => $replace,
                'options' => $this->formatOptions($options),
            ],
            'tables' => [],
            'examples' => [],
            'warnings' => [],
        ];
        
        // Procesar cada tabla
        foreach ($searchResults['tables'] ?? [] as $tableName => $tableData) {
            $tablePreview = [
                'name' => $tableName,
                'matches' => $tableData['matches'],
                'rows_affected' => count($tableData['rows'] ?? []),
                'columns_affected' => $tableData['columns'] ?? [],
                'examples' => [],
            ];
            
            // Generar ejemplos para esta tabla
            $exampleCount = 0;
            foreach ($tableData['rows'] ?? [] as $row) {
                if ($exampleCount >= $this->maxExamples) {
                    break;
                }
                
                foreach ($row['columns'] as $column) {
                    if ($exampleCount >= $this->maxExamples) {
                        break;
                    }
                    
                    $originalValue = $row['data'][$column] ?? '';
                    $example = $this->generateExample(
                        $originalValue,
                        $search,
                        $replace,
                        $options
                    );
                    
                    $example['table'] = $tableName;
                    $example['column'] = $column;
                    $example['row_id'] = $row['id'];
                    
                    $tablePreview['examples'][] = $example;
                    $preview['examples'][] = $example;
                    $exampleCount++;
                }
            }
            
            $preview['tables'][] = $tablePreview;
        }
        
        // Agregar advertencias si es necesario
        $preview['warnings'] = $this->generateWarnings($searchResults, $options);
        
        // Generar estadísticas
        $preview['statistics'] = $this->generateStatistics($searchResults);
        
        return $preview;
    }
    
    /**
     * Generar preview de archivos
     * 
     * @param array $searchResults
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    public function generateFilePreview(array $searchResults, string $search, string $replace, array $options = []): array {
        $preview = [
            'summary' => [
                'total_matches' => $searchResults['total_matches'] ?? 0,
                'files_affected' => $searchResults['total_files'] ?? 0,
                'search_term' => $search,
                'replace_term' => $replace,
                'options' => $this->formatOptions($options),
            ],
            'files' => [],
            'examples' => [],
            'warnings' => [],
        ];
        
        // Procesar cada archivo
        foreach ($searchResults['files'] ?? [] as $filePath => $fileData) {
            $filePreview = [
                'path' => $this->formatFilePath($filePath),
                'name' => basename($filePath),
                'matches' => $fileData['matches'],
                'size' => $this->formatFileSize($fileData['size'] ?? 0),
                'examples' => [],
            ];
            
            // Generar ejemplos para este archivo
            $exampleCount = 0;
            foreach ($fileData['lines'] ?? [] as $line) {
                if ($exampleCount >= $this->maxExamples) {
                    break;
                }
                
                $example = $this->generateLineExample(
                    $line['content'],
                    $search,
                    $replace,
                    $options
                );
                
                $example['file'] = basename($filePath);
                $example['line_number'] = $line['number'];
                
                $filePreview['examples'][] = $example;
                $preview['examples'][] = $example;
                $exampleCount++;
            }
            
            $preview['files'][] = $filePreview;
        }
        
        // Agregar advertencias
        $preview['warnings'] = $this->generateFileWarnings($searchResults, $options);
        
        // Generar estadísticas
        $preview['statistics'] = $this->generateFileStatistics($searchResults);
        
        return $preview;
    }
    
    /**
     * Generar ejemplo individual
     * 
     * @param string $original
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    private function generateExample(string $original, string $search, string $replace, array $options): array {
        // Obtener SerializedDataHandler si es necesario
        $serializedHandler = null;
        if ($this->container->has('search_replace.serialized_handler')) {
            $serializedHandler = $this->container->get('search_replace.serialized_handler');
        }
        
        // Determinar tipo de datos
        $dataType = 'string';
        if ($serializedHandler) {
            if ($serializedHandler->isSerialized($original)) {
                $dataType = 'serialized';
            } elseif ($serializedHandler->isJson($original)) {
                $dataType = 'json';
            }
        }
        
        // Realizar reemplazo
        if ($dataType !== 'string' && $serializedHandler) {
            $replaced = $serializedHandler->searchReplace($search, $replace, $original, $options);
        } else {
            if ($options['use_regex'] ?? false) {
                $replaced = preg_replace($search, $replace, $original);
            } elseif ($options['exact_match'] ?? false) {
                $replaced = ($original === $search) ? $replace : $original;
            } elseif ($options['case_sensitive'] ?? false) {
                $replaced = str_replace($search, $replace, $original);
            } else {
                $replaced = str_ireplace($search, $replace, $original);
            }
        }
        
        // Generar contexto con resaltado
        $originalContext = $this->generateContext($original, $search, $options);
        $replacedContext = $this->generateContext($replaced, $replace, $options, 'replace');
        
        // Generar diff
        $diff = $this->generateDiff($original, $replaced);
        
        return [
            'type' => $dataType,
            'original' => $originalContext,
            'replaced' => $replacedContext,
            'original_raw' => $this->truncate($original, 500),
            'replaced_raw' => $this->truncate($replaced, 500),
            'diff' => $diff,
            'changes' => $this->countChanges($original, $replaced),
        ];
    }
    
    /**
     * Generar ejemplo de línea
     * 
     * @param string $line
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    private function generateLineExample(string $line, string $search, string $replace, array $options): array {
        $example = $this->generateExample($line, $search, $replace, $options);
        
        // Agregar información específica de línea
        $example['line_preview'] = $this->generateLinePreview($line, $search, $options);
        
        return $example;
    }
    
    /**
     * Generar contexto con resaltado
     * 
     * @param string $text
     * @param string $term
     * @param array $options
     * @param string $type
     * @return string
     */
    private function generateContext(string $text, string $term, array $options, string $type = 'match'): string {
        // Si el texto es muy largo, extraer contexto alrededor del término
        if (strlen($text) > $this->contextLength * 2) {
            $position = $this->findTermPosition($text, $term, $options);
            
            if ($position !== false) {
                $start = max(0, $position - $this->contextLength / 2);
                $end = min(strlen($text), $position + strlen($term) + $this->contextLength / 2);
                
                $context = substr($text, $start, $end - $start);
                
                if ($start > 0) {
                    $context = '...' . $context;
                }
                if ($end < strlen($text)) {
                    $context = $context . '...';
                }
            } else {
                $context = $this->truncate($text, $this->contextLength);
            }
        } else {
            $context = $text;
        }
        
        // Resaltar término
        return $this->highlightTerm($context, $term, $type, $options);
    }
    
    /**
     * Encontrar posición del término
     * 
     * @param string $text
     * @param string $term
     * @param array $options
     * @return int|false
     */
    private function findTermPosition(string $text, string $term, array $options) {
        if ($options['use_regex'] ?? false) {
            if (preg_match($term, $text, $matches, PREG_OFFSET_CAPTURE)) {
                return $matches[0][1];
            }
        } elseif ($options['case_sensitive'] ?? false) {
            return strpos($text, $term);
        } else {
            return stripos($text, $term);
        }
        
        return false;
    }
    
    /**
     * Resaltar término
     * 
     * @param string $text
     * @param string $term
     * @param string $type
     * @param array $options
     * @return string
     */
    private function highlightTerm(string $text, string $term, string $type, array $options): string {
        $color = $this->highlightColors[$type] ?? $this->highlightColors['match'];
        $highlight = '<mark style="background-color: ' . $color . ';">$1</mark>';
        
        if ($options['use_regex'] ?? false) {
            return preg_replace($term, $highlight, htmlspecialchars($text));
        } else {
            $escaped = htmlspecialchars($text);
            $escapedTerm = htmlspecialchars($term);
            
            if ($options['case_sensitive'] ?? false) {
                return str_replace(
                    $escapedTerm,
                    '<mark style="background-color: ' . $color . ';">' . $escapedTerm . '</mark>',
                    $escaped
                );
            } else {
                return preg_replace(
                    '/' . preg_quote($escapedTerm, '/') . '/i',
                    '<mark style="background-color: ' . $color . ';">$0</mark>',
                    $escaped
                );
            }
        }
    }
    
    /**
     * Generar diff
     * 
     * @param string $original
     * @param string $replaced
     * @return array
     */
    private function generateDiff(string $original, string $replaced): array {
        // Para textos cortos, usar diff simple
        if (strlen($original) < 500 && strlen($replaced) < 500) {
            return $this->simpleDiff($original, $replaced);
        }
        
        // Para textos largos, solo mostrar resumen
        return [
            'type' => 'summary',
            'original_length' => strlen($original),
            'replaced_length' => strlen($replaced),
            'length_difference' => strlen($replaced) - strlen($original),
        ];
    }
    
    /**
     * Diff simple
     * 
     * @param string $original
     * @param string $replaced
     * @return array
     */
    private function simpleDiff(string $original, string $replaced): array {
        $originalLines = explode("\n", $original);
        $replacedLines = explode("\n", $replaced);
        
        $diff = [];
        $maxLines = max(count($originalLines), count($replacedLines));
        
        for ($i = 0; $i < $maxLines; $i++) {
            $originalLine = $originalLines[$i] ?? '';
            $replacedLine = $replacedLines[$i] ?? '';
            
            if ($originalLine !== $replacedLine) {
                $diff[] = [
                    'line' => $i + 1,
                    'original' => $this->truncate($originalLine, 100),
                    'replaced' => $this->truncate($replacedLine, 100),
                ];
            }
        }
        
        return [
            'type' => 'lines',
            'changes' => $diff,
        ];
    }
    
    /**
     * Generar vista previa de línea
     * 
     * @param string $line
     * @param string $search
     * @param array $options
     * @return string
     */
    private function generateLinePreview(string $line, string $search, array $options): string {
        $trimmed = trim($line);
        
        if (strlen($trimmed) <= 100) {
            return $this->highlightTerm($trimmed, $search, 'match', $options);
        }
        
        // Extraer parte relevante de la línea
        $position = $this->findTermPosition($trimmed, $search, $options);
        
        if ($position !== false) {
            $start = max(0, $position - 40);
            $end = min(strlen($trimmed), $position + strlen($search) + 40);
            
            $preview = substr($trimmed, $start, $end - $start);
            
            if ($start > 0) {
                $preview = '...' . $preview;
            }
            if ($end < strlen($trimmed)) {
                $preview = $preview . '...';
            }
            
            return $this->highlightTerm($preview, $search, 'match', $options);
        }
        
        return $this->truncate($trimmed, 100);
    }
    
    /**
     * Contar cambios
     * 
     * @param string $original
     * @param string $replaced
     * @return array
     */
    private function countChanges(string $original, string $replaced): array {
        $changes = [
            'length_change' => strlen($replaced) - strlen($original),
            'lines_original' => substr_count($original, "\n") + 1,
            'lines_replaced' => substr_count($replaced, "\n") + 1,
        ];
        
        return $changes;
    }
    
    /**
     * Generar advertencias
     * 
     * @param array $searchResults
     * @param array $options
     * @return array
     */
    private function generateWarnings(array $searchResults, array $options): array {
        $warnings = [];
        
        // Advertir si hay muchas coincidencias
        if (($searchResults['total_matches'] ?? 0) > 1000) {
            $warnings[] = [
                'type' => 'high_match_count',
                'message' => 'Large number of matches found. Operation may take some time.',
                'count' => $searchResults['total_matches'],
            ];
        }
        
        // Advertir sobre tablas críticas
        foreach ($searchResults['tables'] ?? [] as $table => $data) {
            if ($this->isCriticalTable($table)) {
                $warnings[] = [
                    'type' => 'critical_table',
                    'message' => "Table '$table' contains critical WordPress data",
                    'table' => $table,
                ];
            }
        }
        
        // Advertir si se usa regex
        if ($options['use_regex'] ?? false) {
            $warnings[] = [
                'type' => 'regex_mode',
                'message' => 'Regular expression mode is enabled. Test carefully before applying.',
            ];
        }
        
        // Advertir sobre datos serializados
        foreach ($searchResults['tables'] ?? [] as $table => $data) {
            if ($this->hasSerializedData($data)) {
                $warnings[] = [
                    'type' => 'serialized_data',
                    'message' => "Table '$table' contains serialized data",
                    'table' => $table,
                ];
                break;
            }
        }
        
        return $warnings;
    }
    
    /**
     * Generar advertencias de archivos
     * 
     * @param array $searchResults
     * @param array $options
     * @return array
     */
    private function generateFileWarnings(array $searchResults, array $options): array {
        $warnings = [];
        
        // Advertir si hay muchos archivos
        if (($searchResults['total_files'] ?? 0) > 100) {
            $warnings[] = [
                'type' => 'high_file_count',
                'message' => 'Large number of files will be modified',
                'count' => $searchResults['total_files'],
            ];
        }
        
        // Advertir sobre archivos críticos
        foreach ($searchResults['files'] ?? [] as $file => $data) {
            if ($this->isCriticalFile($file)) {
                $warnings[] = [
                    'type' => 'critical_file',
                    'message' => 'Critical WordPress file will be modified',
                    'file' => basename($file),
                ];
            }
        }
        
        return $warnings;
    }
    
    /**
     * Verificar si es tabla crítica
     * 
     * @param string $table
     * @return bool
     */
    private function isCriticalTable(string $table): bool {
        global $wpdb;
        
        $criticalTables = [
            $wpdb->users,
            $wpdb->usermeta,
            $wpdb->options,
            $wpdb->posts,
            $wpdb->postmeta,
        ];
        
        return in_array($table, $criticalTables);
    }
    
    /**
     * Verificar si es archivo crítico
     * 
     * @param string $file
     * @return bool
     */
    private function isCriticalFile(string $file): bool {
        $criticalFiles = [
            'wp-config.php',
            '.htaccess',
            'index.php',
            'functions.php',
        ];
        
        $filename = basename($file);
        return in_array($filename, $criticalFiles);
    }
    
    /**
     * Verificar si hay datos serializados
     * 
     * @param array $tableData
     * @return bool
     */
    private function hasSerializedData(array $tableData): bool {
        if (!$this->container->has('search_replace.serialized_handler')) {
            return false;
        }
        
        $serializedHandler = $this->container->get('search_replace.serialized_handler');
        
        foreach ($tableData['rows'] ?? [] as $row) {
            foreach ($row['data'] ?? [] as $value) {
                if ($serializedHandler->isSerialized($value)) {
                    return true;
                }
            }
        }
        
        return false;
    }
    
    /**
     * Generar estadísticas
     * 
     * @param array $searchResults
     * @return array
     */
    private function generateStatistics(array $searchResults): array {
        $stats = [
            'total_matches' => $searchResults['total_matches'] ?? 0,
            'tables_scanned' => count($searchResults['tables'] ?? []),
            'tables_with_matches' => 0,
            'most_affected_table' => null,
            'max_matches_in_table' => 0,
        ];
        
        foreach ($searchResults['tables'] ?? [] as $table => $data) {
            if ($data['matches'] > 0) {
                $stats['tables_with_matches']++;
                
                if ($data['matches'] > $stats['max_matches_in_table']) {
                    $stats['max_matches_in_table'] = $data['matches'];
                    $stats['most_affected_table'] = $table;
                }
            }
        }
        
        return $stats;
    }
    
    /**
     * Generar estadísticas de archivos
     * 
     * @param array $searchResults
     * @return array
     */
    private function generateFileStatistics(array $searchResults): array {
        $stats = [
            'total_matches' => $searchResults['total_matches'] ?? 0,
            'files_scanned' => count($searchResults['files'] ?? []),
            'files_with_matches' => $searchResults['total_files'] ?? 0,
            'most_affected_file' => null,
            'max_matches_in_file' => 0,
            'total_size' => 0,
        ];
        
        foreach ($searchResults['files'] ?? [] as $file => $data) {
            $stats['total_size'] += $data['size'] ?? 0;
            
            if (($data['matches'] ?? 0) > $stats['max_matches_in_file']) {
                $stats['max_matches_in_file'] = $data['matches'];
                $stats['most_affected_file'] = basename($file);
            }
        }
        
        $stats['total_size_formatted'] = $this->formatFileSize($stats['total_size']);
        
        return $stats;
    }
    
    /**
     * Formatear opciones
     * 
     * @param array $options
     * @return array
     */
    private function formatOptions(array $options): array {
        $formatted = [];
        
        if ($options['use_regex'] ?? false) {
            $formatted[] = 'Regular Expression';
        }
        
        if ($options['case_sensitive'] ?? false) {
            $formatted[] = 'Case Sensitive';
        }
        
        if ($options['exact_match'] ?? false) {
            $formatted[] = 'Exact Match';
        }
        
        if ($options['dry_run'] ?? false) {
            $formatted[] = 'Dry Run';
        }
        
        return $formatted;
    }
    
    /**
     * Formatear ruta de archivo
     * 
     * @param string $path
     * @return string
     */
    private function formatFilePath(string $path): string {
        // Remover la ruta de WordPress para hacerla más legible
        $relativePath = str_replace(ABSPATH, '', $path);
        return ltrim($relativePath, '/\\');
    }
    
    /**
     * Formatear tamaño de archivo
     * 
     * @param int $size
     * @return string
     */
    private function formatFileSize(int $size): string {
        $units = ['B', 'KB', 'MB', 'GB'];
        $unitIndex = 0;
        
        while ($size >= 1024 && $unitIndex < count($units) - 1) {
            $size /= 1024;
            $unitIndex++;
        }
        
        return round($size, 2) . ' ' . $units[$unitIndex];
    }
    
    /**
     * Truncar texto
     * 
     * @param string $text
     * @param int $length
     * @return string
     */
    private function truncate(string $text, int $length): string {
        if (strlen($text) <= $length) {
            return $text;
        }
        
        return substr($text, 0, $length) . '...';
    }
    
    /**
     * Establecer número máximo de ejemplos
     * 
     * @param int $max
     */
    public function setMaxExamples(int $max): void {
        $this->maxExamples = $max;
    }
    
    /**
     * Establecer longitud de contexto
     * 
     * @param int $length
     */
    public function setContextLength(int $length): void {
        $this->contextLength = $length;
    }
}
