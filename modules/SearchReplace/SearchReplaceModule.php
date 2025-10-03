<?php

namespace SrayWpCloner\Modules\SearchReplace;

use SrayWpCloner\Core\BaseModule;
use SrayWpCloner\Core\Container;

/**
 * Módulo de Búsqueda y Reemplazo Avanzado
 * 
 * Proporciona funcionalidad completa de búsqueda y reemplazo
 * en base de datos y archivos con soporte para datos serializados
 * y expresiones regulares.
 */
class SearchReplaceModule extends BaseModule {
    
    /**
     * Nombre del módulo
     * 
     * @return string
     */
    public function getName(): string {
        return 'search_replace';
    }
    
    /**
     * Obtener información del módulo
     * 
     * @return array
     */
    public function getInfo(): array {
        return [
            'name' => __('Search & Replace', 'sray-wp-cloner'),
            'description' => __('Advanced search and replace in database and files with serialized data support', 'sray-wp-cloner'),
            'version' => '1.0.0',
            'author' => 'SRAY',
            'icon' => 'dashicons-search',
            'category' => 'tools',
            'features' => [
                'database_search' => __('Search and replace in database', 'sray-wp-cloner'),
                'file_search' => __('Search and replace in files', 'sray-wp-cloner'),
                'serialized_support' => __('Automatic serialized data handling', 'sray-wp-cloner'),
                'regex_support' => __('Regular expression support', 'sray-wp-cloner'),
                'preview_changes' => __('Preview changes before applying', 'sray-wp-cloner'),
                'history' => __('History of replacements', 'sray-wp-cloner'),
                'templates' => __('Common replacement templates', 'sray-wp-cloner'),
                'dry_run' => __('Dry run mode for testing', 'sray-wp-cloner'),
            ],
        ];
    }
    
    /**
     * Registrar servicios del módulo
     */
    public function register(): void {
        $container = $this->container;
        
        // Motor de búsqueda en base de datos
        $container->singleton('search_replace.database_engine', function($c) {
            return new Services\DatabaseSearchEngine($c);
        });
        
        // Motor de búsqueda en archivos
        $container->singleton('search_replace.file_engine', function($c) {
            return new Services\FileSearchEngine($c);
        });
        
        // Manejador de datos serializados
        $container->singleton('search_replace.serialized_handler', function($c) {
            return new Services\SerializedDataHandler($c);
        });
        
        // Motor de expresiones regulares
        $container->singleton('search_replace.regex_engine', function($c) {
            return new Services\RegexEngine($c);
        });
        
        // Generador de preview
        $container->singleton('search_replace.preview_generator', function($c) {
            return new Services\PreviewGenerator($c);
        });
        
        // Gestor de templates
        $container->singleton('search_replace.template_manager', function($c) {
            return new Services\TemplateManager($c);
        });
        
        // Gestor de historial
        $container->singleton('search_replace.history_manager', function($c) {
            return new Services\HistoryManager($c);
        });
        
        // Procesador principal
        $container->singleton('search_replace.processor', function($c) {
            return new Services\SearchReplaceProcessor($c);
        });
        
        // Controlador principal
        $container->singleton('search_replace.controller', function($c) {
            return new Controllers\SearchReplaceController($c);
        });
    }
    
    /**
     * Inicializar el módulo
     */
    public function boot(): void {
        // Registrar hooks
        $this->registerHooks();
        
        // Registrar rutas API
        $this->registerApiRoutes();
    }
    
    /**
     * Inicializar el módulo (método legacy para compatibilidad)
     */
    public function init(): void {
        // Este método se mantiene por compatibilidad
        // pero ahora el flujo usa register() y boot()
    }
    
    /**
     * Activar el módulo
     */
    public function activate(): void {
        // Crear tablas necesarias
        $this->createTables();
        
        // Crear directorios necesarios
        $this->createDirectories();
        
        // Establecer capacidades
        $this->setupCapabilities();
        
        // Instalar templates predefinidos
        $this->installDefaultTemplates();
        
        // Log de activación
        $this->log('SearchReplace module activated', 'info');
    }
    
