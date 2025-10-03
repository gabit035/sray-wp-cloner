<?php

namespace SrayWpCloner\Modules\SearchReplace\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Motor de búsqueda y reemplazo en base de datos
 * 
 * Maneja las operaciones de búsqueda y reemplazo en la base de datos
 * con soporte para datos serializados.
 */
class DatabaseSearchEngine {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var \wpdb
     */
    private $wpdb;
    
    /**
     * @var SerializedDataHandler
     */
    private $serializedHandler;
    
    /**
     * @var array Columnas a excluir
     */
    private $excludeColumns = ['guid'];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        global $wpdb;
        $this->container = $container;
        $this->wpdb = $wpdb;
    }
    
    /**
     * Buscar en la base de datos
     * 
     * @param string $search
     * @param array $options
     * @return array
     */
    public function search(string $search, array $options = []): array {
        $results = [
            'tables' => [],
            'total_matches' => 0,
            'errors' => [],
        ];
        
        // Obtener tablas a buscar
        $tables = $this->getTablesToSearch($options['tables'] ?? []);
        
        foreach ($tables as $table) {
            try {
                $tableResults = $this->searchTable($table, $search, $options);
                
                if ($tableResults['matches'] > 0) {
                    $results['tables'][$table] = $tableResults;
                    $results['total_matches'] += $tableResults['matches'];
                }
                
            } catch (Exception $e) {
                $results['errors'][] = [
                    'table' => $table,
                    'error' => $e->getMessage(),
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Reemplazar en la base de datos
     * 
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    public function replace(string $search, string $replace, array $options = []): array {
        $results = [
            'replacements' => 0,
            'tables_affected' => 0,
            'details' => [],
            'errors' => [],
        ];
        
        // Modo dry run
        if ($options['dry_run'] ?? false) {
            return $this->dryRunReplace($search, $replace, $options);
        }
        
        // Obtener tablas
        $tables = $this->getTablesToSearch($options['tables'] ?? []);
        
        foreach ($tables as $table) {
            try {
                $tableResults = $this->replaceInTable($table, $search, $replace, $options);
                
                if ($tableResults['replacements'] > 0) {
                    $results['details'][$table] = $tableResults;
                    $results['replacements'] += $tableResults['replacements'];
                    $results['tables_affected']++;
                }
                
            } catch (Exception $e) {
                $results['errors'][] = [
                    'table' => $table,
                    'error' => $e->getMessage(),
                ];
            }
        }
        
        return $results;
    }
    
    /**
     * Buscar en una tabla
     * 
     * @param string $table
     * @param string $search
     * @param array $options
     * @return array
     */
    private function searchTable(string $table, string $search, array $options): array {
        $results = [
            'matches' => 0,
            'rows' => [],
            'columns' => [],
        ];
        
        // Obtener columnas de la tabla
        $columns = $this->getTableColumns($table, $options['columns'] ?? []);
        
        if (empty($columns)) {
            return $results;
        }
        
        // Obtener clave primaria
        $primaryKey = $this->getPrimaryKey($table);
        
        if (!$primaryKey) {
            throw new Exception("Table {$table} has no primary key");
        }
        
        // Construir consulta
        $conditions = [];
        foreach ($columns as $column) {
            if ($options['use_regex'] ?? false) {
                $conditions[] = "`{$column}` REGEXP %s";
            } elseif ($options['exact_match'] ?? false) {
                $conditions[] = "`{$column}` = %s";
            } else {
                $conditions[] = "`{$column}` LIKE %s";
            }
        }
        
        $where = implode(' OR ', $conditions);
        $query = "SELECT `{$primaryKey}`, " . implode(', ', array_map(function($col) {
            return "`{$col}`";
        }, $columns)) . " FROM `{$table}` WHERE {$where}";
        
        // Preparar valores para la consulta
        $values = array_fill(0, count($columns), 
            ($options['exact_match'] ?? false) ? $search : '%' . $this->wpdb->esc_like($search) . '%'
        );
        
        if ($options['limit'] ?? 0 > 0) {
            $query .= " LIMIT " . intval($options['limit']);
        }
        
        $rows = $this->wpdb->get_results($this->wpdb->prepare($query, $values), ARRAY_A);
        
        foreach ($rows as $row) {
            $rowMatches = 0;
            $matchedColumns = [];
            
            foreach ($columns as $column) {
                if (isset($row[$column])) {
                    $value = $row[$column];
                    
                    // Verificar si el valor contiene la búsqueda
                    if ($this->valueContainsSearch($value, $search, $options)) {
                        $rowMatches++;
                        $matchedColumns[] = $column;
                    }
                }
            }
            
            if ($rowMatches > 0) {
                $results['matches'] += $rowMatches;
                $results['rows'][] = [
                    'id' => $row[$primaryKey],
                    'columns' => $matchedColumns,
                    'data' => $row,
                ];
                
                foreach ($matchedColumns as $col) {
                    if (!in_array($col, $results['columns'])) {
                        $results['columns'][] = $col;
                    }
                }
            }
        }
        
        return $results;
    }
    
    /**
     * Reemplazar en una tabla
     * 
     * @param string $table
     * @param string $search
     * @param string $replace
     * @param array $options
     * @return array
     */
    private function replaceInTable(string $table, string $search, string $replace, array $options): array {
        $results = [
            'replacements' => 0,
            'rows_affected' => 0,
            'columns_affected' => [],
        ];
        
        // Obtener columnas
        $columns = $this->getTableColumns($table, $options['columns'] ?? []);
        
        if (empty($columns)) {
            return $results;
        }
        
        // Obtener clave primaria
        $primaryKey = $this->getPrimaryKey($table);
        
        if (!$primaryKey) {
            throw new Exception("Table {$table} has no primary key");
        }
        
        // Buscar filas con coincidencias
        $searchResults = $this->searchTable($table, $search, $options);
        
        if ($searchResults['matches'] === 0) {
            return $results;
        }
        
        // Obtener SerializedDataHandler
        if (!$this->serializedHandler) {
            $this->serializedHandler = $this->container->get('search_replace.serialized_handler');
        }
        
        // Procesar cada fila
        foreach ($searchResults['rows'] as $rowData) {
            $updates = [];
            $rowReplacements = 0;
            
            foreach ($rowData['columns'] as $column) {
                $originalValue = $rowData['data'][$column];
                
                // Realizar reemplazo
                if ($this->serializedHandler->isSerialized($originalValue)) {
                    // Manejar datos serializados
                    $newValue = $this->serializedHandler->searchReplace($search, $replace, $originalValue);
                } else {
                    // Reemplazo normal
                    if ($options['use_regex'] ?? false) {
                        $newValue = preg_replace($search, $replace, $originalValue);
                    } elseif ($options['exact_match'] ?? false) {
                        $newValue = ($originalValue === $search) ? $replace : $originalValue;
                    } else {
                        $newValue = str_replace($search, $replace, $originalValue);
                    }
                }
                
                if ($newValue !== $originalValue) {
                    $updates[$column] = $newValue;
                    $rowReplacements++;
                    
                    if (!in_array($column, $results['columns_affected'])) {
                        $results['columns_affected'][] = $column;
                    }
                }
            }
            
            // Actualizar la fila si hay cambios
            if (!empty($updates)) {
                $this->wpdb->update(
                    $table,
                    $updates,
                    [$primaryKey => $rowData['id']]
                );
                
                $results['rows_affected']++;
                $results['replacements'] += $rowReplacements;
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
            'tables_affected' => 0,
            'details' => [],
            'preview' => [],
        ];
        
        $searchResults = $this->search($search, $options);
        
        foreach ($searchResults['tables'] as $table => $tableData) {
            $tablePreview = [
                'table' => $table,
                'matches' => $tableData['matches'],
                'examples' => [],
            ];
            
            // Tomar algunos ejemplos para preview
            $exampleCount = 0;
            foreach ($tableData['rows'] as $row) {
                if ($exampleCount >= 3) break; // Máximo 3 ejemplos por tabla
                
                foreach ($row['columns'] as $column) {
                    $original = $row['data'][$column];
                    
                    // Simular reemplazo
                    if ($options['use_regex'] ?? false) {
                        $replaced = preg_replace($search, $replace, $original);
                    } else {
                        $replaced = str_replace($search, $replace, $original);
                    }
                    
                    $tablePreview['examples'][] = [
                        'column' => $column,
                        'original' => $this->truncateForPreview($original),
                        'replaced' => $this->truncateForPreview($replaced),
                    ];
                    
                    $exampleCount++;
                    if ($exampleCount >= 3) break;
                }
            }
            
            $results['preview'][] = $tablePreview;
            $results['replacements'] += $tableData['matches'];
            $results['tables_affected']++;
            $results['details'][$table] = [
                'replacements' => $tableData['matches'],
                'columns_affected' => $tableData['columns'],
            ];
        }
        
        return $results;
    }
    
    /**
     * Obtener tablas para buscar
     * 
     * @param array $selectedTables
     * @return array
     */
    private function getTablesToSearch(array $selectedTables = []): array {
        if (!empty($selectedTables)) {
            return $selectedTables;
        }
        
        // Obtener todas las tablas de la base de datos
        $tables = $this->wpdb->get_col("SHOW TABLES");
        
        // Filtrar tablas del sistema si es necesario
        return array_filter($tables, function($table) {
            // Excluir tablas de otros plugins si es necesario
            return true;
        });
    }
    
    /**
     * Obtener columnas de una tabla
     * 
     * @param string $table
     * @param array $selectedColumns
     * @return array
     */
    private function getTableColumns(string $table, array $selectedColumns = []): array {
        if (!empty($selectedColumns)) {
            return $selectedColumns;
        }
        
        $columns = $this->wpdb->get_col("SHOW COLUMNS FROM `{$table}`");
        
        // Filtrar columnas excluidas
        return array_filter($columns, function($column) {
            return !in_array($column, $this->excludeColumns);
        });
    }
    
    /**
     * Obtener clave primaria de una tabla
     * 
     * @param string $table
     * @return string|null
     */
    private function getPrimaryKey(string $table): ?string {
        $result = $this->wpdb->get_row("SHOW KEYS FROM `{$table}` WHERE Key_name = 'PRIMARY'");
        return $result ? $result->Column_name : null;
    }
    
    /**
     * Verificar si un valor contiene la búsqueda
     * 
     * @param string $value
     * @param string $search
     * @param array $options
     * @return bool
     */
    private function valueContainsSearch(string $value, string $search, array $options): bool {
        if ($options['use_regex'] ?? false) {
            return preg_match($search, $value) > 0;
        } elseif ($options['exact_match'] ?? false) {
            return $value === $search;
        } else {
            if ($options['case_sensitive'] ?? false) {
                return strpos($value, $search) !== false;
            } else {
                return stripos($value, $search) !== false;
            }
        }
    }
    
    /**
     * Truncar texto para preview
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
     * Obtener información de la tabla
     * 
     * @param string $table
     * @return array
     */
    public function getTableInfo(string $table): array {
        $info = [
            'name' => $table,
            'rows' => $this->wpdb->get_var("SELECT COUNT(*) FROM `{$table}`"),
            'columns' => $this->getTableColumns($table),
            'primary_key' => $this->getPrimaryKey($table),
            'size' => $this->getTableSize($table),
        ];
        
        return $info;
    }
    
    /**
     * Obtener tamaño de la tabla
     * 
     * @param string $table
     * @return int
     */
    private function getTableSize(string $table): int {
        $result = $this->wpdb->get_row("
            SELECT 
                data_length + index_length AS size
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE()
            AND table_name = '{$table}'
        ");
        
        return $result ? intval($result->size) : 0;
    }
}
