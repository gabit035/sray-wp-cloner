<?php

namespace SrayWpCloner\Modules\DatabaseSync\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Servicio de importación de base de datos
 * 
 * Maneja la importación de archivos SQL y SQL.GZ con soporte para:
 * - Archivos grandes (procesamiento por chunks)
 * - Búsqueda y reemplazo de URLs
 * - Validación de datos
 * - Backup automático antes de importar
 */
class DatabaseImporter {
    
    /** @var Container */
    private $container;
    
    /** @var \wpdb */
    private $wpdb;
    
    /** @var array Opciones de importación */
    private $options = [];
    
    /** @var string Archivo temporal de importación */
    private $importFile;
    
    /** @var int Tamaño del buffer para lectura */
    private const BUFFER_SIZE = 1048576; // 1MB
    
    /** @var array Estadísticas de importación */
    private $stats = [
        'tables_processed' => 0,
        'queries_executed' => 0,
        'rows_imported' => 0,
        'errors' => [],
        'start_time' => 0,
        'end_time' => 0,
    ];
    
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
     * Importar base de datos
     * 
     * @param string|array $data Archivo o contenido SQL
     * @param array $options Opciones de importación
     * @return array Resultado de la importación
     */
    public function import($data, array $options = []): array {
        $this->stats['start_time'] = microtime(true);
        
        // Establecer opciones por defecto
        $this->options = wp_parse_args($options, [
            'create_backup' => true,
            'update_urls' => true,
            'old_url' => '',
            'new_url' => get_site_url(),
            'preserve_users' => false,
            'preserve_options' => false,
            'dry_run' => false,
            'max_execution_time' => 300,
            'batch_size' => 100,
        ]);
        
        try {
            // Aumentar límites de ejecución
            $this->setExecutionLimits();
            
            // Crear backup si está configurado
            if ($this->options['create_backup'] && !$this->options['dry_run']) {
                $this->createBackup();
            }
            
            // Preparar archivo de importación
            $this->prepareImportFile($data);
            
            // Validar archivo SQL
            if (!$this->validateSqlFile()) {
                throw new Exception('Invalid SQL file format');
            }
            
            // Procesar el archivo SQL
            $this->processSqlFile();
            
            // Actualizar URLs si está configurado
            if ($this->options['update_urls'] && !empty($this->options['old_url'])) {
                $this->updateUrls();
            }
            
            // Limpiar caché y transients
            $this->cleanupAfterImport();
            
            $this->stats['end_time'] = microtime(true);
            
            // Log de importación exitosa
            $this->log('Database imported successfully', 'info', $this->stats);
            
            return [
                'success' => true,
                'message' => 'Database imported successfully',
                'stats' => $this->stats,
                'execution_time' => $this->stats['end_time'] - $this->stats['start_time'],
            ];
            
        } catch (Exception $e) {
            $this->stats['errors'][] = $e->getMessage();
            $this->log('Import failed: ' . $e->getMessage(), 'error', $this->stats);
            
            // Intentar restaurar backup si falló
            if ($this->options['create_backup'] && !$this->options['dry_run']) {
                $this->attemptRestore();
            }
            
            throw $e;
        } finally {
            // Limpiar archivos temporales
            $this->cleanup();
        }
    }
    
