<?php
/**
 * Script de activación para el módulo FileSync
 * 
 * Ejecutar desde: http://tu-sitio.test/wp-content/plugins/sray-wp-cloner/activate-filesync.php
 */

// Buscar WordPress
$path = dirname(__FILE__);
for ($i = 0; $i < 6; $i++) {
    if (file_exists($path . '/wp-load.php')) {
        require_once($path . '/wp-load.php');
        break;
    }
    $path = dirname($path);
}

if (!defined('ABSPATH')) {
    die('Error: No se pudo cargar WordPress.');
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
    <title>Activar módulo FileSync - SRAY WP Cloner</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            padding: 20px;
            max-width: 800px;
            margin: 0 auto;
            background: #f0f0f1;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 5px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        h1 { color: #1d2327; }
        .success { color: #00a32a; font-weight: bold; }
        .error { color: #d63638; font-weight: bold; }
        .button {
            display: inline-block;
            padding: 10px 20px;
            background: #2271b1;
            color: white;
            text-decoration: none;
            border-radius: 3px;
            margin: 10px 5px;
        }
        .button:hover { background: #135e96; }
        pre {
            background: #f6f7f7;
            padding: 15px;
            border-left: 4px solid #2271b1;
            overflow-x: auto;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🚀 Activación del módulo FileSync</h1>
        
        <?php
        try {
            echo "<h2>1. Verificando plugin...</h2>";
            
            if (!function_exists('sray_wp_cloner')) {
                throw new Exception('El plugin SRAY WP Cloner no está activo');
            }
            echo "<p class='success'>✓ Plugin activo</p>";
            
            echo "<h2>2. Obteniendo instancia del plugin...</h2>";
            $plugin = sray_wp_cloner();
            echo "<p class='success'>✓ Instancia obtenida</p>";
            
            echo "<h2>3. Registrando módulo FileSync...</h2>";
            
            // Registrar el módulo
            $moduleManager = $plugin->getModuleManager();
            $moduleManager->register('file_sync', 'SrayWpCloner\Modules\FileSync\FileSyncModule');
            echo "<p class='success'>✓ Módulo registrado</p>";
            
            echo "<h2>4. Inicializando módulo...</h2>";
            $module = $moduleManager->initialize('file_sync');
            echo "<p class='success'>✓ Módulo inicializado</p>";
            
            echo "<h2>5. Activando módulo...</h2>";
            if (method_exists($module, 'activate')) {
                $module->activate();
                echo "<p class='success'>✓ Módulo activado</p>";
            }
            
            echo "<h2>6. Actualizando módulos activos...</h2>";
            $activeModules = get_option('sray_wpc_active_modules', []);
            if (!in_array('file_sync', $activeModules)) {
                $activeModules[] = 'file_sync';
                update_option('sray_wpc_active_modules', $activeModules);
                echo "<p class='success'>✓ Módulo agregado a la lista de activos</p>";
            } else {
                echo "<p>El módulo ya estaba en la lista de activos</p>";
            }
            
            echo "<h2>7. Verificando información del módulo...</h2>";
            $info = $module->getInfo();
            echo "<pre>";
            echo "Nombre: " . $info['name'] . "\n";
            echo "Descripción: " . $info['description'] . "\n";
            echo "Versión: " . $info['version'] . "\n";
            echo "Características:\n";
            foreach ($info['features'] as $key => $feature) {
                echo "  - " . $feature . "\n";
            }
            echo "</pre>";
            
            echo "<h2 class='success'>✅ MÓDULO FILESYNC ACTIVADO EXITOSAMENTE</h2>";
            
            echo "<p>Ahora puedes acceder al módulo desde:</p>";
            echo "<p><a href='" . admin_url('admin.php?page=sray-wp-cloner-files') . "' class='button'>Ir a File Sync</a></p>";
            
        } catch (Exception $e) {
            echo "<h2 class='error'>❌ Error durante la activación</h2>";
            echo "<p class='error'>" . $e->getMessage() . "</p>";
            echo "<pre>" . $e->getTraceAsString() . "</pre>";
        }
        ?>
        
        <hr style="margin: 30px 0;">
        
        <h2>Enlaces útiles:</h2>
        <p>
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner'); ?>" class="button">Dashboard</a>
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-database'); ?>" class="button">Database Sync</a>
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-files'); ?>" class="button">File Sync</a>
            <a href="debug.php" class="button" style="background: #666;">Debug</a>
        </p>
    </div>
</body>
</html>