    /**
     * Desactivar el módulo
     */
    public function deactivate(): void {
        // Limpiar trabajos en proceso
        $this->cleanupPendingJobs();
        
        // Log de desactivación
        $this->log('SearchReplace module deactivated', 'info');
    }
    

    
    /**
     * Registrar hooks de WordPress
     */
    private function registerHooks(): void {
        // Agregar menú en admin
        add_action('admin_menu', [$this, 'addAdminMenu'], 40);
        
        // Encolar scripts y estilos
        add_action('admin_enqueue_scripts', [$this, 'enqueueAssets']);
        
        // AJAX handlers
        add_action('wp_ajax_sray_wpc_search_preview', [$this, 'ajaxSearchPreview']);
        add_action('wp_ajax_sray_wpc_execute_replace', [$this, 'ajaxExecuteReplace']);
        add_action('wp_ajax_sray_wpc_get_tables', [$this, 'ajaxGetTables']);
        add_action('wp_ajax_sray_wpc_get_columns', [$this, 'ajaxGetColumns']);
        add_action('wp_ajax_sray_wpc_validate_regex', [$this, 'ajaxValidateRegex']);
        add_action('wp_ajax_sray_wpc_save_template', [$this, 'ajaxSaveTemplate']);
        add_action('wp_ajax_sray_wpc_load_template', [$this, 'ajaxLoadTemplate']);
        add_action('wp_ajax_sray_wpc_get_history', [$this, 'ajaxGetHistory']);
        add_action('wp_ajax_sray_wpc_rollback_replace', [$this, 'ajaxRollbackReplace']);
        
        // CLI commands si WP-CLI está disponible
        if (defined('WP_CLI') && WP_CLI) {
            $this->registerCliCommands();
        }
    }
    
    /**
     * Registrar rutas de la API REST
     */
    protected function registerApiRoutes(): void {
        add_action('rest_api_init', function() {
            $namespace = 'sray-wp-cloner/v1';
            
            // Buscar en base de datos
            register_rest_route($namespace, '/search-replace/database', [
                'methods' => 'POST',
                'callback' => [$this, 'apiSearchDatabase'],
                'permission_callback' => [$this, 'checkApiPermission'],
                'args' => [
                    'search' => [
                        'required' => true,
                        'type' => 'string',
                    ],
                    'replace' => [
                        'type' => 'string',
                        'default' => '',
                    ],
                    'tables' => [
                        'type' => 'array',
                        'default' => [],
                    ],
                    'dry_run' => [
                        'type' => 'boolean',
                        'default' => true,
                    ],
                ],
            ]);
            
            // Buscar en archivos
            register_rest_route($namespace, '/search-replace/files', [
                'methods' => 'POST',
                'callback' => [$this, 'apiSearchFiles'],
                'permission_callback' => [$this, 'checkApiPermission'],
                'args' => [
                    'search' => [
                        'required' => true,
                        'type' => 'string',
                    ],
                    'replace' => [
                        'type' => 'string',
                        'default' => '',
                    ],
                    'paths' => [
                        'type' => 'array',
                        'default' => [],
                    ],
                    'file_types' => [
                        'type' => 'array',
                        'default' => ['php', 'html', 'css', 'js'],
                    ],
                    'dry_run' => [
                        'type' => 'boolean',
                        'default' => true,
                    ],
                ],
            ]);
            
            // Obtener historial
            register_rest_route($namespace, '/search-replace/history', [
                'methods' => 'GET',
                'callback' => [$this, 'apiGetHistory'],
                'permission_callback' => [$this, 'checkApiPermission'],
                'args' => [
                    'limit' => [
                        'type' => 'integer',
                        'default' => 100,
                    ],
                ],
            ]);
            
            // Rollback
            register_rest_route($namespace, '/search-replace/rollback/(?P<id>\d+)', [
                'methods' => 'POST',
                'callback' => [$this, 'apiRollback'],
                'permission_callback' => [$this, 'checkApiPermission'],
                'args' => [
                    'id' => [
                        'validate_callback' => function($param) {
                            return is_numeric($param);
                        }
                    ],
                ],
            ]);
        });
    }
    