    /**
     * Preparar archivo de importación
     * 
     * @param mixed $data
     */
    private function prepareImportFile($data): void {
        $importDir = SRAY_WPC_PLUGIN_DIR . 'storage/imports';
        if (!file_exists($importDir)) {
            wp_mkdir_p($importDir);
        }
        
        $this->log('Preparing import file', 'info', ['data_type' => gettype($data)]);
        
        // Si es un archivo subido
        if (is_array($data) && isset($data['tmp_name'])) {
            $this->importFile = $importDir . '/' . uniqid('import_') . '.sql';
            
            // Verificar si está comprimido
            if (substr($data['name'], -3) === '.gz') {
                $this->log('Decompressing uploaded file', 'info', ['name' => $data['name']]);
                $this->decompressFile($data['tmp_name'], $this->importFile);
            } else {
                move_uploaded_file($data['tmp_name'], $this->importFile);
            }
        }
        // Si es una ruta de archivo
        elseif (is_string($data)) {
            // Normalizar la ruta (convertir \/ a DIRECTORY_SEPARATOR)
            $normalizedPath = str_replace(['\\/', '/'], DIRECTORY_SEPARATOR, $data);
            $this->log('Processing string data', 'info', [
                'original' => $data,
                'normalized' => $normalizedPath,
                'exists' => file_exists($normalizedPath)
            ]);
            
            if (file_exists($normalizedPath)) {
                $this->log('Processing file path', 'info', ['path' => $normalizedPath]);
                
                if (substr($normalizedPath, -3) === '.gz' || substr($normalizedPath, -7) === '.sql.gz') {
                    $this->importFile = $importDir . '/' . uniqid('import_') . '.sql';
                    $this->log('Decompressing file', 'info', [
                        'source' => $normalizedPath,
                        'dest' => $this->importFile,
                        'source_size' => filesize($normalizedPath)
                    ]);
                    $this->decompressFile($normalizedPath, $this->importFile);
                    $this->log('File decompressed', 'info', [
                        'dest_size' => file_exists($this->importFile) ? filesize($this->importFile) : 0
                    ]);
                } else {
                    $this->importFile = $normalizedPath;
                }
            } else {
                // Si no es un archivo, asumir que es contenido SQL directo
                $this->log('Treating string as SQL content', 'info', ['length' => strlen($data)]);
                $this->importFile = $importDir . '/' . uniqid('import_') . '.sql';
                file_put_contents($this->importFile, $data);
            }
        }
        else {
            throw new Exception('Invalid import data format');
        }
        
        if (!file_exists($this->importFile)) {
            throw new Exception('Could not prepare import file');
        }
        
        $this->log('Import file prepared', 'info', [
            'file' => $this->importFile,
            'size' => filesize($this->importFile)
        ]);
    }
    
    /**
     * Descomprimir archivo GZ
     * 
     * @param string $source Archivo comprimido
     * @param string $dest Archivo destino
     * @throws Exception Si ocurre algún error durante la descompresión
     */
    private function decompressFile(string $source, string $dest): void {
        $this->log('Starting file decompression', 'debug', [
            'source' => $source,
            'destination' => $dest,
            'source_exists' => file_exists($source),
            'source_size' => file_exists($source) ? filesize($source) : 0
        ]);

        // Verificar si la extensión zlib está cargada
        if (!extension_loaded('zlib')) {
            $error = 'La extensión zlib no está cargada. Se requiere para descomprimir archivos .gz';
            $this->log($error, 'error');
            throw new Exception($error);
        }

        // Verificar si el archivo fuente existe y es legible
        if (!is_readable($source)) {
            $error = "No se puede leer el archivo fuente: $source";
            $this->log($error, 'error');
            throw new Exception($error);
        }

        // Verificar si el directorio de destino es escribible
        $destDir = dirname($dest);
        if (!is_writable($destDir)) {
            $error = "El directorio de destino no es escribible: $destDir";
            $this->log($error, 'error');
            throw new Exception($error);
        }

        // Verificar si el archivo de salida ya existe y es escribible
        if (file_exists($dest) && !is_writable($dest)) {
            $error = "El archivo de destino ya existe y no es escribible: $dest";
            $this->log($error, 'error');
            throw new Exception($error);
        }

        // Usar gzopen para leer el archivo comprimido
        $gzHandle = @gzopen($source, 'rb');
        if ($gzHandle === false) {
            $error = 'No se pudo abrir el archivo comprimido: ' . $source . ' - ' . error_get_last()['message'];
            $this->log($error, 'error');
            throw new Exception($error);
        }
        
        // Abrir el archivo de destino para escritura
        $destHandle = @fopen($dest, 'wb');
        if ($destHandle === false) {
            gzclose($gzHandle);
            $error = 'No se pudo crear el archivo de destino: ' . $dest . ' - ' . error_get_last()['message'];
            $this->log($error, 'error');
            throw new Exception($error);
        }
        
        $this->log('Handles opened successfully, starting decompression', 'debug');
        
        $bytesWritten = 0;
        $startTime = microtime(true);
        
        try {
            // Leer y escribir en bloques
            while (!gzeof($gzHandle)) {
                $buffer = gzread($gzHandle, self::BUFFER_SIZE);
                if ($buffer === false) {
                    throw new Exception('Error al leer del archivo comprimido');
                }
                
                $bytesWritten += fwrite($destHandle, $buffer);
                
                // Verificar errores después de escribir
                if ($buffer !== '' && $bytesWritten === 0) {
                    throw new Exception('Error al escribir en el archivo de destino');
                }
            }
            
            $elapsed = round(microtime(true) - $startTime, 2);
            $this->log(sprintf(
                'Decompression completed successfully. Wrote %s bytes in %s seconds',
                number_format($bytesWritten),
                $elapsed
            ), 'info');
            
        } catch (Exception $e) {
            // Cerrar los manejadores
            gzclose($gzHandle);
            fclose($destHandle);
            
            // Eliminar el archivo de destino si existe (puede estar corrupto)
            if (file_exists($dest)) {
                @unlink($dest);
            }
            
            $this->log('Error during decompression: ' . $e->getMessage(), 'error');
            throw $e;
        }
        
        // Cerrar los manejadores
        gzclose($gzHandle);
        
        if (!fclose($destHandle)) {
            $error = 'Error al cerrar el archivo de destino: ' . $dest;
            $this->log($error, 'error');
            throw new Exception($error);
        }
        
        // Verificar que el archivo de destino tenga contenido
        clearstatcache(true, $dest);
        $finalSize = filesize($dest);
        
        if ($finalSize === 0) {
            $error = 'El archivo de destino está vacío después de la descompresión';
            $this->log($error, 'error');
            @unlink($dest); // Limpiar archivo vacío
            throw new Exception($error);
        }
        
        $this->log('File decompressed successfully', 'info', [
            'original_size' => filesize($source),
            'decompressed_size' => $finalSize,
            'compression_ratio' => $finalSize > 0 ? round(filesize($source) / $finalSize * 100, 2) . '%' : 'N/A'
        ]);
    }
    
