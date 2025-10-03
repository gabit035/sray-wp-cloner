<?php

namespace SrayWpCloner\Modules\SearchReplace\Controllers;

use SrayWpCloner\Core\Container;

/**
 * Controlador de Search & Replace
 * 
 * Maneja la interfaz y lógica de presentación del módulo
 * de búsqueda y reemplazo.
 */
class SearchReplaceController {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var array Tabs disponibles
     */
    private $tabs = [
        'search' => 'Search & Replace',
        'templates' => 'Templates',
        'history' => 'History',
        'settings' => 'Settings',
    ];
    
    /**
     * @var string Helper para truncar texto (usado en vistas)
     */
    public $truncate;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Renderizar página principal
     */
    public function render(): void {
        // Verificar permisos
        if (!current_user_can('manage_options')) {
            wp_die(__('You do not have sufficient permissions to access this page.', 'sray-wp-cloner'));
        }
        
        // Obtener tab activa
        $activeTab = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : 'search';
        
        if (!array_key_exists($activeTab, $this->tabs)) {
            $activeTab = 'search';
        }
        
        // Preparar datos para la vista
        $viewData = [
            'tabs' => $this->tabs,
            'activeTab' => $activeTab,
            'nonce' => wp_create_nonce('sray_wpc_search_replace'),
        ];
        
        // Agregar datos específicos según la tab
        switch ($activeTab) {
            case 'search':
                $viewData = array_merge($viewData, $this->getSearchData());
                break;
                
            case 'templates':
                $viewData = array_merge($viewData, $this->getTemplatesData());
                break;
                
            case 'history':
                $viewData = array_merge($viewData, $this->getHistoryData());
                break;
                
            case 'settings':
                $viewData = array_merge($viewData, $this->getSettingsData());
                break;
        }
        
        // Cargar vista
        $this->loadView('main', $viewData);
    }
    
    /**
     * Obtener datos para la tab de búsqueda
     * 
     * @return array
     */
    private function getSearchData(): array {
        global $wpdb;
        
        $data = [
            'tables' => [],
            'file_types' => $this->getFileTypes(),
            'search_paths' => $this->getSearchPaths(),
            'recent_searches' => $this->getRecentSearches(),
        ];
        
        // Obtener lista de tablas
        $tables = $wpdb->get_results("SHOW TABLES", ARRAY_N);
        foreach ($tables as $table) {
            $tableName = $table[0];
            $rowCount = $wpdb->get_var("SELECT COUNT(*) FROM `{$tableName}`");
            
            $data['tables'][] = [
                'name' => $tableName,
                'display_name' => $this->getTableDisplayName($tableName),
                'rows' => number_format($rowCount),
                'size' => $this->getTableSize($tableName),
                'is_wp' => strpos($tableName, $wpdb->prefix) === 0,
                'is_core' => $this->isCoreTable($tableName),
            ];
        }
        
        // Ordenar tablas: WordPress core primero, luego por nombre
        usort($data['tables'], function($a, $b) {
            if ($a['is_core'] && !$b['is_core']) return -1;
            if (!$a['is_core'] && $b['is_core']) return 1;
            if ($a['is_wp'] && !$b['is_wp']) return -1;
            if (!$a['is_wp'] && $b['is_wp']) return 1;
            return strcmp($a['name'], $b['name']);
        });
        
        return $data;
    }
    
    /**
     * Obtener datos para la tab de templates
     * 
     * @return array
     */
    private function getTemplatesData(): array {
        $templateManager = $this->container->get('search_replace.template_manager');
        
        $data = [
            'templates' => $templateManager->getAllTemplates(),
            'categories' => $templateManager->getCategories(),
            'variables' => $templateManager->getAvailableVariables(),
            'suggested' => $templateManager->getSuggestedTemplates(),
        ];
        
        return $data;
    }
    
