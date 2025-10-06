<?php

namespace SrayWpCloner\Modules\DatabaseSync;

use SrayWpCloner\Core\BaseModule;

/**
 * Módulo de sincronización de base de datos
 * 
 * Maneja la exportación, importación y sincronización de bases de datos
 * entre instalaciones de WordPress.
 */
class DatabaseSyncModule extends BaseModule {
    
    /** @var string Nombre del módulo */
    protected $name = 'Database Sync';
    
    /** @var string Versión del módulo */
    protected $version = '1.0.0';
    
    /** @var string Descripción del módulo */
    protected $description = 'Synchronize database between WordPress installations';
    
    /**
     * {@inheritdoc}
     */
    public function register(): void {
        // Registrar servicios específicos del módulo
        $this->container->singleton('database_sync.exporter', function($container) {
            return new Services\DatabaseExporter($container);
        });
        
        // También registrar como 'database.exporter' para compatibilidad con SyncService
        $this->container->singleton('database.exporter', function($container) {
            return $container->get('database_sync.exporter');
        });
        
        $this->container->singleton('database_sync.importer', function($container) {
            return new Services\DatabaseImporter($container);
        });
        
        // También registrar como 'database.importer' para compatibilidad con SyncService
        $this->container->singleton('database.importer', function($container) {
            return $container->get('database_sync.importer');
        });
        
        $this->container->singleton('database_sync.serializer', function($container) {
            return new Services\SerializedDataHandler();
        });
        
        $this->container->singleton('database_sync.mapper', function($container) {
            return new Services\TableMapper();
        });
        
        // NUEVOS SERVICIOS MODULARES
        $this->container->singleton('database_sync.progress_tracker', function($container) {
            return new Services\ProgressTracker();
        });
        
        $this->container->singleton('database_sync.logger', function($container) {
            return new Services\SyncLogger($container);
        });
        
        $this->container->singleton('database_sync.orchestrator', function($container) {
            return new Services\SyncOrchestrator($container);
        });
        
        $this->container->singleton('database_sync.ajax_handler', function($container) {
            return new Ajax\SyncAjaxHandler($container);
        });
        
        // Nuevos servicios para componentes y URLs
        $this->container->singleton('database_sync.components_manager', function($container) {
            return new Services\SyncComponentsManager();
        });
        
        $this->container->singleton('database_sync.url_replacement', function($container) {
            return new Services\URLReplacementManager();
        });
    }
    
