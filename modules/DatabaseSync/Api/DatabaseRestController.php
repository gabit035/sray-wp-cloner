<?php
/**
 * Database REST API Controller
 * 
 * Endpoints REST para sincronización remota de bases de datos.
 * Permite a otros sitios enviar/recibir exportaciones de BD.
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Api
 */

namespace SrayWpCloner\Modules\DatabaseSync\Api;

use SrayWpCloner\Core\Container;
use WP_REST_Request;
use WP_REST_Response;
use WP_Error;

class DatabaseRestController {
    
    /** @var Container */
    private $container;
    
    /** @var string Namespace de la API */
    private $namespace = 'sray-wp-cloner/v1';
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Registrar rutas REST
     */
    public function registerRoutes(): void {
        // Recibir archivo de BD
        register_rest_route($this->namespace, '/database/receive', [
            'methods' => 'POST',
            'callback' => [$this, 'receiveDatabase'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
        
        // Exportar BD
        register_rest_route($this->namespace, '/database/export', [
            'methods' => 'POST',
            'callback' => [$this, 'exportDatabase'],
            'permission_callback' => [$this, 'checkPermission'],
            'args' => [
                'tables' => [
                    'type' => 'array',
                    'default' => [],
                ],
                'compress' => [
                    'type' => 'boolean',
                    'default' => true,
                ],
                'return_url' => [
                    'type' => 'boolean',
                    'default' => true,
                ],
            ],
        ]);
        
        // Importar BD
        register_rest_route($this->namespace, '/database/import', [
            'methods' => 'POST',
            'callback' => [$this, 'importDatabaseV2'], // CAMBIO DE NOMBRE para forzar recarga
            'permission_callback' => [$this, 'checkPermission'],
            'args' => [
                'file_id' => [
                    'type' => 'string',
                    'required' => false,
                ],
                'update_urls' => [
                    'type' => 'boolean',
                    'default' => true,
                ],
                'old_url' => [
                    'type' => 'string',
                    'default' => '',
                ],
            ],
        ]);
        
        // Descargar archivo exportado
        register_rest_route($this->namespace, '/database/download/(?P<file_id>[a-zA-Z0-9_-]+)', [
            'methods' => 'GET',
            'callback' => [$this, 'downloadDatabase'],
            'permission_callback' => [$this, 'checkPermission'],
        ]);
    }
    
    /**
     * Endpoint: Recibir archivo de BD
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function receiveDatabase(WP_REST_Request $request) {
        try {
            $this->log('Receiving database file', 'info');
            
            // Verificar que se subió un archivo
            if (empty($_FILES['file'])) {
                return new WP_Error(
                    'no_file',
                    'No file uploaded',
                    ['status' => 400]
                );
            }
            
            $file = $_FILES['file'];
            
            // Verificar errores de upload
            if ($file['error'] !== UPLOAD_ERR_OK) {
                return new WP_Error(
                    'upload_error',
                    'File upload error: ' . $file['error'],
                    ['status' => 500]
                );
            }
            
            // Validar tipo de archivo
            $allowedTypes = ['application/gzip', 'application/x-gzip', 'application/sql'];
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mimeType = finfo_file($finfo, $file['tmp_name']);
            finfo_close($finfo);
            
            // También verificar extensión
            $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
            if (!in_array($extension, ['sql', 'gz']) && !in_array($mimeType, $allowedTypes)) {
                return new WP_Error(
                    'invalid_file_type',
                    'Invalid file type. Only .sql and .sql.gz allowed',
                    ['status' => 400]
                );
            }
            
            // Preparar directorio
            $importDir = SRAY_WPC_PLUGIN_DIR . 'storage/imports';
            if (!file_exists($importDir)) {
                wp_mkdir_p($importDir);
            }
            
            // Generar ID único y preservar extensión correcta
            $fileId = uniqid('remote_', true);
            
            // Obtener la extensión original sin sanitizar
            $originalName = $file['name'];
            $extension = '';
            
            // Detectar si es .sql.gz primero, luego .gz o .sql
            if (stripos($originalName, '.sql.gz') !== false) {
                $extension = '.sql.gz';
                // Remover la extensión del nombre base
                $baseName = substr($originalName, 0, stripos($originalName, '.sql.gz'));
            } elseif (stripos($originalName, '.gz') !== false) {
                $extension = '.gz';
                $baseName = pathinfo($originalName, PATHINFO_FILENAME);
            } elseif (stripos($originalName, '.sql') !== false) {
                $extension = '.sql';
                $baseName = pathinfo($originalName, PATHINFO_FILENAME);
            } else {
                $baseName = $originalName;
            }
            
            // Crear nombre de archivo seguro con extensión preservada
            $baseName = preg_replace('/[^a-zA-Z0-9_-]/', '_', $baseName);
            $fileName = $fileId . '_' . $baseName . $extension;
            $filePath = $importDir . '/' . $fileName;
            
            // Mover archivo
            if (!move_uploaded_file($file['tmp_name'], $filePath)) {
                return new WP_Error(
                    'move_failed',
                    'Failed to save uploaded file',
                    ['status' => 500]
                );
            }
            
            // Guardar metadata en transient
            set_transient('sray_wpc_import_file_' . $fileId, [
                'path' => $filePath,
                'original_name' => $file['name'],
                'size' => filesize($filePath),
                'uploaded_at' => time(),
            ], DAY_IN_SECONDS);
            
            $this->log('Database file received: ' . $fileName, 'info');
            
            return new WP_REST_Response([
                'success' => true,
                'file_id' => $fileId,
                'filename' => $fileName,
                'size' => filesize($filePath),
                'message' => 'File received successfully',
            ], 200);
            
        } catch (\Exception $e) {
            $this->log('Receive error: ' . $e->getMessage(), 'error');
            return new WP_Error(
                'receive_exception',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Endpoint: Exportar BD
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function exportDatabase(WP_REST_Request $request) {
        try {
            $this->log('Exporting database', 'info');
            
            // Obtener parámetros
            $tables = $request->get_param('tables');
            $compress = $request->get_param('compress');
            $returnUrl = $request->get_param('return_url');
            
            // Obtener exporter
            if (!$this->container->has('database_sync.exporter')) {
                return new WP_Error(
                    'service_unavailable',
                    'Database exporter not available',
                    ['status' => 503]
                );
            }
            
            $exporter = $this->container->get('database_sync.exporter');
            
            // Exportar
            $result = $exporter->export([
                'tables' => $tables,
                'compress' => $compress,
            ]);
            
            if (!$result['success']) {
                return new WP_Error(
                    'export_failed',
                    'Export failed',
                    ['status' => 500]
                );
            }
            
            
            // Generar token temporal para descarga (siempre lo generamos para asegurar la URL)
            $fileId = uniqid('export_', true);
            $fileUrl = rest_url($this->namespace . '/database/download/' . $fileId);
            
            // También generar token para descarga vía admin-ajax (fallback)
            $ajaxToken = wp_generate_password(32, false);
            
            error_log('[DatabaseRestController] Generated AJAX token: ' . $ajaxToken);
            
            // Guardar token en archivo JSON en lugar de transient
            $tokensDir = SRAY_WPC_PLUGIN_DIR . 'storage/tokens';
            
            error_log('[DatabaseRestController] Tokens directory: ' . $tokensDir);
            error_log('[DatabaseRestController] Directory exists: ' . (file_exists($tokensDir) ? 'YES' : 'NO'));
            
            if (!file_exists($tokensDir)) {
                error_log('[DatabaseRestController] Creating tokens directory...');
                $created = wp_mkdir_p($tokensDir);
                error_log('[DatabaseRestController] Directory created: ' . ($created ? 'YES' : 'NO'));
            }
            
            $tokenFile = $tokensDir . '/' . $ajaxToken . '.json';
            $tokenData = [
                'file_path' => $result['file_path'],
                'created_at' => time(),
                'expires_at' => time() + HOUR_IN_SECONDS,
            ];
            
            error_log('[DatabaseRestController] Token file path: ' . $tokenFile);
            error_log('[DatabaseRestController] Token data: ' . print_r($tokenData, true));
            
            $jsonContent = json_encode($tokenData);
            error_log('[DatabaseRestController] JSON content: ' . $jsonContent);
            
            $writeResult = file_put_contents($tokenFile, $jsonContent);
            error_log('[DatabaseRestController] File write result: ' . ($writeResult !== false ? $writeResult . ' bytes' : 'FAILED'));
            error_log('[DatabaseRestController] File exists after write: ' . (file_exists($tokenFile) ? 'YES' : 'NO'));
            
            $ajaxUrl = admin_url('admin-ajax.php?action=sray_wpc_download_export&token=' . $ajaxToken);
            
            set_transient('sray_wpc_export_file_' . $fileId, [
                'path' => $result['file_path'],
                'created_at' => time(),
            ], HOUR_IN_SECONDS);
            
            // Estructura de respuesta compatible con el cliente
            $response = [
                'success' => true,
                'file_url' => $ajaxUrl,  // Usar admin-ajax por defecto para máxima compatibilidad
                'file_url_rest' => $fileUrl,  // URL REST como alternativa
                'file_url_ajax' => $ajaxUrl,  // URL AJAX explícita
                'data' => [
                    'file_url' => $ajaxUrl,
                    'file_url_rest' => $fileUrl,
                    'file_url_ajax' => $ajaxUrl,
                    'file_path' => basename($result['file_path']),
                    'file_size' => $result['file_size'],
                    'file_id' => $fileId,
                    'ajax_token' => $ajaxToken,
                    'tables_exported' => $result['tables_exported'],
                    'status' => 'success',
                ],
                // Mantener compatibilidad con versiones anteriores
                'file_path' => basename($result['file_path']),
                'file_size' => $result['file_size'],
                'file_id' => $fileId,
                'ajax_token' => $ajaxToken,
                'tables_exported' => $result['tables_exported'],
                'status' => 'success',
            ];
            
            $this->log('Database exported successfully', 'info');
            
            return new WP_REST_Response($response, 200);
            
        } catch (\Exception $e) {
            $this->log('Export error: ' . $e->getMessage(), 'error');
            return new WP_Error(
                'export_exception',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Endpoint: Importar BD (V2 - Con logging exhaustivo)
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function importDatabaseV2(WP_REST_Request $request) {
        $startTime = microtime(true);
        $this->log('=== START DATABASE IMPORT ===', 'info');
        
        try {
            // Log de información de la solicitud
            $bodyParams = $request->get_body_params();
            $rawBody = $request->get_body();
            
            $this->log('Processing import request', 'info', [
                'method' => $request->get_method(),
                'query_params' => $request->get_query_params(),
                'body_params' => $bodyParams,
                'raw_body_length' => strlen($rawBody),
                'raw_body_sample' => substr($rawBody, 0, 200),
                'content_type' => $request->get_content_type(),
                'all_params' => $request->get_params(),
            ]);
            
            // Obtener parámetros con valores por defecto
            $fileId = $request->get_param('file_id');
            $updateUrls = (bool) $request->get_param('update_urls');
            $oldUrl = sanitize_text_field($request->get_param('old_url'));
            
            $this->log('Import parameters', 'debug', [
                'file_id' => $fileId,
                'update_urls' => $updateUrls ? 'true' : 'false',
                'old_url' => $oldUrl,
            ]);
            
            // Validar parámetros requeridos
            if (empty($fileId)) {
                $error = 'El parámetro file_id es requerido';
                $this->log($error, 'error');
                return new WP_Error(
                    'missing_parameter', 
                    $error, 
                    ['status' => 400]
                );
            }
            
            if ($updateUrls && empty($oldUrl)) {
                $this->log('Se solicitó actualizar URLs pero no se proporcionó old_url. Se desactivará update_urls.', 'warning');
                $updateUrls = false;
            }
            
            // Obtener metadatos del archivo desde el transient
            $transientKey = 'sray_wpc_import_file_' . $fileId;
            $fileMeta = get_transient($transientKey);
            
            $this->log('File metadata from transient', 'debug', [
                'transient_key' => $transientKey,
                'found' => !empty($fileMeta),
                'path' => $fileMeta['path'] ?? 'not found',
                'original_name' => $fileMeta['original_name'] ?? 'unknown',
                'size' => $fileMeta['size'] ?? 0,
            ]);
            
            // Validar que el archivo exista
            if (empty($fileMeta) || !file_exists($fileMeta['path'])) {
                $error = 'El archivo de importación no existe o ha expirado';
                $this->log($error, 'error', [
                    'file_path' => $fileMeta['path'] ?? 'not set',
                    'file_exists' => !empty($fileMeta['path']) ? (file_exists($fileMeta['path']) ? 'yes' : 'no') : 'n/a',
                ]);
                
                // Limpiar transient si existe pero el archivo no
                if (!empty($fileMeta)) {
                    delete_transient($transientKey);
                }
                
                return new WP_Error(
                    'import_file_not_found', 
                    $error, 
                    ['status' => 404]
                );
            }
            
            // Verificar si el archivo tiene contenido
            $fileSize = filesize($fileMeta['path']);
            if ($fileSize === 0) {
                $error = 'El archivo de importación está vacío';
                $this->log($error, 'error');
                
                // Limpiar archivo y transient
                @unlink($fileMeta['path']);
                delete_transient($transientKey);
                
                return new WP_Error(
                    'empty_import_file', 
                    $error, 
                    ['status' => 400]
                );
            }
            
            $this->log('File validation passed', 'info', [
                'file_path' => $fileMeta['path'],
                'file_size' => size_format($fileSize, 2),
                'file_type' => mime_content_type($fileMeta['path']),
            ]);
            
            // Obtener el servicio de importación
            if (!$this->container->has('database_sync.importer')) {
                $error = 'El servicio de importación no está disponible';
                $this->log($error, 'error');
                return new WP_Error(
                    'service_unavailable', 
                    $error, 
                    ['status' => 503]
                );
            }
            
            $importer = $this->container->get('database_sync.importer');
            
            // Configurar opciones de importación
            $importOptions = [
                'create_backup' => true,
                'update_urls' => $updateUrls,
                'old_url' => $oldUrl,
                'new_url' => get_site_url(),
                'max_execution_time' => 300, // 5 minutos
                'batch_size' => 100,
            ];
            
            $this->log('Starting database import', 'info', [
                'file_path' => $fileMeta['path'],
                'options' => $importOptions,
                'memory_usage' => size_format(memory_get_usage(true)),
                'max_memory' => ini_get('memory_limit'),
            ]);
            
            // Importar la base de datos
            $result = $importer->import($fileMeta['path'], $importOptions);
            
            // Registrar el resultado
            $this->log('Import completed', $result['success'] ? 'info' : 'error', [
                'success' => $result['success'] ? 'yes' : 'no',
                'message' => $result['message'] ?? 'No message',
                'execution_time' => round(microtime(true) - $startTime, 2) . 's',
                'memory_peak' => size_format(memory_get_peak_usage(true)),
            ]);
            
            if (!$result['success']) {
                $error = $result['message'] ?? 'Error desconocido durante la importación';
                $this->log('Import failed: ' . $error, 'error');
                
                return new WP_Error(
                    'import_failed', 
                    $error, 
                    [
                        'status' => 500,
                        'details' => $result['errors'] ?? [],
                    ]
                );
            }
            
            // Limpiar archivo y transient después de una importación exitosa
            @unlink($fileMeta['path']);
            delete_transient($transientKey);
            
            $this->log('Database import completed successfully', 'info', [
                'execution_time' => round(microtime(true) - $startTime, 2) . 's',
                'tables_processed' => $result['stats']['tables_processed'] ?? 0,
                'queries_executed' => $result['stats']['queries_executed'] ?? 0,
                'rows_imported' => $result['stats']['rows_imported'] ?? 0,
            ]);
            
            return new WP_REST_Response([
                'success' => true,
                'message' => 'Base de datos importada correctamente',
                'stats' => $result['stats'] ?? [],
                'execution_time' => round(microtime(true) - $startTime, 2) . 's',
            ], 200);
            
        } catch (\Exception $e) {
            $this->log('[DEBUG] Exception in importDatabase: ' . $e->getMessage(), 'error');
            $this->log('[DEBUG] Exception trace: ' . $e->getTraceAsString(), 'error');
            $this->log('Import error: ' . $e->getMessage(), 'error');
            return new WP_Error(
                'import_exception',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Endpoint: Descargar archivo exportado
     * 
     * @param WP_REST_Request $request
     * @return WP_REST_Response|WP_Error
     */
    public function downloadDatabase(WP_REST_Request $request) {
        try {
            $fileId = $request->get_param('file_id');
            
            // Obtener metadata del archivo
            $fileMeta = get_transient('sray_wpc_export_file_' . $fileId);
            
            if (!$fileMeta || !file_exists($fileMeta['path'])) {
                return new WP_Error(
                    'file_not_found',
                    'Export file not found or expired',
                    ['status' => 404]
                );
            }
            
            $filePath = $fileMeta['path'];
            $fileName = basename($filePath);
            
            // Establecer headers para descarga
            header('Content-Type: application/gzip');
            header('Content-Disposition: attachment; filename="' . $fileName . '"');
            header('Content-Length: ' . filesize($filePath));
            header('Cache-Control: no-cache, must-revalidate');
            header('Pragma: public');
            
            // Limpiar buffer de salida
            if (ob_get_level()) {
                ob_end_clean();
            }
            
            // Enviar archivo
            readfile($filePath);
            
            // Limpiar transient después de la descarga
            delete_transient('sray_wpc_export_file_' . $fileId);
            
            exit;
            
        } catch (\Exception $e) {
            $this->log('Download error: ' . $e->getMessage(), 'error');
            return new WP_Error(
                'download_exception',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Verificar permisos
     * 
     * @param WP_REST_Request $request
     * @return bool
     */
    public function checkPermission(WP_REST_Request $request): bool {
        // Obtener API key del header Authorization
        $authHeader = $request->get_header('Authorization');
        
        if (empty($authHeader)) {
            return false;
        }
        
        // Extraer token
        if (preg_match('/Bearer\s+(.+)$/i', $authHeader, $matches)) {
            $apiKey = $matches[1];
            
            // Validar API key
            if ($this->container->has('remote.auth_service')) {
                $authService = $this->container->get('remote.auth_service');
                return $authService->validateApiKey($apiKey);
            }
        }
        
        // Fallback: verificar si usuario actual tiene permisos
        return current_user_can('manage_options');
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
            $logger->log($level, '[DatabaseAPI] ' . $message, $context);
        }
    }
}
