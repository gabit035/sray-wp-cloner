<?php

namespace SrayWpCloner\Core;

/**
 * Manejador de base de datos
 * 
 * Proporciona métodos auxiliares para operaciones de base de datos
 * y gestión de tablas personalizadas del plugin.
 */
class Database {
    
    /** @var \wpdb */
    private $wpdb;
    
    /** @var string Prefijo de tablas del plugin */
    private $prefix;
    
    /**
     * Constructor
     */
    public function __construct() {
        global $wpdb;
        
        $this->wpdb = $wpdb;
        $this->prefix = $wpdb->prefix . 'sray_wpc_';
    }
    
    /**
     * Obtener nombre completo de tabla
     * 
     * @param string $table Nombre de la tabla sin prefijo
     * @return string
     */
    public function getTableName(string $table): string {
        return $this->prefix . $table;
    }
    
    /**
     * Crear tablas del plugin
     */
    public function createTables(): void {
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        $charset_collate = $this->wpdb->get_charset_collate();
        
        // Tabla de logs de sincronización
        $sql = "CREATE TABLE {$this->getTableName('sync_logs')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            sync_type varchar(50) NOT NULL,
            status varchar(20) NOT NULL,
            started_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            details longtext,
            error_message text,
            PRIMARY KEY (id),
            KEY sync_type (sync_type),
            KEY status (status),
            KEY started_at (started_at)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Tabla de tareas programadas
        $sql = "CREATE TABLE {$this->getTableName('scheduled_tasks')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            task_name varchar(100) NOT NULL,
            task_type varchar(50) NOT NULL,
            schedule varchar(50) NOT NULL,
            next_run datetime NOT NULL,
            last_run datetime DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'active',
            config longtext,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY task_name (task_name),
            KEY next_run (next_run),
            KEY status (status)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Tabla de backups
        $sql = "CREATE TABLE {$this->getTableName('backups')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            backup_id varchar(100) NOT NULL,
            type varchar(20) NOT NULL DEFAULT 'manual' COMMENT 'manual, scheduled, pre_restore',
            filename varchar(255) NOT NULL,
            filepath text NOT NULL,
            size bigint(20) unsigned NOT NULL DEFAULT 0,
            checksum varchar(64) NOT NULL,
            compression varchar(20) NOT NULL DEFAULT 'gzip',
            description text,
            metadata longtext,
            created_at datetime NOT NULL,
            duration decimal(10,2) DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'completed' COMMENT 'completed, failed, in_progress',
            PRIMARY KEY (id),
            UNIQUE KEY backup_id (backup_id),
            KEY type (type),
            KEY created_at (created_at),
            KEY status (status)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Tabla de conexiones remotas
        $sql = "CREATE TABLE {$this->getTableName('remote_connections')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            url varchar(255) NOT NULL,
            api_key_id varchar(50) DEFAULT NULL,
            status varchar(20) NOT NULL DEFAULT 'active',
            last_connected datetime DEFAULT NULL,
            last_sync datetime DEFAULT NULL,
            config longtext,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY name (name),
            KEY status (status),
            KEY last_sync (last_sync)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Tabla de conexiones del módulo RemoteConnection (formato simplificado)
        $table_connections = $this->wpdb->prefix . 'sray_wpc_connections';
        $sql = "CREATE TABLE {$table_connections} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            url varchar(255) NOT NULL,
            api_key text NOT NULL,
            status varchar(20) NOT NULL DEFAULT 'pending',
            last_checked datetime DEFAULT NULL,
            last_error text,
            created_at datetime NOT NULL,
            created_by bigint(20) unsigned NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY name (name),
            KEY status (status),
            KEY last_checked (last_checked)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Tabla de API keys
        $sql = "CREATE TABLE {$this->getTableName('api_keys')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            api_key varchar(64) NOT NULL,
            api_secret varchar(128) NOT NULL,
            user_id bigint(20) unsigned DEFAULT NULL,
            permissions text,
            last_used_at datetime DEFAULT NULL,
            usage_count bigint(20) unsigned DEFAULT 0,
            expires_at datetime DEFAULT NULL,
            status varchar(20) DEFAULT 'active',
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY api_key (api_key),
            KEY status (status),
            KEY user_id (user_id)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Tabla de transferencias/sincronizaciones
        $sql = "CREATE TABLE {$this->getTableName('transfers')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            connection_id bigint(20) unsigned DEFAULT NULL,
            type varchar(50) NOT NULL COMMENT 'sync, export, import, backup',
            direction varchar(20) NOT NULL DEFAULT 'push' COMMENT 'push, pull, bidirectional',
            status varchar(20) NOT NULL DEFAULT 'pending' COMMENT 'pending, in_progress, completed, failed',
            started_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            total_size bigint(20) unsigned DEFAULT 0,
            transferred_size bigint(20) unsigned DEFAULT 0,
            items_total int(11) DEFAULT 0,
            items_processed int(11) DEFAULT 0,
            error_message text,
            metadata longtext,
            PRIMARY KEY (id),
            KEY connection_id (connection_id),
            KEY type (type),
            KEY status (status),
            KEY started_at (started_at)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Tabla de templates de búsqueda y reemplazo
        $sql = "CREATE TABLE {$this->getTableName('search_replace_templates')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            description text,
            search_pattern text NOT NULL,
            replace_pattern text NOT NULL,
            options longtext,
            is_system tinyint(1) DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY name (name),
            KEY is_system (is_system)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Tabla de historial de búsqueda y reemplazo
        $sql = "CREATE TABLE {$this->getTableName('search_replace_history')} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            search_term text NOT NULL,
            replace_term text NOT NULL,
            mode varchar(20) NOT NULL,
            options longtext,
            results longtext,
            backup_data longtext,
            reversible tinyint(1) DEFAULT 0,
            status varchar(20) NOT NULL DEFAULT 'completed',
            user_id bigint(20) unsigned NOT NULL,
            executed_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY mode (mode),
            KEY executed_at (executed_at),
            KEY user_id (user_id),
            KEY reversible (reversible),
            KEY status (status)
        ) $charset_collate;";
        
