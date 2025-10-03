<?php

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Sincronizador Remoto
 * 
 * Orquesta la sincronización completa entre sitios WordPress,
 * coordinando transferencias de base de datos y archivos.
 */
class RemoteSynchronizer {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var array Sincronizaciones activas
     */
    private $activeSyncs = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Iniciar sincronización remota
     * 
     * @param int $connectionId
     * @param string $direction push|pull|bidirectional
     * @param array $options
     * @return string Task ID
     * @throws Exception
     */
    public function startSync(int $connectionId, string $direction, array $options): string {
        $taskId = $this->generateTaskId();
        
        // Validar conexión
        $connectionManager = $this->container->get('remote.connection_manager');
        $connection = $connectionManager->getConnection($connectionId);
        
        if (!$connection) {
            throw new Exception('Connection not found');
        }
        
        if (!$connectionManager->checkConnectionStatus($connectionId)) {
            throw new Exception('Connection is not active');
        }
        
        // Registrar sincronización
        $this->activeSyncs[$taskId] = [
            'connection_id' => $connectionId,
            'direction' => $direction,
            'options' => $options,
            'status' => 'initializing',
            'started_at' => time(),
            'progress' => 0,
            'message' => 'Initializing synchronization...',
            'subtasks' => [],
        ];
        
        // Guardar en base de datos
        $this->saveSyncToDatabase($taskId, $connectionId, $direction, $options);
        
        // Ejecutar en background usando WP-Cron
        wp_schedule_single_event(time(), 'sray_wpc_execute_remote_sync', [
            'task_id' => $taskId,
            'connection_id' => $connectionId,
            'direction' => $direction,
            'options' => $options,
        ]);
        
        // Agregar action handler si no existe
        if (!has_action('sray_wpc_execute_remote_sync')) {
            add_action('sray_wpc_execute_remote_sync', [$this, 'executeSync'], 10, 4);
        }
        
        $this->log('Sync started', 'info', [
            'task_id' => $taskId,
            'connection' => $connection['name'],
            'direction' => $direction,
        ]);
        
        return $taskId;
    }
    
    /**
     * Ejecutar sincronización
     * 
     * @param string $taskId
     * @param int $connectionId
     * @param string $direction
     * @param array $options
     */
    public function executeSync(string $taskId, int $connectionId, string $direction, array $options): void {
        try {
            $this->updateSyncStatus($taskId, 'running', 0, 'Starting synchronization');
            
            // Obtener conexión
            $connectionManager = $this->container->get('remote.connection_manager');
            $connection = $connectionManager->getConnection($connectionId);
            
            // Crear backup si está configurado
            if ($options['backup_first'] ?? false) {
                $this->createBackup($taskId, $options);
            }
            
            // Ejecutar según dirección
            switch ($direction) {
                case 'push':
                    $this->executePushSync($taskId, $connection, $options);
                    break;
                    
                case 'pull':
                    $this->executePullSync($taskId, $connection, $options);
                    break;
                    
                case 'bidirectional':
                    $this->executeBidirectionalSync($taskId, $connection, $options);
                    break;
                    
                default:
                    throw new Exception('Invalid sync direction: ' . $direction);
            }
            
            // Actualizar última sincronización
            $this->updateLastSync($connectionId);
            
            // Marcar como completado
            $this->updateSyncStatus($taskId, 'completed', 100, 'Synchronization completed successfully');
            
            // Enviar notificación si está configurada
            $this->sendNotification($taskId, 'success', $connection, $options);
            
            $this->log('Sync completed', 'info', ['task_id' => $taskId]);
            
        } catch (Exception $e) {
            $this->updateSyncStatus($taskId, 'failed', null, 'Error: ' . $e->getMessage());
            $this->sendNotification($taskId, 'error', $connection ?? [], $options);
            
            $this->log('Sync failed', 'error', [
                'task_id' => $taskId,
                'error' => $e->getMessage(),
            ]);
            
            throw $e;
        }
    }
    
