<?php
/**
 * Script de verificación del módulo Search & Replace
 * 
 * Este script verifica que todos los componentes del módulo
 * estén correctamente instalados y configurados.
 * 
 * Accede a: http://sonic.test/wp-content/plugins/sray-wp-cloner/verify-search-replace.php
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
    <title>Verificación del Módulo Search & Replace</title>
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
        .warning-box {
            background: #fff9e6;
            border-left: 4px solid #dba617;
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
        <h1>🔍 Verificación del Módulo Search & Replace</h1>
        
        <div class="info-box">
            <strong>📋 URL del módulo:</strong> 
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-search-replace'); ?>" target="_blank">
                <?php echo admin_url('admin.php?page=sray-wp-cloner-search-replace'); ?>
            </a>
        </div>

        <?php
        $all_ok = true;
        $errors = [];
        $warnings = [];
        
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
                
                check_item(
                    $container->has('module_manager'),
                    'ModuleManager registrado correctamente',
                    'ModuleManager NO encontrado'
                );
            }
            ?>
        </div>

        <?php
        // ========================================
        // 2. VERIFICAR MÓDULO SEARCH & REPLACE
        // ========================================
        ?>
        <h2>2️⃣ Módulo Search & Replace</h2>
        <div class="section">
            <?php
            $module_class = 'SrayWpCloner\\Modules\\SearchReplace\\SearchReplaceModule';
            $module_exists = class_exists($module_class);
            
            $all_ok = check_item(
                $module_exists,
                'Clase del módulo existe: ' . $module_class,
                'Clase del módulo NO encontrada: ' . $module_class
            ) && $all_ok;
            
            // Verificar archivos del módulo
            $module_files = [
                'Módulo Principal' => SRAY_WPC_PLUGIN_DIR . 'modules/SearchReplace/SearchReplaceModule.php',
                'Controlador' => SRAY_WPC_PLUGIN_DIR . 'modules/SearchReplace/Controllers/SearchReplaceController.php',
                'Vista Principal' => SRAY_WPC_PLUGIN_DIR . 'modules/SearchReplace/Views/main.php',
                'JavaScript' => SRAY_WPC_PLUGIN_DIR . 'modules/SearchReplace/assets/search-replace.js',
                'CSS' => SRAY_WPC_PLUGIN_DIR . 'modules/SearchReplace/assets/search-replace.css',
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
                'DatabaseSearchEngine' => 'search_replace.database_engine',
                'FileSearchEngine' => 'search_replace.file_engine',
                'SerializedDataHandler' => 'search_replace.serialized_handler',
                'RegexEngine' => 'search_replace.regex_engine',
                'PreviewGenerator' => 'search_replace.preview_generator',
                'TemplateManager' => 'search_replace.template_manager',
                'HistoryManager' => 'search_replace.history_manager',
                'SearchReplaceProcessor' => 'search_replace.processor',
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
            $service_files = [
                'DatabaseSearchEngine.php',
                'FileSearchEngine.php',
                'SerializedDataHandler.php',
                'RegexEngine.php',
                'PreviewGenerator.php',
                'TemplateManager.php',
                'HistoryManager.php',
                'SearchReplaceProcessor.php',
            ];
            
            echo "<br><strong>Archivos de servicios:</strong><br>";
            foreach ($service_files as $file) {
                $path = SRAY_WPC_PLUGIN_DIR . 'modules/SearchReplace/Services/' . $file;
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
                'search_replace_templates' => $wpdb->prefix . 'sray_wpc_search_replace_templates',
                'search_replace_history' => $wpdb->prefix . 'sray_wpc_search_replace_history',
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
            $menu_url = 'admin.php?page=sray-wp-cloner-search-replace';
            $menu_exists = false;
            
            // Verificar si el menú está registrado
            global $submenu;
            if (isset($submenu['sray-wp-cloner'])) {
                foreach ($submenu['sray-wp-cloner'] as $item) {
                    if (strpos($item[2], 'search-replace') !== false) {
                        $menu_exists = true;
                        break;
                    }
                }
            }
            
            check_item(
                $menu_exists,
                'Menú "Search & Replace" está registrado',
                'Menú "Search & Replace" NO encontrado'
            );
            
            if ($menu_exists) {
                echo "<br><strong>📎 Acceso directo:</strong><br>";
                echo '<a href="' . admin_url($menu_url) . '" class="btn" target="_blank">Ir al módulo Search & Replace</a>';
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
                'Exports' => SRAY_WPC_PLUGIN_DIR . 'storage/exports',
                'Imports' => SRAY_WPC_PLUGIN_DIR . 'storage/imports',
                'Backups' => SRAY_WPC_PLUGIN_DIR . 'storage/backups',
                'Logs' => SRAY_WPC_PLUGIN_DIR . 'storage/logs',
                'Search Replace Backups' => SRAY_WPC_PLUGIN_DIR . 'storage/search-replace-backups',
            ];
            
            foreach ($directories as $name => $dir) {
                $exists = is_dir($dir);
                $writable = is_writable($dir);
                
                check_item(
                    $exists,
                    $name . ' existe',
                    $name . ' NO existe'
                );
                
                if ($exists) {
                    check_item(
                        $writable,
                        '&nbsp;&nbsp;&nbsp;&nbsp;→ Es escribible',
                        '&nbsp;&nbsp;&nbsp;&nbsp;→ NO es escribible'
                    );
                } else {
                    $warnings[] = "Directorio {$name} no existe. Se creará automáticamente al usar el módulo.";
                }
            }
            ?>
        </div>

        <?php
        // ========================================
        // 7. VERIFICAR CONFIGURACIÓN
        // ========================================
        ?>
        <h2>7️⃣ Configuración del Sistema</h2>
        <div class="section">
            <?php
            echo "<strong>PHP:</strong> " . PHP_VERSION . "<br>";
            echo "<strong>WordPress:</strong> " . get_bloginfo('version') . "<br>";
            echo "<strong>MySQL:</strong> " . $wpdb->db_version() . "<br>";
            echo "<strong>Memory Limit:</strong> " . ini_get('memory_limit') . "<br>";
            echo "<strong>Max Execution Time:</strong> " . ini_get('max_execution_time') . " segundos<br>";
            echo "<strong>Upload Max Filesize:</strong> " . ini_get('upload_max_filesize') . "<br>";
            ?>
        </div>

        <?php
        // ========================================
        // 8. RESUMEN FINAL
        // ========================================
        ?>
        <h2>📊 Resumen Final</h2>
        <?php if ($all_ok): ?>
            <div class="success-box">
                <h3>✅ ¡Todo Está Correcto!</h3>
                <p>El módulo Search & Replace está completamente instalado y configurado.</p>
                <p><strong>Puedes acceder al módulo aquí:</strong></p>
                <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-search-replace'); ?>" class="btn" target="_blank">
                    🚀 Abrir Search & Replace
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

        <?php if (!empty($warnings)): ?>
            <div class="warning-box">
                <h3>⚠️ Advertencias</h3>
                <ul>
                    <?php foreach ($warnings as $warning): ?>
                        <li><?php echo $warning; ?></li>
                    <?php endforeach; ?>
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
