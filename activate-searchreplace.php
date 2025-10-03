<?php
/**
 * Script de activación del módulo Search & Replace
 * 
 * Ejecutar este script para activar y probar el módulo
 * URL: http://tu-sitio.test/wp-content/plugins/sray-wp-cloner/activate-searchreplace.php
 */

// Cargar WordPress
require_once dirname(__FILE__) . '/../../../../../wp-load.php';

// Verificar permisos
if (!current_user_can('manage_options')) {
    wp_die('No tienes permisos para ejecutar este script.');
}

// Incluir archivos necesarios
require_once dirname(__FILE__) . '/sray-wp-cloner.php';
require_once dirname(__FILE__) . '/autoload-manual.php';

// Inicializar plugin
$plugin = new \SrayWpCloner\Core\Plugin();

// Obtener container
$container = $plugin->getContainer();

// Obtener Module Manager
$moduleManager = $container->get('module_manager');

// Activar módulo Search & Replace
try {
    $moduleManager->loadModule('SearchReplace');
    $module = $moduleManager->getModule('search_replace');
    
    if ($module) {
        // Activar el módulo
        $module->activate();
        
        echo '<h1>✅ Módulo Search & Replace Activado</h1>';
        echo '<p>El módulo ha sido activado exitosamente.</p>';
        
        // Crear tablas si no existen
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
            status varchar(20) DEFAULT 'completed',
            reversible tinyint(1) DEFAULT 0,
            updated_at datetime,
            PRIMARY KEY (id),
            KEY mode (mode),
            KEY executed_at (executed_at),
            KEY status (status),
            KEY user_id (user_id)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($sql);
        
        echo '<p>✅ Tabla de historial creada/verificada</p>';
        
        // Tabla de templates
        $sql = "CREATE TABLE IF NOT EXISTS {$wpdb->prefix}sray_wpc_search_replace_templates (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            name varchar(100) NOT NULL,
            description text,
            search_pattern text NOT NULL,
            replace_pattern text NOT NULL,
            options longtext,
            category varchar(50) DEFAULT 'custom',
            is_system tinyint(1) DEFAULT 0,
            created_at datetime NOT NULL,
            updated_at datetime,
            PRIMARY KEY (id),
            KEY name (name),
            KEY category (category)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        echo '<p>✅ Tabla de templates creada/verificada</p>';
        
        // Instalar templates por defecto si no existen
        $templates_count = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sray_wpc_search_replace_templates WHERE is_system = 1");
        
        if ($templates_count == 0) {
            $defaultTemplates = [
                [
                    'name' => 'HTTP to HTTPS',
                    'description' => 'Convert all HTTP URLs to HTTPS',
                    'search_pattern' => 'http://{{DOMAIN}}',
                    'replace_pattern' => 'https://{{DOMAIN}}',
                    'options' => json_encode(['exact_match' => false]),
                    'category' => 'domain',
                    'is_system' => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
                [
                    'name' => 'WWW to Non-WWW',
                    'description' => 'Remove www from domain',
                    'search_pattern' => 'www.{{DOMAIN}}',
                    'replace_pattern' => '{{DOMAIN}}',
                    'options' => json_encode(['exact_match' => false]),
                    'category' => 'domain',
                    'is_system' => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
                [
                    'name' => 'Non-WWW to WWW',
                    'description' => 'Add www to domain',
                    'search_pattern' => '://{{DOMAIN}}',
                    'replace_pattern' => '://www.{{DOMAIN}}',
                    'options' => json_encode(['exact_match' => false]),
                    'category' => 'domain',
                    'is_system' => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
                [
                    'name' => 'Change Domain',
                    'description' => 'Replace old domain with new domain',
                    'search_pattern' => '{{OLD_DOMAIN}}',
                    'replace_pattern' => '{{NEW_DOMAIN}}',
                    'options' => json_encode(['exact_match' => false]),
                    'category' => 'domain',
                    'is_system' => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
                [
                    'name' => 'Update Email Domain',
                    'description' => 'Change email domain',
                    'search_pattern' => '@{{OLD_DOMAIN}}',
                    'replace_pattern' => '@{{NEW_DOMAIN}}',
                    'options' => json_encode(['exact_match' => false]),
                    'category' => 'email',
                    'is_system' => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
                [
                    'name' => 'Fix Broken Images',
                    'description' => 'Update broken image paths',
                    'search_pattern' => '/wp-content/uploads/{{OLD_PATH}}',
                    'replace_pattern' => '/wp-content/uploads/{{NEW_PATH}}',
                    'options' => json_encode(['exact_match' => false]),
                    'category' => 'path',
                    'is_system' => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
                [
                    'name' => 'Update Plugin Path',
                    'description' => 'Update plugin directory paths',
                    'search_pattern' => '/wp-content/plugins/{{OLD_PLUGIN}}',
                    'replace_pattern' => '/wp-content/plugins/{{NEW_PLUGIN}}',
                    'options' => json_encode(['exact_match' => false]),
                    'category' => 'path',
                    'is_system' => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
                [
                    'name' => 'Update Theme Path',
                    'description' => 'Update theme directory paths',
                    'search_pattern' => '/wp-content/themes/{{OLD_THEME}}',
                    'replace_pattern' => '/wp-content/themes/{{NEW_THEME}}',
                    'options' => json_encode(['exact_match' => false]),
                    'category' => 'path',
                    'is_system' => 1,
                    'created_at' => current_time('mysql'),
                    'updated_at' => current_time('mysql'),
                ],
            ];
            
            foreach ($defaultTemplates as $template) {
                $wpdb->insert($wpdb->prefix . 'sray_wpc_search_replace_templates', $template);
            }
            
            echo '<p>✅ Templates por defecto instalados</p>';
        }
        
        // Crear directorios necesarios
        $dirs = [
            WP_CONTENT_DIR . '/uploads/sray-wpc/search-replace-backups',
        ];
        
        foreach ($dirs as $dir) {
            if (!file_exists($dir)) {
                wp_mkdir_p($dir);
                file_put_contents($dir . '/.htaccess', 'Deny from all');
                echo '<p>✅ Directorio creado: ' . basename($dir) . '</p>';
            }
        }
        
        // Información del módulo
        $info = $module->getInfo();
        
        echo '<h2>📋 Información del Módulo</h2>';
        echo '<ul>';
        echo '<li><strong>Nombre:</strong> ' . $info['name'] . '</li>';
        echo '<li><strong>Descripción:</strong> ' . $info['description'] . '</li>';
        echo '<li><strong>Versión:</strong> ' . $info['version'] . '</li>';
        echo '</ul>';
        
        echo '<h2>🚀 Características Disponibles</h2>';
        echo '<ul>';
        foreach ($info['features'] as $key => $feature) {
            echo '<li>✅ ' . $feature . '</li>';
        }
        echo '</ul>';
        
        // Verificar servicios
        echo '<h2>🔧 Servicios Registrados</h2>';
        $services = [
            'search_replace.database_engine' => 'Database Search Engine',
            'search_replace.file_engine' => 'File Search Engine',
            'search_replace.serialized_handler' => 'Serialized Data Handler',
            'search_replace.regex_engine' => 'Regular Expression Engine',
            'search_replace.preview_generator' => 'Preview Generator',
            'search_replace.template_manager' => 'Template Manager',
            'search_replace.history_manager' => 'History Manager',
            'search_replace.processor' => 'Main Processor',
            'search_replace.controller' => 'Controller',
        ];
        
        echo '<ul>';
        foreach ($services as $key => $name) {
            if ($container->has($key)) {
                echo '<li>✅ ' . $name . '</li>';
            } else {
                echo '<li>❌ ' . $name . ' (No registrado)</li>';
            }
        }
        echo '</ul>';
        
        // Enlaces útiles
        echo '<h2>🔗 Enlaces</h2>';
        echo '<ul>';
        echo '<li><a href="' . admin_url('admin.php?page=sray-wp-cloner-search-replace') . '">Ir al módulo Search & Replace</a></li>';
        echo '<li><a href="' . admin_url('admin.php?page=sray-wp-cloner') . '">Ir al Dashboard Principal</a></li>';
        echo '</ul>';
        
        // Test rápido
        echo '<h2>🧪 Test Rápido</h2>';
        
        // Test SerializedDataHandler
        if ($container->has('search_replace.serialized_handler')) {
            $serializedHandler = $container->get('search_replace.serialized_handler');
            
            $testData = serialize(['url' => 'http://old-domain.com', 'path' => '/old/path']);
            $result = $serializedHandler->searchReplace('old-domain.com', 'new-domain.com', $testData);
            $resultUnserialized = unserialize($result);
            
            if ($resultUnserialized['url'] === 'http://new-domain.com') {
                echo '<p>✅ SerializedDataHandler funcionando correctamente</p>';
            } else {
                echo '<p>❌ Error en SerializedDataHandler</p>';
            }
        }
        
        // Test RegexEngine
        if ($container->has('search_replace.regex_engine')) {
            $regexEngine = $container->get('search_replace.regex_engine');
            
            $validation = $regexEngine->validate('/test/i');
            if ($validation['valid']) {
                echo '<p>✅ RegexEngine funcionando correctamente</p>';
            } else {
                echo '<p>❌ Error en RegexEngine</p>';
            }
        }
        
        echo '<hr>';
        echo '<p><strong>✅ Módulo Search & Replace activado y listo para usar!</strong></p>';
        
    } else {
        echo '<h1>❌ Error</h1>';
        echo '<p>No se pudo cargar el módulo Search & Replace.</p>';
    }
    
} catch (Exception $e) {
    echo '<h1>❌ Error</h1>';
    echo '<p>' . esc_html($e->getMessage()) . '</p>';
    echo '<pre>' . esc_html($e->getTraceAsString()) . '</pre>';
}

// Información adicional
echo '<hr>';
echo '<h2>📊 Estado del Sistema</h2>';
echo '<ul>';
echo '<li>PHP Version: ' . PHP_VERSION . '</li>';
echo '<li>WordPress Version: ' . get_bloginfo('version') . '</li>';
echo '<li>Plugin Path: ' . SRAY_WPC_PLUGIN_DIR . '</li>';
echo '<li>Plugin URL: ' . SRAY_WPC_PLUGIN_URL . '</li>';
echo '</ul>';
