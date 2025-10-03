<?php
/**
 * Instalador de tablas para SRAY WP Cloner
 * Acceder desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/install-tables.php
 */

// Método mejorado para encontrar WordPress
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
    <title>SRAY WP Cloner - Instalador de Tablas</title>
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
        pre { 
            background: #f6f7f7; 
            padding: 15px; 
            border-left: 4px solid #2271b1;
            overflow-x: auto;
        }
        .success { color: #00a32a; font-weight: bold; }
        .error { color: #d63638; font-weight: bold; }
        .button {
            display: inline-block;
            padding: 10px 20px;
            background: #2271b1;
            color: white;
            text-decoration: none;
            border-radius: 3px;
            margin-top: 20px;
        }
        .button:hover {
            background: #135e96;
        }
    </style>
</head>
<body>

<div class="container">
    <h1>🔧 SRAY WP Cloner - Instalador de Tablas</h1>
    
    <pre><?php
    
    echo "=== INICIANDO INSTALACIÓN DE TABLAS ===\n\n";
    
    try {
        // Verificar que el plugin esté activo
        if (!defined('SRAY_WPC_PLUGIN_DIR')) {
            echo "<span class='error'>ERROR: El plugin no está activo. Por favor, actívalo primero.</span>\n";
            exit;
        }
        
        // Cargar la clase Database
        require_once SRAY_WPC_PLUGIN_DIR . 'core/Database.php';
        
        $database = new \SrayWpCloner\Core\Database();
        
        echo "1. Creando tablas del plugin...\n";
        $database->createTables();
        echo "   <span class='success'>✓ Comando ejecutado</span>\n\n";
        
        // Verificar tablas creadas
        echo "2. Verificando tablas creadas:\n\n";
        
        global $wpdb;
        $prefix = $wpdb->prefix . 'sray_wpc_';
        
        $tables = [
            'sync_logs' => 'Logs de sincronización',
            'scheduled_tasks' => 'Tareas programadas',
            'remote_connections' => 'Conexiones remotas',
        ];
        
        $all_created = true;
        
        foreach ($tables as $table => $description) {
            $tableName = $prefix . $table;
            $exists = $wpdb->get_var("SHOW TABLES LIKE '{$tableName}'");
            
            echo "   Tabla: {$tableName}\n";
            echo "   Descripción: {$description}\n";
            
            if ($exists) {
                echo "   Estado: <span class='success'>✓ CREADA CORRECTAMENTE</span>\n";
                
                // Mostrar columnas
                $columns = $wpdb->get_results("SHOW COLUMNS FROM {$tableName}");
                echo "   Columnas: ";
                $col_names = [];
                foreach ($columns as $column) {
                    $col_names[] = $column->Field;
                }
                echo implode(', ', $col_names) . "\n";
            } else {
                echo "   Estado: <span class='error'>✗ NO FUE CREADA</span>\n";
                $all_created = false;
                
                // Intentar mostrar el error
                if ($wpdb->last_error) {
                    echo "   Error: " . $wpdb->last_error . "\n";
                }
            }
            echo "\n";
        }
        
        echo "=== INSTALACIÓN COMPLETADA ===\n\n";
        
        if ($all_created) {
            echo "<span class='success'>✓ Todas las tablas fueron creadas exitosamente.</span>\n";
        } else {
            echo "<span class='error'>✗ Algunas tablas no pudieron ser creadas.</span>\n";
            echo "Intenta desactivar y volver a activar el plugin.\n";
        }
        
    } catch (Exception $e) {
        echo "<span class='error'>ERROR FATAL: " . $e->getMessage() . "</span>\n\n";
        echo "Detalles:\n";
        echo $e->getTraceAsString();
    }
    
    ?></pre>
    
    <p>
        <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner'); ?>" class="button">
            Ir al Dashboard del Plugin
        </a>
        <a href="debug.php" class="button" style="background: #50575e;">
            Ver Diagnóstico Completo
        </a>
    </p>
</div>

</body>
</html>