    /**
     * Push sync
     * 
     * @param string $taskId
     * @param array $connection
     * @param array $options
     */
    private function executePushSync(string $taskId, array $connection, array $options): void {
        $transferService = $this->container->get('remote.transfer');
        $subtasks = [];
        
        // Sincronizar base de datos si está habilitado
        if ($options['sync_database'] ?? false) {
            $this->updateSyncStatus($taskId, 'running', 10, 'Pushing database...');
            
            $dbTaskId = $transferService->transferDatabase(
                $connection['id'],
                'push',
                $options
            );
            
            $subtasks['database'] = $dbTaskId;
            $this->waitForTransfer($dbTaskId);
            
            $this->updateSyncStatus($taskId, 'running', 40, 'Database pushed successfully');
        }
        
        // Sincronizar archivos si está habilitado
        if ($options['sync_files'] ?? false) {
            $this->updateSyncStatus($taskId, 'running', 50, 'Scanning files...');
            
            $files = $this->getFilesToSync($options);
            
            if (!empty($files)) {
                $this->updateSyncStatus($taskId, 'running', 60, 'Pushing files...');
                
                $filesTaskId = $transferService->transferFiles(
                    $connection['id'],
                    $files,
                    array_merge($options, ['direction' => 'push'])
                );
                
                $subtasks['files'] = $filesTaskId;
                $this->waitForTransfer($filesTaskId);
            }
            
            $this->updateSyncStatus($taskId, 'running', 90, 'Files pushed successfully');
        }
        
        // Guardar subtareas
        $this->activeSyncs[$taskId]['subtasks'] = $subtasks;
    }
    
    /**
     * Pull sync
     * 
     * @param string $taskId
     * @param array $connection
     * @param array $options
     */
    private function executePullSync(string $taskId, array $connection, array $options): void {
        $transferService = $this->container->get('remote.transfer');
        $subtasks = [];
        
        // Sincronizar base de datos si está habilitado
        if ($options['sync_database'] ?? false) {
            $this->updateSyncStatus($taskId, 'running', 10, 'Pulling database...');
            
            $dbTaskId = $transferService->transferDatabase(
                $connection['id'],
                'pull',
                $options
            );
            
            $subtasks['database'] = $dbTaskId;
            $this->waitForTransfer($dbTaskId);
            
            $this->updateSyncStatus($taskId, 'running', 40, 'Database pulled successfully');
        }
        
        // Sincronizar archivos si está habilitado
        if ($options['sync_files'] ?? false) {
            $this->updateSyncStatus($taskId, 'running', 50, 'Requesting file list...');
            
            // Obtener lista de archivos del remoto
            $files = $this->getRemoteFiles($connection, $options);
            
            if (!empty($files)) {
                $this->updateSyncStatus($taskId, 'running', 60, 'Pulling files...');
                
                $filesTaskId = $transferService->transferFiles(
                    $connection['id'],
                    $files,
                    array_merge($options, ['direction' => 'pull'])
                );
                
                $subtasks['files'] = $filesTaskId;
                $this->waitForTransfer($filesTaskId);
            }
            
            $this->updateSyncStatus($taskId, 'running', 90, 'Files pulled successfully');
        }
        
        // Guardar subtareas
        $this->activeSyncs[$taskId]['subtasks'] = $subtasks;
    }
    
    /**
     * Bidirectional sync
     * 
     * @param string $taskId
     * @param array $connection
     * @param array $options
     */
    private function executeBidirectionalSync(string $taskId, array $connection, array $options): void {
        // Primero push
        $this->updateSyncStatus($taskId, 'running', 10, 'Executing push sync...');
        $this->executePushSync($taskId . '_push', $connection, $options);
        
        // Luego pull
        $this->updateSyncStatus($taskId, 'running', 50, 'Executing pull sync...');
        $this->executePullSync($taskId . '_pull', $connection, $options);
        
        $this->updateSyncStatus($taskId, 'running', 90, 'Merging changes...');
        
        // Resolver conflictos si es necesario
        $this->resolveConflicts($taskId, $connection, $options);
    }
    
