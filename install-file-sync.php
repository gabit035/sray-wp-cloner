<?php
/**
 * Instalador del módulo FileSync
 * 
 * Este script crea las tablas y directorios necesarios para el módulo FileSync
 * 
 * Accede a: http://sonic.test/wp-content/plugins/sray-wp-cloner/install-file-sync.php
 */

// Cargar WordPress
require_once('../../../wp-load.php');

// Verificar permisos
if (!current_user_can('manage_options')) {
    wp_die('No tienes permisos para acceder a esta página');
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Instalación del Módulo FileSync</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            max-width: 800px;
            margin: 40px auto;
            padding: 20px;
            background: #f0f0f1;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        h1 {
            color: #1e1e1e;
            border-bottom: 2px solid #0073aa;
            padding-bottom: 10px;
        }
        .success {
            background: #e8f5e9;
            border-left: 4px solid #46b450;
            padding: 15px;
            margin: 10px 0;
        }
        .error {
            background: #ffe8e8;
            border-left: 4px solid #dc3232;
            padding: 15px;
            margin: 10px 0;
        }
        .info {
            background: #e7f3ff;
            border-left: 4px solid #0073aa;
            padding: 15px;
            margin: 10px 0;
        }
        .btn {
            display: inline-block;
            padding: 10px 20px;
            background: #0073aa;
            color: white;
            text-decoration: none;
            border-radius: 4px;
            margin: 10px 5px;
        }
        .btn:hover {
            background: #005177;
        }
        code {
            background: #f1f1f1;
            padding: 2px 6px;
            border-radius: 3px;
            font-family: Consolas, Monaco, monospace;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Instalación del Módulo FileSync</h1>
        
        <?php
        $errors = [];
        $success = [];
        
        // ========================================
        // 1. CREAR TABLAS
        // ========================================
        echo "<h2>1️⃣ Creando Tablas de Base de Datos</h2>";
        
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        // Tabla de historial de sincronización de archivos
        $table_history = $wpdb->prefix . 'sray_wpc_file_sync_history';
        $sql = "CREATE TABLE IF NOT EXISTS {$table_history} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            sync_type varchar(20) NOT NULL,
            direction varchar(10) NOT NULL,
            source_path text,
            destination_path text,
            files_count int(11) DEFAULT 0,
            files_size bigint(20) DEFAULT 0,
            status varchar(20) NOT NULL,
            started_at datetime NOT NULL,
            completed_at datetime DEFAULT NULL,
            details longtext,
            error_message text,
            user_id bigint(20) unsigned DEFAULT NULL,
            PRIMARY KEY (id),
            KEY sync_type (sync_type),
            KEY status (status),
            KEY started_at (started_at)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Verificar si se creó
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table_history}'") === $table_history;
        if ($table_exists) {
            echo '<div class="success">✅ Tabla <code>' . $table_history . '</code> creada correctamente</div>';
            $success[] = 'Tabla file_sync_history creada';
        } else {
            echo '<div class="error">❌ Error al crear tabla <code>' . $table_history . '</code></div>';
            $errors[] = 'No se pudo crear la tabla file_sync_history';
        }
        
        // Tabla de archivos sincronizados
        $table_synced = $wpdb->prefix . 'sray_wpc_synced_files';
        $sql = "CREATE TABLE IF NOT EXISTS {$table_synced} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            file_path varchar(500) NOT NULL,
            file_hash varchar(64) DEFAULT NULL,
            file_size bigint(20) DEFAULT 0,
            last_modified datetime DEFAULT NULL,
            sync_status varchar(20) DEFAULT NULL,
            last_sync datetime DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY file_path (file_path),
            KEY file_hash (file_hash),
            KEY sync_status (sync_status)
        ) $charset_collate;";
        
        dbDelta($sql);
        
        // Verificar si se creó
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table_synced}'") === $table_synced;
        if ($table_exists) {
            echo '<div class="success">✅ Tabla <code>' . $table_synced . '</code> creada correctamente</div>';
            $success[] = 'Tabla synced_files creada';
        } else {
            echo '<div class="error">❌ Error al crear tabla <code>' . $table_synced . '</code></div>';
            $errors[] = 'No se pudo crear la tabla synced_files';
        }
        
        // ========================================
        // 2. CREAR DIRECTORIOS
        // ========================================
        echo "<h2>2️⃣ Creando Directorios Necesarios</h2>";
        
        $directories = [
            'file-exports' => SRAY_WPC_PLUGIN_DIR . 'storage/file-exports',
            'file-imports' => SRAY_WPC_PLUGIN_DIR . 'storage/file-imports',
            'file-temp' => SRAY_WPC_PLUGIN_DIR . 'storage/file-temp',
            'file-backups' => SRAY_WPC_PLUGIN_DIR . 'storage/file-backups',
        ];
        
        foreach ($directories as $name => $dir) {
            if (!file_exists($dir)) {
                $created = wp_mkdir_p($dir);
                
                if ($created) {
                    // Crear .htaccess para protección
                    file_put_contents($dir . '/.htaccess', 'Deny from all');
                    
                    // Crear index.php
                    file_put_contents($dir . '/index.php', '<?php // Silence is golden');
                    
                    echo '<div class="success">✅ Directorio <code>' . $name . '</code> creado correctamente</div>';
                    $success[] = "Directorio {$name} creado";
                } else {
                    echo '<div class="error">❌ Error al crear directorio <code>' . $name . '</code></div>';
                    $errors[] = "No se pudo crear el directorio {$name}";
                }
            } else {
                echo '<div class="info">ℹ️ Directorio <code>' . $name . '</code> ya existe</div>';
            }
            
            // Verificar permisos de escritura
            if (file_exists($dir) && is_writable($dir)) {
                echo '<div class="success">&nbsp;&nbsp;&nbsp;&nbsp;→ Permisos de escritura: <strong>OK</strong></div>';
            } else {
                echo '<div class="error">&nbsp;&nbsp;&nbsp;&nbsp;→ Permisos de escritura: <strong>NO</strong></div>';
                $errors[] = "El directorio {$name} no tiene permisos de escritura";
            }
        }
        
        // ========================================
        // 3. VERIFICAR CONFIGURACIÓN
        // ========================================
        echo "<h2>3️⃣ Verificando Configuración</h2>";
        
        // Verificar opciones del módulo
        $config = get_option('sray_wpc_file_sync_config');
        if (!$config) {
            // Crear configuración por defecto
            $default_config = [
                'auto_backup' => true,
                'compress_exports' => true,
                'chunk_size' => 50,
                'exclude_cache' => true,
                'exclude_temp' => true,
                'max_file_size' => 100,
                'notification_email' => get_option('admin_email'),
            ];
            
            update_option('sray_wpc_file_sync_config', $default_config);
            echo '<div class="success">✅ Configuración por defecto creada</div>';
            $success[] = 'Configuración creada';
        } else {
            echo '<div class="info">ℹ️ Configuración ya existe</div>';
        }
        
        // Verificar exclusiones
        $exclusions = get_option('sray_wpc_file_exclusions');
        if (!$exclusions) {
            // Crear exclusiones por defecto
            $default_exclusions = [
                'patterns' => [
                    '*.log',
                    '*.tmp',
                    '*.bak',
                    '.git/*',
                    '.svn/*',
                    'node_modules/*',
                    'vendor/*',
                    'cache/*',
                ],
                'extensions' => ['log', 'tmp', 'bak'],
                'directories' => ['cache', 'node_modules', 'vendor'],
                'files' => ['.htaccess', '.gitignore'],
            ];
            
            update_option('sray_wpc_file_exclusions', $default_exclusions);
            echo '<div class="success">✅ Exclusiones por defecto creadas</div>';
            $success[] = 'Exclusiones creadas';
        } else {
            echo '<div class="info">ℹ️ Exclusiones ya existen</div>';
        }
        
        // ========================================
        // 4. RESUMEN FINAL
        // ========================================
        echo "<h2>📊 Resumen de Instalación</h2>";
        
        if (empty($errors)) {
            ?>
            <div class="success">
                <h3>✅ Instalación Completada Exitosamente</h3>
                <p><strong>Elementos instalados:</strong></p>
                <ul>
                    <?php foreach ($success as $item): ?>
                        <li><?php echo esc_html($item); ?></li>
                    <?php endforeach; ?>
                </ul>
                
                <p><strong>El módulo FileSync está listo para usarse!</strong></p>
                
                <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-files'); ?>" class="btn">
                    ☁️ Ir al Módulo FileSync
                </a>
                
                <a href="<?php echo plugin_dir_url(__FILE__) . 'verify-file-sync.php'; ?>" class="btn">
                    🔍 Verificar Instalación
                </a>
            </div>
            <?php
        } else {
            ?>
            <div class="error">
                <h3>⚠️ Se Encontraron Problemas</h3>
                <p><strong>Errores:</strong></p>
                <ul>
                    <?php foreach ($errors as $error): ?>
                        <li><?php echo esc_html($error); ?></li>
                    <?php endforeach; ?>
                </ul>
                
                <p><strong>Acciones recomendadas:</strong></p>
                <ul>
                    <li>Verifica los permisos de la carpeta storage/</li>
                    <li>Asegúrate de que MySQL esté funcionando correctamente</li>
                    <li>Contacta al soporte técnico si el problema persiste</li>
                </ul>
            </div>
            <?php
        }
        
        // Información adicional
        ?>
        <div class="info">
            <h3>📋 Información Adicional</h3>
            <p><strong>Tablas creadas:</strong></p>
            <ul>
                <li><code><?php echo $wpdb->prefix; ?>sray_wpc_file_sync_history</code></li>
                <li><code><?php echo $wpdb->prefix; ?>sray_wpc_synced_files</code></li>
            </ul>
            
            <p><strong>Directorios creados:</strong></p>
            <ul>
                <li><code>storage/file-exports/</code> - Para archivos exportados</li>
                <li><code>storage/file-imports/</code> - Para archivos importados</li>
                <li><code>storage/file-temp/</code> - Para archivos temporales</li>
                <li><code>storage/file-backups/</code> - Para backups automáticos</li>
            </ul>
        </div>
        
        <div style="margin-top: 30px; text-align: center;">
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner'); ?>" class="btn">
                🏠 Dashboard Principal
            </a>
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-files'); ?>" class="btn">
                ☁️ FileSync
            </a>
        </div>
    </div>
</body>
</html>
