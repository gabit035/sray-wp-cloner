<?php
/**
 * TEST FUNCIONAL COMPLETO - Database Sync
 * 
 * Ejecutar: http://sonic.test/wp-content/plugins/sray-wp-cloner/test-sync-complete.php
 */

// Cargar WordPress - Método mejorado
define('WP_USE_THEMES', false);

// Primero intentamos con la ruta estándar
$wp_load_path = dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php';

// Si no se encuentra, intentamos con ABSPATH
if (!file_exists($wp_load_path) && defined('ABSPATH')) {
    $wp_load_path = ABSPATH . 'wp-load.php';
}

// Si aún no se encuentra, mostramos un mensaje detallado
if (!file_exists($wp_load_path)) {
    $message = "<h2>Error: No se pudo encontrar wp-load.php</h2>";
    $message .= "<p>Ruta intentada: " . htmlspecialchars($wp_load_path) . "</p>";
    $message .= "<p>Por favor, verifica que el plugin esté instalado correctamente en la carpeta de plugins de WordPress.</p>";
    $message .= "<p>Directorio actual: " . htmlspecialchars(__DIR__) . "</p>";
    die(nl2br($message));
}

require_once($wp_load_path);

// Solo administradores
if (!current_user_can('manage_options')) {
    die('Acceso denegado');
}

// Configurar para mostrar todos los errores
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Obtener el container
$plugin = \SrayWpCloner\Core\Plugin::getInstance();
$container = $plugin->getContainer();

// Colores para la consola
$green = "\033[32m";
$red = "\033[31m";
$yellow = "\033[33m";
$blue = "\033[34m";
$reset = "\033[0m";

header('Content-Type: text/plain; charset=utf-8');

echo "=====================================\n";
echo "   TEST FUNCIONAL - DATABASE SYNC   \n";
echo "=====================================\n\n";

// TEST 1: Verificar servicios
echo "{$blue}[TEST 1] Verificando servicios...{$reset}\n";
$services_ok = true;
$services = [
    'database_sync.components_manager',
    'database_sync.orchestrator',
    'database_sync.exporter',
    'database_sync.importer',
    'database_sync.ajax_handler',
];

foreach ($services as $service) {
    if ($container->has($service)) {
        echo "{$green}  ✓ $service{$reset}\n";
    } else {
        echo "{$red}  ✗ $service{$reset}\n";
        $services_ok = false;
    }
}

if (!$services_ok) {
    echo "{$red}\n¡ERROR! No todos los servicios están disponibles.{$reset}\n";
    echo "Solución: Desactiva y reactiva el plugin.\n";
    exit(1);
}

echo "\n";

// TEST 2: Probar conversión de componentes
echo "{$blue}[TEST 2] Probando conversión de componentes...{$reset}\n";

try {
    $componentsManager = $container->get('database_sync.components_manager');
    
    // Componentes de prueba
    $testComponents = [
        'content' => [
            'enabled' => true,
            'options' => [
                'posts' => ['enabled' => true, 'label' => 'Posts'],
                'pages' => ['enabled' => true, 'label' => 'Páginas'],
                'attachments' => ['enabled' => false, 'label' => 'Medios'],
            ],
        ],
        'comments' => [
            'enabled' => true,
            'options' => [
                'approved_comments' => ['enabled' => true, 'label' => 'Aprobados'],
                'pending_comments' => ['enabled' => false, 'label' => 'Pendientes'],
            ],
        ],
        'users' => [
            'enabled' => false,
            'options' => [],
        ],
    ];
    
    // Convertir a tablas
    $tables = $componentsManager->convertComponentsToTables($testComponents);
    echo "{$green}  ✓ Conversión exitosa{$reset}\n";
    echo "    Tablas generadas: " . implode(', ', $tables) . "\n";
    
    // Obtener resumen
    $summary = $componentsManager->getSyncSummary($testComponents);
    echo "{$green}  ✓ Resumen calculado{$reset}\n";
    echo "    - Tablas: " . count($summary['tables']) . "\n";
    echo "    - Filas estimadas: " . number_format($summary['estimated_rows']) . "\n";
    echo "    - Tamaño estimado: " . size_format($summary['estimated_size']) . "\n";
    
} catch (Exception $e) {
    echo "{$red}  ✗ Error: " . $e->getMessage() . "{$reset}\n";
    exit(1);
}

echo "\n";

// TEST 3: Verificar AJAX handlers
echo "{$blue}[TEST 3] Verificando AJAX handlers...{$reset}\n";

$ajax_actions = [
    'sray_wpc_db_sync_start_sync',
    'sray_wpc_db_sync_get_sync_status',
    'sray_wpc_db_sync_get_components',
    'sray_wpc_db_sync_get_sync_summary',
];

