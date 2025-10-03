<?php
/**
 * Script de verificación del módulo FileSync
 * 
 * Accede a: http://sonic.test/wp-content/plugins/sray-wp-cloner/verify-file-sync.php
 */

// Cargar WordPress
require_once('../../../wp-load.php');

// Verificar permisos
if (!current_user_can('manage_options')) {
    wp_die('No tienes permisos para acceder a esta página');
}

// Función auxiliar para verificar
function check_item($condition, $success_msg, $error_msg) {
    if ($condition) {
        echo "✅ <strong style='color: green;'>{$success_msg}</strong><br>";
        return true;
    } else {
        echo "❌ <strong style='color: red;'>{$error_msg}</strong><br>";
        return false;
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Verificación del Módulo FileSync</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            max-width: 900px;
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
        h2 {
            color: #23282d;
            margin-top: 30px;
            border-left: 4px solid #0073aa;
            padding-left: 15px;
        }
        .section {
            margin: 20px 0;
            padding: 15px;
            background: #f9f9f9;
            border-radius: 4px;
        }
        .info-box {
            background: #e7f3ff;
            border-left: 4px solid #0073aa;
            padding: 15px;
            margin: 20px 0;
        }
        .success-box {
            background: #e8f5e9;
            border-left: 4px solid #46b450;
            padding: 15px;
            margin: 20px 0;
        }
        .error-box {
            background: #ffe8e8;
            border-left: 4px solid #dc3232;
            padding: 15px;
            margin: 20px 0;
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
    </style>
</head>
<body>
    <div class="container">
        <h1>☁️ Verificación del Módulo FileSync</h1>
        
        <div class="info-box">
            <strong>📋 URL del módulo:</strong> 
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-files'); ?>" target="_blank">
                <?php echo admin_url('admin.php?page=sray-wp-cloner-files'); ?>
            </a>
        </div>

        <?php
        $all_ok = true;
        
        // ========================================
        // 1. VERIFICAR PLUGIN PRINCIPAL
        // ========================================
        ?>
        <h2>1️⃣ Plugin Principal</h2>
        <div class="section">
            <?php
            $plugin_active = class_exists('SrayWpCloner\Core\Plugin');
            $all_ok = check_item(
                $plugin_active,
                'Plugin SRAY WP Cloner está activo',
                'Plugin SRAY WP Cloner NO está activo'
            ) && $all_ok;
            
            if ($plugin_active) {
                $plugin = SrayWpCloner\Core\Plugin::getInstance();
                $container = $plugin->getContainer();
                
                check_item(
                    $container !== null,
                    'Service Container está disponible',
                    'Service Container NO disponible'
                );
            }
            ?>
        </div>

        <?php
        // ========================================
        // 2. VERIFICAR MÓDULO FILESYNC
        // ========================================
        ?>
        <h2>2️⃣ Módulo FileSync</h2>
        <div class="section">
            <?php
            $module_class = 'SrayWpCloner\\Modules\\FileSync\\FileSyncModule';
            $module_exists = class_exists($module_class);
            
            $all_ok = check_item(
                $module_exists,
                'Clase del módulo existe: ' . $module_class,
                'Clase del módulo NO encontrada: ' . $module_class
            ) && $all_ok;
            
            // Verificar archivos del módulo
            $module_files = [
                'Módulo Principal' => SRAY_WPC_PLUGIN_DIR . 'modules/FileSync/FileSyncModule.php',
                'Controlador' => SRAY_WPC_PLUGIN_DIR . 'modules/FileSync/Controllers/FileSyncController.php',
                'Vista Principal' => SRAY_WPC_PLUGIN_DIR . 'modules/FileSync/Views/main.php',
                'JavaScript' => SRAY_WPC_PLUGIN_DIR . 'modules/FileSync/assets/file-sync.js',
                'CSS' => SRAY_WPC_PLUGIN_DIR . 'modules/FileSync/assets/file-sync.css',
            ];
            
            foreach ($module_files as $name => $file) {
                check_item(
                    file_exists($file),
                    $name . ' existe',
                    $name . ' NO encontrado: ' . $file
                );
            }
            ?>
        </div>

        <?php
        // ========================================
        // 3. VERIFICAR SERVICIOS
        // ========================================
        ?>
        <h2>3️⃣ Servicios del Módulo</h2>
        <div class="section">
            <?php
            $services = [
                'FileScanner' => 'file_sync.scanner',
                'FileExporter' => 'file_sync.exporter',
                'FileImporter' => 'file_sync.importer',
                'FileSynchronizer' => 'file_sync.synchronizer',
                'FileCompressor' => 'file_sync.compressor',
                'ExclusionManager' => 'file_sync.exclusions',
                'FileSyncController' => 'file_sync.controller',
            ];
            
            if (isset($container)) {
                foreach ($services as $name => $service_id) {
                    $available = $container->has($service_id);
                    check_item(
                        $available,
                        'Servicio ' . $name . ' registrado',
                        'Servicio ' . $name . ' NO registrado'
                    );
                    
                    if (!$available) {
                        $all_ok = false;
                    }
                }
            } else {
                echo "❌ <strong style='color: red;'>No se puede verificar servicios (Container no disponible)</strong><br>";
                $all_ok = false;
            }
            
            // Verificar archivos de servicios
            echo "<br><strong>Archivos de servicios:</strong><br>";
            $service_files = [
                'FileScanner.php',
                'FileExporter.php',
                'FileImporter.php',
                'FileSynchronizer.php',
                'FileCompressor.php',
                'ExclusionManager.php',
            ];
            
            foreach ($service_files as $file) {
                $path = SRAY_WPC_PLUGIN_DIR . 'modules/FileSync/Services/' . $file;
                check_item(
                    file_exists($path),
                    $file . ' existe',
                    $file . ' NO encontrado'
                );
            }
            ?>
        </div>

        <?php
        // ========================================
        // 4. VERIFICAR BASE DE DATOS
        // ========================================
        ?>
        <h2>4️⃣ Tablas de Base de Datos</h2>
        <div class="section">
            <?php
            global $wpdb;
            
            $tables_required = [
                'file_sync_history' => $wpdb->prefix . 'sray_wpc_file_sync_history',
                'synced_files' => $wpdb->prefix . 'sray_wpc_synced_files',
            ];
            
            foreach ($tables_required as $name => $table) {
                $exists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'") === $table;
                
                $all_ok = check_item(
                    $exists,
                    'Tabla ' . $table . ' existe',
                    'Tabla ' . $table . ' NO existe'
                ) && $all_ok;
                
                if ($exists) {
                    $count = $wpdb->get_var("SELECT COUNT(*) FROM {$table}");
                    echo "&nbsp;&nbsp;&nbsp;&nbsp;→ Registros: <strong>{$count}</strong><br>";
                }
            }
            ?>
        </div>

        <?php
        // ========================================
        // 5. VERIFICAR MENÚ DE ADMINISTRACIÓN
        // ========================================
        ?>
        <h2>5️⃣ Menú de Administración</h2>
        <div class="section">
            <?php
            $menu_url = 'admin.php?page=sray-wp-cloner-files';
            $menu_exists = false;
            
            // Verificar si el menú está registrado
            global $submenu;
            if (isset($submenu['sray-wp-cloner'])) {
                foreach ($submenu['sray-wp-cloner'] as $item) {
                    if (strpos($item[2], 'files') !== false) {
                        $menu_exists = true;
                        break;
                    }
                }
            }
            
            check_item(
                $menu_exists,
                'Menú "Files" está registrado',
                'Menú "Files" NO encontrado'
            );
            
            if ($menu_exists) {
                echo "<br><strong>📎 Acceso directo:</strong><br>";
                echo '<a href="' . admin_url($menu_url) . '" class="btn" target="_blank">Ir al módulo FileSync</a>';
            }
            ?>
        </div>

        <?php
        // ========================================
        // 6. VERIFICAR DIRECTORIOS
        // ========================================
        ?>
        <h2>6️⃣ Directorios Necesarios</h2>
        <div class="section">
            <?php
            $directories = [
                'File Exports' => SRAY_WPC_PLUGIN_DIR . 'storage/file-exports',
                'File Imports' => SRAY_WPC_PLUGIN_DIR . 'storage/file-imports',
                'File Temp' => SRAY_WPC_PLUGIN_DIR . 'storage/file-temp',
                'File Backups' => SRAY_WPC_PLUGIN_DIR . 'storage/file-backups',
            ];
            
            foreach ($directories as $name => $dir) {
                $exists = is_dir($dir);
                
                check_item(
                    $exists,
                    $name . ' existe',
                    $name . ' NO existe'
                );
                
                if ($exists) {
                    $writable = is_writable($dir);
                    check_item(
                        $writable,
                        '&nbsp;&nbsp;&nbsp;&nbsp;→ Es escribible',
                        '&nbsp;&nbsp;&nbsp;&nbsp;→ NO es escribible'
                    );
                    
                    // Contar archivos
                    $files = glob($dir . '/*');
                    $count = count($files);
                    echo "&nbsp;&nbsp;&nbsp;&nbsp;→ Archivos: <strong>{$count}</strong><br>";
                }
            }
            ?>
        </div>

        <?php
        // ========================================
        // 7. VERIFICAR ESTADÍSTICAS DEL SISTEMA
        // ========================================
        ?>
        <h2>7️⃣ Estadísticas del Sistema</h2>
        <div class="section">
            <?php
            // Uso de espacio en uploads
            $upload_dir = wp_upload_dir();
            $uploads_path = $upload_dir['basedir'];
            
            if (is_dir($uploads_path)) {
                $uploads_size = 0;
                $uploads_count = 0;
                
                $iterator = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($uploads_path, RecursiveDirectoryIterator::SKIP_DOTS),
                    RecursiveIteratorIterator::SELF_FIRST
                );
                
                foreach ($iterator as $file) {
                    if ($file->isFile()) {
                        $uploads_size += $file->getSize();
                        $uploads_count++;
                    }
                }
                
                echo "<strong>Uploads Directory:</strong><br>";
                echo "&nbsp;&nbsp;&nbsp;&nbsp;→ Archivos: " . number_format($uploads_count) . "<br>";
                echo "&nbsp;&nbsp;&nbsp;&nbsp;→ Tamaño: " . size_format($uploads_size) . "<br><br>";
            }
            
            // Themes
            $themes_path = get_theme_root();
            $themes = wp_get_themes();
            echo "<strong>Themes:</strong><br>";
            echo "&nbsp;&nbsp;&nbsp;&nbsp;→ Total: " . count($themes) . "<br><br>";
            
            // Plugins
            $plugins = get_plugins();
            echo "<strong>Plugins:</strong><br>";
            echo "&nbsp;&nbsp;&nbsp;&nbsp;→ Total: " . count($plugins) . "<br>";
            ?>
        </div>

        <?php
        // ========================================
        // 8. VERIFICAR EXTENSIONES PHP
        // ========================================
        ?>
        <h2>8️⃣ Extensiones PHP Requeridas</h2>
        <div class="section">
            <?php
            $extensions = [
                'ZipArchive' => class_exists('ZipArchive'),
                'zlib' => extension_loaded('zlib'),
                'fileinfo' => extension_loaded('fileinfo'),
            ];
            
            foreach ($extensions as $ext => $loaded) {
                check_item(
                    $loaded,
                    'Extensión ' . $ext . ' está disponible',
                    'Extensión ' . $ext . ' NO está disponible'
                );
            }
            ?>
        </div>

        <?php
        // ========================================
        // 9. RESUMEN FINAL
        // ========================================
        ?>
        <h2>📊 Resumen Final</h2>
        <?php if ($all_ok): ?>
            <div class="success-box">
                <h3>✅ ¡Todo Está Correcto!</h3>
                <p>El módulo FileSync está completamente instalado y configurado.</p>
                <p><strong>Puedes acceder al módulo aquí:</strong></p>
                <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-files'); ?>" class="btn" target="_blank">
                    ☁️ Abrir FileSync
                </a>
            </div>
        <?php else: ?>
            <div class="error-box">
                <h3>⚠️ Se Encontraron Problemas</h3>
                <p>Revisa los errores marcados arriba con ❌ y corrígelos.</p>
                <p><strong>Acciones recomendadas:</strong></p>
                <ul>
                    <li>Desactiva y reactiva el plugin</li>
                    <li>Verifica que todos los archivos estén presentes</li>
                    <li>Ejecuta el instalador de tablas si faltan</li>
                </ul>
            </div>
        <?php endif; ?>

        <div class="info-box">
            <strong>🔧 Acciones Adicionales:</strong><br><br>
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner'); ?>" class="btn">Dashboard Principal</a>
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-settings'); ?>" class="btn">Configuración</a>
            <a href="<?php echo plugin_dir_url(__FILE__) . 'install-tables.php'; ?>" class="btn">Reinstalar Tablas</a>
        </div>
    </div>
</body>
</html>