    /**
     * Validar archivo SQL
     * 
     * @return bool
     */
    private function validateSqlFile(): bool {
        $this->log('=== START SQL FILE VALIDATION ===', 'info');
        $this->log('Validating SQL file', 'info', [
            'file' => $this->importFile,
            'file_exists' => file_exists($this->importFile) ? 'yes' : 'no',
            'is_readable' => is_readable($this->importFile) ? 'yes' : 'no',
        ]);
        
        if (!file_exists($this->importFile)) {
            $this->log('SQL file does not exist', 'error', [
                'file' => $this->importFile,
                'current_dir' => getcwd(),
                'realpath' => realpath($this->importFile),
            ]);
            return false;
        }
        
        $fileSize = filesize($this->importFile);
        $this->log('SQL file info', 'debug', [
            'size_bytes' => $fileSize,
            'size_human' => $this->formatBytes($fileSize),
            'last_modified' => date('Y-m-d H:i:s', filemtime($this->importFile)),
            'permissions' => substr(sprintf('%o', fileperms($this->importFile)), -4),
        ]);
        
        if ($fileSize === 0) {
            $this->log('SQL file is empty', 'error');
            return false;
        }
        
        // Verificar tipo MIME del archivo
        $fileInfo = finfo_open(FILEINFO_MIME);
        $mimeType = finfo_file($fileInfo, $this->importFile);
        $fileEncoding = finfo_file($fileInfo, $this->importFile, FILEINFO_MIME_ENCODING);
        finfo_close($fileInfo);
        
        $this->log('File MIME information', 'debug', [
            'mime_type' => $mimeType,
            'encoding' => $fileEncoding,
            'file_extension' => pathinfo($this->importFile, PATHINFO_EXTENSION),
        ]);
        
        // Verificar si es un archivo comprimido
        $isCompressed = $this->isFileCompressed($this->importFile);
        $this->log('Compression check', 'debug', [
            'is_compressed' => $isCompressed ? 'yes' : 'no',
        ]);
        
        // Si está comprimido, intentar descomprimirlo primero
        if ($isCompressed) {
            $this->log('File appears to be compressed, attempting to decompress', 'debug');
            $decompressedFile = $this->importFile . '.decompressed';
            
            try {
                $this->decompressFile($this->importFile, $decompressedFile);
                
                if (file_exists($decompressedFile) && filesize($decompressedFile) > 0) {
                    $this->log('Successfully decompressed file', 'debug', [
                        'original_size' => filesize($this->importFile),
                        'decompressed_size' => filesize($decompressedFile),
                    ]);
                    
                    // Reemplazar el archivo original con el descomprimido
                    @unlink($this->importFile);
                    rename($decompressedFile, $this->importFile);
                } else {
                    $this->log('Failed to decompress file or decompressed file is empty', 'error');
                    @unlink($decompressedFile);
                    return false;
                }
            } catch (\Exception $e) {
                $this->log('Error decompressing file: ' . $e->getMessage(), 'error');
                @unlink($decompressedFile);
                return false;
            }
        }
        
        // Leer las primeras líneas para validación básica
        $handle = @fopen($this->importFile, 'r');
        if ($handle === false) {
            $this->log('Failed to open SQL file for reading', 'error', [
                'error' => error_get_last(),
                'file' => $this->importFile,
                'realpath' => realpath($this->importFile),
            ]);
            return false;
        }
        
        $isValid = false;
        $lineCount = 0;
        $firstLines = [];
        $firstBytes = '';
        
        // Leer los primeros 1000 bytes para análisis de encabezado
        $firstBytes = fread($handle, 1000);
        rewind($handle);
        
        $this->log('File header analysis', 'debug', [
            'first_100_bytes' => bin2hex(substr($firstBytes, 0, 100)),
            'is_binary' => $this->isBinary($firstBytes) ? 'yes' : 'no',
            'has_utf8_bom' => strpos($firstBytes, "\xEF\xBB\xBF") === 0 ? 'yes' : 'no',
        ]);
        
        // Verificar si es un archivo SQL válido
        $sqlKeywords = [
            'CREATE TABLE', 'INSERT INTO', 'DROP TABLE', '-- ', '/*!', 'SET ', 
            'LOCK TABLES', 'UNLOCK TABLES', '/*!40101', '/*!40014', '/*!40000',
            '/*!50003', 'DELIMITER', 'CREATE DATABASE', 'USE '
        ];
        
        while (($line = fgets($handle)) !== false && $lineCount < 100) {
            $trimmedLine = trim($line);
            $firstLines[] = $trimmedLine;
            
            // Buscar indicadores de SQL válido
            foreach ($sqlKeywords as $keyword) {
                if (stripos($trimmedLine, $keyword) === 0) {
                    $isValid = true;
                    $this->log('Valid SQL pattern found', 'debug', [
                        'line' => $lineCount + 1,
                        'keyword' => $keyword,
                        'content' => $trimmedLine,
                    ]);
                    break 2; // Salir de ambos bucles
                }
            }
            
            $lineCount++;
        }
        
        // Si no es válido, registrar las primeras líneas para depuración
        if (!$isValid) {
            $this->log('No valid SQL patterns found in first 100 lines', 'warning', [
                'first_10_lines' => array_slice($firstLines, 0, 10),
                'file_size' => $fileSize,
                'file_extension' => pathinfo($this->importFile, PATHINFO_EXTENSION),
                'sample_content' => substr(implode("\n", array_slice($firstLines, 0, 5)), 0, 500) . '...',
            ]);
            
            // Si parece ser un archivo de texto, forzar la validación
            if (strpos($mimeType, 'text/') === 0 || 
                strpos($mimeType, 'application/x-sql') !== false ||
                strpos($mimeType, 'application/sql') !== false ||
                !$this->isBinary($firstBytes)) {
                $this->log('File appears to be text/SQL but no patterns matched. Proceeding with import.', 'warning');
                $isValid = true;
            }
        }
        
        fclose($handle);
        
        $this->log('SQL file validation ' . ($isValid ? 'PASSED' : 'FAILED'), $isValid ? 'info' : 'error');
        $this->log('=== END SQL FILE VALIDATION ===', 'info');
        
        return $isValid;
    }
    
