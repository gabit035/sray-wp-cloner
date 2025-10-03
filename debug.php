<?php
/**
 * Debug helper simplificado para SRAY WP Cloner
 * Acceder desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/debug.php
 */

// Método alternativo para encontrar WordPress
$path = dirname(__FILE__);
$max_attempts = 6;

for ($i = 0; $i < $max_attempts; $i++) {
    if (file_exists($path . '/wp-load.php')) {
        require_once($path . '/wp-load.php');
        break;
    }
    $path = dirname($path);
}

if (!defined('ABSPATH')) {
    die('Error: No se pudo cargar WordPress. Asegúrate de que el plugin está en la carpeta correcta.');
}

// Verificar permisos
if (!is_user_logged_in() || !current_user_can('manage_options')) {
    auth_redirect();
    exit;
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>SRAY WP Cloner - Debug</title>
    <style>
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            padding: 20px; 
            max-width: 1200px;
            margin: 0 auto;
            background: #f0f0f1;
        }
        .container {
            background: white;
            padding: 20px;
            border-radius: 5px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }
        h1 { color: #1d2327; }
        h2 { 
            color: #2271b1; 
            border-bottom: 1px solid #c3c4c7;
            padding-bottom: 10px;
        }
        pre { 
            background: #f6f7f7; 
            padding: 15px; 
            border-left: 4px solid #2271b1;
            overflow-x: auto;
        }
        .success { color: #00a32a; }
        .error { color: #d63638; }
        .warning { color: #dba617; }
        a { 
            color: #2271b1; 
            text-decoration: none;
            padding: 8px 12px;
            background: #f6f7f7;
            border-radius: 3px;
            display: inline-block;
            margin: 5px;
        }
        a:hover {
            background: #2271b1;
            color: white;
        }
        .status-ok { color: #00a32a; font-weight: bold; }
        .status-error { color: #d63638; font-weight: bold; }
    </style>
</head>
<body>

<div class="container">
    <h1>🔧 SRAY WP Cloner - Sistema de Diagnóstico</h1>
    <p>Esta página muestra información de depuración del plugin.</p>
</div>

<div class="container">
    <h2>1. Estado del Plugin</h2>
    <pre><?php
    
    echo "WordPress cargado: <span class='status-ok'>✓ SÍ</span>\n";
    echo "Versión de WordPress: " . get_bloginfo('version') . "\n";
    echo "Usuario actual: " . wp_get_current_user()->user_login . "\n\n";
    
    // Verificar si el plugin está activo
    $active_plugins = get_option('active_plugins');
    $plugin_file = 'sray-wp-cloner/sray-wp-cloner.php';
    
    if (in_array($plugin_file, $active_plugins)) {
        echo "Plugin activo: <span class='status-ok'>✓ SÍ</span>\n";
    } else {
        echo "Plugin activo: <span class='status-error'>✗ NO</span>\n";
        echo "Plugins activos: " . implode(', ', $active_plugins) . "\n";
    }
    
    // Verificar función principal
    if (function_exists('sray_wp_cloner')) {
        echo "Función sray_wp_cloner(): <span class='status-ok'>✓ EXISTE</span>\n\n";
        
        try {
            $plugin = sray_wp_cloner();
            echo "Instancia del plugin: <span class='status-ok'>✓ OBTENIDA</span>\n";
            
            $container = $plugin->getContainer();
            echo "Container: <span class='status-ok'>✓ OBTENIDO</span>\n\n";
            
            // Verificar servicios
            echo "SERVICIOS REGISTRADOS:\n";
            $services = ['logger', 'config', 'database', 'auth', 'module_manager'];
            foreach ($services as $service) {
                if ($container->has($service)) {
                    echo "  - $service: <span class='status-ok'>✓</span>\n";
                } else {
                    echo "  - $service: <span class='status-error'>✗</span>\n";
                }
            }
            
        } catch (Exception $e) {
            echo "<span class='status-error'>ERROR: " . $e->getMessage() . "</span>\n";
        }
    } else {
        echo "Función sray_wp_cloner(): <span class='status-error'>✗ NO EXISTE</span>\n";
    }
    
    ?></pre>
</div>

<div class="container">
    <h2>2. Tablas de Base de Datos</h2>
    <pre><?php
    
    global $wpdb;
    $prefix = $wpdb->prefix . 'sray_wpc_';
    
    $expected_tables = [
        'sync_logs' => 'Logs de sincronización',
        'scheduled_tasks' => 'Tareas programadas',  
        'remote_connections' => 'Conexiones remotas'
    ];
    
    echo "Prefijo de tablas: {$prefix}\n\n";
    
    foreach ($expected_tables as $table => $description) {
        $full_table = $prefix . $table;
        $exists = $wpdb->get_var("SHOW TABLES LIKE '{$full_table}'");
        
        if ($exists) {
            $count = $wpdb->get_var("SELECT COUNT(*) FROM {$full_table}");
            echo "Tabla {$full_table}:\n";
            echo "  Estado: <span class='status-ok'>✓ EXISTE</span>\n";
            echo "  Registros: {$count}\n";
            echo "  Descripción: {$description}\n\n";
        } else {
            echo "Tabla {$full_table}:\n";
            echo "  Estado: <span class='status-error'>✗ NO EXISTE</span>\n";
            echo "  Descripción: {$description}\n\n";
        }
    }
    
    ?></pre>
    
    <?php
    $any_missing = false;
    foreach ($expected_tables as $table => $desc) {
        if (!$wpdb->get_var("SHOW TABLES LIKE '{$prefix}{$table}'")) {
            $any_missing = true;
            break;
        }
    }
    
    if ($any_missing) {
    }
    ?>
</div>

<div class="container">
    <h2>3. Menús de Administración</h2>
    <pre><?php
    
    global $menu, $submenu;
    
    // Buscar el menú principal
    $menu_found = false;
    if (is_array($menu)) {
        foreach ($menu as $item) {
            if (isset($item[2]) && $item[2] === 'sray-wp-cloner') {
                $menu_found = true;
                echo "MENÚ PRINCIPAL: ✓ ENCONTRADO\n";
                echo "  Título: {$item[0]}\n";
                echo "  Slug: {$item[2]}\n";
                break;
            }
        }
    }
    
    if (!$menu_found) {
        echo "MENÚ PRINCIPAL: ✗ NO ENCONTRADO\n";
        echo "  Nota: Los menús se registran en el hook 'admin_menu'\n";
        echo "  Si estás viendo este script fuera del admin, es normal que no aparezcan.\n";
    }
    
    echo "\n";
    
    // Listar submenús
    if (is_array($submenu) && isset($submenu['sray-wp-cloner'])) {
        echo "SUBMENÚS: ✓ REGISTRADOS\n";
        foreach ($submenu['sray-wp-cloner'] as $sub) {
            echo "  - {$sub[0]} ({$sub[2]})\n";
        }
    } else {
        echo "SUBMENÚS: ✗ NO REGISTRADOS\n";
        echo "  Nota: Los submenús se registran en el hook 'admin_menu'\n";
        echo "  Si estás viendo este script fuera del admin, es normal que no aparezcan.\n";
    }
    
    ?></pre>
</div>

<div class="container">
    <h2>4. Módulos del Plugin</h2>
    <pre><?php
    
    if (function_exists('sray_wp_cloner')) {
        try {
            $plugin = sray_wp_cloner();
            $container = $plugin->getContainer();
            
            if ($container->has('module_manager')) {
                $mm = $container->get('module_manager');
                $registered = $mm->getRegisteredModules();
                $active = $mm->getActiveModules();
                
                echo "MÓDULOS REGISTRADOS:\n";
                foreach ($registered as $name => $class) {
                    echo "  - $name: $class\n";
                }
                
                echo "\nMÓDULOS ACTIVOS:\n";
                foreach ($active as $name => $instance) {
                    $module_class = get_class($instance);
                    echo "  - $name: <span class='status-ok'>✓ ACTIVO</span> ($module_class)\n";
                }
            }
        } catch (Exception $e) {
            echo "<span class='status-error'>Error al obtener módulos: " . $e->getMessage() . "</span>\n";
        }
    }
    
    ?></pre>
</div>

<div class="container">
    <h2>5. Enlaces Directos</h2>
    <p>
        <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner'); ?>">📊 Dashboard</a>
        <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-database'); ?>">💾 Database Sync</a>
        <a href="<?php echo admin_url('plugins.php'); ?>">🔌 Plugins</a>
        <a href="install-tables.php">🔧 Instalar Tablas</a>
    </p>
</div>

<div class="container">
    <h2>6. Información del Sistema</h2>
    <pre><?php
    
    echo "PHP Version: " . PHP_VERSION . "\n";
    echo "MySQL Version: " . $wpdb->db_server_info() . "\n";
    echo "Server: " . $_SERVER['SERVER_SOFTWARE'] . "\n";
    echo "Plugin Dir: " . (defined('SRAY_WPC_PLUGIN_DIR') ? SRAY_WPC_PLUGIN_DIR : 'NO DEFINIDO') . "\n";
    echo "Plugin URL: " . (defined('SRAY_WPC_PLUGIN_URL') ? SRAY_WPC_PLUGIN_URL : 'NO DEFINIDO') . "\n";
    
    ?></pre>
</div>

</body>
</html>
