<?php

namespace SrayWpCloner\Modules\DatabaseSync\Services;

use SrayWpCloner\Core\Container;

/**
 * Servicio de exportación de base de datos
 * 
 * Maneja la exportación de tablas de la base de datos con opciones de
 * filtrado, compresión y búsqueda/reemplazo.
 */
class DatabaseExporter {
    
    /** @var Container */
    private $container;
    
    /** @var \wpdb */
    private $wpdb;
    
    /** @var array Opciones de exportación */
    private $options = [];
    
    /** @var resource|false Manejador de archivo */
    private $fileHandle;
    
    /** @var string Ruta del archivo de exportación */
    private $exportFile;
    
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
     * Exportar base de datos
     * 
     * @param array $options Opciones de exportación
     * @return array Resultado de la exportación
     * @throws \Exception
     */
    public function export(array $options = []): array {
        // Establecer opciones por defecto
        $this->options = wp_parse_args($options, [
            'tables' => [],
            'exclude_tables' => [],
            'compress' => true,
            'exclude_spam' => true,
            'exclude_transients' => true,
            'exclude_cache' => true,
            'search_replace' => [],
            'batch_size' => 1000,
        ]);
        
        // Preparar archivo de exportación
        $this->prepareExportFile();
        
        try {
            // Escribir cabecera del SQL
            $this->writeHeader();
            
            // Obtener tablas a exportar
            $tables = $this->getTablesToExport();
            
            // Exportar cada tabla
            foreach ($tables as $table) {
                $this->exportTable($table);
            }
            
            // Escribir pie del SQL
            $this->writeFooter();
            
            // Cerrar archivo
            $this->closeFile();
            
            // Comprimir si es necesario
            if ($this->options['compress']) {
                $this->compressFile();
            }
            
            // Registrar en el log
            $this->logExport();
            
            return [
                'success' => true,
                'file_path' => $this->exportFile,
                'file_size' => $this->getFileSize(),
                'tables_exported' => count($tables),
                'compressed' => $this->options['compress'],
            ];
            
        } catch (\Exception $e) {
            // Limpiar archivo en caso de error
            $this->cleanup();
            throw $e;
        }
    }
    
    /**
     * Preparar archivo de exportación
     */
    private function prepareExportFile(): void {
        // Crear directorio de exportaciones si no existe
        $exportDir = SRAY_WPC_PLUGIN_DIR . 'storage/exports';
        if (!file_exists($exportDir)) {
            wp_mkdir_p($exportDir);
        }
        
        // Generar nombre de archivo único
        $filename = sprintf(
            'database-export-%s-%s.sql',
            sanitize_title(get_bloginfo('name')),
            date('Y-m-d-His')
        );
        
        $this->exportFile = $exportDir . '/' . $filename;
        
        // Abrir archivo para escritura
        $this->fileHandle = fopen($this->exportFile, 'w');
        
        if (!$this->fileHandle) {
            throw new \Exception('Could not create export file');
        }
    }
    
    /**
     * Escribir cabecera del SQL
     */
    private function writeHeader(): void {
        $header = "-- SRAY WP Cloner Database Export\n";
        $header .= "-- Version: " . SRAY_WPC_VERSION . "\n";
        $header .= "-- Site: " . get_site_url() . "\n";
        $header .= "-- Generation Time: " . date('Y-m-d H:i:s') . "\n";
        $header .= "-- PHP Version: " . PHP_VERSION . "\n";
        $header .= "-- MySQL Version: " . $this->wpdb->db_server_info() . "\n\n";
        
        $header .= "SET SQL_MODE = \"NO_AUTO_VALUE_ON_ZERO\";\n";
        $header .= "SET time_zone = \"+00:00\";\n";
        $header .= "SET foreign_key_checks = 0;\n\n";
        
        $header .= "/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;\n";
        $header .= "/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;\n";
        $header .= "/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;\n";
        $header .= "/*!40101 SET NAMES utf8mb4 */;\n\n";
        
        fwrite($this->fileHandle, $header);
    }
    
