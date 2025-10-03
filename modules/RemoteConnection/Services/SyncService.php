<?php
/**
 * Sync Service
 * 
 * Servicio para sincronización de datos entre sitios.
 * Maneja push y pull de bases de datos y archivos.
 * 
 * @package SrayWpCloner
 * @subpackage Modules\RemoteConnection\Services
 */

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;
use WP_Error;

/**
 * Servicio de sincronización
 */
class SyncService {
    
    /** @var Container */
    private $container;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Push de base de datos al sitio remoto
     * 
     * @param int $connectionId ID de la conexión
     * @param array $options Opciones de sincronización
     * @return array|WP_Error Resultado o error
     */
    public function pushDatabase(int $connectionId, array $options = []) {
        try {
            $this->log("Starting database push to connection {$connectionId}", 'info');
            
            // Obtener conexión
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true);
            
            if (!$connection) {
                throw new \Exception('Connection not found');
            }
            
            // Exportar base de datos local
            if ($this->container->has('database.exporter')) {
                $exporter = $this->container->get('database.exporter');
                $exportPath = $exporter->export($options);
                
                if (is_wp_error($exportPath)) {
                    throw new \Exception($exportPath->get_error_message());
                }
                
                // Enviar al sitio remoto
                $apiClient = $this->container->get('remote.api_client');
                $result = $apiClient->post(
                    $connection['url'] . '/wp-json/sray-wp-cloner/v1/database/import',
                    $connection['api_key_decrypted'],
                    ['file' => $exportPath]
                );
                
                if (is_wp_error($result)) {
                    throw new \Exception($result->get_error_message());
                }
                
                $this->log("Database push completed successfully", 'info');
                
                return [
                    'success' => true,
                    'message' => __('Database synced successfully', 'sray-wp-cloner'),
                    'details' => $result
                ];
            }
            
            throw new \Exception('Database exporter not available');
            
        } catch (\Exception $e) {
            $this->log('Database push error: ' . $e->getMessage(), 'error');
            return new WP_Error('push_error', $e->getMessage());
        }
    }
    
    /**
     * Pull de base de datos desde sitio remoto
     * 
     * @param int $connectionId ID de la conexión
     * @param array $options Opciones de sincronización
     * @return array|WP_Error Resultado o error
     */
    public function pullDatabase(int $connectionId, array $options = []) {
        try {
            $this->log("Starting database pull from connection {$connectionId}", 'info');
            
            // Obtener conexión
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true);
            
            if (!$connection) {
                throw new \Exception('Connection not found');
            }
            
            // Solicitar exportación al sitio remoto
            $apiClient = $this->container->get('remote.api_client');
            $result = $apiClient->post(
                $connection['url'] . '/wp-json/sray-wp-cloner/v1/database/export',
                $connection['api_key_decrypted'],
                $options
            );
            
            if (is_wp_error($result)) {
                throw new \Exception($result->get_error_message());
            }
            
            // Importar base de datos recibida
            if ($this->container->has('database.importer') && !empty($result['data']['file'])) {
                $importer = $this->container->get('database.importer');
                $importResult = $importer->import($result['data']['file']);
                
                if (is_wp_error($importResult)) {
                    throw new \Exception($importResult->get_error_message());
                }
                
                $this->log("Database pull completed successfully", 'info');
                
                return [
                    'success' => true,
                    'message' => __('Database synced successfully', 'sray-wp-cloner'),
                    'details' => $importResult
                ];
            }
            
            throw new \Exception('Database importer not available or no data received');
            
        } catch (\Exception $e) {
            $this->log('Database pull error: ' . $e->getMessage(), 'error');
            return new WP_Error('pull_error', $e->getMessage());
        }
    }
    
    /**
     * Push de archivos al sitio remoto
     * 
     * @param int $connectionId ID de la conexión
     * @param array $options Opciones de sincronización
     * @return array|WP_Error Resultado o error
     */
    public function pushFiles(int $connectionId, array $options = []) {
        try {
            $this->log("Starting files push to connection {$connectionId}", 'info');
            
            // Obtener conexión
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true);
            
            if (!$connection) {
                throw new \Exception('Connection not found');
            }
            
            // Usar módulo FileSync si está disponible
            if ($this->container->has('filesync.exporter')) {
                $exporter = $this->container->get('filesync.exporter');
                $exportPath = $exporter->export($options);
                
                if (is_wp_error($exportPath)) {
                    throw new \Exception($exportPath->get_error_message());
                }
                
                // Enviar al sitio remoto
                $apiClient = $this->container->get('remote.api_client');
                $result = $apiClient->post(
                    $connection['url'] . '/wp-json/sray-wp-cloner/v1/files/import',
                    $connection['api_key_decrypted'],
                    ['file' => $exportPath]
                );
                
                if (is_wp_error($result)) {
                    throw new \Exception($result->get_error_message());
                }
                
                $this->log("Files push completed successfully", 'info');
                
                return [
                    'success' => true,
                    'message' => __('Files synced successfully', 'sray-wp-cloner'),
                    'details' => $result
                ];
            }
            
            throw new \Exception('File sync module not available');
            
        } catch (\Exception $e) {
            $this->log('Files push error: ' . $e->getMessage(), 'error');
            return new WP_Error('push_error', $e->getMessage());
        }
    }
    
    /**
     * Pull de archivos desde sitio remoto
     * 
     * @param int $connectionId ID de la conexión
     * @param array $options Opciones de sincronización
     * @return array|WP_Error Resultado o error
     */
    public function pullFiles(int $connectionId, array $options = []) {
        try {
            $this->log("Starting files pull from connection {$connectionId}", 'info');
            
            // Obtener conexión
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true);
            
            if (!$connection) {
                throw new \Exception('Connection not found');
            }
            
            // Solicitar exportación al sitio remoto
            $apiClient = $this->container->get('remote.api_client');
            $result = $apiClient->post(
                $connection['url'] . '/wp-json/sray-wp-cloner/v1/files/export',
                $connection['api_key_decrypted'],
                $options
            );
            
            if (is_wp_error($result)) {
                throw new \Exception($result->get_error_message());
            }
            
            // Importar archivos recibidos
            if ($this->container->has('filesync.importer') && !empty($result['data']['file'])) {
                $importer = $this->container->get('filesync.importer');
                $importResult = $importer->import($result['data']['file']);
                
                if (is_wp_error($importResult)) {
                    throw new \Exception($importResult->get_error_message());
                }
                
                $this->log("Files pull completed successfully", 'info');
                
                return [
                    'success' => true,
                    'message' => __('Files synced successfully', 'sray-wp-cloner'),
                    'details' => $importResult
                ];
            }
            
            throw new \Exception('File sync module not available or no data received');
            
        } catch (\Exception $e) {
            $this->log('Files pull error: ' . $e->getMessage(), 'error');
            return new WP_Error('pull_error', $e->getMessage());
        }
    }
    
    /**
     * Enviar base de datos al sitio remoto
     * 
     * @param int $connectionId ID de la conexión
     * @param string $filePath Ruta del archivo a enviar
     * @return array|WP_Error Resultado o error
     */
    public function sendDatabaseToRemote(int $connectionId, string $filePath) {
        try {
            $this->log("Sending database file to remote (connection {$connectionId})", 'info');
            
            // Validar que el archivo existe
            if (!file_exists($filePath)) {
                throw new \Exception('Export file not found: ' . $filePath);
            }
            
            // Obtener conexión
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true);
            
            if (!$connection) {
                throw new \Exception('Connection not found');
            }
            
            // Obtener API client
            $apiClient = $this->container->get('remote.api_client');
            
            // Enviar archivo (usar multipart/form-data para archivos grandes)
            $result = $apiClient->uploadFile(
                $connection['url'] . '/wp-json/sray-wp-cloner/v1/database/receive',
                $connection['api_key_decrypted'],
                $filePath,
                [
                    'filename' => basename($filePath),
                    'size' => filesize($filePath),
                ]
            );
            
            if (is_wp_error($result)) {
                throw new \Exception($result->get_error_message());
            }
            
            // Log para debugging: ver qué contiene $result
            $this->log('Upload result structure', 'info', [
                'keys' => array_keys($result),
                'file_id_direct' => $result['file_id'] ?? 'not found',
                'has_data' => isset($result['data']),
                'data_keys' => isset($result['data']) ? array_keys($result['data']) : 'no data key'
            ]);
            
            // Intentar obtener file_id de diferentes ubicaciones
            $fileId = null;
            if (isset($result['file_id'])) {
                $fileId = $result['file_id'];
            } elseif (isset($result['data']['file_id'])) {
                $fileId = $result['data']['file_id'];
            } elseif (isset($result['body']['file_id'])) {
                $fileId = $result['body']['file_id'];
            }
            
            if ($fileId) {
                $this->log('File ID extracted successfully', 'info', ['file_id' => $fileId]);
            } else {
                $this->log('WARNING: Could not extract file_id from response', 'warning', [
                    'full_result' => print_r($result, true)
                ]);
            }
            
            $this->log("Database file sent successfully", 'info');
            
            return [
                'success' => true,
                'message' => 'Database sent to remote',
                'remote_file' => $fileId,
                'full_response' => $result, // Para debugging
            ];
            
        } catch (\Exception $e) {
            $this->log('Send database error: ' . $e->getMessage(), 'error');
            return new WP_Error('send_failed', $e->getMessage());
        }
    }
    
    /**
     * Solicitar exportación al sitio remoto
     * 
     * @param int $connectionId ID de la conexión
     * @param array $options Opciones de exportación
     * @return array|WP_Error Resultado con URL del archivo
     */
    public function requestRemoteExport(int $connectionId, array $options = []) {
        try {
            $this->log("Requesting remote export (connection {$connectionId})", 'info');
            
            // Obtener conexión
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true);
            
            if (!$connection) {
                throw new \Exception('Connection not found');
            }
            
            // Obtener API client
            $apiClient = $this->container->get('remote.api_client');
            
            // Solicitar exportación
            $result = $apiClient->post(
                $connection['url'] . '/wp-json/sray-wp-cloner/v1/database/export',
                $connection['api_key_decrypted'],
                array_merge($options, [
                    'compress' => true,
                    'return_url' => true, // Devolver URL en lugar de contenido
                ])
            );
            
            if (is_wp_error($result)) {
                throw new \Exception($result->get_error_message());
            }
            
            if (empty($result['file_url']) && empty($result['file_path'])) {
                throw new \Exception('Remote export did not return file URL');
            }
            
            $this->log("Remote export ready", 'info');
            
            return [
                'success' => true,
                'file_url' => $result['file_url'] ?? null,
                'file_path' => $result['file_path'] ?? null,
                'file_size' => $result['file_size'] ?? null,
            ];
            
        } catch (\Exception $e) {
            $this->log('Request export error: ' . $e->getMessage(), 'error');
            return new WP_Error('request_failed', $e->getMessage());
        }
    }
    
    /**
     * Descargar archivo exportado desde sitio remoto
     * 
     * @param int $connectionId ID de la conexión
     * @param string $remoteUrl URL del archivo remoto
     * @return array|WP_Error Resultado con ruta local del archivo
     */
    public function downloadRemoteExport(int $connectionId, string $remoteUrl) {
        try {
            $this->log("Downloading remote export from {$remoteUrl}", 'info');
            
            // Obtener conexión
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true);
            
            if (!$connection) {
                throw new \Exception('Connection not found');
            }
            
            // Preparar directorio de descarga
            $downloadDir = SRAY_WPC_PLUGIN_DIR . 'storage/imports';
            if (!file_exists($downloadDir)) {
                wp_mkdir_p($downloadDir);
            }
            
            // Generar nombre de archivo local
            $localFile = $downloadDir . '/' . uniqid('remote_') . '_' . basename($remoteUrl);
            
            // Obtener API client
            $apiClient = $this->container->get('remote.api_client');
            
            // Descargar archivo
            $result = $apiClient->downloadFile(
                $remoteUrl,
                $connection['api_key_decrypted'],
                $localFile
            );
            
            if (is_wp_error($result)) {
                throw new \Exception($result->get_error_message());
            }
            
            if (!file_exists($localFile)) {
                throw new \Exception('Downloaded file not found');
            }
            
            $this->log("Remote export downloaded successfully", 'info');
            
            return [
                'success' => true,
                'local_path' => $localFile,
                'file_size' => $this->formatFileSize(filesize($localFile)),
            ];
            
        } catch (\Exception $e) {
            $this->log('Download error: ' . $e->getMessage(), 'error');
            return new WP_Error('download_failed', $e->getMessage());
        }
    }
    
    /**
     * Ejecutar importación en sitio remoto
     * 
     * @param int $connectionId ID de la conexión
     * @param array $options Opciones de importación
     * @return array|WP_Error Resultado de la importación
     */
    public function triggerRemoteImport(int $connectionId, array $options = []) {
        try {
            $this->log("Triggering remote import (connection {$connectionId})", 'info');
            
            // Obtener conexión
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($connectionId, true);
            
            if (!$connection) {
                throw new \Exception('Connection not found');
            }
            
            // Obtener API client
            $apiClient = $this->container->get('remote.api_client');
            
            // Ejecutar importación remota
            $result = $apiClient->post(
                $connection['url'] . '/wp-json/sray-wp-cloner/v1/database/import',
                $connection['api_key_decrypted'],
                $options
            );
            
            if (is_wp_error($result)) {
                throw new \Exception($result->get_error_message());
            }
            
            $this->log("Remote import completed", 'info');
            
            return [
                'success' => true,
                'message' => 'Import completed on remote site',
                'stats' => $result['stats'] ?? [],
            ];
            
        } catch (\Exception $e) {
            $this->log('Remote import error: ' . $e->getMessage(), 'error');
            return new WP_Error('import_failed', $e->getMessage());
        }
    }
    
    /**
     * Formatear tamaño de archivo
     * 
     * @param int $bytes
     * @return string
     */
    private function formatFileSize(int $bytes): string {
        $units = ['B', 'KB', 'MB', 'GB'];
        $factor = floor((strlen((string)$bytes) - 1) / 3);
        return sprintf("%.2f %s", $bytes / pow(1024, $factor), $units[$factor]);
    }
    
    /**
     * Sincronización completa (database + files)
     * 
     * @param int $connectionId ID de la conexión
     * @param string $direction 'push' o 'pull'
     * @param array $options Opciones
     * @return array Resultado combinado
     */
    public function syncAll(int $connectionId, string $direction, array $options = []): array {
        $results = [
            'database' => null,
            'files' => null,
            'success' => false,
            'errors' => []
        ];
        
        // Sincronizar base de datos
        if ($direction === 'push') {
            $results['database'] = $this->pushDatabase($connectionId, $options);
        } else {
            $results['database'] = $this->pullDatabase($connectionId, $options);
        }
        
        if (is_wp_error($results['database'])) {
            $results['errors'][] = 'Database: ' . $results['database']->get_error_message();
        }
        
        // Sincronizar archivos
        if ($direction === 'push') {
            $results['files'] = $this->pushFiles($connectionId, $options);
        } else {
            $results['files'] = $this->pullFiles($connectionId, $options);
        }
        
        if (is_wp_error($results['files'])) {
            $results['errors'][] = 'Files: ' . $results['files']->get_error_message();
        }
        
        // Determinar éxito general
        $results['success'] = empty($results['errors']);
        
        return $results;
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
            $logger->log($level, '[Sync] ' . $message, $context);
        }
    }
}
