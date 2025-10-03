<?php
/**
 * Script de Verificación de Instalación - SRAY WP Cloner
 * 
 * Este script verifica que todas las tablas y configuraciones estén correctamente instaladas.
 * Acceder desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/verify-installation.php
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
    <title>SRAY WP Cloner - Verificación de Instalación</title>
    <style>
        body { 
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; 
            padding: 20px; 
            max-width: 1000px;
            margin: 0 auto;
            background: #f0f0f1;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 5px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        h1 { color: #1d2327; margin-top: 0; }
        h2 { color: #2271b1; margin-top: 30px; border-bottom: 2px solid #2271b1; padding-bottom: 10px; }
        .status-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }
        .status-card {
            background: #f6f7f7;
            padding: 15px;
            border-left: 4px solid #ccc;
            border-radius: 3px;
        }
        .status-card.success { border-left-color: #00a32a; }
        .status-card.warning { border-left-color: #dba617; }
        .status-card.error { border-left-color: #d63638; }
        .status-card h3 { margin: 0 0 10px 0; font-size: 16px; }
        .status-card p { margin: 5px 0; font-size: 14px; }
        .success { color: #00a32a; font-weight: bold; }
        .error { color: #d63638; font-weight: bold; }
        .warning { color: #dba617; font-weight: bold; }
        .info { color: #2271b1; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin: 15px 0; }
        table th, table td { padding: 10px; text-align: left; border-bottom: 1px solid #ddd; }
        table th { background: #f6f7f7; font-weight: 600; }
        .button {
            display: inline-block;
            padding: 10px 20px;
            background: #2271b1;
            color: white;
            text-decoration: none;
            border-radius: 3px;
            margin: 10px 10px 10px 0;
        }
        .button:hover { background: #135e96; }
        .button.secondary { background: #50575e; }
        .button.danger { background: #d63638; }
        pre { background: #f6f7f7; padding: 15px; border-left: 4px solid #2271b1; overflow-x: auto; }
        .summary { background: #e7f5fe; padding: 20px; border-radius: 5px; margin: 20px 0; }
        .summary h3 { margin-top: 0; color: #2271b1; }
    </style>
</head>
<body>

<div class="container">
    <h1>🔍 SRAY WP Cloner - Verificación de Instalación</h1>
    
    <?php
    global $wpdb;
    $prefix = $wpdb->prefix . 'sray_wpc_';
    
    $errors = [];
    $warnings = [];
    $success = [];
    
    // Verificar que el plugin esté activo
    if (!defined('SRAY_WPC_PLUGIN_DIR')) {
        echo '<div class="status-card error">';
        echo '<h3>❌ Plugin No Activo</h3>';
        echo '<p>El plugin no está activo. Por favor, actívalo desde el panel de WordPress.</p>';
        echo '</div>';
        echo '<p><a href="' . admin_url('plugins.php') . '" class="button">Ir a Plugins</a></p>';
        echo '</div></body></html>';
        exit;
    }
    
    echo '<div class="status-card success">';
    echo '<h3>✅ Plugin Activo</h3>';
    echo '<p>Versión: <strong>' . SRAY_WPC_VERSION . '</strong></p>';
    echo '</div>';
    
    // 1. VERIFICAR TABLAS
    echo '<h2>📊 Verificación de Tablas de Base de Datos</h2>';
    
    $requiredTables = [
        'sync_logs' => [
            'description' => 'Logs de sincronización',
            'columns' => ['id', 'sync_type', 'status', 'started_at', 'completed_at', 'user_id', 'details', 'error_message']
        ],
        'scheduled_tasks' => [
            'description' => 'Tareas programadas',
            'columns' => ['id', 'task_name', 'task_type', 'schedule', 'next_run', 'last_run', 'status', 'config', 'created_at', 'updated_at']
        ],
        'backups' => [
            'description' => 'Backups del sistema',
            'columns' => ['id', 'backup_id', 'type', 'filename', 'filepath', 'size', 'checksum', 'compression', 'description', 'metadata', 'created_at', 'duration', 'status']
        ],
        'remote_connections' => [
            'description' => 'Conexiones remotas',
            'columns' => ['id', 'name', 'url', 'api_key_id', 'status', 'last_connected', 'last_sync', 'config', 'created_at', 'updated_at']
        ],
        'api_keys' => [
            'description' => 'API Keys',
            'columns' => ['id', 'key_id', 'name', 'api_key', 'permissions', 'last_used', 'expires_at', 'status', 'created_at']
        ],
        'transfers' => [
            'description' => 'Transferencias/Sincronizaciones',
            'columns' => ['id', 'connection_id', 'type', 'direction', 'status', 'started_at', 'completed_at', 'total_size', 'transferred_size', 'items_total', 'items_processed', 'error_message', 'metadata']
        ],
        'search_replace_templates' => [
            'description' => 'Templates de Búsqueda y Reemplazo',
            'columns' => ['id', 'name', 'description', 'search_pattern', 'replace_pattern', 'options', 'is_system', 'created_at']
        ],
        'search_replace_history' => [
            'description' => 'Historial de Búsqueda y Reemplazo',
            'columns' => ['id', 'search_term', 'replace_term', 'mode', 'options', 'results', 'backup_data', 'reversible', 'status', 'user_id', 'executed_at']
        ],
    ];
    
    $allTablesOk = true;
    $tableResults = [];
    
    foreach ($requiredTables as $table => $info) {
        $tableName = $prefix . $table;
        $exists = $wpdb->get_var("SHOW TABLES LIKE '{$tableName}'");
        
        $result = [
            'name' => $tableName,
            'description' => $info['description'],
            'exists' => !empty($exists),
            'columns' => [],
            'missing_columns' => []
        ];
        
        if ($exists) {
            $columns = $wpdb->get_results("SHOW COLUMNS FROM {$tableName}");
            $existingColumns = array_column($columns, 'Field');
            $result['columns'] = $existingColumns;
            
            // Verificar columnas requeridas
            foreach ($info['columns'] as $requiredColumn) {
                if (!in_array($requiredColumn, $existingColumns)) {
                    $result['missing_columns'][] = $requiredColumn;
                    $allTablesOk = false;
                }
            }
            
            // Contar registros
            $result['count'] = $wpdb->get_var("SELECT COUNT(*) FROM {$tableName}");
        } else {
            $allTablesOk = false;
        }
        
        $tableResults[] = $result;
    }
    
    // Mostrar resultados de tablas
    echo '<table>';
    echo '<thead><tr><th>Tabla</th><th>Estado</th><th>Columnas</th><th>Registros</th></tr></thead>';
    echo '<tbody>';
    
    foreach ($tableResults as $result) {
        echo '<tr>';
        echo '<td><strong>' . esc_html($result['name']) . '</strong><br><small>' . esc_html($result['description']) . '</small></td>';
        
        if ($result['exists']) {
            if (empty($result['missing_columns'])) {
                echo '<td><span class="success">✓ OK</span></td>';
            } else {
                echo '<td><span class="warning">⚠ Columnas faltantes</span><br><small>' . implode(', ', $result['missing_columns']) . '</small></td>';
            }
            echo '<td>' . count($result['columns']) . ' columnas</td>';
            echo '<td>' . $result['count'] . '</td>';
        } else {
            echo '<td><span class="error">✗ No existe</span></td>';
            echo '<td>-</td>';
            echo '<td>-</td>';
        }
        
        echo '</tr>';
    }
    
    echo '</tbody></table>';
    
    // 2. VERIFICAR DIRECTORIOS
    echo '<h2>📁 Verificación de Directorios</h2>';
    
    $requiredDirs = [
        'storage' => 'Directorio principal de almacenamiento',
        'storage/logs' => 'Logs del plugin',
        'storage/exports' => 'Exportaciones',
        'storage/imports' => 'Importaciones',
        'storage/temp' => 'Archivos temporales',
        'storage/backups' => 'Backups',
        'storage/cache' => 'Caché',
    ];
    
    echo '<table>';
    echo '<thead><tr><th>Directorio</th><th>Estado</th><th>Permisos</th></tr></thead>';
    echo '<tbody>';
    
    $allDirsOk = true;
    foreach ($requiredDirs as $dir => $description) {
        $fullPath = SRAY_WPC_PLUGIN_DIR . $dir;
        $exists = is_dir($fullPath);
        $writable = $exists && is_writable($fullPath);
        
        echo '<tr>';
        echo '<td><strong>' . esc_html($dir) . '</strong><br><small>' . esc_html($description) . '</small></td>';
        
        if ($exists) {
            echo '<td><span class="success">✓ Existe</span></td>';
            if ($writable) {
                echo '<td><span class="success">✓ Escribible</span></td>';
            } else {
                echo '<td><span class="error">✗ No escribible</span></td>';
                $allDirsOk = false;
            }
        } else {
            echo '<td><span class="error">✗ No existe</span></td>';
            echo '<td>-</td>';
            $allDirsOk = false;
        }
        
        echo '</tr>';
    }
    
    echo '</tbody></table>';
    
    // 3. VERIFICAR CONFIGURACIÓN
    echo '<h2>⚙️ Verificación de Configuración</h2>';
    
    $configChecks = [
        'sray_wpc_version' => 'Versión instalada',
        'sray_wpc_installed' => 'Fecha de instalación',
        'sray_wpc_config' => 'Configuración general',
    ];
    
    echo '<table>';
    echo '<thead><tr><th>Opción</th><th>Estado</th><th>Valor</th></tr></thead>';
    echo '<tbody>';
    
    foreach ($configChecks as $option => $description) {
        $value = get_option($option);
        echo '<tr>';
        echo '<td><strong>' . esc_html($description) . '</strong><br><code>' . esc_html($option) . '</code></td>';
        
        if ($value !== false) {
            echo '<td><span class="success">✓ Configurado</span></td>';
            if ($option === 'sray_wpc_installed') {
                echo '<td>' . date('Y-m-d H:i:s', $value) . '</td>';
            } elseif ($option === 'sray_wpc_config') {
                echo '<td>' . (is_array($value) ? count($value) . ' configuraciones' : 'Configurado') . '</td>';
            } else {
                echo '<td>' . esc_html($value) . '</td>';
            }
        } else {
            echo '<td><span class="warning">⚠ No configurado</span></td>';
            echo '<td>-</td>';
        }
        
        echo '</tr>';
    }
    
    echo '</tbody></table>';
    
    // 4. VERIFICAR REQUISITOS DEL SISTEMA
    echo '<h2>🖥️ Requisitos del Sistema</h2>';
    
    require_once SRAY_WPC_PLUGIN_DIR . 'core/Installer.php';
    $installer = new \SrayWpCloner\Core\Installer();
    $systemErrors = $installer->checkRequirements();
    
    if (empty($systemErrors)) {
        echo '<div class="status-card success">';
        echo '<h3>✅ Todos los requisitos cumplidos</h3>';
        echo '<p>El sistema cumple con todos los requisitos necesarios.</p>';
        echo '</div>';
    } else {
        echo '<div class="status-card error">';
        echo '<h3>❌ Requisitos no cumplidos</h3>';
        echo '<ul>';
        foreach ($systemErrors as $error) {
            echo '<li>' . esc_html($error) . '</li>';
        }
        echo '</ul>';
        echo '</div>';
    }
    
    // RESUMEN FINAL
    echo '<div class="summary">';
    echo '<h3>📋 Resumen de Verificación</h3>';
    
    $totalIssues = 0;
    
    if (!$allTablesOk) {
        echo '<p><span class="error">✗</span> Hay problemas con las tablas de base de datos</p>';
        $totalIssues++;
    } else {
        echo '<p><span class="success">✓</span> Todas las tablas están correctamente instaladas</p>';
    }
    
    if (!$allDirsOk) {
        echo '<p><span class="error">✗</span> Hay problemas con los directorios</p>';
        $totalIssues++;
    } else {
        echo '<p><span class="success">✓</span> Todos los directorios están correctos</p>';
    }
    
    if (!empty($systemErrors)) {
        echo '<p><span class="error">✗</span> Hay requisitos del sistema no cumplidos</p>';
        $totalIssues++;
    } else {
        echo '<p><span class="success">✓</span> Todos los requisitos del sistema cumplidos</p>';
    }
    
    if ($totalIssues === 0) {
        echo '<hr>';
        echo '<h3 style="color: #00a32a;">🎉 ¡Instalación Perfecta!</h3>';
        echo '<p>El plugin está correctamente instalado y listo para usar.</p>';
    } else {
        echo '<hr>';
        echo '<h3 style="color: #d63638;">⚠️ Se encontraron ' . $totalIssues . ' problema(s)</h3>';
        echo '<p>Por favor, ejecuta el script de migración para corregir los problemas.</p>';
    }
    
    echo '</div>';
    
    // ACCIONES
    echo '<h2>🔧 Acciones Disponibles</h2>';
    echo '<p>';
    
    if ($totalIssues > 0) {
        echo '<a href="migrate-database.php" class="button">🔄 Ejecutar Migración</a>';
        echo '<a href="install-tables.php" class="button secondary">📊 Reinstalar Tablas</a>';
    }
    
    echo '<a href="' . admin_url('admin.php?page=sray-wp-cloner') . '" class="button">🏠 Ir al Dashboard</a>';
    echo '<a href="debug.php" class="button secondary">🐛 Ver Diagnóstico</a>';
    echo '<a href="?refresh=1" class="button secondary">🔄 Refrescar</a>';
    echo '</p>';
    
    ?>
    
</div>

</body>
</html>
