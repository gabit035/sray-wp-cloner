<?php
namespace SRAY_WP_Cloner\Modules\DatabaseSync\Services;

use SRAY_WP_Cloner\Core\Helpers\Logger;
use WP_Error;

class DatabaseSyncService {
    private $logger;
    private $source_db;
    private $target_db;
    private $tables_to_ignore = [
        'users',
        'usermeta',
        'blog_versions',
        'site',
        'sitemeta',
        'signups',
        'registration_log',
        'blog_versions',
        'sitecategories'
    ];

    public function __construct() {
        $this->logger = Logger::getInstance();
        global $wpdb;
        $this->source_db = $wpdb;
    }

    public function connectToTarget($db_host, $db_name, $db_user, $db_password, $db_charset = 'utf8mb4') {
        try {
            $this->target_db = new \wpdb($db_user, $db_password, $db_name, $db_host);
            $this->target_db->set_charset($db_charset);
            
            if ($this->target_db->last_error) {
                throw new \Exception($this->target_db->last_error);
            }
            
            $this->logger->info("Successfully connected to target database: {$db_name}");
            return true;
            
        } catch (\Exception $e) {
            $this->logger->error("Failed to connect to target database", [
                'error' => $e->getMessage(),
                'db_host' => $db_host,
                'db_name' => $db_name,
                'db_user' => $db_user
            ]);
            return new WP_Error('db_connection_failed', $e->getMessage());
        }
    }

    public function getTables() {
        $tables = $this->source_db->get_results('SHOW TABLES', ARRAY_N);
        $filtered_tables = [];
        
        foreach ($tables as $table) {
            $table_name = $table[0];
            $base_table = str_replace($this->source_db->prefix, '', $table_name);
            
            if (!in_array($base_table, $this->tables_to_ignore)) {
                $filtered_tables[] = [
                    'name' => $table_name,
                    'size' => $this->getTableSize($table_name),
                    'rows' => $this->getRowCount($table_name)
                ];
            }
        }
        
        return $filtered_tables;
    }

    public function syncTable($table_name, $batch_size = 1000) {
        $this->logger->info("Starting sync for table: {$table_name}");
        
        try {
            // Get table structure
            $create_table = $this->source_db->get_row("SHOW CREATE TABLE `{$table_name}`", ARRAY_N);
            $create_table_sql = $create_table[1];
            
            // Create table in target if not exists
            $this->target_db->query("DROP TABLE IF EXISTS `{$table_name}`");
            $this->target_db->query($create_table_sql);
            
            // Get total rows
            $total_rows = $this->getRowCount($table_name);
            $total_batches = ceil($total_rows / $batch_size);
            
            $this->logger->info("Syncing {$total_rows} rows in {$total_batches} batches");
            
            // Process in batches
            $imported = 0;
            for ($i = 0; $i < $total_batches; $i++) {
                $offset = $i * $batch_size;
                $rows = $this->source_db->get_results("SELECT * FROM `{$table_name}` LIMIT {$offset}, {$batch_size}", ARRAY_A);
                
                if (empty($rows)) continue;
                
                // Insert batch
                $this->insertBatch($table_name, $rows);
                $imported += count($rows);
                
                $this->logger->debug("Processed batch {$i} of {$total_batches}", [
                    'table' => $table_name,
                    'imported' => $imported,
                    'total' => $total_rows
                ]);
                
                // Prevent memory issues
                $this->source_db->flush();
                $this->target_db->flush();
            }
            
            $this->logger->info("Completed sync for table: {$table_name}", [
                'total_rows' => $total_rows,
                'imported_rows' => $imported
            ]);
            
            return [
                'table' => $table_name,
                'imported' => $imported,
                'total' => $total_rows,
                'success' => true
            ];
            
        } catch (\Exception $e) {
            $this->logger->error("Error syncing table: {$table_name}", [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString()
            ]);
            
            return [
                'table' => $table_name,
                'error' => $e->getMessage(),
                'success' => false
            ];
        }
    }
    
    private function insertBatch($table_name, $rows) {
        if (empty($rows)) return 0;
        
        $fields = array_keys($rows[0]);
        $values = [];
        $placeholders = [];
        
        foreach ($rows as $row) {
            $row_values = [];
            foreach ($fields as $field) {
                if (is_null($row[$field])) {
                    $row_values[] = 'NULL';
                } else {
                    $row_values[] = '"' . $this->target_db->_real_escape($row[$field]) . '"';
                }
            }
            $placeholders[] = '(' . implode(', ', $row_values) . ')';
        }
        
        $fields_sql = '`' . implode('`, `', $fields) . '`';
        $values_sql = implode(",\n", $placeholders);
        
        $sql = "INSERT INTO `{$table_name}` ({$fields_sql}) VALUES {$values_sql}";
        
        $this->target_db->query('START TRANSACTION');
        $result = $this->target_db->query($sql);
        
        if ($result === false) {
            $this->target_db->query('ROLLBACK');
            throw new \Exception("Failed to insert batch: " . $this->target_db->last_error);
        }
        
        $this->target_db->query('COMMIT');
        return $result;
    }
    
    private function getTableSize($table_name) {
        $result = $this->source_db->get_row("
            SELECT 
                ROUND((DATA_LENGTH + INDEX_LENGTH) / 1024 / 1024, 2) AS size_mb
            FROM information_schema.TABLES 
            WHERE TABLE_SCHEMA = DATABASE()
            AND TABLE_NAME = '{$table_name}'
        ", ARRAY_A);
        
        return $result ? $result['size_mb'] . ' MB' : 'N/A';
    }
    
    private function getRowCount($table_name) {
        $result = $this->source_db->get_var("SELECT COUNT(*) FROM `{$table_name}`");
        return (int) $result;
    }
}