    /**
     * Agregar menú en el admin
     */
    public function addAdminMenu(): void {
        add_submenu_page(
            'sray-wp-cloner',
            __('Search & Replace', 'sray-wp-cloner'),
            __('Search & Replace', 'sray-wp-cloner'),
            'manage_options',
            'sray-wp-cloner-search-replace',
            [$this, 'renderAdminPage']
        );
    }
    
    /**
     * Renderizar página de administración
     */
    public function renderAdminPage(): void {
        $controller = $this->container->get('search_replace.controller');
        $controller->render();
    }
    
    /**
     * Encolar assets
     * 
     * @param string $hook
     */
    public function enqueueAssets(string $hook): void {
        if (strpos($hook, 'sray-wp-cloner-search-replace') === false) {
            return;
        }
        
        // CSS específico del módulo
        wp_enqueue_style(
            'sray-wpc-search-replace',
            SRAY_WPC_PLUGIN_URL . 'modules/SearchReplace/assets/search-replace.css',
            ['sray-wpc-admin'],
            SRAY_WPC_VERSION
        );
        
        // JavaScript específico del módulo
        wp_enqueue_script(
            'sray-wpc-search-replace',
            SRAY_WPC_PLUGIN_URL . 'modules/SearchReplace/assets/search-replace.js',
            ['jquery', 'sray-wpc-admin'],
            SRAY_WPC_VERSION,
            true
        );
        
        // CodeMirror para editor de regex
        wp_enqueue_script(
            'codemirror',
            'https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.js',
            [],
            '5.65.2',
            true
        );
        
        wp_enqueue_style(
            'codemirror',
            'https://cdnjs.cloudflare.com/ajax/libs/codemirror/5.65.2/codemirror.min.css',
            [],
            '5.65.2'
        );
        
        // Localización
        wp_localize_script('sray-wpc-search-replace', 'sraySearchReplace', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'apiUrl' => rest_url('sray-wp-cloner/v1'),
            'nonce' => wp_create_nonce('sray_wpc_search_replace'),
            'strings' => [
                'searching' => __('Searching...', 'sray-wp-cloner'),
                'replacing' => __('Replacing...', 'sray-wp-cloner'),
                'generating_preview' => __('Generating preview...', 'sray-wp-cloner'),
                'completed' => __('Operation completed', 'sray-wp-cloner'),
                'error' => __('An error occurred', 'sray-wp-cloner'),
                'confirm_replace' => __('Are you sure you want to execute this replacement?', 'sray-wp-cloner'),
                'confirm_rollback' => __('Are you sure you want to rollback this operation?', 'sray-wp-cloner'),
                'no_results' => __('No results found', 'sray-wp-cloner'),
                'invalid_regex' => __('Invalid regular expression', 'sray-wp-cloner'),
                'saved' => __('Template saved', 'sray-wp-cloner'),
            ],
            'tables' => $this->getTablesList(),
        ]);
    }
    
    /**
     * AJAX: Preview de búsqueda
     */
    public function ajaxSearchPreview(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $processor = $this->container->get('search_replace.processor');
            
            $search = sanitize_text_field($_POST['search'] ?? '');
            $replace = sanitize_text_field($_POST['replace'] ?? '');
            $mode = sanitize_text_field($_POST['mode'] ?? 'database');
            $useRegex = isset($_POST['use_regex']);
            $caseSensitive = isset($_POST['case_sensitive']);
            $exactMatch = isset($_POST['exact_match']);
            
            $options = [
                'use_regex' => $useRegex,
                'case_sensitive' => $caseSensitive,
                'exact_match' => $exactMatch,
                'limit' => 100, // Limitar preview a 100 resultados
            ];
            
            if ($mode === 'database') {
                $tables = $_POST['tables'] ?? [];
                $columns = $_POST['columns'] ?? [];
                
                $options['tables'] = array_map('sanitize_text_field', $tables);
                $options['columns'] = array_map('sanitize_text_field', $columns);
                
                $results = $processor->previewDatabase($search, $replace, $options);
            } else {
                $paths = $_POST['paths'] ?? [];
                $fileTypes = $_POST['file_types'] ?? [];
                
                $options['paths'] = array_map('sanitize_text_field', $paths);
                $options['file_types'] = array_map('sanitize_text_field', $fileTypes);
                
                $results = $processor->previewFiles($search, $replace, $options);
            }
            
            wp_send_json_success($results);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Ejecutar reemplazo
     */
    public function ajaxExecuteReplace(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        try {
            $processor = $this->container->get('search_replace.processor');
            
            $search = $_POST['search'] ?? '';
            $replace = $_POST['replace'] ?? '';
            $mode = sanitize_text_field($_POST['mode'] ?? 'database');
            $createBackup = isset($_POST['create_backup']);
            
            $options = [
                'use_regex' => isset($_POST['use_regex']),
                'case_sensitive' => isset($_POST['case_sensitive']),
                'exact_match' => isset($_POST['exact_match']),
                'create_backup' => $createBackup,
                'dry_run' => isset($_POST['dry_run']),
            ];
            
            if ($mode === 'database') {
                $tables = $_POST['tables'] ?? [];
                $columns = $_POST['columns'] ?? [];
                
                $options['tables'] = array_map('sanitize_text_field', $tables);
                $options['columns'] = array_map('sanitize_text_field', $columns);
                
                $results = $processor->replaceInDatabase($search, $replace, $options);
            } else {
                $paths = $_POST['paths'] ?? [];
                $fileTypes = $_POST['file_types'] ?? [];
                
                $options['paths'] = array_map('sanitize_text_field', $paths);
                $options['file_types'] = array_map('sanitize_text_field', $fileTypes);
                
                $results = $processor->replaceInFiles($search, $replace, $options);
            }
            
            // Guardar en historial
            if (!($options['dry_run'] ?? false)) {
                $historyManager = $this->container->get('search_replace.history_manager');
                $historyManager->saveOperation($search, $replace, $mode, $options, $results);
            }
            
            wp_send_json_success($results);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Obtener tablas
     */
    public function ajaxGetTables(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $tables = $this->getTablesList();
        wp_send_json_success($tables);
    }
    
    /**
     * AJAX: Obtener columnas de una tabla
     */
    public function ajaxGetColumns(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $table = sanitize_text_field($_POST['table'] ?? '');
        
        if (empty($table)) {
            wp_send_json_error(['message' => 'Table name is required']);
        }
        
        global $wpdb;
        $columns = $wpdb->get_col("SHOW COLUMNS FROM `{$table}`");
        
        wp_send_json_success($columns);
    }
    
    /**
     * AJAX: Validar expresión regular
     */
    public function ajaxValidateRegex(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $pattern = stripslashes($_POST['pattern'] ?? '');
        
        if (empty($pattern)) {
            wp_send_json_error(['message' => 'Pattern is required']);
        }
        
        $regexEngine = $this->container->get('search_replace.regex_engine');
        $validation = $regexEngine->validate($pattern);
        
        if ($validation['valid']) {
            wp_send_json_success($validation);
        } else {
            wp_send_json_error($validation);
        }
    }
    
    /**
     * AJAX: Guardar template
     */
    public function ajaxSaveTemplate(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $name = sanitize_text_field($_POST['name'] ?? '');
        $description = sanitize_textarea_field($_POST['description'] ?? '');
        $search = $_POST['search'] ?? '';
        $replace = $_POST['replace'] ?? '';
        $options = json_decode(stripslashes($_POST['options'] ?? '{}'), true);
        
        if (empty($name)) {
            wp_send_json_error(['message' => 'Template name is required']);
        }
        
        $templateManager = $this->container->get('search_replace.template_manager');
        $templateId = $templateManager->saveTemplate($name, $description, $search, $replace, $options);
        
        wp_send_json_success(['id' => $templateId]);
    }
    
    /**
     * AJAX: Cargar template
     */
    public function ajaxLoadTemplate(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $templateId = intval($_POST['template_id'] ?? 0);
        
        if (!$templateId) {
            wp_send_json_error(['message' => 'Template ID is required']);
        }
        
        $templateManager = $this->container->get('search_replace.template_manager');
        $template = $templateManager->getTemplate($templateId);
        
        if ($template) {
            wp_send_json_success($template);
        } else {
            wp_send_json_error(['message' => 'Template not found']);
        }
    }
    
    /**
     * AJAX: Obtener historial
     */
    public function ajaxGetHistory(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $limit = intval($_POST['limit'] ?? 50);
        $offset = intval($_POST['offset'] ?? 0);
        
        $historyManager = $this->container->get('search_replace.history_manager');
        $history = $historyManager->getHistory($limit, $offset);
        
        wp_send_json_success($history);
    }
    
    /**
     * AJAX: Rollback de reemplazo
     */
    public function ajaxRollbackReplace(): void {
        check_ajax_referer('sray_wpc_search_replace', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_die('Unauthorized', 403);
        }
        
        $historyId = intval($_POST['history_id'] ?? 0);
        
        if (!$historyId) {
            wp_send_json_error(['message' => 'History ID is required']);
        }
        
        try {
            $historyManager = $this->container->get('search_replace.history_manager');
            $result = $historyManager->rollback($historyId);
            
            wp_send_json_success($result);
            
        } catch (\Exception $e) {
            wp_send_json_error(['message' => $e->getMessage()]);
        }
    }
    
    /**
     * Crear tablas del módulo
     */
    private function createTables(): void {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        
        // Tabla de historial
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sray_wpc_search_replace_history (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            search_text text NOT NULL,
            replace_text text NOT NULL,
            mode varchar(20) NOT NULL,
            options longtext,
            results longtext,
            backup_data longtext,
            user_id bigint(20) unsigned NOT NULL,
            executed_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY mode (mode),
            KEY executed_at (executed_at)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        // Tabla de templates
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sray_wpc_search_replace_templates (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            description text,
            search_pattern text NOT NULL,
            replace_pattern text NOT NULL,
            options longtext,
            is_system tinyint(1) DEFAULT 0,
            created_at datetime NOT NULL,
            PRIMARY KEY (id),
            KEY name (name)
        ) $charset_collate;";
        
        dbDelta($sql);
    }
    
    /**
     * Crear directorios necesarios
     */
    private function createDirectories(): void {
        $dirs = [
            SRAY_WPC_PLUGIN_DIR . 'storage/search-replace-backups',
        ];
        
        foreach ($dirs as $dir) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
                file_put_contents($dir . '/.htaccess', 'Deny from all');
            }
        }
    }
    
    /**
     * Establecer capacidades
     */
    private function setupCapabilities(): void {
        $role = get_role('administrator');
        if ($role) {
            $role->add_cap('sray_wpc_search_replace');
        }
    }
    
    /**
     * Instalar templates por defecto
     */
    private function installDefaultTemplates(): void {
        $templateManager = $this->container->get('search_replace.template_manager');
        
        $defaultTemplates = [
            [
                'name' => 'HTTP to HTTPS',
                'description' => 'Convert all HTTP URLs to HTTPS',
                'search' => 'http://{{DOMAIN}}',
                'replace' => 'https://{{DOMAIN}}',
                'options' => ['exact_match' => false],
                'is_system' => true,
            ],
            [
                'name' => 'WWW to Non-WWW',
                'description' => 'Remove www from domain',
                'search' => 'www.{{DOMAIN}}',
                'replace' => '{{DOMAIN}}',
                'options' => ['exact_match' => false],
                'is_system' => true,
            ],
            [
                'name' => 'Non-WWW to WWW',
                'description' => 'Add www to domain',
                'search' => '://{{DOMAIN}}',
                'replace' => '://www.{{DOMAIN}}',
                'options' => ['exact_match' => false],
                'is_system' => true,
            ],
            [
                'name' => 'Change Domain',
                'description' => 'Replace old domain with new domain',
                'search' => '{{OLD_DOMAIN}}',
                'replace' => '{{NEW_DOMAIN}}',
                'options' => ['exact_match' => false],
                'is_system' => true,
            ],
            [
                'name' => 'Update Email Domain',
                'description' => 'Change email domain',
                'search' => '@{{OLD_DOMAIN}}',
                'replace' => '@{{NEW_DOMAIN}}',
                'options' => ['exact_match' => false],
                'is_system' => true,
            ],
            [
                'name' => 'Fix Broken Images',
                'description' => 'Update broken image paths',
                'search' => '/wp-content/uploads/{{OLD_PATH}}',
                'replace' => '/wp-content/uploads/{{NEW_PATH}}',
                'options' => ['exact_match' => false],
                'is_system' => true,
            ],
        ];
        
        foreach ($defaultTemplates as $template) {
            $templateManager->installSystemTemplate($template);
        }
    }
    
    /**
     * Limpiar trabajos pendientes
     */
    private function cleanupPendingJobs(): void {
        // Limpiar cualquier trabajo en proceso
        delete_transient('sray_wpc_search_replace_processing');
    }
    
    /**
     * Obtener lista de tablas
     * 
     * @return array
     */
    private function getTablesList(): array {
        global $wpdb;
        
        $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
        $tablesList = [];
        
        foreach ($tables as $table) {
            $tableName = $table[0];
            $rowCount = $wpdb->get_var("SELECT COUNT(*) FROM `{$tableName}`");
            
            $tablesList[] = [
                'name' => $tableName,
                'rows' => $rowCount,
                'is_wp' => strpos($tableName, $wpdb->prefix) === 0,
            ];
        }
        
        return $tablesList;
    }
    
    /**
     * Registrar comandos CLI
     */
    private function registerCliCommands(): void {
        \WP_CLI::add_command('sray-wpc search-replace', function($args, $assoc_args) {
            $processor = $this->container->get('search_replace.processor');
            
            list($search, $replace) = $args;
            
            $options = [
                'tables' => $assoc_args['tables'] ?? [],
                'dry_run' => isset($assoc_args['dry-run']),
                'use_regex' => isset($assoc_args['regex']),
                'case_sensitive' => isset($assoc_args['case-sensitive']),
            ];
            
            $results = $processor->replaceInDatabase($search, $replace, $options);
            
            \WP_CLI::success(sprintf(
                'Replaced %d occurrences in %d tables',
                $results['total_replacements'],
                $results['tables_affected']
            ));
        });
    }
    
    /**
     * Verificar permisos de API
     * 
     * @param \WP_REST_Request $request
     * @return bool
     */
    public function checkApiPermission(\WP_REST_Request $request): bool {
        return current_user_can('manage_options');
    }
    
    /**
     * API: Buscar en base de datos
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiSearchDatabase(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $processor = $this->container->get('search_replace.processor');
            
            $search = $request->get_param('search');
            $replace = $request->get_param('replace');
            $tables = $request->get_param('tables');
            $dryRun = $request->get_param('dry_run');
            
            $options = [
                'tables' => $tables,
                'dry_run' => $dryRun,
            ];
            
            $results = $processor->replaceInDatabase($search, $replace, $options);
            
            return new \WP_REST_Response($results, 200);
            
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }
    
    /**
     * API: Buscar en archivos
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiSearchFiles(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $processor = $this->container->get('search_replace.processor');
            
            $search = $request->get_param('search');
            $replace = $request->get_param('replace');
            $paths = $request->get_param('paths');
            $fileTypes = $request->get_param('file_types');
            $dryRun = $request->get_param('dry_run');
            
            $options = [
                'paths' => $paths,
                'file_types' => $fileTypes,
                'dry_run' => $dryRun,
            ];
            
            $results = $processor->replaceInFiles($search, $replace, $options);
            
            return new \WP_REST_Response($results, 200);
            
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }
    
    /**
     * API: Obtener historial
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiGetHistory(\WP_REST_Request $request): \WP_REST_Response {
        $limit = $request->get_param('limit');
        
        $historyManager = $this->container->get('search_replace.history_manager');
        $history = $historyManager->getHistory($limit);
        
        return new \WP_REST_Response($history, 200);
    }
    
    /**
     * API: Rollback
     * 
     * @param \WP_REST_Request $request
     * @return \WP_REST_Response
     */
    public function apiRollback(\WP_REST_Request $request): \WP_REST_Response {
        try {
            $id = $request->get_param('id');
            
            $historyManager = $this->container->get('search_replace.history_manager');
            $result = $historyManager->rollback($id);
            
            return new \WP_REST_Response($result, 200);
            
        } catch (\Exception $e) {
            return new \WP_REST_Response(['error' => $e->getMessage()], 400);
        }
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    protected function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = 'SearchReplace';
            $logger->log($level, $message, $context);
        }
    }
}