    /**
     * Obtener datos para la tab de historial
     * 
     * @return array
     */
    private function getHistoryData(): array {
        $historyManager = $this->container->get('search_replace.history_manager');
        
        // Paginación
        $page = isset($_GET['paged']) ? max(1, intval($_GET['paged'])) : 1;
        $perPage = 20;
        $offset = ($page - 1) * $perPage;
        
        // Filtros
        $filters = [];
        if (!empty($_GET['mode'])) {
            $filters['mode'] = sanitize_text_field($_GET['mode']);
        }
        if (!empty($_GET['user_id'])) {
            $filters['user_id'] = intval($_GET['user_id']);
        }
        if (!empty($_GET['date_from'])) {
            $filters['date_from'] = sanitize_text_field($_GET['date_from']);
        }
        if (!empty($_GET['date_to'])) {
            $filters['date_to'] = sanitize_text_field($_GET['date_to']);
        }
        
        $history = $historyManager->getHistory($perPage, $offset, $filters);
        $stats = $historyManager->getStatistics();
        
        $data = [
            'history' => $history['items'],
            'total' => $history['total'],
            'pages' => $history['pages'],
            'current_page' => $page,
            'per_page' => $perPage,
            'statistics' => $stats,
            'filters' => $filters,
        ];
        
        return $data;
    }
    
    /**
     * Obtener datos para la tab de configuración
     * 
     * @return array
     */
    private function getSettingsData(): array {
        $data = [
            'settings' => $this->getSettings(),
            'file_types' => $this->getAllFileTypes(),
            'exclude_patterns' => $this->getExcludePatterns(),
            'performance_info' => $this->getPerformanceInfo(),
        ];
        
        return $data;
    }
    
    /**
     * Obtener configuración
     * 
     * @return array
     */
    private function getSettings(): array {
        $defaults = [
            'create_backup' => true,
            'auto_serialize' => true,
            'max_file_size' => 50, // MB
            'batch_size' => 1000,
            'timeout_limit' => 300, // segundos
            'history_retention' => 30, // días
            'enable_regex' => true,
            'enable_file_search' => true,
            'show_advanced_options' => false,
            'confirm_before_replace' => true,
            'email_notifications' => false,
            'notification_email' => get_option('admin_email'),
        ];
        
        $settings = get_option('sray_wpc_search_replace_settings', []);
        
        return array_merge($defaults, $settings);
    }
    
    /**
     * Guardar configuración
     * 
     * @param array $settings
     * @return bool
     */
    public function saveSettings(array $settings): bool {
        // Sanitizar configuración
        $sanitized = [
            'create_backup' => !empty($settings['create_backup']),
            'auto_serialize' => !empty($settings['auto_serialize']),
            'max_file_size' => intval($settings['max_file_size'] ?? 50),
            'batch_size' => intval($settings['batch_size'] ?? 1000),
            'timeout_limit' => intval($settings['timeout_limit'] ?? 300),
            'history_retention' => intval($settings['history_retention'] ?? 30),
            'enable_regex' => !empty($settings['enable_regex']),
            'enable_file_search' => !empty($settings['enable_file_search']),
            'show_advanced_options' => !empty($settings['show_advanced_options']),
            'confirm_before_replace' => !empty($settings['confirm_before_replace']),
            'email_notifications' => !empty($settings['email_notifications']),
            'notification_email' => sanitize_email($settings['notification_email'] ?? ''),
        ];
        
        return update_option('sray_wpc_search_replace_settings', $sanitized);
    }
    
    /**
     * Obtener tipos de archivo
     * 
     * @return array
     */
    private function getFileTypes(): array {
        return [
            'Code' => [
                'php' => 'PHP Files',
                'js' => 'JavaScript',
                'css' => 'CSS Stylesheets',
                'html' => 'HTML Files',
                'htm' => 'HTM Files',
                'json' => 'JSON Files',
                'xml' => 'XML Files',
            ],
            'Content' => [
                'txt' => 'Text Files',
                'md' => 'Markdown',
                'csv' => 'CSV Files',
                'sql' => 'SQL Files',
            ],
            'Configuration' => [
                'htaccess' => '.htaccess',
                'ini' => 'INI Files',
                'conf' => 'Config Files',
                'yml' => 'YAML Files',
                'yaml' => 'YAML Files',
                'env' => 'Environment Files',
            ],
        ];
    }
    
    /**
     * Obtener todos los tipos de archivo
     * 
     * @return array
     */
    private function getAllFileTypes(): array {
        $types = [];
        foreach ($this->getFileTypes() as $group => $groupTypes) {
            $types = array_merge($types, array_keys($groupTypes));
        }
        return array_unique($types);
    }
    