    /**
     * Obtener tablas a exportar
     * 
     * @return array
     */
    private function getTablesToExport(): array {
        // Si no se especificaron tablas, obtener todas
        if (empty($this->options['tables'])) {
            $tables = $this->wpdb->get_col("SHOW TABLES");
        } else {
            $tables = $this->options['tables'];
        }
        
        // Filtrar tablas excluidas
        if (!empty($this->options['exclude_tables'])) {
            $tables = array_diff($tables, $this->options['exclude_tables']);
        }
        
        // Filtrar tablas de caché si está configurado
        if ($this->options['exclude_cache']) {
            $tables = $this->filterCacheTables($tables);
        }
        
        return $tables;
    }
    
    /**
     * Exportar una tabla
     * 
     * @param string $tableName
     */
    private function exportTable(string $tableName): void {
        // Escribir comentario de tabla
        fwrite($this->fileHandle, "\n-- --------------------------------------------------------\n");
        fwrite($this->fileHandle, "-- Table structure for table `{$tableName}`\n");
        fwrite($this->fileHandle, "-- --------------------------------------------------------\n\n");
        
        // Obtener CREATE TABLE statement
        $createTable = $this->wpdb->get_row("SHOW CREATE TABLE `{$tableName}`", ARRAY_A);
        
        if ($createTable) {
            // Escribir DROP TABLE IF EXISTS
            fwrite($this->fileHandle, "DROP TABLE IF EXISTS `{$tableName}`;\n");
            
            // Escribir CREATE TABLE
            fwrite($this->fileHandle, $createTable['Create Table'] . ";\n\n");
            
            // Exportar datos de la tabla
            $this->exportTableData($tableName);
        }
    }
    
    /**
     * Exportar datos de una tabla
     * 
     * @param string $tableName
     */
    private function exportTableData(string $tableName): void {
        // Contar filas totales
        $totalRows = $this->wpdb->get_var("SELECT COUNT(*) FROM `{$tableName}`");
        
        if ($totalRows == 0) {
            return;
        }
        
        fwrite($this->fileHandle, "-- Dumping data for table `{$tableName}`\n\n");
        
        // Procesar por lotes
        $offset = 0;
        $batchSize = $this->options['batch_size'];
        
        while ($offset < $totalRows) {
            $rows = $this->wpdb->get_results(
                "SELECT * FROM `{$tableName}` LIMIT {$offset}, {$batchSize}",
                ARRAY_A
            );
            
            if (empty($rows)) {
                break;
            }
            
            // Construir INSERT statements
            $this->writeInsertStatements($tableName, $rows);
            
            $offset += $batchSize;
            
            // Liberar memoria
            unset($rows);
        }
        
        fwrite($this->fileHandle, "\n");
    }
    
    /**
     * Escribir statements INSERT
     * 
     * @param string $tableName
     * @param array $rows
     */
    private function writeInsertStatements(string $tableName, array $rows): void {
        if (empty($rows)) {
            return;
        }
        
        // Obtener columnas
        $columns = array_keys($rows[0]);
        $columnsList = '`' . implode('`, `', $columns) . '`';
        
        // Construir INSERT con múltiples valores
        $insert = "INSERT INTO `{$tableName}` ({$columnsList}) VALUES\n";
        
        $values = [];
        foreach ($rows as $row) {
            $rowValues = [];
            foreach ($row as $value) {
                // Aplicar búsqueda y reemplazo si está configurado
                if (!empty($this->options['search_replace'])) {
                    $value = $this->searchReplace($value);
                }
                
                // Escapar valor
                $rowValues[] = $this->escapeValue($value);
            }
            $values[] = '(' . implode(', ', $rowValues) . ')';
        }
        
        $insert .= implode(",\n", $values) . ";\n";
        
        fwrite($this->fileHandle, $insert);
    }
    
    /**
     * Aplicar búsqueda y reemplazo
     * 
     * @param mixed $value
     * @return mixed
     */
    private function searchReplace($value) {
        if (!is_string($value)) {
            return $value;
        }
        
        foreach ($this->options['search_replace'] as $search => $replace) {
            $value = str_replace($search, $replace, $value);
        }
        
        // Manejar datos serializados
        if ($this->isSerialized($value)) {
            $value = $this->searchReplaceSerializedData($value);
        }
        
        return $value;
    }
    