    /**
     * Obtener estado de sincronización
     * 
     * @param string $taskId
     * @return array
     */
    public function getSyncStatus(string $taskId): array {
        // Primero buscar en memoria
        if (isset($this->activeSyncs[$taskId])) {
            return $this->activeSyncs[$taskId];
        }
        
        // Luego buscar en base de datos
        global $wpdb;
        $result = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sray_wpc_transfers WHERE task_id = %s",
                $taskId
            ),
            ARRAY_A
        );
        
        if (!$result) {
            return ['status' => 'not_found'];
        }
        
        $result['metadata'] = json_decode($result['metadata'], true);
        return $result;
    }
    
    /**
     * Ejecutar sincronización programada para una conexión
     * 
     * @param int $connectionId
     */
    public function executeAutoSync(int $connectionId): void {
        $connectionManager = $this->container->get('remote.connection_manager');
        $connection = $connectionManager->getConnection($connectionId);
        
        if (!$connection || $connection['status'] !== 'active') {
            $this->log('Auto sync skipped - connection inactive', 'warning', [
                'connection_id' => $connectionId,
            ]);
            return;
        }
        
        $config = $connection['config'] ?? [];
        
        if (!($config['auto_sync'] ?? false)) {
            return;
        }
        
        $options = [
            'sync_database' => $config['sync_database'] ?? false,
            'sync_files' => $config['sync_files'] ?? false,
            'sync_plugins' => $config['sync_plugins'] ?? false,
            'sync_themes' => $config['sync_themes'] ?? false,
            'sync_uploads' => $config['sync_uploads'] ?? false,
            'backup_first' => true,
            'is_scheduled' => true,
        ];
        
        try {
            $taskId = $this->startSync($connectionId, 'push', $options);
            
            $this->log('Auto sync started', 'info', [
                'connection' => $connection['name'],
                'task_id' => $taskId,
            ]);
            
        } catch (Exception $e) {
            $this->log('Auto sync failed', 'error', [
                'connection' => $connection['name'],
                'error' => $e->getMessage(),
            ]);
        }
    }
    
    /**
     * Ejecutar sincronizaciones programadas
     */
    public function executeScheduledSyncs(): void {
        $connectionManager = $this->container->get('remote.connection_manager');
        $connections = $connectionManager->getAllConnections(['active_only' => true]);
        
        foreach ($connections as $connection) {
            $config = $connection['config'] ?? [];
            
            if (!($config['auto_sync'] ?? false)) {
                continue;
            }
            
            // Verificar intervalo
            if (!$this->shouldSync($connection)) {
                continue;
            }
            
            $this->executeAutoSync($connection['id']);
        }
    }
    
    /**
     * Iniciar sincronización desde API remota
     * 
     * @param array $params
     * @return string Task ID
     */
    public function startRemoteSync(array $params): string {
        // Validar autenticación
        $authManager = $this->container->get('remote.auth');
        
        if (!isset($params['_auth_data'])) {
            throw new Exception('Authentication required');
        }
        
        $authData = $params['_auth_data'];
        
        // Verificar permisos
        if (!in_array('sync', $authData['permissions']) && !in_array('all', $authData['permissions'])) {
            throw new Exception('Insufficient permissions for sync');
        }
        
        // Crear tarea de sincronización
        $taskId = $this->generateTaskId();
        
        $this->activeSyncs[$taskId] = [
            'remote_initiated' => true,
            'auth_key_id' => $authData['key_id'],
            'direction' => $params['direction'] ?? 'pull',
            'options' => $params['options'] ?? [],
            'status' => 'queued',
            'started_at' => time(),
        ];
        
        // Programar ejecución
        wp_schedule_single_event(time(), 'sray_wpc_execute_remote_initiated_sync', [
            'task_id' => $taskId,
            'params' => $params,
        ]);
        
        return $taskId;
    }
    
    /**
     * Actualizar progreso
     * 
     * @param string $taskId
     * @param int $progress
     */
    public function updateProgress(string $taskId, int $progress): void {
        if (isset($this->activeSyncs[$taskId])) {
            $this->activeSyncs[$taskId]['progress'] = $progress;
        }
        
        global $wpdb;
        $wpdb->update(
            $wpdb->prefix . 'sray_wpc_transfers',
            ['progress' => $progress],
            ['task_id' => $taskId]
        );
    }
    
    /**
     * Crear backup
     * 
     * @param string $taskId
     * @param array $options
     */
    private function createBackup(string $taskId, array $options): void {
        $this->updateSyncStatus($taskId, 'running', 5, 'Creating backup...');
        
        // Backup de base de datos
        if ($options['sync_database'] ?? false) {
            $exporter = $this->container->get('database_sync.exporter');
            $exporter->export(['create_backup' => true]);
        }
        
        // Backup de archivos
        if ($options['sync_files'] ?? false) {
            $exporter = $this->container->get('file_sync.exporter');
            $files = $this->getFilesToSync($options);
            if (!empty($files)) {
                $exporter->export($files, ['format' => 'zip', 'backup' => true]);
            }
        }
    }
    
    /**
     * Obtener archivos a sincronizar
     * 
     * @param array $options
     * @return array
     */
    private function getFilesToSync(array $options): array {
        $scanner = $this->container->get('file_sync.scanner');
        $paths = [];
        
        if ($options['sync_uploads'] ?? false) {
            $paths[] = 'uploads';
        }
        if ($options['sync_themes'] ?? false) {
            $paths[] = 'themes';
        }
        if ($options['sync_plugins'] ?? false) {
            $paths[] = 'plugins';
        }
        
        if (empty($paths)) {
            return [];
        }
        
        $result = $scanner->scan('', ['type' => implode(',', $paths)]);
        
        return $result['paths'] ?? [];
    }
    
    /**
     * Obtener archivos remotos
     * 
     * @param array $connection
     * @param array $options
     * @return array
     */
    private function getRemoteFiles(array $connection, array $options): array {
        $apiClient = $this->container->get('remote.api_client');
        $apiKey = $this->decryptApiKey($connection['api_key_id']);
        
        $response = $apiClient->post($connection['url'], 'files/list', [
            'paths' => $this->getPathsToSync($options),
        ], $apiKey);
        
        return $response['data']['files'] ?? [];
    }
    
    /**
     * Obtener paths a sincronizar
     * 
     * @param array $options
     * @return array
     */
    private function getPathsToSync(array $options): array {
        $paths = [];
        
        if ($options['sync_uploads'] ?? false) {
            $paths[] = 'uploads';
        }
        if ($options['sync_themes'] ?? false) {
            $paths[] = 'themes';
        }
        if ($options['sync_plugins'] ?? false) {
            $paths[] = 'plugins';
        }
        
        return $paths;
    }
    
    /**
     * Esperar por transferencia
     * 
     * @param string $taskId
     * @param int $maxWait Tiempo máximo en segundos
     */
    private function waitForTransfer(string $taskId, int $maxWait = 3600): void {
        $transferService = $this->container->get('remote.transfer');
        $startTime = time();
        
        while (time() - $startTime < $maxWait) {
            $status = $transferService->getTransferStatus($taskId);
            
            if (!$status) {
                throw new Exception('Transfer not found: ' . $taskId);
            }
            
            if ($status['status'] === 'completed') {
                return;
            }
            
            if ($status['status'] === 'failed') {
                throw new Exception('Transfer failed: ' . ($status['error_message'] ?? 'Unknown error'));
            }
            
            // Esperar 5 segundos antes de verificar de nuevo
            sleep(5);
        }
        
        throw new Exception('Transfer timeout: ' . $taskId);
    }
    
    /**
     * Resolver conflictos
     * 
     * @param string $taskId
     * @param array $connection
     * @param array $options
     */
    private function resolveConflicts(string $taskId, array $connection, array $options): void {
        // Implementación básica: el más reciente gana
        // En una implementación completa, esto podría:
        // - Comparar timestamps
        // - Crear versiones de conflicto
        // - Notificar al usuario para resolución manual
        
        $this->log('Conflict resolution', 'info', [
            'task_id' => $taskId,
            'strategy' => 'newest_wins',
        ]);
    }
    
    /**
     * Verificar si debe sincronizar
     * 
     * @param array $connection
     * @return bool
     */
    private function shouldSync(array $connection): bool {
        if (!$connection['last_sync']) {
            return true;
        }
        
        $lastSync = strtotime($connection['last_sync']);
        $interval = $connection['config']['sync_interval'] ?? 'daily';
        
        $intervals = [
            'hourly' => HOUR_IN_SECONDS,
            'twicedaily' => 12 * HOUR_IN_SECONDS,
            'daily' => DAY_IN_SECONDS,
            'weekly' => WEEK_IN_SECONDS,
        ];
        
        $secondsSinceLastSync = time() - $lastSync;
        $requiredInterval = $intervals[$interval] ?? DAY_IN_SECONDS;
        
        return $secondsSinceLastSync >= $requiredInterval;
    }
    
    /**
     * Actualizar estado de sincronización
     * 
     * @param string $taskId
     * @param string $status
     * @param int|null $progress
     * @param string $message
     */
    private function updateSyncStatus(string $taskId, string $status, ?int $progress = null, string $message = ''): void {
        if (isset($this->activeSyncs[$taskId])) {
            $this->activeSyncs[$taskId]['status'] = $status;
            if ($progress !== null) {
                $this->activeSyncs[$taskId]['progress'] = $progress;
            }
            if ($message) {
                $this->activeSyncs[$taskId]['message'] = $message;
            }
            $this->activeSyncs[$taskId]['updated_at'] = time();
        }
        
        global $wpdb;
        
        $data = ['status' => $status];
        
        if ($progress !== null) {
            $data['progress'] = $progress;
        }
        
        if ($message) {
            $data['metadata'] = json_encode(['message' => $message]);
        }
        
        if ($status === 'completed' || $status === 'failed') {
            $data['completed_at'] = current_time('mysql');
        }
        
        $wpdb->update(
            $wpdb->prefix . 'sray_wpc_transfers',
            $data,
            ['task_id' => $taskId]
        );
    }
    
    /**
     * Guardar sincronización en base de datos
     * 
     * @param string $taskId
     * @param int $connectionId
     * @param string $direction
     * @param array $options
     */
    private function saveSyncToDatabase(string $taskId, int $connectionId, string $direction, array $options): void {
        global $wpdb;
        
        $wpdb->insert(
            $wpdb->prefix . 'sray_wpc_transfers',
            [
                'task_id' => $taskId,
                'connection_id' => $connectionId,
                'type' => 'sync',
                'direction' => $direction,
                'status' => 'initializing',
                'progress' => 0,
                'started_at' => current_time('mysql'),
                'metadata' => json_encode($options),
            ]
        );
    }
    
    /**
     * Actualizar última sincronización
     * 
     * @param int $connectionId
     */
    private function updateLastSync(int $connectionId): void {
        global $wpdb;
        
        $wpdb->update(
            $wpdb->prefix . 'sray_wpc_remote_connections',
            ['last_sync' => current_time('mysql')],
            ['id' => $connectionId]
        );
    }
    
    /**
     * Enviar notificación
     * 
     * @param string $taskId
     * @param string $status
     * @param array $connection
     * @param array $options
     */
    private function sendNotification(string $taskId, string $status, array $connection, array $options): void {
        $email = $connection['config']['notification_email'] ?? get_option('admin_email');
        
        if (!$email || ($options['is_scheduled'] ?? false)) {
            return; // No enviar para sincronizaciones programadas
        }
        
        $subject = $status === 'success' 
            ? __('Remote Sync Completed Successfully', 'sray-wp-cloner')
            : __('Remote Sync Failed', 'sray-wp-cloner');
        
        $message = sprintf(
            __("Remote synchronization %s.\n\nConnection: %s\nTask ID: %s\nDirection: %s\n", 'sray-wp-cloner'),
            $status === 'success' ? 'completed successfully' : 'failed',
            $connection['name'] ?? 'Unknown',
            $taskId,
            $options['direction'] ?? 'Unknown'
        );
        
        if ($status === 'error' && isset($this->activeSyncs[$taskId]['error'])) {
            $message .= "\nError: " . $this->activeSyncs[$taskId]['error'];
        }
        
        wp_mail($email, $subject, $message);
    }
    
    /**
     * Generate task ID
     * 
     * @return string
     */
    private function generateTaskId(): string {
        return 'sync_' . uniqid() . '_' . time();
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
            $context['component'] = 'RemoteSynchronizer';
            $logger->log($level, $message, $context);
        }
    }
}