    /**
     * Verificar si un archivo está comprimido
     * 
     * @param string $filePath
     * @return bool
     */
    private function isFileCompressed(string $filePath): bool {
        // Verificar por extensión
        $extension = strtolower(pathinfo($filePath, PATHINFO_EXTENSION));
        if (in_array($extension, ['gz', 'gzip', 'sql.gz'])) {
            return true;
        }
        
        // Verificar por firma mágica
        $handle = @fopen($filePath, 'rb');
        if ($handle) {
            $header = fread($handle, 2);
            fclose($handle);
            
            // Verificar firma mágica de GZIP (0x1F 0x8B)
            if (strlen($header) >= 2 && $header[0] === "\x1F" && $header[1] === "\x8B") {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Verificar si los datos son binarios
     * 
     * @param string $data
     * @return bool
     */
    private function isBinary(string $data): bool {
        // Si hay bytes nulos, probablemente sea binario
        if (strpos($data, "\0") !== false) {
            return true;
        }
        
        // Verificar si hay muchos caracteres no imprimibles
        $nonPrintable = 0;
        $length = min(strlen($data), 1000); // Revisar solo los primeros 1000 bytes
        
        for ($i = 0; $i < $length; $i++) {
            $char = $data[$i];
            // Caracteres de control no imprimibles (excepto tab, newline, return)
            if (($char < "\x20" && !in_array($char, ["\t", "\n", "\r"])) || $char === "\x7F") {
                $nonPrintable++;
            }
        }
        
        // Si más del 30% de los caracteres son no imprimibles, asumir que es binario
        return ($nonPrintable / $length) > 0.3;
    }
    
    /**
     * Formatear bytes en un formato legible
     * 
     * @param int $bytes
     * @param int $precision
     * @return string
     */
    private function formatBytes(int $bytes, int $precision = 2): string {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $bytes = max($bytes, 0);
        $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
        $pow = min($pow, count($units) - 1);
        $bytes /= (1 << (10 * $pow));
        
        return round($bytes, $precision) . ' ' . $units[$pow];
    }
    
    /**
     * Procesar archivo SQL
     * 
     * @throws Exception Si hay un error al procesar el archivo SQL
     */
    private function processSqlFile(): void {
        $this->log('=== START SQL FILE PROCESSING ===', 'info', [
            'file' => $this->importFile,
            'file_size' => filesize($this->importFile),
            'memory_usage' => memory_get_usage(true) / 1024 / 1024 . 'MB'
        ]);
        
        $handle = @fopen($this->importFile, 'r');
        if (!$handle) {
            $error = 'No se pudo abrir el archivo SQL para procesamiento: ' . error_get_last()['message'];
            $this->log($error, 'error');
            throw new Exception($error);
        }
        
        $query = '';
        $inString = false;
        $stringChar = '';
        $lineNumber = 0;
        $queryCount = 0;
        $startTime = microtime(true);
        $lastLogTime = $startTime;
        $lastQuery = '';
        
        try {
            while (($line = fgets($handle)) !== false) {
                $lineNumber++;
                
                // Log de progreso cada 5 segundos
                $currentTime = microtime(true);
                if (($currentTime - $lastLogTime) > 5) {
                    $this->log(sprintf(
                        'Procesando archivo SQL - Línea %d, %d consultas ejecutadas, memoria: %s',
                        $lineNumber,
                        $queryCount,
                        $this->formatBytes(memory_get_usage(true))
                    ), 'debug');
                    $lastLogTime = $currentTime;
                }
                
                // Saltar comentarios y líneas vacías
                $trimmedLine = trim($line);
                if (empty($trimmedLine) || 
                    strpos($trimmedLine, '--') === 0 || 
                    strpos($trimmedLine, '#') === 0) {
                    continue;
                }
                
                // Procesar línea carácter por carácter para manejar strings correctamente
                $processedLine = $this->processQueryLine($line, $inString, $stringChar);
                $query .= $processedLine;
                
                // Si encontramos un punto y coma fuera de un string, ejecutar query
                if (!$inString && substr(rtrim($processedLine), -1) === ';') {
                    $query = trim($query);
                    if (!empty($query)) {
                        $queryStart = microtime(true);
                        $this->log(sprintf(
                            'Ejecutando consulta #%d (Línea %d, Longitud: %d)',
                            $queryCount + 1,
                            $lineNumber,
                            strlen($query)
                        ), 'debug');
                        
                        $this->executeQuery($query, $lineNumber);
                        $queryCount++;
                        
                        $queryTime = microtime(true) - $queryStart;
                        if ($queryTime > 1.0) { // Log queries lentas
                            $this->log(sprintf(
                                'Consulta lenta (%.2fs): %s...',
                                $queryTime,
                                substr($query, 0, 100)
                            ), 'warning');
                        }
                    }
                    $query = '';
                }
            }
            
            // Ejecutar última query si existe
            $query = trim($query);
            if (!empty($query)) {
                $this->log(sprintf(
                    'Ejecutando consulta final #%d (Línea %d, Longitud: %d)',
                    $queryCount + 1,
                    $lineNumber,
                    strlen($query)
                ), 'debug');
                
                $this->executeQuery($query, $lineNumber);
                $queryCount++;
            }
            
            $totalTime = microtime(true) - $startTime;
            $this->log(sprintf(
                'Procesamiento de archivo SQL completado - %d consultas en %.2f segundos (%.2f consultas/segundo)',
                $queryCount,
                $totalTime,
                $queryCount / ($totalTime ?: 1)
            ), 'info');
            
        } catch (Exception $e) {
            $this->log(sprintf(
                'Error al procesar el archivo SQL en la línea %d: %s',
                $lineNumber,
                $e->getMessage()
            ), 'error', [
                'trace' => $e->getTraceAsString(),
                'last_query' => $lastQuery,
                'current_query' => $query
            ]);
            
            throw $e;
            
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
            
            $this->log('=== END SQL FILE PROCESSING ===', 'info', [
                'total_queries' => $queryCount,
                'execution_time' => microtime(true) - $startTime . 's',
                'memory_peak' => memory_get_peak_usage(true) / 1024 / 1024 . 'MB'
            ]);
        }
    }
    
    /**
     * Procesar línea de query
     * 
     * @param string $line
     * @param bool &$inString
     * @param string &$stringChar
     * @return string
     */
    private function processQueryLine(string $line, bool &$inString, string &$stringChar): string {
        $processed = '';
        $escaped = false;
        
        for ($i = 0; $i < strlen($line); $i++) {
            $char = $line[$i];
            $processed .= $char;
            
            if ($escaped) {
                $escaped = false;
                continue;
            }
            
            if ($char === '\\') {
                $escaped = true;
                continue;
            }
            
            if ($inString) {
                if ($char === $stringChar) {
                    $inString = false;
                    $stringChar = '';
                }
            } else {
                if ($char === '"' || $char === "'") {
                    $inString = true;
                    $stringChar = $char;
                }
            }
        }
        
        return $processed;
    }
    
    /**
     * Ejecutar query SQL
     * 
     * @param string $query
     * @param int $lineNumber
     */
    private function executeQuery(string $query, int $lineNumber): void {
        $query = trim($query);
        if (empty($query)) {
            return;
        }
        
        // Aplicar búsqueda y reemplazo si está configurado
        if ($this->options['update_urls'] && !empty($this->options['old_url'])) {
            $query = $this->applySearchReplace($query);
        }
        
        // Filtrar queries según opciones
        if ($this->shouldSkipQuery($query)) {
            return;
        }
        
        // Si es dry run, solo contar
        if ($this->options['dry_run']) {
            $this->stats['queries_executed']++;
            $this->analyzeQuery($query);
            return;
        }
        
        // Ejecutar query
        $result = $this->wpdb->query($query);
        
        if ($result === false) {
            $error = sprintf(
                'Query failed at line %d: %s',
                $lineNumber,
                $this->wpdb->last_error
            );
            $this->stats['errors'][] = $error;
            
            // Log del error pero continuar con la importación
            $this->log('Query execution failed', 'warning', [
                'line' => $lineNumber,
                'error' => $this->wpdb->last_error,
                'query_sample' => substr($query, 0, 200),
            ]);
        } else {
            $this->stats['queries_executed']++;
            $this->analyzeQuery($query);
        }
    }
    
    /**
     * Analizar query para estadísticas
     * 
     * @param string $query
     */
    private function analyzeQuery(string $query): void {
        $upperQuery = strtoupper(substr($query, 0, 50));
        
        if (strpos($upperQuery, 'CREATE TABLE') !== false) {
            $this->stats['tables_processed']++;
        } elseif (strpos($upperQuery, 'INSERT INTO') !== false) {
            // Intentar contar rows aproximadamente
            $matches = [];
            if (preg_match('/VALUES\s*\(/i', $query)) {
                $this->stats['rows_imported']++;
            }
        }
    }
    
    /**
     * Determinar si se debe saltar una query
     * 
     * @param string $query
     * @return bool
     */
    private function shouldSkipQuery(string $query): bool {
        $upperQuery = strtoupper($query);
        
        // Si preservar usuarios, saltar queries de usuarios
        if ($this->options['preserve_users']) {
            if (strpos($upperQuery, $this->wpdb->users) !== false ||
                strpos($upperQuery, $this->wpdb->usermeta) !== false) {
                return true;
            }
        }
        
        // Si preservar opciones, saltar tabla de opciones
        if ($this->options['preserve_options']) {
            if (strpos($upperQuery, $this->wpdb->options) !== false) {
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Aplicar búsqueda y reemplazo
     * 
     * @param string $query
     * @return string
     */
    private function applySearchReplace(string $query): string {
        if (empty($this->options['old_url']) || empty($this->options['new_url'])) {
            return $query;
        }
        
        // Reemplazo simple para URLs
        $query = str_replace(
            $this->options['old_url'],
            $this->options['new_url'],
            $query
        );
        
        // Manejar datos serializados si los hay
        if (strpos($query, 'a:') !== false || strpos($query, 's:') !== false) {
            $handler = $this->container->get('database_sync.serializer');
            $query = $handler->searchReplace($query, [
                $this->options['old_url'] => $this->options['new_url']
            ]);
        }
        
        return $query;
    }
    
    /**
     * Actualizar URLs en la base de datos
     */
    private function updateUrls(): void {
        if (empty($this->options['old_url']) || empty($this->options['new_url'])) {
            return;
        }
        
        $oldUrl = $this->options['old_url'];
        $newUrl = $this->options['new_url'];
        
        // Tablas y columnas a actualizar
        $replacements = [
            $this->wpdb->options => ['option_value'],
            $this->wpdb->posts => ['post_content', 'guid'],
            $this->wpdb->postmeta => ['meta_value'],
            $this->wpdb->comments => ['comment_content'],
            $this->wpdb->commentmeta => ['meta_value'],
            $this->wpdb->term_taxonomy => ['description'],
            $this->wpdb->termmeta => ['meta_value'],
        ];
        
        foreach ($replacements as $table => $columns) {
            // Verificar si la tabla existe
            if (!$this->tableExists($table)) {
                continue;
            }
            
            foreach ($columns as $column) {
                // Update simple strings
                $this->wpdb->query($this->wpdb->prepare(
                    "UPDATE {$table} SET {$column} = REPLACE({$column}, %s, %s)",
                    $oldUrl,
                    $newUrl
                ));
                
                // Manejar datos serializados
                $this->updateSerializedData($table, $column, $oldUrl, $newUrl);
            }
        }
        
        // Actualizar opciones específicas de WordPress
        update_option('siteurl', $newUrl);
        update_option('home', $newUrl);
    }
    
    /**
     * Actualizar datos serializados
     * 
     * @param string $table
     * @param string $column
     * @param string $oldUrl
     * @param string $newUrl
     */
    private function updateSerializedData(string $table, string $column, string $oldUrl, string $newUrl): void {
        // Obtener registros que parecen contener datos serializados
        $results = $this->wpdb->get_results("
            SELECT * FROM {$table}
            WHERE {$column} LIKE 'a:%' 
               OR {$column} LIKE 's:%'
               OR {$column} LIKE 'O:%'
        ");
        
        if (empty($results)) {
            return;
        }
        
        $handler = $this->container->get('database_sync.serializer');
        $primaryKey = $this->getPrimaryKey($table);
        
        foreach ($results as $row) {
            $original = $row->$column;
            $updated = $handler->searchReplace($original, [$oldUrl => $newUrl]);
            
            if ($original !== $updated && $primaryKey) {
                $this->wpdb->update(
                    $table,
                    [$column => $updated],
                    [$primaryKey => $row->$primaryKey]
                );
            }
        }
    }
    
    /**
     * Obtener clave primaria de una tabla
     * 
     * @param string $table
     * @return string|null
     */
    private function getPrimaryKey(string $table): ?string {
        $result = $this->wpdb->get_row("SHOW KEYS FROM {$table} WHERE Key_name = 'PRIMARY'");
        return $result ? $result->Column_name : null;
    }
    
    /**
     * Verificar si una tabla existe
     * 
     * @param string $table
     * @return bool
     */
    private function tableExists(string $table): bool {
        $result = $this->wpdb->get_var($this->wpdb->prepare(
            "SHOW TABLES LIKE %s",
            $table
        ));
        return !empty($result);
    }
    
    /**
     * Crear backup antes de importar
     */
    private function createBackup(): void {
        $this->log('Creating backup before import', 'info');
        
        $exporter = $this->container->get('database_sync.exporter');
        $result = $exporter->export([
            'compress' => true,
            'filename_prefix' => 'backup_before_import_',
        ]);
        
        if ($result['success']) {
            // Guardar referencia al backup
            set_transient('sray_wpc_last_backup', $result['file_path'], DAY_IN_SECONDS);
            $this->log('Backup created successfully', 'info', ['file' => $result['file_path']]);
        } else {
            throw new Exception('Could not create backup before import');
        }
    }
    
    /**
     * Intentar restaurar desde backup
     */
    private function attemptRestore(): void {
        $backupFile = get_transient('sray_wpc_last_backup');
        
        if ($backupFile && file_exists($backupFile)) {
            $this->log('Attempting to restore from backup', 'warning');
            
            try {
                // Recursión controlada: importar el backup sin crear otro backup
                $this->import($backupFile, [
                    'create_backup' => false,
                    'update_urls' => false,
                ]);
                
                $this->log('Backup restored successfully', 'info');
            } catch (Exception $e) {
                $this->log('Backup restoration failed', 'error', ['error' => $e->getMessage()]);
            }
        }
    }
    
    /**
     * Establecer límites de ejecución
     */
    private function setExecutionLimits(): void {
        if (!ini_get('safe_mode')) {
            @set_time_limit($this->options['max_execution_time']);
            @ini_set('memory_limit', '256M');
        }
    }
    
    /**
     * Limpiar después de la importación
     */
    private function cleanupAfterImport(): void {
        // Limpiar caché de WordPress
        wp_cache_flush();
        
        // Limpiar transients expirados
        delete_expired_transients();
        
        // Limpiar caché de objetos si existe
        if (function_exists('wp_cache_flush')) {
            wp_cache_flush();
        }
        
        // Actualizar rewrite rules
        flush_rewrite_rules();
        
        $this->log('Post-import cleanup completed', 'info');
    }
    
    /**
     * Limpiar archivos temporales
     */
    private function cleanup(): void {
        if ($this->importFile && file_exists($this->importFile)) {
            // Solo eliminar si es un archivo temporal
            if (strpos($this->importFile, 'storage/imports') !== false) {
                @unlink($this->importFile);
            }
        }
    }
    
    /**
     * Validar archivo SQL
     * 
     * @param string $file
     * @return bool
     */
    public function validateFile(string $file): bool {
        if (!file_exists($file)) {
            return false;
        }
        
        $extension = pathinfo($file, PATHINFO_EXTENSION);
        return in_array($extension, ['sql', 'gz']);
    }
    
    /**
     * Log de mensajes
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'DatabaseImporter';
            $logger->log($level, $message, $context);
        }
    }
}
