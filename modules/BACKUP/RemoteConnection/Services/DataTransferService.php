<?php

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Servicio de Transferencia de Datos
 * 
 * Gestiona la transferencia de bases de datos y archivos
 * entre sitios WordPress conectados.
 */
class DataTransferService {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var int Tamaño de chunk en bytes (5MB por defecto)
     */
    private $chunkSize = 5242880;
    
    /**
     * @var array Transferencias activas
     */
    private $activeTransfers = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->chunkSize = get_option('sray_wpc_chunk_size', 5) * 1024 * 1024;
    }
    
    /**
     * Transferir base de datos
     * 
     * @param int $connectionId
     * @param string $direction push|pull
     * @param array $options
     * @return string Task ID
     * @throws Exception
     */
    public function transferDatabase(int $connectionId, string $direction, array $options = []): string {
        $connectionManager = $this->container->get('remote.connection_manager');
        $connection = $connectionManager->getConnection($connectionId);
        
        if (!$connection) {
            throw new Exception('Connection not found');
        }
        
        $taskId = $this->generateTaskId('db');
        
        // Registrar transferencia
        $this->registerTransfer($taskId, $connectionId, 'database', $direction);
        
        try {
            if ($direction === 'push') {
                $this->pushDatabase($connection, $taskId, $options);
            } else {
                $this->pullDatabase($connection, $taskId, $options);
            }
            
            $this->updateTransferStatus($taskId, 'completed');
            
        } catch (Exception $e) {
            $this->updateTransferStatus($taskId, 'failed', $e->getMessage());
            throw $e;
        }
        
        return $taskId;
    }
    
    /**
     * Transferir archivos
     * 
     * @param int $connectionId
     * @param array $files
     * @param array $options
     * @return string Task ID
     * @throws Exception
     */
    public function transferFiles(int $connectionId, array $files, array $options = []): string {
        $connectionManager = $this->container->get('remote.connection_manager');
        $connection = $connectionManager->getConnection($connectionId);
        
        if (!$connection) {
            throw new Exception('Connection not found');
        }
        
        $taskId = $this->generateTaskId('files');
        
        // Registrar transferencia
        $this->registerTransfer($taskId, $connectionId, 'files', $options['direction'] ?? 'push');
        
        try {
            if (($options['direction'] ?? 'push') === 'push') {
                $this->pushFiles($connection, $files, $taskId, $options);
            } else {
                $this->pullFiles($connection, $files, $taskId, $options);
            }
            
            $this->updateTransferStatus($taskId, 'completed');
            
        } catch (Exception $e) {
            $this->updateTransferStatus($taskId, 'failed', $e->getMessage());
            throw $e;
        }
        
        return $taskId;
    }
    
    /**
     * Push database to remote
     * 
     * @param array $connection
     * @param string $taskId
     * @param array $options
     */
    private function pushDatabase(array $connection, string $taskId, array $options): void {
        // Exportar base de datos local
        $exporter = $this->container->get('database_sync.exporter');
        $exportResult = $exporter->export($options);
        
        if (!$exportResult['success']) {
            throw new Exception('Database export failed: ' . $exportResult['message']);
        }
        
        $this->updateTransferProgress($taskId, 25, 'Database exported');
        
        // Comprimir si es necesario
        $file = $exportResult['file'];
        if ($options['compress'] ?? true) {
            $compressor = $this->container->get('file_sync.compressor');
            $compressedFile = $compressor->compress($file, 'gzip');
            if ($compressedFile) {
                $file = $compressedFile;
            }
        }
        
        $this->updateTransferProgress($taskId, 40, 'Sending database');
        
        // Enviar archivo por chunks
        $apiKey = $this->decryptApiKey($connection['api_key_id']);
        $this->sendFileInChunks(
            $connection['url'],
            $apiKey,
            $file,
            $taskId,
            'database'
        );
        
        $this->updateTransferProgress($taskId, 80, 'Database sent');
        
        // Ejecutar importación en remoto
        $apiClient = $this->container->get('remote.api_client');
        $response = $apiClient->post($connection['url'], 'transfer/import-database', [
            'task_id' => $taskId,
            'options' => $options,
        ], $apiKey);
        
        $this->updateTransferProgress($taskId, 100, 'Database imported on remote');
        
        // Limpiar archivo temporal
        @unlink($file);
    }
    
    /**
     * Pull database from remote
     * 
     * @param array $connection
     * @param string $taskId
     * @param array $options
     */
    private function pullDatabase(array $connection, string $taskId, array $options): void {
        $apiKey = $this->decryptApiKey($connection['api_key_id']);
        $apiClient = $this->container->get('remote.api_client');
        
        // Solicitar exportación en remoto
        $response = $apiClient->post($connection['url'], 'transfer/export-database', [
            'task_id' => $taskId,
            'options' => $options,
        ], $apiKey);
        
        if (!$response['data']['success']) {
            throw new Exception('Remote database export failed');
        }
        
        $this->updateTransferProgress($taskId, 25, 'Remote database exported');
        
        // Recibir archivo por chunks
        $localFile = $this->receiveFileInChunks(
            $connection['url'],
            $apiKey,
            $response['data']['file_id'],
            $taskId
        );
        
        $this->updateTransferProgress($taskId, 70, 'Database received');
        
        // Importar base de datos local
        $importer = $this->container->get('database_sync.importer');
        $importResult = $importer->import($localFile, $options);
        
        if (!$importResult['success']) {
            throw new Exception('Database import failed: ' . $importResult['message']);
        }
        
        $this->updateTransferProgress($taskId, 100, 'Database imported locally');
        
        // Limpiar archivo temporal
        @unlink($localFile);
    }
    
    /**
     * Push files to remote
     * 
     * @param array $connection
     * @param array $files
     * @param string $taskId
     * @param array $options
     */
    private function pushFiles(array $connection, array $files, string $taskId, array $options): void {
        $apiKey = $this->decryptApiKey($connection['api_key_id']);
        
        // Crear archivo comprimido con los archivos
        $exporter = $this->container->get('file_sync.exporter');
        $exportResult = $exporter->export($files, [
            'format' => 'zip',
            'compress' => $options['compress'] ?? true,
        ]);
        
        if (!$exportResult['success']) {
            throw new Exception('Files export failed: ' . $exportResult['message']);
        }
        
        $this->updateTransferProgress($taskId, 30, 'Files exported');
        
        // Enviar archivo por chunks
        $this->sendFileInChunks(
            $connection['url'],
            $apiKey,
            $exportResult['file'],
            $taskId,
            'files'
        );
        
        $this->updateTransferProgress($taskId, 80, 'Files sent');
        
        // Ejecutar importación en remoto
        $apiClient = $this->container->get('remote.api_client');
        $response = $apiClient->post($connection['url'], 'transfer/import-files', [
            'task_id' => $taskId,
            'options' => $options,
        ], $apiKey);
        
        $this->updateTransferProgress($taskId, 100, 'Files imported on remote');
        
        // Limpiar archivo temporal
        @unlink($exportResult['file']);
    }
    
    /**
     * Pull files from remote
     * 
     * @param array $connection
     * @param array $files
     * @param string $taskId
     * @param array $options
     */
    private function pullFiles(array $connection, array $files, string $taskId, array $options): void {
        $apiKey = $this->decryptApiKey($connection['api_key_id']);
        $apiClient = $this->container->get('remote.api_client');
        
        // Solicitar exportación de archivos en remoto
        $response = $apiClient->post($connection['url'], 'transfer/export-files', [
            'task_id' => $taskId,
            'files' => $files,
            'options' => $options,
        ], $apiKey);
        
        if (!$response['data']['success']) {
            throw new Exception('Remote files export failed');
        }
        
        $this->updateTransferProgress($taskId, 25, 'Remote files exported');
        
        // Recibir archivo por chunks
        $localFile = $this->receiveFileInChunks(
            $connection['url'],
            $apiKey,
            $response['data']['file_id'],
            $taskId
        );
        
        $this->updateTransferProgress($taskId, 70, 'Files received');
        
        // Importar archivos localmente
        $importer = $this->container->get('file_sync.importer');
        $importResult = $importer->import($localFile, $options);
        
        if (!$importResult['success']) {
            throw new Exception('Files import failed: ' . $importResult['message']);
        }
        
        $this->updateTransferProgress($taskId, 100, 'Files imported locally');
        
        // Limpiar archivo temporal
        @unlink($localFile);
    }
    
    /**
     * Send file in chunks
     * 
     * @param string $url
     * @param string $apiKey
     * @param string $file
     * @param string $taskId
     * @param string $type
     */
    private function sendFileInChunks(string $url, string $apiKey, string $file, string $taskId, string $type): void {
        if (!file_exists($file)) {
            throw new Exception('File not found: ' . $file);
        }
        
        $fileSize = filesize($file);
        $chunks = ceil($fileSize / $this->chunkSize);
        $handle = fopen($file, 'rb');
        
        if (!$handle) {
            throw new Exception('Cannot open file: ' . $file);
        }
        
        $apiClient = $this->container->get('remote.api_client');
        
        for ($i = 0; $i < $chunks; $i++) {
            $chunk = fread($handle, $this->chunkSize);
            $progress = 40 + round(($i / $chunks) * 40); // 40-80% del progreso
            
            $this->updateTransferProgress($taskId, $progress, sprintf('Sending chunk %d of %d', $i + 1, $chunks));
            
            $response = $apiClient->post($url, 'transfer/chunk', [
                'task_id' => $taskId,
                'type' => $type,
                'chunk_index' => $i,
                'total_chunks' => $chunks,
                'data' => base64_encode($chunk),
                'is_last' => ($i === $chunks - 1),
            ], $apiKey);
            
            if (!$response['data']['success']) {
                fclose($handle);
                throw new Exception('Failed to send chunk ' . ($i + 1));
            }
        }
        
        fclose($handle);
    }
    
    /**
     * Receive file in chunks
     * 
     * @param string $url
     * @param string $apiKey
     * @param string $fileId
     * @param string $taskId
     * @return string Local file path
     */
    private function receiveFileInChunks(string $url, string $apiKey, string $fileId, string $taskId): string {
        $apiClient = $this->container->get('remote.api_client');
        
        // Obtener información del archivo
        $response = $apiClient->get($url, 'transfer/file-info/' . $fileId, [], $apiKey);
        
        $chunks = $response['data']['chunks'];
        $fileName = $response['data']['filename'];
        
        $localFile = SRAY_WPC_PLUGIN_DIR . 'storage/temp/' . $fileName;
        $handle = fopen($localFile, 'wb');
        
        if (!$handle) {
            throw new Exception('Cannot create local file');
        }
        
        for ($i = 0; $i < $chunks; $i++) {
            $progress = 25 + round(($i / $chunks) * 45); // 25-70% del progreso
            $this->updateTransferProgress($taskId, $progress, sprintf('Receiving chunk %d of %d', $i + 1, $chunks));
            
            $response = $apiClient->get($url, 'transfer/chunk/' . $fileId . '/' . $i, [], $apiKey);
            
            if (!isset($response['data']['chunk'])) {
                fclose($handle);
                @unlink($localFile);
                throw new Exception('Failed to receive chunk ' . ($i + 1));
            }
            
            fwrite($handle, base64_decode($response['data']['chunk']));
        }
        
        fclose($handle);
        
        return $localFile;
    }
    
    /**
     * Generate task ID
     * 
     * @param string $prefix
     * @return string
     */
    private function generateTaskId(string $prefix = 'transfer'): string {
        return $prefix . '_' . uniqid() . '_' . time();
    }
    
    /**
     * Register transfer
     * 
     * @param string $taskId
     * @param int $connectionId
     * @param string $type
     * @param string $direction
     */
    private function registerTransfer(string $taskId, int $connectionId, string $type, string $direction): void {
        global $wpdb;
        
        $this->activeTransfers[$taskId] = [
            'connection_id' => $connectionId,
            'type' => $type,
            'direction' => $direction,
            'status' => 'in_progress',
            'started_at' => time(),
        ];
        
        $wpdb->insert(
            $wpdb->prefix . 'sray_wpc_transfers',
            [
                'task_id' => $taskId,
                'connection_id' => $connectionId,
                'type' => $type,
                'direction' => $direction,
                'status' => 'in_progress',
                'progress' => 0,
                'started_at' => current_time('mysql'),
            ]
        );
    }
    
    /**
     * Update transfer status
     * 
     * @param string $taskId
     * @param string $status
     * @param string $error
     */
    private function updateTransferStatus(string $taskId, string $status, string $error = ''): void {
        global $wpdb;
        
        if (isset($this->activeTransfers[$taskId])) {
            $this->activeTransfers[$taskId]['status'] = $status;
            if ($error) {
                $this->activeTransfers[$taskId]['error'] = $error;
            }
        }
        
        $data = ['status' => $status];
        
        if ($status === 'completed' || $status === 'failed') {
            $data['completed_at'] = current_time('mysql');
        }
        
        if ($error) {
            $data['error_message'] = $error;
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sray_wpc_transfers',
            $data,
            ['task_id' => $taskId]
        );
    }
    
    /**
     * Update transfer progress
     * 
     * @param string $taskId
     * @param int $progress
     * @param string $message
     */
    private function updateTransferProgress(string $taskId, int $progress, string $message = ''): void {
        global $wpdb;
        
        if (isset($this->activeTransfers[$taskId])) {
            $this->activeTransfers[$taskId]['progress'] = $progress;
            $this->activeTransfers[$taskId]['message'] = $message;
        }
        
        $data = ['progress' => $progress];
        
        if ($message) {
            $metadata = json_encode(['message' => $message]);
            $data['metadata'] = $metadata;
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sray_wpc_transfers',
            $data,
            ['task_id' => $taskId]
        );
        
        $this->log('Transfer progress', 'debug', [
            'task_id' => $taskId,
            'progress' => $progress,
            'message' => $message,
        ]);
    }
    
    /**
     * Get transfer status
     * 
     * @param string $taskId
     * @return array|null
     */
    public function getTransferStatus(string $taskId): ?array {
        global $wpdb;
        
        $result = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sray_wpc_transfers WHERE task_id = %s",
                $taskId
            ),
            ARRAY_A
        );
        
        if ($result) {
            $result['metadata'] = json_decode($result['metadata'], true);
        }
        
        return $result;
    }
    
    /**
     * Cancel transfer
     * 
     * @param string $taskId
     * @return bool
     */
    public function cancelTransfer(string $taskId): bool {
        $this->updateTransferStatus($taskId, 'cancelled');
        
        if (isset($this->activeTransfers[$taskId])) {
            unset($this->activeTransfers[$taskId]);
        }
        
        return true;
    }
    
    /**
     * Decrypt API key
     * 
     * @param string $encryptedKey
     * @return string
     */
    private function decryptApiKey(string $encryptedKey): string {
        if ($this->container->has('remote.encryption')) {
            $encryption = $this->container->get('remote.encryption');
            return $encryption->decrypt($encryptedKey);
        }
        
        // Fallback
        $salt = wp_salt('auth');
        $decrypted = base64_decode($encryptedKey);
        return str_replace($salt, '', $decrypted);
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['component'] = 'DataTransferService';
            $logger->log($level, $message, $context);
        }
    }
}
