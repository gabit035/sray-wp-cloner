<?php
/**
 * Script de Diagnóstico de Menú - RemoteConnection
 * 
 * Verifica el registro del menú de administración.
 * 
 * Uso: Incluir en functions.php temporalmente o ejecutar vía WP-CLI
 */

add_action('admin_notices', function() {
    if (!current_user_can('manage_options')) {
        return;
    }
    
    global $submenu;
    
    echo '<div class="notice notice-info">';
    echo '<h3>🔍 Diagnóstico RemoteConnection</h3>';
    
    // Verificar si el menú principal existe
    if (isset($submenu['sray-wp-cloner'])) {
        echo '<p>✅ Menú principal "sray-wp-cloner" encontrado</p>';
        echo '<pre>';
        foreach ($submenu['sray-wp-cloner'] as $item) {
            echo "- {$item[0]} → {$item[2]}\n";
        }
        echo '</pre>';
    } else {
        echo '<p>❌ Menú principal "sray-wp-cloner" NO encontrado</p>';
    }
    
    // Verificar si el módulo está cargado
    $plugin = \SrayWpCloner\Core\Plugin::getInstance();
    $moduleManager = $plugin->getModuleManager();
    $modules = $moduleManager->getLoadedModules();
    
    if (isset($modules['remote_connection'])) {
        echo '<p>✅ Módulo RemoteConnection cargado</p>';
        $module = $modules['remote_connection'];
        echo '<p>Clase: ' . get_class($module) . '</p>';
        echo '<p>Versión: ' . $module->getVersion() . '</p>';
    } else {
        echo '<p>❌ Módulo RemoteConnection NO cargado</p>';
        echo '<p>Módulos disponibles: ' . implode(', ', array_keys($modules)) . '</p>';
    }
    
    // Verificar hooks
    global $wp_filter;
    if (isset($wp_filter['admin_menu'])) {
        echo '<p>✅ Hook "admin_menu" tiene callbacks registrados</p>';
        echo '<p>Total callbacks: ' . count($wp_filter['admin_menu']->callbacks) . '</p>';
    }
    
    echo '</div>';
});