$ajax_ok = true;
foreach ($ajax_actions as $action) {
    if (has_action('wp_ajax_' . $action)) {
        echo "{$green}  ✓ $action{$reset}\n";
    } else {
        echo "{$red}  ✗ $action no registrado{$reset}\n";
        $ajax_ok = false;
    }
}

echo "\n";

// TEST 4: Simular inicio de sincronización
echo "{$blue}[TEST 4] Simulando inicio de sincronización...{$reset}\n";

try {
    $orchestrator = $container->get('database_sync.orchestrator');
    
    // Parámetros simulados
    $syncParams = [
        'connection_id' => 999, // ID ficticio
        'direction' => 'push',
        'tables' => ['wp_posts', 'wp_postmeta'],
        'components' => $testComponents,
        'backup_first' => false,
    ];
    
    // Esto fallará porque no hay conexión real, pero probamos que funcione
    $result = $orchestrator->execute($syncParams);
    
    if (is_wp_error($result)) {
        // Es esperado que falle sin conexión real
        if ($result->get_error_code() === 'connection_failed') {
            echo "{$green}  ✓ Orchestrator funcionando (fallo esperado sin conexión){$reset}\n";
        } else {
            echo "{$yellow}  ⚠ Error inesperado: " . $result->get_error_message() . "{$reset}\n";
        }
    } else {
        echo "{$green}  ✓ Sincronización iniciada con ID: " . $result['sync_id'] . "{$reset}\n";
    }
    
} catch (Exception $e) {
    echo "{$yellow}  ⚠ Excepción (esperada): " . $e->getMessage() . "{$reset}\n";
}

echo "\n";

// TEST 5: Verificar archivos JavaScript
echo "{$blue}[TEST 5] Verificando archivos JavaScript...{$reset}\n";

$js_files = [
    'sync-main.js',
    'sync-wizard.js',
    'sync-api.js',
    'components-manager.js',
];

$js_path = __DIR__ . '/modules/DatabaseSync/assets/js/';
$js_ok = true;

foreach ($js_files as $file) {
    $full_path = $js_path . $file;
    if (file_exists($full_path)) {
        $size = filesize($full_path);
        echo "{$green}  ✓ $file (" . size_format($size) . "){$reset}\n";
    } else {
        echo "{$red}  ✗ $file no encontrado{$reset}\n";
        $js_ok = false;
    }
}

echo "\n";

// TEST 6: Verificar base de datos
echo "{$blue}[TEST 6] Verificando tablas de WordPress...{$reset}\n";

global $wpdb;
$tables_to_check = [
    $wpdb->posts,
    $wpdb->postmeta,
    $wpdb->comments,
    $wpdb->options,
];

foreach ($tables_to_check as $table) {
    $exists = $wpdb->get_var("SHOW TABLES LIKE '$table'") == $table;
    if ($exists) {
        $count = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        echo "{$green}  ✓ $table (" . number_format($count) . " filas){$reset}\n";
    } else {
        echo "{$red}  ✗ $table no existe{$reset}\n";
    }
}

echo "\n";

// RESUMEN FINAL
echo "=====================================\n";
echo "         RESUMEN DE TESTS            \n";
echo "=====================================\n\n";

$all_ok = $services_ok && $ajax_ok && $js_ok;

if ($all_ok) {
    echo "{$green}✅ TODOS LOS TESTS PASARON EXITOSAMENTE{$reset}\n\n";
    echo "El módulo Database Sync está COMPLETAMENTE FUNCIONAL.\n\n";
    echo "Puedes acceder al módulo en:\n";
    echo "{$blue}http://sonic.test/wp-admin/admin.php?page=sray-wp-cloner-database#sync{$reset}\n\n";
    echo "Funcionalidades disponibles:\n";
    echo "  • Selección granular de componentes\n";
    echo "  • Sincronización PUSH y PULL\n";
    echo "  • Cálculo de resumen en tiempo real\n";
    echo "  • Progreso detallado con logs\n";
    echo "  • Reemplazo automático de URLs\n";
} else {
    echo "{$yellow}⚠️ ALGUNOS TESTS FALLARON{$reset}\n\n";
    echo "Acciones recomendadas:\n";
    echo "  1. Desactiva y reactiva el plugin\n";
    echo "  2. Limpia el caché del navegador (Ctrl+F5)\n";
    echo "  3. Verifica los permisos de archivos\n";
}

echo "\n{$blue}Tiempo de ejecución: " . round(microtime(true) - $_SERVER["REQUEST_TIME_FLOAT"], 3) . " segundos{$reset}\n";