    /**
     * {@inheritdoc}
     */
    public function boot(): void {
        // Registrar hooks de WordPress
        $this->addAction('init', [$this, 'init']);
        
        // Registrar páginas de admin - usando el hook del plugin
        $this->addAction('sray_wpc_register_submenus', [$this, 'registerAdminMenu'], 10, 1);
        
        // Registrar rutas API REST
        $this->addAction('rest_api_init', [$this, 'registerRestRoutes']);
        
        // Registrar comandos AJAX
        $this->addAction('wp_ajax_sray_wpc_export_database', [$this, 'handleExportAjax']);
        $this->addAction('wp_ajax_sray_wpc_import_database', [$this, 'handleImportAjax']);
        $this->addAction('wp_ajax_sray_wpc_test_connection', [$this, 'handleTestConnectionAjax']);
        $this->addAction('wp_ajax_sray_wpc_estimate_export_size', [$this, 'handleEstimateExportSizeAjax']);
        $this->addAction('wp_ajax_sray_wpc_download_export', [$this, 'handleDownloadExportAjax']);
        
        // Settings AJAX
        $this->addAction('wp_ajax_sray_wpc_save_db_settings', [$this, 'handleSaveSettingsAjax']);
        $this->addAction('wp_ajax_sray_wpc_reset_db_settings', [$this, 'handleResetSettingsAjax']);
        
        // History AJAX
        $this->addAction('wp_ajax_sray_wpc_get_download_token', [$this, 'handleGetDownloadTokenAjax']);
        $this->addAction('wp_ajax_sray_wpc_delete_history_entry', [$this, 'handleDeleteHistoryEntryAjax']);
        $this->addAction('wp_ajax_sray_wpc_get_history_details', [$this, 'handleGetHistoryDetailsAjax']);
        $this->addAction('wp_ajax_sray_wpc_get_history', [$this, 'handleGetHistoryAjax']);
        $this->addAction('wp_ajax_sray_wpc_clear_history', [$this, 'handleClearHistoryAjax']);
        
        // Registrar assets (JS y CSS)
        $this->addAction('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        
        // Registrar AJAX handler modular
        $ajaxHandler = $this->container->get('database_sync.ajax_handler');
        $ajaxHandler->register();
        
        // Registrar download handler
        $downloadHandler = new Ajax\DownloadHandler($this->container);
        $downloadHandler->registerHooks();
        
        // Registrar REST API Controller
        $this->addAction('rest_api_init', [$this, 'registerRestApi']);
        
        // Registrar filtros
        $this->addFilter('sray_wpc_sync_modules', [$this, 'registerSyncModule']);
    }
    
    /**
     * Registrar API REST
     */
    public function registerRestApi(): void {
        $restController = new Api\DatabaseRestController($this->container);
        $restController->registerRoutes();
    }
    
    /**
     * Inicialización del módulo
     */
    public function init(): void {
        // Cargar textdomain si es necesario
        // Inicializar componentes
        
        $this->log('Database Sync module initialized');
    }
    
    /**
     * Encolar assets (JS y CSS) para la página de admin
     */
    public function enqueueAssets($hook): void {
        // Solo cargar en la página de Database Sync
        if ($hook !== 'wp-cloner_page_sray-wp-cloner-database') {
            return;
        }
        
        $moduleUrl = plugin_dir_url(__FILE__);
        $moduleVersion = $this->version;
        
        // CSS del wizard
        wp_enqueue_style(
            'sray-wpc-db-sync-wizard',
            $moduleUrl . 'assets/css/sync-wizard.css',
            [],
            $moduleVersion
        );
        
        // JavaScript modular en orden de dependencia
        
        // 1. Tabs handler (navegación entre tabs)
        wp_enqueue_script(
            'sray-wpc-db-tabs',
            $moduleUrl . 'assets/js/tabs-handler.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // 2. Export handler (tab de exportación)
        wp_enqueue_script(
            'sray-wpc-db-export',
            $moduleUrl . 'assets/js/export-handler.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // 3. Import handler (tab de importación)
        wp_enqueue_script(
            'sray-wpc-db-import',
            $moduleUrl . 'assets/js/import-handler.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // 4. Sync API client
        wp_enqueue_script(
            'sray-wpc-db-sync-api',
            $moduleUrl . 'assets/js/sync-api.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // 5. Sync UI manager
        wp_enqueue_script(
            'sray-wpc-db-sync-ui',
            $moduleUrl . 'assets/js/sync-ui.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // 6. Sync wizard orchestrator
        wp_enqueue_script(
            'sray-wpc-db-sync-wizard',
            $moduleUrl . 'assets/js/sync-wizard.js',
            ['sray-wpc-db-sync-api', 'sray-wpc-db-sync-ui'],
            $moduleVersion,
            true
        );
        
        // 7. Components manager
        wp_enqueue_script(
            'sray-wpc-db-components',
            $moduleUrl . 'assets/js/components-manager.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // 8. URL replacements manager
        wp_enqueue_script(
            'sray-wpc-db-url-replacements',
            $moduleUrl . 'assets/js/url-replacements.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // 9. Settings handler
        wp_enqueue_script(
            'sray-wpc-db-settings',
            $moduleUrl . 'assets/js/settings-handler.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // 10. Main sync controller (debe cargarse al final)
        wp_enqueue_script(
            'sray-wpc-db-sync-main',
            $moduleUrl . 'assets/js/sync-main.js',
            ['jquery', 'sray-wpc-db-components', 'sray-wpc-db-url-replacements', 'sray-wpc-db-sync-wizard'],
            $moduleVersion,
            true
        );
        
        // 8. History handler
        wp_enqueue_script(
            'sray-wpc-db-history',
            $moduleUrl . 'assets/js/history-handler.js',
            ['jquery'],
            $moduleVersion,
            true
        );
        
        // Pasar datos de configuración al JavaScript
        wp_localize_script('sray-wpc-db-sync-wizard', 'srayWpcDbSync', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('sray_wpc_db_sync'),
            'debug' => defined('WP_DEBUG') && WP_DEBUG,
            'i18n' => [
                'starting' => __('Starting synchronization...', 'sray-wp-cloner'),
                'completed' => __('Synchronization completed!', 'sray-wp-cloner'),
                'error' => __('Error:', 'sray-wp-cloner'),
                'cancelled' => __('Synchronization cancelled', 'sray-wp-cloner'),
            ]
        ]);
    }
    
    /**
     * Registrar menú de administración
     * 
     * @param string $parent_slug Slug del menú padre (opcional)
     */
    public function registerAdminMenu($parent_slug = 'sray-wp-cloner'): void {
        add_submenu_page(
            $parent_slug,
            __('Database Sync', 'sray-wp-cloner'),
            __('Database', 'sray-wp-cloner'),
            'manage_options',
            'sray-wp-cloner-database',
            [$this, 'renderAdminPage']
        );
    }
    
    /**
     * Renderizar página de administración
     */
    public function renderAdminPage(): void {
        $controller = new Controllers\DatabaseSyncController($this->container);
        $controller->render();
    }
    
    /**
     * Registrar rutas REST API
     */
    public function registerRestRoutes(): void {
        register_rest_route('sray-wp-cloner/v1', '/database/export', [
            'methods' => 'POST',
            'callback' => [$this, 'handleExportRequest'],
            'permission_callback' => [$this, 'checkApiPermission'],
            'args' => [
                'tables' => [
                    'required' => false,
                    'type' => 'array',
                    'default' => [],
                ],
                'exclude_tables' => [
                    'required' => false,
                    'type' => 'array',
                    'default' => [],
                ],
                'compress' => [
                    'required' => false,
                    'type' => 'boolean',
                    'default' => true,
                ],
            ],
        ]);
        
        register_rest_route('sray-wp-cloner/v1', '/database/import', [
            'methods' => 'POST',
            'callback' => [$this, 'handleImportRequest'],
            'permission_callback' => [$this, 'checkApiPermission'],
        ]);
        
        register_rest_route('sray-wp-cloner/v1', '/database/tables', [
            'methods' => 'GET',
            'callback' => [$this, 'getTablesRequest'],
            'permission_callback' => [$this, 'checkApiPermission'],
        ]);
    }
    
    /**
     * Verificar permisos de API
     * 
     * @param \WP_REST_Request $request
     * @return bool
     */
    public function checkApiPermission(\WP_REST_Request $request): bool {
        // Verificar API key o capacidades del usuario
        $apiKey = $request->get_header('X-SRAY-WPC-API-KEY');
        
        if ($apiKey) {
            $authManager = $this->container->get('auth');
            return $authManager->validateApiKey($apiKey);
        }
        
        return current_user_can('manage_options');
    }
    
    /**
     * Manejar solicitud de exportación
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function handleExportRequest(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $exporter = $this->container->get('database_sync.exporter');
            
            $options = [
                'tables' => $request->get_param('tables'),
                'exclude_tables' => $request->get_param('exclude_tables'),
                'compress' => $request->get_param('compress'),
            ];
            
            $result = $exporter->export($options);
            
            // Preparar respuesta con file_url para descarga remota
            $response = [
                'success' => true,
                'file_name' => basename($result['file_path']),
                'file_path' => $result['file_path'],
                'file_size' => $result['file_size'],
                'tables_exported' => $result['tables_exported'],
                'compressed' => $result['compressed'],
                'file_url' => $this->getDownloadUrl($result['file_path']),
            ];
            
            $this->log('[DatabaseSync] Export completed via REST API', 'info', [
                'file' => $response['file_name'],
                'size' => $response['file_size'],
                'tables' => $response['tables_exported'],
            ]);
            
            return new \WP_REST_Response($response, 200);
            
        } catch (\Exception $e) {
            $this->log('Export failed: ' . $e->getMessage(), 'error');
            
            return new \WP_REST_Response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
    
    /**
     * Manejar solicitud de importación
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function handleImportRequest(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $this->log('[DatabaseSync] === START IMPORT REQUEST ===', 'info');
            
            // Parsear el body JSON
            $bodyRaw = $request->get_body();
            $bodyData = json_decode($bodyRaw, true);
            
            $this->log('[DatabaseSync] Request data', 'debug', [
                'body_raw_length' => strlen($bodyRaw),
                'body_parsed' => $bodyData,
                'file_id' => $bodyData['file_id'] ?? 'not set',
            ]);
            
            // Validar que tenemos file_id
            if (empty($bodyData['file_id'])) {
                $this->log('[DatabaseSync] Missing file_id parameter', 'error');
                return new \WP_REST_Response([
                    'success' => false,
                    'message' => 'Parameter file_id is required',
                ], 400);
            }
            
            $fileId = $bodyData['file_id'];
            $updateUrls = $bodyData['update_urls'] ?? false;
            $oldUrl = $bodyData['old_url'] ?? '';
            $newUrl = $bodyData['new_url'] ?? get_site_url();
            
            // Obtener archivo desde transient
            $transientKey = 'sray_wpc_import_file_' . $fileId;
            $fileMeta = get_transient($transientKey);
            
            $this->log('[DatabaseSync] File metadata from transient', 'debug', [
                'transient_key' => $transientKey,
                'found' => !empty($fileMeta),
                'path' => $fileMeta['path'] ?? 'not found',
            ]);
            
            if (empty($fileMeta) || !file_exists($fileMeta['path'])) {
                $this->log('[DatabaseSync] Import file not found', 'error');
                return new \WP_REST_Response([
                    'success' => false,
                    'message' => 'Import file not found or expired',
                ], 404);
            }
            
            // Obtener el importer
            $importer = $this->container->get('database_sync.importer');
            
            // Importar con las opciones correctas
            $importOptions = [
                'create_backup' => true,
                'update_urls' => $updateUrls,
                'old_url' => $oldUrl,
                'new_url' => $newUrl,
            ];
            
            $this->log('[DatabaseSync] Starting import', 'info', [
                'file_path' => $fileMeta['path'],
                'options' => $importOptions,
            ]);
            
            $result = $importer->import($fileMeta['path'], $importOptions);
            
            // Limpiar transient y archivo
            @unlink($fileMeta['path']);
            delete_transient($transientKey);
            
            $this->log('[DatabaseSync] Import completed', 'info', [
                'success' => $result['success'] ?? false,
            ]);
            
            return new \WP_REST_Response([
                'success' => true,
                'data' => $result,
            ], 200);
            
        } catch (\Exception $e) {
            $this->log('Import failed: ' . $e->getMessage(), 'error');
            
            return new \WP_REST_Response([
                'success' => false,
                'message' => $e->getMessage(),
            ], 500);
        }
    }
    
    /**
     * Obtener lista de tablas
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function getTablesRequest(\WP_REST_Request $request): \WP_REST_Response {
        global $wpdb;
        
        $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
        $tableList = [];
        
        foreach ($tables as $table) {
            $tableName = $table[0];
            $rowCount = $wpdb->get_var("SELECT COUNT(*) FROM `{$tableName}`");
            
            $tableList[] = [
                'name' => $tableName,
                'rows' => (int) $rowCount,
                'size' => $this->getTableSize($tableName),
                'is_wordpress' => $this->isWordPressTable($tableName),
            ];
        }
        
        return new \WP_REST_Response([
            'success' => true,
            'data' => $tableList,
        ], 200);
    }
    
    /**
     * Verificar si es una tabla de WordPress
     * 
     * @param string $tableName
     * @return bool
     */
    private function isWordPressTable(string $tableName): bool {
        global $wpdb;
        
        $wpTables = [
            $wpdb->posts,
            $wpdb->postmeta,
            $wpdb->comments,
            $wpdb->commentmeta,
            $wpdb->terms,
            $wpdb->term_taxonomy,
            $wpdb->term_relationships,
            $wpdb->termmeta,
            $wpdb->options,
            $wpdb->links,
            $wpdb->users,
            $wpdb->usermeta,
        ];
        
        return in_array($tableName, $wpTables);
    }
    
    /**
     * Obtener tamaño de una tabla
     * 
     * @param string $tableName
     * @return string
     */
    private function getTableSize(string $tableName): string {
        global $wpdb;
        
        $result = $wpdb->get_row(
            "SELECT 
                ROUND(((data_length + index_length) / 1024 / 1024), 2) AS size_mb
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE()
            AND table_name = '{$tableName}'"
        );
        
        return $result ? $result->size_mb . ' MB' : '0 MB';
    }
    
    /**
     * Manejar AJAX para test de conexión
     */
    public function handleTestConnectionAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_test_connection')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        // Obtener connection_id
        $connectionId = isset($_POST['connection_id']) ? intval($_POST['connection_id']) : 0;
        
        if (!$connectionId) {
            wp_send_json_error('Invalid connection ID');
        }
        
        try {
            // Obtener el ConnectionManager
            if (!$this->container->has('remote.connection_manager')) {
                wp_send_json_error('Remote connection service not available');
            }
            
            $connectionManager = $this->container->get('remote.connection_manager');
            
            // Test de conexión
            $result = $connectionManager->testConnection($connectionId);
            
            if ($result['success']) {
                wp_send_json_success([
                    'message' => __('Connection successful!', 'sray-wp-cloner'),
                    'data' => $result
                ]);
            } else {
                wp_send_json_error($result['error'] ?? 'Connection failed');
            }
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Manejar AJAX para exportación de base de datos
     */
    public function handleExportAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $exporter = $this->container->get('database_sync.exporter');
            
            // Preparar opciones de exportación
            $tables = isset($_POST['tables']) ? $_POST['tables'] : [];
            $options = isset($_POST['options']) ? $_POST['options'] : [];
            
            // Merge opciones
            $exportOptions = array_merge($options, [
                'tables' => $tables,
            ]);
            
            $this->log('[DatabaseSync] Starting export via AJAX', 'info', [
                'tables_count' => count($tables),
                'options' => $options,
            ]);
            
            // Ejecutar exportación
            $result = $exporter->export($exportOptions);
            
            // Preparar respuesta
            $response = [
                'success' => true,
                'file_name' => basename($result['file_path']),
                'file_path' => $result['file_path'],
                'file_size' => $result['file_size'],
                'tables_exported' => $result['tables_exported'],
                'compressed' => $result['compressed'],
                'file_url' => $this->getDownloadUrl($result['file_path']),
            ];
            
            $this->log('[DatabaseSync] Export completed via AJAX', 'info', $response);
            
            wp_send_json_success($response);
            
        } catch (\Exception $e) {
            $this->log('[DatabaseSync] Export failed via AJAX', 'error', [
                'error' => $e->getMessage(),
            ]);
            
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Manejar AJAX para estimar tamaño de exportación
     */
    public function handleEstimateExportSizeAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $tables = isset($_POST['tables']) ? $_POST['tables'] : [];
            
            if (empty($tables)) {
                wp_send_json_error('No tables specified');
            }
            
            $estimate = $this->estimateExportSize($tables);
            
            wp_send_json_success($estimate);
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Estimar tamaño de exportación
     * 
     * @param array $tables
     * @return array
     */
    private function estimateExportSize(array $tables): array {
        global $wpdb;
        
        $totalSize = 0;
        $totalRows = 0;
        
        foreach ($tables as $table) {
            // Obtener información de la tabla
            $result = $wpdb->get_row(
                "SELECT 
                    table_rows,
                    data_length + index_length AS size
                FROM information_schema.TABLES 
                WHERE table_schema = DATABASE()
                AND table_name = '" . esc_sql($table) . "'"
            );
            
            if ($result) {
                $totalSize += intval($result->size);
                $totalRows += intval($result->table_rows);
            }
        }
        
        // Calcular tamaños
        $uncompressedSize = $this->formatBytes($totalSize);
        $compressedSize = $this->formatBytes($totalSize * 0.18); // Estimación ~18% del original
        
        // Estimar tiempo (aproximadamente 1 segundo por cada 1000 filas)
        $estimatedSeconds = ceil($totalRows / 1000);
        $estimatedTime = $this->formatTime($estimatedSeconds);
        
        return [
            'uncompressed_size' => $uncompressedSize,
            'compressed_size' => $compressedSize,
            'total_rows' => number_format($totalRows),
            'estimated_time' => $estimatedTime,
            'tables_count' => count($tables),
        ];
    }
    
    /**
     * Formatear bytes a formato legible
     * 
     * @param int $bytes
     * @return string
     */
    private function formatBytes(int $bytes): string {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $factor = floor((strlen($bytes) - 1) / 3);
        
        return sprintf("%.2f %s", $bytes / pow(1024, $factor), $units[$factor]);
    }
    
    /**
     * Formatear tiempo en segundos a formato legible
     * 
     * @param int $seconds
     * @return string
     */
    private function formatTime(int $seconds): string {
        if ($seconds < 60) {
            return $seconds . ' seconds';
        } elseif ($seconds < 3600) {
            return ceil($seconds / 60) . ' minutes';
        } else {
            return ceil($seconds / 3600) . ' hours';
        }
    }
    
    /**
     * Obtener URL de descarga para un archivo
     * 
     * @param string $filePath
     * @return string
     */
    private function getDownloadUrl(string $filePath): string {
        // Generar un token temporal para la descarga
        $token = wp_generate_password(32, false);
        $filename = basename($filePath);
        
        // Guardar token temporalmente (expira en 1 hora)
        set_transient('sray_wpc_download_' . $token, $filePath, HOUR_IN_SECONDS);
        
        // Asegurarse de que el directorio de tokens existe
        $tokensDir = SRAY_WPC_PLUGIN_DIR . 'storage/tokens';
        if (!file_exists($tokensDir)) {
            wp_mkdir_p($tokensDir);
            
            // Crear archivo .htaccess para proteger el directorio
            if (!file_exists($tokensDir . '/.htaccess')) {
                file_put_contents(
                    $tokensDir . '/.htaccess',
                    "# Deny access to all files in this directory\n<FilesMatch \\.*$>\n  Order Deny,Allow\n  Deny from all\n</FilesMatch>\n# Allow access to .json files\n<FilesMatch \"\\.(json)$\">\n  Order Allow,Deny\n  Allow from all\n</FilesMatch>"
                );
            }
            
            // Crear archivo index.html vacío para evitar listado de directorios
            if (!file_exists($tokensDir . '/index.html')) {
                file_put_contents($tokensDir . '/index.html', '');
            }
        }
        
        // Guardar token en archivo JSON
        $tokenData = [
            'file_path' => $filePath,
            'expires_at' => time() + HOUR_IN_SECONDS,
            'created_at' => time(),
            'source' => 'getDownloadUrl',
            'remote_addr' => $_SERVER['REMOTE_ADDR'] ?? 'unknown',
            'http_user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'unknown'
        ];
        
        $tokenFile = $tokensDir . '/' . $token . '.json';
        file_put_contents($tokenFile, json_encode($tokenData, JSON_PRETTY_PRINT));
        
        // Retornar URL con token
        return admin_url('admin-ajax.php?action=sray_wpc_download_export&token=' . $token . '&file=' . urlencode($filename));
    }
    
    /**
     * Manejar AJAX para descargar archivo exportado
     */
    public function handleDownloadExportAjax(): void {
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_die('Insufficient permissions', 'Error', ['response' => 403]);
        }
        
        // Verificar token
        $token = isset($_GET['token']) ? sanitize_text_field($_GET['token']) : '';
        
        if (empty($token)) {
            wp_die('Invalid download token', 'Error', ['response' => 400]);
        }
        
        // Obtener ruta del archivo desde transient
        $filePath = get_transient('sray_wpc_download_' . $token);
        
        if (!$filePath || !file_exists($filePath)) {
            wp_die('File not found or download link expired', 'Error', ['response' => 404]);
        }
        
        // Eliminar transient (un solo uso)
        delete_transient('sray_wpc_download_' . $token);
        
        // Enviar archivo
        $filename = basename($filePath);
        $filesize = filesize($filePath);
        $extension = pathinfo($filePath, PATHINFO_EXTENSION);
        
        // Determinar content type
        $contentType = $extension === 'gz' ? 'application/gzip' : 'application/sql';
        
        // Headers de descarga
        header('Content-Description: File Transfer');
        header('Content-Type: ' . $contentType);
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Transfer-Encoding: binary');
        header('Expires: 0');
        header('Cache-Control: must-revalidate');
        header('Pragma: public');
        header('Content-Length: ' . $filesize);
        
        // Limpiar buffer de salida
        ob_clean();
        flush();
        
        // Leer y enviar archivo
        readfile($filePath);
        
        // Log de descarga
        $this->log('[DatabaseSync] File downloaded', 'info', [
            'file' => $filename,
            'size' => $this->formatBytes($filesize),
            'user' => wp_get_current_user()->user_login,
        ]);
        
        exit;
    }
    
    /**
     * Manejar AJAX para guardar configuración
     */
    public function handleSaveSettingsAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $settings = [
                'batch_size' => intval($_POST['batch_size'] ?? 1000),
                'max_execution_time' => intval($_POST['max_execution_time'] ?? 300),
                'compression' => isset($_POST['compression']) && $_POST['compression'],
                'exclude_transients' => isset($_POST['exclude_transients']) && $_POST['exclude_transients'],
                'exclude_cache' => isset($_POST['exclude_cache']) && $_POST['exclude_cache'],
                'backup_before_import' => isset($_POST['backup_before_import']) && $_POST['backup_before_import'],
            ];
            
            // Validar valores
            if ($settings['batch_size'] < 100 || $settings['batch_size'] > 10000) {
                wp_send_json_error('Batch size must be between 100 and 10,000');
            }
            
            if ($settings['max_execution_time'] < 30 || $settings['max_execution_time'] > 3600) {
                wp_send_json_error('Execution time must be between 30 and 3,600 seconds');
            }
            
            // Guardar configuración
            $module = $this->container->get('module_manager')->get('database_sync');
            foreach ($settings as $key => $value) {
                $module->setConfig($key, $value);
            }
            
            $this->log('[DatabaseSync] Settings saved', 'info', $settings);
            
            wp_send_json_success($settings);
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Manejar AJAX para resetear configuración a valores por defecto
     */
    public function handleResetSettingsAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $defaults = $this->getDefaultConfig();
            
            $module = $this->container->get('module_manager')->get('database_sync');
            foreach ($defaults as $key => $value) {
                $module->setConfig($key, $value);
            }
            
            $this->log('[DatabaseSync] Settings reset to defaults', 'info');
            
            wp_send_json_success($defaults);
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Manejar AJAX para obtener token de descarga
     */
    public function handleGetDownloadTokenAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $filePath = sanitize_text_field($_POST['file_path'] ?? '');
            
            if (empty($filePath) || !file_exists($filePath)) {
                wp_send_json_error('File not found');
            }
            
            // Generar token
            $downloadUrl = $this->getDownloadUrl($filePath);
            
            wp_send_json_success(['url' => $downloadUrl]);
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Manejar AJAX para eliminar entrada del historial
     */
    public function handleDeleteHistoryEntryAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $timestamp = intval($_POST['timestamp'] ?? 0);
            
            if (!$timestamp) {
                wp_send_json_error('Invalid timestamp');
            }
            
            $history = get_option('sray_wpc_sync_history', []);
            
            // Filtrar entrada
            $history = array_filter($history, function($entry) use ($timestamp) {
                return $entry['timestamp'] !== $timestamp;
            });
            
            update_option('sray_wpc_sync_history', array_values($history));
            
            $this->log('[DatabaseSync] History entry deleted', 'info', ['timestamp' => $timestamp]);
            
            wp_send_json_success();
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Manejar AJAX para obtener detalles de entrada del historial
     */
    public function handleGetHistoryDetailsAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $timestamp = intval($_POST['timestamp'] ?? 0);
            
            if (!$timestamp) {
                wp_send_json_error('Invalid timestamp');
            }
            
            $history = get_option('sray_wpc_sync_history', []);
            
            // Buscar entrada
            $entry = null;
            foreach ($history as $item) {
                if ($item['timestamp'] === $timestamp) {
                    $entry = $item;
                    break;
                }
            }
            
            if (!$entry) {
                wp_send_json_error('Entry not found');
            }
            
            // Preparar detalles
            $details = [
                'type' => ucfirst($entry['type']),
                'date' => date_i18n(get_option('date_format') . ' ' . get_option('time_format'), $entry['timestamp']),
                'user' => $entry['user'],
                'status' => 'Completed',
            ];
            
            if (!empty($entry['data'])) {
                if (isset($entry['data']['file_size'])) {
                    $details['file_size'] = $entry['data']['file_size'];
                }
                if (isset($entry['data']['tables_exported'])) {
                    $details['tables'] = $entry['data']['tables_exported'];
                }
                if (isset($entry['data']['stats']['queries_executed'])) {
                    $details['rows'] = $entry['data']['stats']['queries_executed'];
                }
                if (isset($entry['data']['execution_time'])) {
                    $details['execution_time'] = round($entry['data']['execution_time'], 2);
                }
            }
            
            wp_send_json_success($details);
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Manejar AJAX para obtener historial completo
     */
    public function handleGetHistoryAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            $history = get_option('sray_wpc_sync_history', []);
            
            wp_send_json_success($history);
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * Manejar AJAX para limpiar todo el historial
     */
    public function handleClearHistoryAjax(): void {
        // Verificar nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce($_POST['nonce'], 'sray_wpc_db_sync')) {
            wp_send_json_error('Invalid nonce');
        }
        
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Insufficient permissions');
        }
        
        try {
            update_option('sray_wpc_sync_history', []);
            
            $this->log('[DatabaseSync] History cleared', 'info');
            
            wp_send_json_success();
            
        } catch (\Exception $e) {
            wp_send_json_error($e->getMessage());
        }
    }
    
    /**
     * {@inheritdoc}
     */
    protected function getDefaultConfig(): array {
        return [
            'batch_size' => 1000,
            'compression' => true,
            'exclude_transients' => true,
            'exclude_cache' => true,
            'search_replace' => [],
            'backup_before_import' => true,
            'max_execution_time' => 300,
        ];
    }
}
