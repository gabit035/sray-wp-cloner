<?php

namespace SrayWpCloner\Modules\DatabaseSync\Services;

/**
 * Mapeador de tablas de base de datos
 * 
 * Gestiona el mapeo de tablas entre diferentes instalaciones de WordPress,
 * maneja prefijos de tabla y relaciones.
 */
class TableMapper {
    
    /** @var \wpdb */
    private $wpdb;
    
    /** @var array Mapeo de tablas del core de WordPress */
    private $coreTables = [
        'commentmeta',
        'comments', 
        'links',
        'options',
        'postmeta',
        'posts',
        'term_relationships',
        'term_taxonomy',
        'termmeta',
        'terms',
        'usermeta',
        'users'
    ];
    
    /** @var array Tablas de red (multisite) */
    private $networkTables = [
        'blogs',
        'blogmeta',
        'site',
        'sitemeta',
        'registration_log',
        'signups'
    ];
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        $this->wpdb = $wpdb;
    }
    
    /**
     * Obtener todas las tablas de la base de datos
     * 
     * @return array
     */
    public function getAllTables(): array {
        $tables = $this->wpdb->get_col("SHOW TABLES");
        return array_filter($tables);
    }
    
    /**
     * Obtener solo las tablas de WordPress
     * 
     * @return array
     */
    public function getWordPressTables(): array {
        $prefix = $this->wpdb->prefix;
        $tables = $this->getAllTables();
        
        return array_filter($tables, function($table) use ($prefix) {
            return strpos($table, $prefix) === 0;
        });
    }
    
    /**
     * Verificar si es una tabla del core
     * 
     * @param string $tableName
     * @return bool
     */
    public function isCoreTable(string $tableName): bool {
        $prefix = $this->wpdb->prefix;
        
        foreach ($this->coreTables as $coreTable) {
            if ($tableName === $prefix . $coreTable) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Verificar si es una tabla de red (multisite)
     * 
     * @param string $tableName
     * @return bool
     */
    public function isNetworkTable(string $tableName): bool {
        $prefix = $this->wpdb->base_prefix;
        
        foreach ($this->networkTables as $networkTable) {
            if ($tableName === $prefix . $networkTable) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Mapear nombre de tabla de origen a destino
     * 
     * @param string $sourceTable Nombre de tabla origen
     * @param string $sourcePrefix Prefijo origen
     * @param string $targetPrefix Prefijo destino
     * @return string Nombre de tabla mapeado
     */
    public function mapTableName(string $sourceTable, string $sourcePrefix, string $targetPrefix): string {
        // Si la tabla no tiene el prefijo origen, retornar tal cual
        if (strpos($sourceTable, $sourcePrefix) !== 0) {
            return $sourceTable;
        }
        
        // Reemplazar prefijo
        $tableWithoutPrefix = substr($sourceTable, strlen($sourcePrefix));
        return $targetPrefix . $tableWithoutPrefix;
    }
    
    /**
     * Obtener información detallada de una tabla
     * 
     * @param string $tableName
     * @return array
     */
    public function getTableInfo(string $tableName): array {
        // Obtener estructura
        $structure = $this->wpdb->get_row("SHOW CREATE TABLE `{$tableName}`", ARRAY_A);
        
        // Obtener columnas
        $columns = $this->wpdb->get_results("SHOW COLUMNS FROM `{$tableName}`", ARRAY_A);
        
        // Obtener índices
        $indexes = $this->wpdb->get_results("SHOW INDEX FROM `{$tableName}`", ARRAY_A);
        
        // Obtener estadísticas
        $stats = $this->wpdb->get_row("
            SELECT 
                COUNT(*) as row_count,
                ROUND(((data_length + index_length) / 1024 / 1024), 2) AS size_mb
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE()
            AND table_name = '{$tableName}'
        ", ARRAY_A);
        
        return [
            'name' => $tableName,
            'structure' => $structure['Create Table'] ?? '',
            'columns' => $columns,
            'indexes' => $indexes,
            'row_count' => intval($stats['row_count'] ?? 0),
            'size_mb' => floatval($stats['size_mb'] ?? 0),
            'engine' => $this->getTableEngine($tableName),
            'collation' => $this->getTableCollation($tableName),
            'is_core' => $this->isCoreTable($tableName),
            'is_network' => $this->isNetworkTable($tableName),
        ];
    }
    
    /**
     * Obtener motor de tabla
     * 
     * @param string $tableName
     * @return string
     */
    private function getTableEngine(string $tableName): string {
        $result = $this->wpdb->get_row("
            SELECT ENGINE 
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE() 
            AND table_name = '{$tableName}'
        ");
        
        return $result->ENGINE ?? 'Unknown';
    }
    
    /**
     * Obtener collation de tabla
     * 
     * @param string $tableName
     * @return string
     */
    private function getTableCollation(string $tableName): string {
        $result = $this->wpdb->get_row("
            SELECT TABLE_COLLATION 
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE() 
            AND table_name = '{$tableName}'
        ");
        
        return $result->TABLE_COLLATION ?? 'Unknown';
    }
    
    /**
     * Obtener relaciones de clave foránea
     * 
     * @param string $tableName
     * @return array
     */
    public function getForeignKeys(string $tableName): array {
        $database = $this->wpdb->dbname;
        
        $results = $this->wpdb->get_results("
            SELECT 
                CONSTRAINT_NAME,
                COLUMN_NAME,
                REFERENCED_TABLE_NAME,
                REFERENCED_COLUMN_NAME
            FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA = '{$database}'
            AND TABLE_NAME = '{$tableName}'
            AND REFERENCED_TABLE_NAME IS NOT NULL
        ", ARRAY_A);
        
        return $results ?: [];
    }
    
    /**
     * Generar mapa de dependencias entre tablas
     * 
     * @return array
     */
    public function generateDependencyMap(): array {
        $tables = $this->getWordPressTables();
        $dependencyMap = [];
        
        foreach ($tables as $table) {
            $foreignKeys = $this->getForeignKeys($table);
            $dependencies = [];
            
            foreach ($foreignKeys as $fk) {
                $dependencies[] = $fk['REFERENCED_TABLE_NAME'];
            }
            
            $dependencyMap[$table] = array_unique($dependencies);
        }
        
        return $dependencyMap;
    }
    
    /**
     * Ordenar tablas por dependencias (para importación)
     * 
     * @param array $tables
     * @return array Tablas ordenadas
     */
    public function sortTablesByDependencies(array $tables): array {
        $dependencyMap = $this->generateDependencyMap();
        $sorted = [];
        $visited = [];
        
        foreach ($tables as $table) {
            $this->topologicalSort($table, $dependencyMap, $visited, $sorted);
        }
        
        return $sorted;
    }
    
    /**
     * Ordenamiento topológico para dependencias
     * 
     * @param string $table
     * @param array $dependencyMap
     * @param array &$visited
     * @param array &$sorted
     */
    private function topologicalSort(string $table, array $dependencyMap, array &$visited, array &$sorted): void {
        if (isset($visited[$table])) {
            return;
        }
        
        $visited[$table] = true;
        
        if (isset($dependencyMap[$table])) {
            foreach ($dependencyMap[$table] as $dependency) {
                $this->topologicalSort($dependency, $dependencyMap, $visited, $sorted);
            }
        }
        
        $sorted[] = $table;
    }
    
    /**
     * Validar integridad de tabla
     * 
     * @param string $tableName
     * @return array
     */
    public function validateTableIntegrity(string $tableName): array {
        $errors = [];
        
        // Verificar si la tabla existe
        $exists = $this->wpdb->get_var("SHOW TABLES LIKE '{$tableName}'");
        if (!$exists) {
            $errors[] = "Table {$tableName} does not exist";
            return $errors;
        }
        
        // Verificar tabla
        $result = $this->wpdb->query("CHECK TABLE `{$tableName}`");
        if ($result === false) {
            $errors[] = "Table check failed for {$tableName}";
        }
        
        // Analizar tabla
        $result = $this->wpdb->query("ANALYZE TABLE `{$tableName}`");
        if ($result === false) {
            $errors[] = "Table analysis failed for {$tableName}";
        }
        
        return $errors;
    }
}