        dbDelta($sql);
    }
    
    /**
     * Eliminar tablas del plugin
     */
    public function dropTables(): void {
        $tables = [
            'sync_logs',
            'scheduled_tasks',
            'remote_connections',
            'backups',
            'api_keys',
            'transfers',
            'search_replace_templates',
            'search_replace_history',
        ];
        
        foreach ($tables as $table) {
            $this->wpdb->query("DROP TABLE IF EXISTS {$this->getTableName($table)}");
        }
        
        // Eliminar tabla adicional del módulo RemoteConnection
        $table_connections = $this->wpdb->prefix . 'sray_wpc_connections';
        $this->wpdb->query("DROP TABLE IF EXISTS {$table_connections}");
    }
    
    /**
     * Insertar registro
     * 
     * @param string $table Nombre de la tabla
     * @param array $data Datos a insertar
     * @return int|false ID insertado o false en caso de error
     */
    public function insert(string $table, array $data) {
        $result = $this->wpdb->insert(
            $this->getTableName($table),
            $data,
            $this->getFormats($data)
        );
        
        return $result !== false ? $this->wpdb->insert_id : false;
    }
    
    /**
     * Actualizar registro
     * 
     * @param string $table
     * @param array $data
     * @param array $where
     * @return int|false Número de filas actualizadas
     */
    public function update(string $table, array $data, array $where) {
        return $this->wpdb->update(
            $this->getTableName($table),
            $data,
            $where,
            $this->getFormats($data),
            $this->getFormats($where)
        );
    }
    
    /**
     * Eliminar registro
     * 
     * @param string $table
     * @param array $where
     * @return int|false Número de filas eliminadas
     */
    public function delete(string $table, array $where) {
        return $this->wpdb->delete(
            $this->getTableName($table),
            $where,
            $this->getFormats($where)
        );
    }
    
    /**
     * Obtener un registro
     * 
     * @param string $table
     * @param array $where
     * @param string $output OBJECT, ARRAY_A, ARRAY_N
     * @return mixed
     */
    public function get(string $table, array $where, string $output = OBJECT) {
        $conditions = $this->buildWhereClause($where);
        
        $sql = "SELECT * FROM {$this->getTableName($table)} WHERE {$conditions['clause']}";
        
        return $this->wpdb->get_row(
            $this->wpdb->prepare($sql, ...$conditions['values']),
            $output
        );
    }
    
    /**
     * Obtener múltiples registros
     * 
     * @param string $table
     * @param array $args Argumentos de consulta
     * @return array
     */
    public function query(string $table, array $args = []): array {
        $defaults = [
            'where' => [],
            'orderby' => 'id',
            'order' => 'DESC',
            'limit' => 100,
            'offset' => 0,
            'output' => OBJECT,
        ];
        
        $args = wp_parse_args($args, $defaults);
        
        $sql = "SELECT * FROM {$this->getTableName($table)}";
        
        // WHERE clause
        if (!empty($args['where'])) {
            $conditions = $this->buildWhereClause($args['where']);
            $sql .= " WHERE {$conditions['clause']}";
            $values = $conditions['values'];
        } else {
            $values = [];
        }
        
        // ORDER BY
        $sql .= " ORDER BY {$args['orderby']} {$args['order']}";
        
        // LIMIT y OFFSET
        if ($args['limit'] > 0) {
            $sql .= " LIMIT %d OFFSET %d";
            $values[] = $args['limit'];
            $values[] = $args['offset'];
        }
        
        if (!empty($values)) {
            $sql = $this->wpdb->prepare($sql, ...$values);
        }
        
        return $this->wpdb->get_results($sql, $args['output']);
    }
    
    /**
     * Contar registros
     * 
     * @param string $table
     * @param array $where
     * @return int
     */
    public function count(string $table, array $where = []): int {
        // Verificar si la tabla existe primero
        $tableName = $this->getTableName($table);
        $tableExists = $this->wpdb->get_var(
            $this->wpdb->prepare(
                "SHOW TABLES LIKE %s",
                $tableName
            )
        );
        
        if (!$tableExists) {
            return 0;
        }
        
        $sql = "SELECT COUNT(*) FROM {$tableName}";
        
        if (!empty($where)) {
            $conditions = $this->buildWhereClause($where);
            if (!empty($conditions['clause'])) {
                $sql .= " WHERE {$conditions['clause']}";
                if (!empty($conditions['values'])) {
                    $sql = $this->wpdb->prepare($sql, ...$conditions['values']);
                }
            }
        }
        
        $result = $this->wpdb->get_var($sql);
        return (int) ($result ?? 0);
    }
    
    /**
     * Ejecutar consulta SQL directa
     * 
     * @param string $sql
     * @param array $values Valores para preparar
     * @return mixed
     */
    public function execute(string $sql, array $values = []) {
        if (!empty($values)) {
            $sql = $this->wpdb->prepare($sql, ...$values);
        }
        
        return $this->wpdb->query($sql);
    }
    
    /**
     * Iniciar transacción
     */
    public function beginTransaction(): void {
        $this->wpdb->query('START TRANSACTION');
    }
    
    /**
     * Confirmar transacción
     */
    public function commit(): void {
        $this->wpdb->query('COMMIT');
    }
    
    /**
     * Revertir transacción
     */
    public function rollback(): void {
        $this->wpdb->query('ROLLBACK');
    }
    
    /**
     * Obtener último error
     * 
     * @return string
     */
    public function getLastError(): string {
        return $this->wpdb->last_error;
    }
    
    /**
     * Construir cláusula WHERE
     * 
     * @param array $where
     * @return array
     */
    private function buildWhereClause(array $where): array {
        if (empty($where)) {
            return [
                'clause' => '',
                'values' => [],
            ];
        }
        
        $clauses = [];
        $values = [];
        
        foreach ($where as $column => $value) {
            // Sanitizar el nombre de la columna
            $column = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
            
            if (is_array($value)) {
                // Verificar si es un array con estructura de operador
                if (isset($value['operator']) && isset($value['value'])) {
                    // Soporte para operadores
                    $operator = $value['operator'];
                    $val = $value['value'];
                    
                    if ($operator === 'IN' || $operator === 'NOT IN') {
                        if (is_array($val) && !empty($val)) {
                            $placeholders = implode(',', array_fill(0, count($val), '%s'));
                            $clauses[] = "{$column} {$operator} ({$placeholders})";
                            $values = array_merge($values, $val);
                        }
                    } else {
                        $clauses[] = "{$column} {$operator} %s";
                        $values[] = $val;
                    }
                } else {
                    // Si es un array simple, usar IN
                    if (!empty($value)) {
                        $placeholders = implode(',', array_fill(0, count($value), '%s'));
                        $clauses[] = "{$column} IN ({$placeholders})";
                        $values = array_merge($values, $value);
                    }
                }
            } else {
                // Valor simple
                $clauses[] = "{$column} = %s";
                $values[] = $value;
            }
        }
        
        return [
            'clause' => implode(' AND ', $clauses),
            'values' => $values,
        ];
    }
    
    /**
     * Obtener formatos para wpdb
     * 
     * @param array $data
     * @return array
     */
    private function getFormats(array $data): array {
        $formats = [];
        
        foreach ($data as $value) {
            if (is_int($value)) {
                $formats[] = '%d';
            } elseif (is_float($value)) {
                $formats[] = '%f';
            } else {
                $formats[] = '%s';
            }
        }
        
        return $formats;
    }
    
    /**
     * Optimizar tablas
     */
    public function optimizeTables(): void {
        $tables = [
            'sync_logs',
            'scheduled_tasks',
            'remote_connections',
            'backups',
            'api_keys',
            'transfers',
            'search_replace_templates',
            'search_replace_history',
        ];
        
        foreach ($tables as $table) {
            $this->wpdb->query("OPTIMIZE TABLE {$this->getTableName($table)}");
        }
    }
    
    /**
     * Obtener información de tablas
     * 
     * @return array
     */
    public function getTablesInfo(): array {
        $info = [];
        $tables = [
            'sync_logs',
            'scheduled_tasks',
            'remote_connections',
            'backups',
            'api_keys',
            'transfers',
            'search_replace_templates',
            'search_replace_history',
        ];
        
        foreach ($tables as $table) {
            $tableName = $this->getTableName($table);
            
            $result = $this->wpdb->get_row("
                SELECT 
                    COUNT(*) as rows,
                    ROUND(((data_length + index_length) / 1024 / 1024), 2) AS size_mb
                FROM information_schema.TABLES 
                WHERE table_schema = DATABASE()
                AND table_name = '{$tableName}'
            ");
            
            $info[$table] = [
                'name' => $tableName,
                'rows' => $result->rows ?? 0,
                'size' => ($result->size_mb ?? 0) . ' MB',
            ];
        }
        
        return $info;
    }
}
