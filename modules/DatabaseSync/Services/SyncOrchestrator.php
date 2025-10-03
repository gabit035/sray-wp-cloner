<?php
/**
 * Sync Orchestrator Service
 * 
 * Orquesta todo el proceso de sincronización.
 * Coordina entre ConnectionManager, SyncService, y ProgressTracker.
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Services
 */

namespace SrayWpCloner\Modules\DatabaseSync\Services;

use SrayWpCloner\Core\Container;
use WP_Error;

class SyncOrchestrator {
    
    /** @var Container */
    private $container;
    
    /** @var ProgressTracker */
    private $progressTracker;
    
    /** @var SyncLogger */
    private $logger;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->progressTracker = new ProgressTracker();
        $this->logger = new SyncLogger($container);
    }
    
    /**
     * Ejecutar sincronización completa
     * 
     * @param array $params Parámetros de sincronización
     * @return array|WP_Error Resultado o error
     */
    public function execute(array $params) {
        // Generar ID único para este sync
        $syncId = $this->generateSyncId();
        
        try {
            // Validar parámetros
            $validation = $this->validateParams($params);
            if (is_wp_error($validation)) {
                return $validation;
            }
            
            // Iniciar tracking
            $this->initializeProgress($syncId, $params);
            
            // Ejecutar pasos de sincronización
            $result = $this->runSyncSteps($syncId, $params);
            
            // Marcar como completado
            if (!is_wp_error($result)) {
                $this->progressTracker->complete($syncId, $result);
                $this->logger->success('Synchronization completed successfully');
            } else {
                $this->progressTracker->fail($syncId, $result->get_error_message());
                $this->logger->error('Synchronization failed: ' . $result->get_error_message());
            }
            
            return $result;
            
        } catch (\Exception $e) {
            $this->progressTracker->fail($syncId, $e->getMessage());
            $this->logger->error('Exception during sync: ' . $e->getMessage());
            return new WP_Error('sync_exception', $e->getMessage());
        }
    }
    
    /**
     * Obtener estado de sincronización
     * 
     * @param string $syncId ID de sincronización
     * @return array|false
     */
    public function getStatus(string $syncId) {
        return $this->progressTracker->get($syncId);
    }
    
    /**
     * Validar parámetros
     * 
     * @param array $params Parámetros
     * @return true|WP_Error
     */
    private function validateParams(array $params) {
        if (empty($params['connection_id'])) {
            return new WP_Error('invalid_params', 'Connection ID is required');
        }
        
        if (empty($params['direction']) || !in_array($params['direction'], ['push', 'pull'])) {
            return new WP_Error('invalid_params', 'Valid direction (push/pull) is required');
        }
        
        if (empty($params['tables']) || !is_array($params['tables'])) {
            return new WP_Error('invalid_params', 'Tables array is required');
        }
        
        return true;
    }
    
    /**
     * Inicializar progreso
     * 
     * @param string $syncId ID de sincronización
     * @param array $params Parámetros
     */
    private function initializeProgress(string $syncId, array $params): void {
        $this->progressTracker->start($syncId, [
            'total_tables' => count($params['tables']),
            'direction' => $params['direction'],
            'connection_id' => $params['connection_id'],
        ]);
        
        $this->progressTracker->addLog($syncId, 'info', 'Synchronization started');
        $this->logger->info("Starting sync {$syncId}", [
            'direction' => $params['direction'],
            'tables' => count($params['tables']),
        ]);
    }
    
    /**
     * Ejecutar pasos de sincronización
     * 
     * @param string $syncId ID de sincronización
     * @param array $params Parámetros
     * @return array|WP_Error
     */
    private function runSyncSteps(string $syncId, array $params) {
        $steps = $this->getStepsForDirection($params['direction']);
        $totalSteps = count($steps);
        $currentStepNum = 0;
        
        foreach ($steps as $step) {
            $currentStepNum++;
            $progress = round(($currentStepNum / $totalSteps) * 100);
            
            $this->progressTracker->setProgress($syncId, $progress, $step['name']);
            $this->progressTracker->addLog($syncId, 'info', $step['message']);
            $this->logger->progress($step['message'], $progress);
            
            // Ejecutar paso
            $result = call_user_func($step['callback'], $syncId, $params);
            
            if (is_wp_error($result)) {
                return $result;
            }
            
            // Pequeña pausa para debugging (remover en producción)
            usleep(100000); // 0.1 segundos
        }
        
        return [
            'success' => true,
            'sync_id' => $syncId,
            'tables_synced' => count($params['tables']),
            'direction' => $params['direction'],
        ];
    }
    
    /**
     * Obtener pasos según dirección
     * 
     * @param string $direction Dirección (push/pull)
     * @return array
     */
    private function getStepsForDirection(string $direction): array {
        $common = [
            [
                'name' => 'verify_connection',
                'message' => 'Verifying remote connection',
                'callback' => [$this, 'stepVerifyConnection'],
            ],
            [
                'name' => 'create_backup',
                'message' => 'Creating backup',
                'callback' => [$this, 'stepCreateBackup'],
            ],
        ];
        
        if ($direction === 'push') {
            return array_merge($common, [
                [
                    'name' => 'export_local',
                    'message' => 'Exporting local database',
                    'callback' => [$this, 'stepExportLocal'],
                ],
                [
                    'name' => 'send_to_remote',
                    'message' => 'Sending data to remote',
                    'callback' => [$this, 'stepSendToRemote'],
                ],
                [
                    'name' => 'import_on_remote',
                    'message' => 'Importing on remote site',
                    'callback' => [$this, 'stepImportOnRemote'],
                ],
            ]);
        } else {
            return array_merge($common, [
                [
                    'name' => 'request_remote_export',
                    'message' => 'Requesting remote export',
                    'callback' => [$this, 'stepRequestRemoteExport'],
                ],
                [
                    'name' => 'download_from_remote',
                    'message' => 'Downloading from remote',
                    'callback' => [$this, 'stepDownloadFromRemote'],
                ],
                [
                    'name' => 'import_local',
                    'message' => 'Importing to local database',
                    'callback' => [$this, 'stepImportLocal'],
                ],
            ]);
        }
    }
    
    /**
     * Paso: Verificar conexión
     */
    private function stepVerifyConnection(string $syncId, array $params) {
        $connManager = $this->container->get('remote.connection_manager');
        $result = $connManager->testConnection($params['connection_id']);
        
        if (!$result['success']) {
            return new WP_Error('connection_failed', 'Remote connection test failed');
        }
        
        $this->progressTracker->addLog($syncId, 'success', 'Connection verified');
        return true;
    }
    
    /**
     * Paso: Crear backup
     */
    private function stepCreateBackup(string $syncId, array $params) {
        if (empty($params['backup_first'])) {
            $this->progressTracker->addLog($syncId, 'info', 'Backup skipped (disabled)');
            return true;
        }
        
        try {
            $exporter = $this->container->get('database_sync.exporter');
            
            $backupOptions = [
                'tables' => $params['tables'],
                'compress' => true,
            ];
            
            $result = $exporter->export($backupOptions);
            
            if (!$result['success']) {
                $this->progressTracker->addLog($syncId, 'warning', 'Backup creation failed, continuing anyway');
                $this->logger->warning('Backup failed but continuing with sync');
                return true; // No fallar la sincronización por un backup fallido
            }
            
            // Guardar referencia al backup
            $this->progressTracker->setMetadata($syncId, 'backup_file', $result['file_path']);
            set_transient('sray_wpc_last_backup', $result['file_path'], DAY_IN_SECONDS);
            
            $this->progressTracker->addLog($syncId, 'success', sprintf(
                'Backup created: %s',
                $result['file_size']
            ));
            
            $this->logger->info('Backup created successfully', ['file' => $result['file_path']]);
            return true;
            
        } catch (\Exception $e) {
            $this->progressTracker->addLog($syncId, 'warning', 'Backup failed: ' . $e->getMessage());
            $this->logger->warning('Backup exception but continuing', ['error' => $e->getMessage()]);
            return true; // No fallar la sincronización
        }
    }
    
    /**
     * Paso: Exportar local
     */
    private function stepExportLocal(string $syncId, array $params) {
        $this->logger->info('Exporting local database', [
            'tables' => count($params['tables'])
        ]);
        
        try {
            $exporter = $this->container->get('database_sync.exporter');
            
            $exportOptions = [
                'tables' => $params['tables'],
                'compress' => true,
                'exclude_spam' => true,
                'exclude_transients' => true,
                'exclude_cache' => true,
            ];
            
            $result = $exporter->export($exportOptions);
            
            if (!$result['success']) {
                return new WP_Error('export_failed', 'Failed to export local database');
            }
            
            // Guardar referencia al archivo exportado en el contexto
            $this->progressTracker->setMetadata($syncId, 'export_file', $result['file_path']);
            $this->progressTracker->setMetadata($syncId, 'export_size', $result['file_size']);
            
            $this->progressTracker->addLog($syncId, 'success', sprintf(
                'Local database exported: %d tables, %s',
                $result['tables_exported'],
                $result['file_size']
            ));
            
            return $result;
            
        } catch (\Exception $e) {
            $this->logger->error('Export failed', ['error' => $e->getMessage()]);
            return new WP_Error('export_exception', $e->getMessage());
        }
    }
    
    /**
     * Paso: Enviar a remoto
     */
    private function stepSendToRemote(string $syncId, array $params) {
        $this->logger->info('Sending data to remote site');
        
        try {
            // Obtener archivo exportado
            $metadata = $this->progressTracker->getMetadata($syncId);
            $exportFile = $metadata['export_file'] ?? null;
            
            if (!$exportFile || !file_exists($exportFile)) {
                return new WP_Error('send_failed', 'Export file not found');
            }
            
            // Obtener el SyncService del módulo RemoteConnection
            // Intentar obtenerlo del container
            if (!$this->container->has('remote.sync_service')) {
                // Log más descriptivo
                $this->logger->error('Remote sync service not found in container', [
                    'available_services' => $this->getAvailableServices(),
                    'container_class' => get_class($this->container)
                ]);
                
                // Intentar crear el servicio manualmente como fallback
                try {
                    $syncService = new \SrayWpCloner\Modules\RemoteConnection\Services\SyncService($this->container);
                    $this->logger->info('Created SyncService manually as fallback');
                } catch (\Exception $e) {
                    return new WP_Error('service_unavailable', 
                        'Remote sync service not available: ' . $e->getMessage());
                }
            } else {
                $syncService = $this->container->get('remote.sync_service');
            }
            
            // Enviar archivo al remoto
            $result = $syncService->sendDatabaseToRemote(
                $params['connection_id'],
                $exportFile
            );
            
            if (is_wp_error($result)) {
                return $result;
            }
            
            // IMPORTANTE: Guardar el file_id para el siguiente paso
            if (!empty($result['remote_file'])) {
                $this->progressTracker->setMetadata($syncId, 'remote_file_id', $result['remote_file']);
                $this->logger->info('Remote file_id saved', ['file_id' => $result['remote_file']]);
            }
            
            $this->progressTracker->addLog($syncId, 'success', 'Data sent to remote successfully');
            return $result;
            
        } catch (\Exception $e) {
            $this->logger->error('Send to remote failed', ['error' => $e->getMessage()]);
            return new WP_Error('send_exception', $e->getMessage());
        }
    }
    
    /**
     * Paso: Importar en remoto
     */
    private function stepImportOnRemote(string $syncId, array $params) {
        $this->logger->info('Importing on remote site');
        
        try {
            // Obtener el file_id del paso anterior
            $metadata = $this->progressTracker->getMetadata($syncId);
            $fileId = $metadata['remote_file_id'] ?? null;
            
            if (!$fileId) {
                $this->logger->error('Remote file_id not found in metadata');
                return new WP_Error('import_failed', 'Remote file ID not found. File may not have been uploaded correctly.');
            }
            
            $this->logger->info('Using remote file_id', ['file_id' => $fileId]);
            
            // Obtener el SyncService con fallback
            if (!$this->container->has('remote.sync_service')) {
                $this->logger->warning('Creating SyncService manually for import step');
                $syncService = new \SrayWpCloner\Modules\RemoteConnection\Services\SyncService($this->container);
            } else {
                $syncService = $this->container->get('remote.sync_service');
            }
            
            // Obtener la URL del sitio remoto para el reemplazo
            $connManager = $this->container->get('remote.connection_manager');
            $connection = $connManager->get($params['connection_id'], true);
            $remoteUrl = $connection ? rtrim($connection['url'], '/') : '';
            
            // Solicitar importación en el sitio remoto CON el file_id
            $result = $syncService->triggerRemoteImport(
                $params['connection_id'],
                [
                    'file_id' => $fileId,  // ¡CLAVE! Pasar el file_id
                    'update_urls' => !empty($params['update_urls']),
                    'old_url' => get_site_url(),
                    'new_url' => $remoteUrl, // Usar la URL del sitio remoto (no vacía)
                ]
            );
            
            if (is_wp_error($result)) {
                return $result;
            }
            
            $this->progressTracker->addLog($syncId, 'success', 'Imported on remote site successfully');
            return $result;
            
        } catch (\Exception $e) {
            $this->logger->error('Remote import failed', ['error' => $e->getMessage()]);
            return new WP_Error('import_exception', $e->getMessage());
        }
    }
    
    /**
     * Paso: Solicitar export remoto
     */
    private function stepRequestRemoteExport(string $syncId, array $params) {
        $this->logger->info('Requesting remote export');
        
        try {
            // Obtener el SyncService con fallback
            if (!$this->container->has('remote.sync_service')) {
                $this->logger->warning('Creating SyncService manually for export request');
                $syncService = new \SrayWpCloner\Modules\RemoteConnection\Services\SyncService($this->container);
            } else {
                $syncService = $this->container->get('remote.sync_service');
            }
            
            // Solicitar export al sitio remoto
            $result = $syncService->requestRemoteExport(
                $params['connection_id'],
                ['tables' => $params['tables']]
            );
            
            if (is_wp_error($result)) {
                return $result;
            }
            
            // Guardar URL del archivo remoto
            $this->progressTracker->setMetadata($syncId, 'remote_export_url', $result['file_url'] ?? null);
            
            $this->progressTracker->addLog($syncId, 'success', 'Remote export ready for download');
            return $result;
            
        } catch (\Exception $e) {
            $this->logger->error('Remote export request failed', ['error' => $e->getMessage()]);
            return new WP_Error('request_exception', $e->getMessage());
        }
    }
    
    /**
     * Paso: Descargar desde remoto
     */
    private function stepDownloadFromRemote(string $syncId, array $params) {
        $this->logger->info('Downloading from remote');
        
        try {
            // Obtener URL del export remoto
            $metadata = $this->progressTracker->getMetadata($syncId);
            $remoteUrl = $metadata['remote_export_url'] ?? null;
            
            if (!$remoteUrl) {
                return new WP_Error('download_failed', 'Remote export URL not found');
            }
            
            // Obtener el SyncService con fallback
            if (!$this->container->has('remote.sync_service')) {
                $this->logger->warning('Creating SyncService manually for download');
                $syncService = new \SrayWpCloner\Modules\RemoteConnection\Services\SyncService($this->container);
            } else {
                $syncService = $this->container->get('remote.sync_service');
            }
            
            // Descargar archivo
            $result = $syncService->downloadRemoteExport(
                $params['connection_id'],
                $remoteUrl
            );
            
            if (is_wp_error($result)) {
                return $result;
            }
            
            // Guardar ruta del archivo descargado
            $this->progressTracker->setMetadata($syncId, 'downloaded_file', $result['local_path'] ?? null);
            
            $this->progressTracker->addLog($syncId, 'success', sprintf(
                'Downloaded from remote: %s',
                $result['file_size'] ?? 'unknown size'
            ));
            
            return $result;
            
        } catch (\Exception $e) {
            $this->logger->error('Download failed', ['error' => $e->getMessage()]);
            return new WP_Error('download_exception', $e->getMessage());
        }
    }
    
    /**
     * Paso: Importar local
     */
    private function stepImportLocal(string $syncId, array $params) {
        $this->logger->info('Importing to local database');
        
        try {
            // Obtener archivo descargado
            $metadata = $this->progressTracker->getMetadata($syncId);
            $importFile = $metadata['downloaded_file'] ?? null;
            
            if (!$importFile || !file_exists($importFile)) {
                return new WP_Error('import_failed', 'Import file not found');
            }
            
            $importer = $this->container->get('database_sync.importer');
            
            $importOptions = [
                'create_backup' => !empty($params['backup_first']),
                'update_urls' => !empty($params['update_urls']),
                'old_url' => $params['old_url'] ?? '',
                'new_url' => get_site_url(),
            ];
            
            $result = $importer->import($importFile, $importOptions);
            
            if (!$result['success']) {
                return new WP_Error('import_failed', $result['message'] ?? 'Import failed');
            }
            
            $this->progressTracker->addLog($syncId, 'success', sprintf(
                'Imported to local: %d tables, %d queries executed',
                $result['stats']['tables_processed'] ?? 0,
                $result['stats']['queries_executed'] ?? 0
            ));
            
            return $result;
            
        } catch (\Exception $e) {
            $this->logger->error('Import failed', ['error' => $e->getMessage()]);
            return new WP_Error('import_exception', $e->getMessage());
        }
    }
    
    /**
     * Generar ID único para sync
     * 
     * @return string
     */
    private function generateSyncId(): string {
        return 'sync_' . uniqid() . '_' . time();
    }
    
    /**
     * Obtener lista de servicios disponibles en el container
     * 
     * @return array
     */
    private function getAvailableServices(): array {
        // Lista de servicios comunes para verificar
        $services = [
            'remote.sync_service',
            'remote.api_client',
            'remote.connection_manager',
            'database_sync.exporter',
            'database_sync.importer',
        ];
        
        $available = [];
        foreach ($services as $service) {
            if ($this->container->has($service)) {
                $available[] = $service;
            }
        }
        
        return $available;
    }
}
