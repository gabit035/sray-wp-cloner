<?php
/**
 * Quick Check - Verificación Rápida del Menú
 * 
 * Copia este código en wp-config.php (antes de "That's all, stop editing!")
 * o en functions.php de tu tema activo.
 * 
 * Luego ve al admin de WordPress y verás un notice con la información.
 */

add_action('admin_init', function() {
    // Solo ejecutar una vez
    if (get_transient('sray_menu_check_done')) {
        return;
    }
    
    error_log('=== SRAY Menu Check ===');
    
    // Verificar plugin activo
    if (!defined('SRAY_WPC_VERSION')) {
        error_log('❌ Plugin SRAY WP Cloner NO está activo');
        return;
    }
    error_log('✅ Plugin SRAY WP Cloner activo - Versión: ' . SRAY_WPC_VERSION);
    
    // Verificar que el módulo esté cargado
    try {
        $plugin = \SrayWpCloner\Core\Plugin::getInstance();
        error_log('✅ Plugin instance obtenida');
        
        $container = $plugin->getContainer();
        error_log('✅ Container obtenido');
        
        // Verificar si el servicio está registrado
        if ($container->has('remote.controller')) {
            error_log('✅ Servicio remote.controller registrado');
            $controller = $container->get('remote.controller');
            error_log('✅ Controller instanciado: ' . get_class($controller));
        } else {
            error_log('❌ Servicio remote.controller NO registrado');
        }
        
    } catch (Exception $e) {
        error_log('❌ Error: ' . $e->getMessage());
    }
    
    error_log('=== Fin SRAY Menu Check ===');
    
    // Marcar como completado
    set_transient('sray_menu_check_done', true, 3600);
});

add_action('admin_notices', function() {
    if (!current_user_can('manage_options')) {
        return;
    }
    
    global $submenu;
    
    // Solo mostrar si el menú NO existe (problema)
    if (!isset($submenu['sray-wp-cloner'])) {
        echo '<div class="notice notice-error"><p>';
        echo '<strong>❌ SRAY WP Cloner:</strong> El menú no se ha registrado correctamente. ';
        echo 'Revisa los logs en: <code>storage/logs/sray-wpc-' . date('Y-m-d') . '.log</code>';
        echo '</p></div>';
        return;
    }
    
    // Verificar si Remote Connections está en el menú
    $found = false;
    foreach ($submenu['sray-wp-cloner'] as $item) {
        if ($item[2] === 'sray-wpc-remote') {
            $found = true;
            break;
        }
    }
    
    if ($found) {
        echo '<div class="notice notice-success is-dismissible"><p>';
        echo '<strong>✅ SRAY Remote Connections:</strong> Menú registrado correctamente. ';
        echo 'Accede en: <a href="admin.php?page=sray-wpc-remote">WP Cloner → Remote Connections</a>';
        echo '</p></div>';
    } else {
        echo '<div class="notice notice-warning"><p>';
        echo '<strong>⚠️ SRAY Remote Connections:</strong> El menú principal existe pero Remote Connections no está registrado. ';
        echo 'Verifica que el módulo esté habilitado.';
        echo '</p></div>';
    }
});
