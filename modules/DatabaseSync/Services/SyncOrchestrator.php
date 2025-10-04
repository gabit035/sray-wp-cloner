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
            
            // Procesar componentes seleccionados
            if (!empty($params['components'])) {
                $params = $this->processComponents($params);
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
        $direction = $params['direction'] === 'push' ? '⬆️ PUSH' : '⬇️ PULL';
        $tableCount = count($params['tables']);
        
        $this->progressTracker->start($syncId, [
            'total_tables' => $tableCount,
            'direction' => $params['direction'],
            'connection_id' => $params['connection_id'],
        ]);
        
        $this->progressTracker->addLog($syncId, 'info', '🚀 ========================================');
        $this->progressTracker->addLog($syncId, 'info', sprintf(
            '🚀 INICIANDO SINCRONIZACIÓN %s',
            $direction
        ));
        $this->progressTracker->addLog($syncId, 'info', '🚀 ========================================');
        
        $this->progressTracker->addLog($syncId, 'info', sprintf(
            '📋 Configuración: %d tablas | Backup: %s | URLs: %s',
            $tableCount,
            !empty($params['backup_first']) ? 'Sí' : 'No',
            !empty($params['update_urls']) ? 'Actualizar' : 'No actualizar'
        ));
        
        $this->logger->info("Starting sync {$syncId}", [
            'direction' => $params['direction'],
            'tables' => $tableCount,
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
        $this->progressTracker->addLog($syncId, 'info', '🔌 Verificando conexión con sitio remoto...');
        
        $connManager = $this->container->get('remote.connection_manager');
        
        // Obtener información de la conexión
        $connection = $connManager->get($params['connection_id'], true);
        if ($connection) {
            $this->progressTracker->addLog($syncId, 'info', sprintf(
                '🌐 Conectando a: %s',
                $connection['url'] ?? 'URL desconocida'
            ));
        }
        
        $result = $connManager->testConnection($params['connection_id']);
        
        if (!$result['success']) {
            $this->progressTracker->addLog($syncId, 'error', '❌ Fallo en la verificación de conexión');
            return new WP_Error('connection_failed', 'Remote connection test failed');
        }
        
        $this->progressTracker->addLog($syncId, 'success', '✅ Conexión verificada correctamente');
        
        // Log de información adicional si está disponible
        if (isset($result['remote_info'])) {
            $info = $result['remote_info'];
            if (isset($info['wp_version'])) {
                $this->progressTracker->addLog($syncId, 'info', sprintf(
                    '  ℹ️ WordPress remoto: v%s',
                    $info['wp_version']
                ));
            }
        }
        
        return true;
    }
    
    /**
     * Paso: Crear backup
     */
    private function stepCreateBackup(string $syncId, array $params) {
        if (empty($params['backup_first'])) {
            $this->progressTracker->addLog($syncId, 'info', '⏩ Backup deshabilitado - continuando sin backup');
            return true;
        }
        
        $this->progressTracker->addLog($syncId, 'info', '📦 Iniciando creación de backup de seguridad...');
        
        try {
            $exporter = $this->container->get('database_sync.exporter');
            
            $backupOptions = [
                'tables' => $params['tables'],
                'compress' => true,
            ];
            
            $this->progressTracker->addLog($syncId, 'info', sprintf(
                '🔍 Analizando %d tablas para backup...',
                count($params['tables'])
            ));
            
            $result = $exporter->export($backupOptions);
            
            if (!$result['success']) {
                $this->progressTracker->addLog($syncId, 'warning', '⚠️ No se pudo crear el backup - continuando de todos modos');
                $this->logger->warning('Backup failed but continuing with sync');
                return true; // No fallar la sincronización por un backup fallido
            }
            
            // Guardar referencia al backup
            $this->progressTracker->setMetadata($syncId, 'backup_file', $result['file_path']);
            set_transient('sray_wpc_last_backup', $result['file_path'], DAY_IN_SECONDS);
            
            $this->progressTracker->addLog($syncId, 'success', sprintf(
                '✅ Backup creado exitosamente: %s (%d tablas)',
                $result['file_size'],
                $result['tables_exported'] ?? count($params['tables'])
            ));
            
            $this->progressTracker->addLog($syncId, 'info', sprintf(
                '💾 Archivo guardado en: %s',
                basename($result['file_path'])
            ));
            
            $this->logger->info('Backup created successfully', ['file' => $result['file_path']]);
            return true;
            
        } catch (\Exception $e) {
            $this->progressTracker->addLog($syncId, 'warning', '⚠️ Error al crear backup: ' . $e->getMessage());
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
        
        $this->progressTracker->addLog($syncId, 'info', '📤 Iniciando exportación de base de datos local...');
        
        try {
            global $wpdb;
            
            // Calcular tamaño estimado de las tablas
            $totalSize = 0;
            $tableCount = count($params['tables']);
            
            $this->progressTracker->addLog($syncId, 'info', sprintf(
                '🔍 Analizando %d tablas seleccionadas...',
                $tableCount
            ));
            
            // Log de cada tabla a exportar
            foreach ($params['tables'] as $index => $table) {
                $rowCount = $wpdb->get_var("SELECT COUNT(*) FROM `{$table}`");
                $this->progressTracker->addLog($syncId, 'info', sprintf(
                    '  📊 Tabla %d/%d: %s (%s filas)',
                    $index + 1,
                    $tableCount,
                    $table,
                    number_format($rowCount)
                ));
                
                // Actualizar progreso de forma granular
                $subProgress = 40 + (($index + 1) / $tableCount) * 15; // 40-55%
                $this->progressTracker->setProgress($syncId, $subProgress, 'Exportando ' . $table);
                
                usleep(50000); // Pausa breve para visualización
            }
            
            $exporter = $this->container->get('database_sync.exporter');
            
            $exportOptions = [
                'tables' => $params['tables'],
                'compress' => true,
                'exclude_spam' => true,
                'exclude_transients' => true,
                'exclude_cache' => true,
            ];
            
            $this->progressTracker->addLog($syncId, 'info', '⚙️ Generando archivo SQL comprimido...');
            
            $result = $exporter->export($exportOptions);
            
            if (!$result['success']) {
                return new WP_Error('export_failed', 'Failed to export local database');
            }
            
            // Guardar referencia al archivo exportado en el contexto
            $this->progressTracker->setMetadata($syncId, 'export_file', $result['file_path']);
            $this->progressTracker->setMetadata($syncId, 'export_size', $result['file_size']);
            
            $this->progressTracker->addLog($syncId, 'success', sprintf(
                '✅ Exportación completada: %d tablas, %s',
                $result['tables_exported'] ?? $tableCount,
                $result['file_size'] ?? 'tamaño desconocido'
            ));
            
            $this->progressTracker->addLog($syncId, 'info', sprintf(
                '📦 Archivo generado: %s',
                basename($result['file_path'])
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
        
        $this->progressTracker->addLog($syncId, 'info', '🌐 Preparando envío al sitio remoto...');
        
        try {
            // Obtener archivo exportado
            $metadata = $this->progressTracker->getMetadata($syncId);
            $exportFile = $metadata['export_file'] ?? null;
            
            if (!$exportFile || !file_exists($exportFile)) {
                return new WP_Error('send_failed', 'Export file not found');
            }
            
            $fileSize = size_format(filesize($exportFile));
            $this->progressTracker->addLog($syncId, 'info', sprintf(
                '📦 Archivo a enviar: %s (%s)',
                basename($exportFile),
                $fileSize
            ));
            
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
            
            $this->progressTracker->addLog($syncId, 'info', '⬆️ Subiendo archivo al servidor remoto...');
            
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
                
                $this->progressTracker->addLog($syncId, 'success', sprintf(
                    '✅ Archivo enviado correctamente (ID: %s)',
                    substr($result['remote_file'], 0, 12) . '...'
                ));
            }
            
            $this->progressTracker->addLog($syncId, 'info', '✨ Transferencia completada - archivo listo en servidor remoto');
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
        
        $this->progressTracker->addLog($syncId, 'info', '💾 Iniciando importación en sitio remoto...');
        
        try {
            // Obtener el file_id del paso anterior
            $metadata = $this->progressTracker->getMetadata($syncId);
            $fileId = $metadata['remote_file_id'] ?? null;
            
            if (!$fileId) {
                $this->logger->error('Remote file_id not found in metadata');
                return new WP_Error('import_failed', 'Remote file ID not found. File may not have been uploaded correctly.');
            }
            
            $this->progressTracker->addLog($syncId, 'info', sprintf(
                '🔑 Referencia del archivo: %s',
                substr($fileId, 0, 12) . '...'
            ));
            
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
            
            $this->progressTracker->addLog($syncId, 'info', '📥 Solicitando importación al servidor remoto...');
            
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
            
            if (!empty($params['update_urls'])) {
                $this->progressTracker->addLog($syncId, 'info', sprintf(
                    '🔄 Actualizando URLs: %s → %s',
                    get_site_url(),
                    $remoteUrl
                ));
            }
            
            $this->progressTracker->addLog($syncId, 'success', '✅ Base de datos importada exitosamente en sitio remoto');
            
            if (isset($result['tables_imported'])) {
                $this->progressTracker->addLog($syncId, 'info', sprintf(
                    '📊 Tablas procesadas: %d',
                    $result['tables_imported']
                ));
            }
            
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
    
    /**
     * Procesar componentes seleccionados
     * 
     * Convierte la configuración de componentes en tablas y filtros
     * 
     * @param array $params Parámetros originales
     * @return array Parámetros procesados
     */
    private function processComponents(array $params): array {
        $componentsManager = $this->container->get('database_sync.components_manager');
        
        // Obtener tablas a sincronizar basadas en componentes
        $tables = $componentsManager->getTablesToSync($params['components']);
        
        // Obtener filtros de exportación
        $exportFilters = $componentsManager->getExportFilters($params['components']);
        
        // Actualizar parámetros
        $params['tables'] = $tables;
        $params['export_filters'] = $exportFilters;
        
        // Log de componentes procesados
        $this->logger->info('Components processed', [
            'tables_count' => count($tables),
            'filters_count' => count($exportFilters),
        ]);
        
        return $params;
    }
}