    /**
     * Obtener rutas de búsqueda
     * 
     * @return array
     */
    private function getSearchPaths(): array {
        return [
            'WordPress Core' => [
                ABSPATH => 'Root Directory',
                ABSPATH . 'wp-admin' => 'Admin Directory',
                ABSPATH . 'wp-includes' => 'Includes Directory',
            ],
            'Content' => [
                WP_CONTENT_DIR => 'Content Directory',
                WP_CONTENT_DIR . '/themes' => 'Themes',
                WP_CONTENT_DIR . '/plugins' => 'Plugins',
                WP_CONTENT_DIR . '/uploads' => 'Uploads',
                WP_CONTENT_DIR . '/mu-plugins' => 'Must-Use Plugins',
            ],
            'Current Theme' => [
                get_template_directory() => 'Parent Theme',
                get_stylesheet_directory() => 'Child Theme',
            ],
        ];
    }
    
    /**
     * Obtener búsquedas recientes
     * 
     * @return array
     */
    private function getRecentSearches(): array {
        $searches = get_user_meta(get_current_user_id(), 'sray_wpc_recent_searches', true);
        
        if (!is_array($searches)) {
            return [];
        }
        
        // Limitar a las últimas 10
        return array_slice($searches, 0, 10);
    }
    
    /**
     * Guardar búsqueda reciente
     * 
     * @param string $search
     * @param string $replace
     */
    public function saveRecentSearch(string $search, string $replace): void {
        $searches = $this->getRecentSearches();
        
        // Agregar nueva búsqueda al inicio
        array_unshift($searches, [
            'search' => $search,
            'replace' => $replace,
            'date' => current_time('mysql'),
        ]);
        
        // Eliminar duplicados
        $searches = array_unique($searches, SORT_REGULAR);
        
        // Limitar a 10
        $searches = array_slice($searches, 0, 10);
        
        update_user_meta(get_current_user_id(), 'sray_wpc_recent_searches', $searches);
    }
    
    /**
     * Obtener patrones de exclusión
     * 
     * @return array
     */
    private function getExcludePatterns(): array {
        $patterns = get_option('sray_wpc_exclude_patterns', []);
        
        if (empty($patterns)) {
            $patterns = [
                '*.log',
                '*.tmp',
                '*.bak',
                '.git/*',
                '.svn/*',
                'node_modules/*',
                'vendor/*',
                'cache/*',
                'backups/*',
            ];
        }
        
        return $patterns;
    }
    
    /**
     * Obtener información de rendimiento
     * 
     * @return array
     */
    private function getPerformanceInfo(): array {
        return [
            'memory_limit' => ini_get('memory_limit'),
            'max_execution_time' => ini_get('max_execution_time'),
            'upload_max_filesize' => ini_get('upload_max_filesize'),
            'post_max_size' => ini_get('post_max_size'),
            'mysql_version' => $this->getMySQLVersion(),
            'php_version' => PHP_VERSION,
            'wp_version' => get_bloginfo('version'),
        ];
    }
    
    /**
     * Obtener versión de MySQL
     * 
     * @return string
     */
    private function getMySQLVersion(): string {
        global $wpdb;
        return $wpdb->db_version();
    }
    
    /**
     * Obtener nombre de tabla para mostrar
     * 
     * @param string $tableName
     * @return string
     */
    private function getTableDisplayName(string $tableName): string {
        global $wpdb;
        
        // Remover prefijo de WordPress
        if (strpos($tableName, $wpdb->prefix) === 0) {
            $name = substr($tableName, strlen($wpdb->prefix));
            
            // Nombres especiales para tablas core
            $coreNames = [
                'posts' => 'Posts',
                'postmeta' => 'Post Meta',
                'users' => 'Users',
                'usermeta' => 'User Meta',
                'options' => 'Options',
                'comments' => 'Comments',
                'commentmeta' => 'Comment Meta',
                'terms' => 'Terms',
                'termmeta' => 'Term Meta',
                'term_taxonomy' => 'Term Taxonomy',
                'term_relationships' => 'Term Relationships',
                'links' => 'Links',
            ];
            
            if (isset($coreNames[$name])) {
                return $coreNames[$name] . ' (' . $tableName . ')';
            }
            
            return ucwords(str_replace('_', ' ', $name)) . ' (' . $tableName . ')';
        }
        
        return $tableName;
    }
    
