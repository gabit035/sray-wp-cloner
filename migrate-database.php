<?php
/**
 * Script de Migración de Base de Datos para SRAY WP Cloner
 * 
 * Este script actualiza las tablas existentes y crea las nuevas tablas necesarias.
 * Acceder desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/migrate-database.php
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
    <title>SRAY WP Cloner - Migración de Base de Datos</title>
    <style>
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            padding: 20px; 
            max-width: 900px;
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
        h2 { color: #2271b1; margin-top: 30px; }
        pre { 
            background: #f6f7f7; 
            padding: 15px; 
            border-left: 4px solid #2271b1;
            overflow-x: auto;
            font-size: 13px;
            line-height: 1.6;
        }
        .success { color: #00a32a; font-weight: bold; }
        .error { color: #d63638; font-weight: bold; }
        .warning { color: #dba617; font-weight: bold; }
        .info { color: #2271b1; font-weight: bold; }
        .button {
            display: inline-block;
            padding: 10px 20px;
            background: #2271b1;
            color: white;
            text-decoration: none;
            border-radius: 3px;
            margin-top: 20px;
            margin-right: 10px;
        }
        .button:hover {
            background: #135e96;
        }
        .step {
            margin: 15px 0;
            padding: 10px;
            background: #f9f9f9;
            border-left: 3px solid #2271b1;
        }
    </style>
</head>
<body>

<div class="container">
    <h1>🔄 SRAY WP Cloner - Migración de Base de Datos</h1>
    
    <pre><?php
    
    echo "=== INICIANDO MIGRACIÓN DE BASE DE DATOS ===\n\n";
    
    global $wpdb;
    $prefix = $wpdb->prefix . 'sray_wpc_';
    $errors = [];
    $warnings = [];
    $success = [];
    
    try {
        // Verificar que el plugin esté activo
        if (!defined('SRAY_WPC_PLUGIN_DIR')) {
            echo "<span class='error'>ERROR: El plugin no está activo. Por favor, actívalo primero.</span>\n";
            exit;
        }
        
        // Cargar la clase Database
        require_once SRAY_WPC_PLUGIN_DIR . 'core/Database.php';
        
        echo "<span class='info'>PASO 1: Verificando tablas existentes...</span>\n";
        echo str_repeat('-', 70) . "\n\n";
        
        // 1. Verificar y agregar columna last_sync a remote_connections
        $remoteConnectionsTable = $prefix . 'remote_connections';
        $tableExists = $wpdb->get_var("SHOW TABLES LIKE '{$remoteConnectionsTable}'");
        
        if ($tableExists) {
            echo "✓ Tabla {$remoteConnectionsTable} existe\n";
            
            // Verificar si la columna last_sync existe
            $columnExists = $wpdb->get_results("SHOW COLUMNS FROM {$remoteConnectionsTable} LIKE 'last_sync'");
            
            if (empty($columnExists)) {
                echo "  → Agregando columna 'last_sync'...\n";
                $wpdb->query("ALTER TABLE {$remoteConnectionsTable} ADD COLUMN last_sync datetime DEFAULT NULL AFTER last_connected");
                $wpdb->query("ALTER TABLE {$remoteConnectionsTable} ADD KEY last_sync (last_sync)");
                
                if ($wpdb->last_error) {
                    $errors[] = "Error al agregar columna last_sync: " . $wpdb->last_error;
                    echo "  <span class='error'>✗ Error: {$wpdb->last_error}</span>\n";
                } else {
                    $success[] = "Columna last_sync agregada exitosamente";
                    echo "  <span class='success'>✓ Columna agregada exitosamente</span>\n";
                }
            } else {
                echo "  <span class='success'>✓ Columna 'last_sync' ya existe</span>\n";
            }
        } else {
            $warnings[] = "Tabla remote_connections no existe, se creará en el siguiente paso";
            echo "<span class='warning'>⚠ Tabla no existe, se creará en el siguiente paso</span>\n";
        }
        
        echo "\n";
        
        // 1b. Verificar y agregar columnas a search_replace_history
        $historyTable = $prefix . 'search_replace_history';
        $historyTableExists = $wpdb->get_var("SHOW TABLES LIKE '{$historyTable}'");
        
        if ($historyTableExists) {
            echo "✓ Tabla {$historyTable} existe\n";
            
            // Verificar columna reversible
            $reversibleExists = $wpdb->get_results("SHOW COLUMNS FROM {$historyTable} LIKE 'reversible'");
            if (empty($reversibleExists)) {
                echo "  → Agregando columna 'reversible'...\n";
                $wpdb->query("ALTER TABLE {$historyTable} ADD COLUMN reversible tinyint(1) DEFAULT 0 AFTER backup_data");
                $wpdb->query("ALTER TABLE {$historyTable} ADD KEY reversible (reversible)");
                
                if ($wpdb->last_error) {
                    $errors[] = "Error al agregar columna reversible: " . $wpdb->last_error;
                    echo "  <span class='error'>✗ Error: {$wpdb->last_error}</span>\n";
                } else {
                    $success[] = "Columna reversible agregada exitosamente";
                    echo "  <span class='success'>✓ Columna agregada exitosamente</span>\n";
                }
            } else {
                echo "  <span class='success'>✓ Columna 'reversible' ya existe</span>\n";
            }
            
            // Verificar columna status
            $statusExists = $wpdb->get_results("SHOW COLUMNS FROM {$historyTable} LIKE 'status'");
            if (empty($statusExists)) {
                echo "  → Agregando columna 'status'...\n";
                $wpdb->query("ALTER TABLE {$historyTable} ADD COLUMN status varchar(20) NOT NULL DEFAULT 'completed' AFTER reversible");
                $wpdb->query("ALTER TABLE {$historyTable} ADD KEY status (status)");
                
                if ($wpdb->last_error) {
                    $errors[] = "Error al agregar columna status: " . $wpdb->last_error;
                    echo "  <span class='error'>✗ Error: {$wpdb->last_error}</span>\n";
                } else {
                    $success[] = "Columna status agregada exitosamente";
                    echo "  <span class='success'>✓ Columna agregada exitosamente</span>\n";
                }
            } else {
                echo "  <span class='success'>✓ Columna 'status' ya existe</span>\n";
            }
        }
        
        echo "\n";
        
        // 2. Migrar API keys de wp_options a tabla
        echo "<span class='info'>PASO 2: Migrando API keys...</span>\n";
        echo str_repeat('-', 70) . "\n\n";
        
        $apiKeysTable = $prefix . 'api_keys';
        $oldApiKeys = get_option('sray_wpc_api_keys', []);
        
        if (!empty($oldApiKeys)) {
            echo "  → Encontradas " . count($oldApiKeys) . " API keys en wp_options\n";
            
            // Verificar si la tabla existe
            $apiTableExists = $wpdb->get_var("SHOW TABLES LIKE '{$apiKeysTable}'");
            
            if (!$apiTableExists) {
                echo "  <span class='warning'>⚠ Tabla api_keys no existe, se creará en el siguiente paso</span>\n";
                $warnings[] = "Tabla api_keys no existe, ejecuta install-tables.php primero";
            } else {
                echo "  ✓ Tabla api_keys existe\n";
                
                $migrated = 0;
                foreach ($oldApiKeys as $keyId => $keyData) {
                    // Verificar si ya existe
                    $exists = $wpdb->get_var($wpdb->prepare(
                        "SELECT id FROM {$apiKeysTable} WHERE key_id = %s",
                        $keyId
                    ));
                    
                    if (!$exists) {
                        $insertData = [
                            'key_id' => $keyId,
                            'name' => $keyData['name'] ?? 'Imported Key',
                            'api_key' => $keyData['key'] ?? '',
                            'permissions' => json_encode($keyData['permissions'] ?? ['read', 'write']),
                            'last_used' => isset($keyData['last_used']) ? date('Y-m-d H:i:s', $keyData['last_used']) : null,
                            'expires_at' => null,
                            'status' => $keyData['status'] ?? 'active',
                            'created_at' => isset($keyData['created_at']) ? date('Y-m-d H:i:s', $keyData['created_at']) : current_time('mysql'),
                        ];
                        
                        $wpdb->insert($apiKeysTable, $insertData);
                        
                        if ($wpdb->last_error) {
                            $errors[] = "Error al migrar key {$keyId}: " . $wpdb->last_error;
                        } else {
                            $migrated++;
                        }
                    }
                }
                
                if ($migrated > 0) {
                    $success[] = "Migradas {$migrated} API keys exitosamente";
                    echo "  <span class='success'>✓ Migradas {$migrated} API keys</span>\n";
                } else {
                    echo "  <span class='info'>ℹ No hay API keys nuevas para migrar</span>\n";
                }
            }
        } else {
            echo "  <span class='info'>ℹ No hay API keys para migrar</span>\n";
        }
        
        echo "\n";
        
        // 3. Crear todas las tablas (incluyendo las nuevas)
        echo "<span class='info'>PASO 3: Creando/actualizando todas las tablas...</span>\n";
        echo str_repeat('-', 70) . "\n\n";
        
        $database = new \SrayWpCloner\Core\Database();
        $database->createTables();
        
        if ($wpdb->last_error) {
            $errors[] = "Error al crear tablas: " . $wpdb->last_error;
            echo "<span class='error'>✗ Error: {$wpdb->last_error}</span>\n";
        } else {
            $success[] = "Tablas creadas/actualizadas exitosamente";
            echo "<span class='success'>✓ Tablas procesadas exitosamente</span>\n";
        }
        
        echo "\n";
        
        // 4. Verificar todas las tablas
        echo "<span class='info'>PASO 4: Verificando estructura final...</span>\n";
        echo str_repeat('-', 70) . "\n\n";
        
        $requiredTables = [
            'sync_logs' => 'Logs de sincronización',
            'scheduled_tasks' => 'Tareas programadas',
            'remote_connections' => 'Conexiones remotas',
            'backups' => 'Backups',
            'api_keys' => 'API Keys',
            'transfers' => 'Transferencias/Sincronizaciones',
            'search_replace_templates' => 'Templates de Búsqueda y Reemplazo',
            'search_replace_history' => 'Historial de Búsqueda y Reemplazo',
        ];
        
        $allTablesOk = true;
        
        foreach ($requiredTables as $table => $description) {
            $tableName = $prefix . $table;
            $exists = $wpdb->get_var("SHOW TABLES LIKE '{$tableName}'");
            
            echo "Tabla: {$tableName}\n";
            echo "Descripción: {$description}\n";
            
            if ($exists) {
                echo "Estado: <span class='success'>✓ EXISTE</span>\n";
                
                // Mostrar columnas
                $columns = $wpdb->get_results("SHOW COLUMNS FROM {$tableName}");
                echo "Columnas (" . count($columns) . "): ";
                $col_names = [];
                foreach ($columns as $column) {
                    $col_names[] = $column->Field;
                }
                echo implode(', ', $col_names) . "\n";
                
                // Contar registros
                $count = $wpdb->get_var("SELECT COUNT(*) FROM {$tableName}");
                echo "Registros: {$count}\n";
            } else {
                echo "Estado: <span class='error'>✗ NO EXISTE</span>\n";
                $allTablesOk = false;
                $errors[] = "Tabla {$tableName} no fue creada";
            }
            echo "\n";
        }
        
        // 5. Resumen final
        echo "\n";
        echo str_repeat('=', 70) . "\n";
        echo "RESUMEN DE MIGRACIÓN\n";
        echo str_repeat('=', 70) . "\n\n";
        
        if (!empty($success)) {
            echo "<span class='success'>✓ ÉXITOS (" . count($success) . "):</span>\n";
            foreach ($success as $msg) {
                echo "  • {$msg}\n";
            }
            echo "\n";
        }
        
        if (!empty($warnings)) {
            echo "<span class='warning'>⚠ ADVERTENCIAS (" . count($warnings) . "):</span>\n";
            foreach ($warnings as $msg) {
                echo "  • {$msg}\n";
            }
            echo "\n";
        }
        
        if (!empty($errors)) {
            echo "<span class='error'>✗ ERRORES (" . count($errors) . "):</span>\n";
            foreach ($errors as $msg) {
                echo "  • {$msg}\n";
            }
            echo "\n";
        }
        
        if ($allTablesOk && empty($errors)) {
            echo "<span class='success'>✓✓✓ MIGRACIÓN COMPLETADA EXITOSAMENTE ✓✓✓</span>\n";
            echo "\nTodas las tablas están correctamente configuradas.\n";
            echo "Puedes proceder a usar el plugin normalmente.\n";
        } else {
            echo "<span class='warning'>⚠ MIGRACIÓN COMPLETADA CON ADVERTENCIAS</span>\n";
            echo "\nRevisa los errores y advertencias anteriores.\n";
            echo "Es posible que necesites desactivar y reactivar el plugin.\n";
        }
        
    } catch (Exception $e) {
        echo "\n<span class='error'>ERROR FATAL: " . $e->getMessage() . "</span>\n\n";
        echo "Detalles:\n";
        echo $e->getTraceAsString();
    }
    
    ?></pre>
    
    <p>
        <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner'); ?>" class="button">
            Ir al Dashboard del Plugin
        </a>
        <a href="install-tables.php" class="button" style="background: #50575e;">
            Reinstalar Tablas
        </a>
        <a href="debug.php" class="button" style="background: #d63638;">
            Ver Diagnóstico
        </a>
    </p>
    
    <div style="margin-top: 30px; padding: 15px; background: #f0f6fc; border-left: 4px solid #2271b1;">
        <h3 style="margin-top: 0;">ℹ️ Información</h3>
        <p><strong>¿Qué hace este script?</strong></p>
        <ul>
            <li>Agrega la columna <code>last_sync</code> a la tabla <code>remote_connections</code></li>
            <li>Crea las nuevas tablas <code>api_keys</code> y <code>transfers</code></li>
            <li>Migra las API keys desde <code>wp_options</code> a la tabla <code>api_keys</code></li>
            <li>Verifica que todas las tablas estén correctamente configuradas</li>
        </ul>
        <p><strong>¿Es seguro ejecutarlo?</strong></p>
        <p>Sí, este script solo agrega columnas y tablas nuevas. No elimina ni modifica datos existentes.</p>
    </div>
</div>

</body>
</html>