    /**
     * Verificar si un valor está serializado
     * 
     * @param string $value
     * @return bool
     */
    private function isSerialized(string $value): bool {
        return (@unserialize($value) !== false || $value === 'b:0;');
    }
    
    /**
     * Búsqueda y reemplazo en datos serializados
     * 
     * @param string $serialized
     * @return string
     */
    private function searchReplaceSerializedData(string $serialized): string {
        // TODO: Implementar búsqueda/reemplazo segura en datos serializados
        // Esto requiere deserializar, reemplazar y volver a serializar
        // manteniendo la integridad de los datos
        return $serialized;
    }
    
    /**
     * Escapar valor para SQL
     * 
     * @param mixed $value
     * @return string
     */
    private function escapeValue($value): string {
        if (is_null($value)) {
            return 'NULL';
        }
        
        if (is_numeric($value)) {
            return $value;
        }
        
        // Escapar y envolver en comillas
        return "'" . $this->wpdb->_real_escape($value) . "'";
    }
    
    /**
     * Filtrar tablas de caché
     * 
     * @param array $tables
     * @return array
     */
    private function filterCacheTables(array $tables): array {
        $cachePatterns = [
            '_cache',
            '_transient',
            'wfblockediplog',
            'wfhits',
            'wfknownfilelist',
            'wftrafficrates',
        ];
        
        return array_filter($tables, function($table) use ($cachePatterns) {
            foreach ($cachePatterns as $pattern) {
                if (strpos($table, $pattern) !== false) {
                    return false;
                }
            }
            return true;
        });
    }
    
    /**
     * Escribir pie del SQL
     */
    private function writeFooter(): void {
        $footer = "\n/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;\n";
        $footer .= "/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;\n";
        $footer .= "/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;\n";
        $footer .= "SET foreign_key_checks = 1;\n";
        $footer .= "\n-- End of SRAY WP Cloner Database Export\n";
        
        fwrite($this->fileHandle, $footer);
    }
    
    /**
     * Cerrar archivo
     */
    private function closeFile(): void {
        if ($this->fileHandle) {
            fclose($this->fileHandle);
            $this->fileHandle = null;
        }
    }
    
    /**
     * Comprimir archivo
     */
    private function compressFile(): void {
        $compressedFile = $this->exportFile . '.gz';
        
        // Abrir archivos
        $source = fopen($this->exportFile, 'rb');
        $dest = gzopen($compressedFile, 'wb9'); // Máxima compresión
        
        if (!$source || !$dest) {
            throw new \Exception('Could not compress export file');
        }
        
        // Comprimir por chunks
        while (!feof($source)) {
            gzwrite($dest, fread($source, 1024 * 512));
        }
        
        // Cerrar archivos
        fclose($source);
        gzclose($dest);
        
        // Eliminar archivo sin comprimir
        unlink($this->exportFile);
        
        // Actualizar referencia
        $this->exportFile = $compressedFile;
    }
    
    /**
     * Obtener tamaño del archivo
     * 
     * @return string
     */
    private function getFileSize(): string {
        if (!file_exists($this->exportFile)) {
            return '0 B';
        }
        
        $bytes = filesize($this->exportFile);
        $units = ['B', 'KB', 'MB', 'GB'];
        $factor = floor((strlen($bytes) - 1) / 3);
        
        return sprintf("%.2f %s", $bytes / pow(1024, $factor), $units[$factor]);
    }
    
    /**
     * Registrar exportación en el log
     */
    private function logExport(): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $logger->info('Database exported successfully', [
                'file' => basename($this->exportFile),
                'size' => $this->getFileSize(),
                'tables' => count($this->getTablesToExport()),
                'compressed' => $this->options['compress'],
            ]);
        }
    }
    
    /**
     * Limpiar archivos en caso de error
     */
    private function cleanup(): void {
        $this->closeFile();
        
        if (file_exists($this->exportFile)) {
            unlink($this->exportFile);
        }
    }
}