    /**
     * Verificar si es tabla core
     * 
     * @param string $tableName
     * @return bool
     */
    private function isCoreTable(string $tableName): bool {
        global $wpdb;
        
        $coreTables = [
            $wpdb->posts,
            $wpdb->postmeta,
            $wpdb->users,
            $wpdb->usermeta,
            $wpdb->options,
            $wpdb->comments,
            $wpdb->commentmeta,
            $wpdb->terms,
            $wpdb->termmeta,
            $wpdb->term_taxonomy,
            $wpdb->term_relationships,
            $wpdb->links,
        ];
        
        return in_array($tableName, $coreTables);
    }
    
    /**
     * Obtener tamaño de tabla
     * 
     * @param string $tableName
     * @return string
     */
    private function getTableSize(string $tableName): string {
        global $wpdb;
        
        $result = $wpdb->get_row("
            SELECT 
                ROUND(((data_length + index_length) / 1024 / 1024), 2) AS size
            FROM information_schema.TABLES 
            WHERE table_schema = DATABASE()
            AND table_name = '{$tableName}'
        ");
        
        if ($result && $result->size) {
            return $result->size . ' MB';
        }
        
        return '0 MB';
    }
    
    /**
     * Cargar vista
     * 
     * @param string $view
     * @param array $data
     */
    private function loadView(string $view, array $data = []): void {
        // Extraer variables para la vista
        extract($data);
        
        // Cargar archivo de vista
        $viewFile = SRAY_WPC_PLUGIN_DIR . 'modules/SearchReplace/Views/' . $view . '.php';
        
        if (file_exists($viewFile)) {
            include $viewFile;
        } else {
            echo '<div class="error"><p>View file not found: ' . esc_html($view) . '</p></div>';
        }
    }
    
    /**
     * Procesar formulario de búsqueda
     * 
     * @param array $data
     * @return array
     */
    public function processSearchForm(array $data): array {
        $processor = $this->container->get('search_replace.processor');
        
        // Sanitizar datos
        $search = $data['search'] ?? '';
        $replace = $data['replace'] ?? '';
        $mode = sanitize_text_field($data['mode'] ?? 'database');
        
        $options = [
            'use_regex' => !empty($data['use_regex']),
            'case_sensitive' => !empty($data['case_sensitive']),
            'exact_match' => !empty($data['exact_match']),
            'create_backup' => !empty($data['create_backup']),
            'dry_run' => !empty($data['dry_run']),
        ];
        
        // Guardar búsqueda reciente
        if (!empty($search)) {
            $this->saveRecentSearch($search, $replace);
        }
        
        // Ejecutar búsqueda o reemplazo
        if ($mode === 'database') {
            $options['tables'] = array_map('sanitize_text_field', $data['tables'] ?? []);
            $options['columns'] = array_map('sanitize_text_field', $data['columns'] ?? []);
            
            if ($options['dry_run']) {
                return $processor->previewDatabase($search, $replace, $options);
            } else {
                return $processor->replaceInDatabase($search, $replace, $options);
            }
        } else {
            $options['paths'] = array_map('sanitize_text_field', $data['paths'] ?? []);
            $options['file_types'] = array_map('sanitize_text_field', $data['file_types'] ?? []);
            
            if ($options['dry_run']) {
                return $processor->previewFiles($search, $replace, $options);
            } else {
                return $processor->replaceInFiles($search, $replace, $options);
            }
        }
    }
    
    /**
     * Exportar historial
     * 
     * @param array $filters
     */
    public function exportHistory(array $filters = []): void {
        $historyManager = $this->container->get('search_replace.history_manager');
        
        $export = $historyManager->exportHistory($filters);
        
        // Generar CSV
        $filename = 'search-replace-history-' . date('Y-m-d') . '.csv';
        
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        
        $output = fopen('php://output', 'w');
        
        // Cabeceras
        fputcsv($output, [
            'ID',
            'Date',
            'Search',
            'Replace',
            'Mode',
            'Replacements',
            'User',
            'Status',
        ]);
        
        // Datos
        foreach ($export['items'] as $item) {
            fputcsv($output, [
                $item['id'],
                $item['executed_at'],
                $item['search_text'],
                $item['replace_text'],
                $item['mode'],
                $item['summary']['replacements'],
                $item['user_name'],
                $item['status'],
            ]);
        }
        
        fclose($output);
        exit;
    }
}
