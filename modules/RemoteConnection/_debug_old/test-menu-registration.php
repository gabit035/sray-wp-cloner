<?php
/**
 * Script de diagnóstico - Registro del menú
 * 
 * Este archivo ayuda a diagnosticar si el menú se está registrando correctamente
 * 
 * Ejecutar visitando: http://sonic.test/wp-admin/admin.php?page=sray-wpc-test-menu-debug
 */

// Verificar que estamos en WordPress
if (!defined('ABSPATH')) {
    die('Direct access not allowed');
}

// Hook para agregar página de debug
add_action('admin_menu', function() {
    add_submenu_page(
        null, // null = página oculta, no aparece en el menú
        'Remote Connection Debug',
        'Remote Connection Debug',
        'manage_options',
        'sray-wpc-test-menu-debug',
        function() {
            ?>
            <div class="wrap">
                <h1>🔍 Remote Connection - Debug de Registro de Menú</h1>
                
                <div class="card" style="max-width: 800px;">
                    <h2>Estado del Registro</h2>
                    
                    <?php
                    global $submenu;
                    
                    // Verificar si existe el menú padre
                    $parent_exists = isset($submenu['sray-wp-cloner']);
                    
                    echo '<h3>1. ¿Existe el menú padre "sray-wp-cloner"?</h3>';
                    echo '<p><strong>' . ($parent_exists ? '✅ SÍ' : '❌ NO') . '</strong></p>';
                    
                    if ($parent_exists) {
                        echo '<h3>2. Submenús registrados:</h3>';
                        echo '<ul>';
                        foreach ($submenu['sray-wp-cloner'] as $item) {
                            echo '<li>';
                            echo '<strong>' . esc_html($item[0]) . '</strong> ';
                            echo '(slug: <code>' . esc_html($item[2]) . '</code>)';
                            
                            // Verificar si es nuestro menú
                            if ($item[2] === 'sray-wpc-remote') {
                                echo ' <span style="color: green;">← Este es el menú de Remote Connection</span>';
                            }
                            
                            echo '</li>';
                        }
                        echo '</ul>';
                        
                        // Verificar si existe específicamente 'sray-wpc-remote'
                        $remote_menu_found = false;
                        foreach ($submenu['sray-wp-cloner'] as $item) {
                            if ($item[2] === 'sray-wpc-remote') {
                                $remote_menu_found = true;
                                break;
                            }
                        }
                        
                        echo '<h3>3. ¿Se registró "sray-wpc-remote"?</h3>';
                        echo '<p><strong>' . ($remote_menu_found ? '✅ SÍ' : '❌ NO') . '</strong></p>';
                        
                        if ($remote_menu_found) {
                            echo '<div style="background: #d4edda; padding: 15px; border-left: 4px solid #28a745; margin: 20px 0;">';
                            echo '<p><strong>✅ El menú está correctamente registrado</strong></p>';
                            echo '<p>Puedes acceder a él en: <a href="' . admin_url('admin.php?page=sray-wpc-remote') . '" target="_blank">';
                            echo admin_url('admin.php?page=sray-wpc-remote');
                            echo '</a></p>';
                            echo '</div>';
                        } else {
                            echo '<div style="background: #f8d7da; padding: 15px; border-left: 4px solid #dc3545; margin: 20px 0;">';
                            echo '<p><strong>❌ El menú NO está registrado</strong></p>';
                            echo '<p>Posibles causas:</p>';
                            echo '<ul>';
                            echo '<li>El módulo no se cargó correctamente</li>';
                            echo '<li>El método registerAdminPages() no se ejecutó</li>';
                            echo '<li>El hook admin_menu se ejecutó antes de registrar el módulo</li>';
                            echo '</ul>';
                            echo '</div>';
                        }
                    }
                    
                    echo '<h3>4. Verificar si el módulo está cargado:</h3>';
                    
                    // Intentar obtener el contenedor y verificar el módulo
                    if (function_exists('sray_wpc_container')) {
                        $container = sray_wpc_container();
                        
                        if ($container && $container->has('module.remote_connection')) {
                            echo '<p><strong>✅ Módulo RemoteConnection está registrado en el contenedor</strong></p>';
                            
                            try {
                                $module = $container->get('module.remote_connection');
                                echo '<p>Clase del módulo: <code>' . get_class($module) . '</code></p>';
                                
                                // Ver si tiene el método registerAdminPages
                                if (method_exists($module, 'registerAdminPages')) {
                                    echo '<p>✅ Método <code>registerAdminPages()</code> existe</p>';
                                } else {
                                    echo '<p>❌ Método <code>registerAdminPages()</code> NO existe</p>';
                                }
                            } catch (Exception $e) {
                                echo '<p>❌ Error al obtener el módulo: ' . esc_html($e->getMessage()) . '</p>';
                            }
                        } else {
                            echo '<p><strong>❌ Módulo RemoteConnection NO está registrado en el contenedor</strong></p>';
                        }
                    } else {
                        echo '<p>❌ La función sray_wpc_container() no existe</p>';
                    }
                    
                    // Verificar hooks registrados
                    echo '<h3>5. Hooks registrados para admin_menu:</h3>';
                    global $wp_filter;
                    
                    if (isset($wp_filter['admin_menu'])) {
                        echo '<p>Se encontraron ' . count($wp_filter['admin_menu']->callbacks) . ' prioridades registradas</p>';
                        
                        $found_our_hook = false;
                        foreach ($wp_filter['admin_menu']->callbacks as $priority => $callbacks) {
                            foreach ($callbacks as $callback) {
                                // Intentar identificar si es nuestro hook
                                $function = $callback['function'];
                                
                                if (is_array($function)) {
                                    $class = is_object($function[0]) ? get_class($function[0]) : $function[0];
                                    $method = $function[1];
                                    
                                    if (strpos($class, 'RemoteConnection') !== false && $method === 'registerAdminPages') {
                                        echo '<p><strong>✅ Hook encontrado:</strong></p>';
                                        echo '<ul>';
                                        echo '<li>Prioridad: ' . $priority . '</li>';
                                        echo '<li>Clase: <code>' . esc_html($class) . '</code></li>';
                                        echo '<li>Método: <code>' . esc_html($method) . '</code></li>';
                                        echo '</ul>';
                                        $found_our_hook = true;
                                    }
                                }
                            }
                        }
                        
                        if (!$found_our_hook) {
                            echo '<p>❌ No se encontró el hook de RemoteConnection en admin_menu</p>';
                        }
                    }
                    ?>
                    
                    <h3>6. Logs del error.log</h3>
                    <p>Revisa el archivo <code>wp-content/debug.log</code> para ver los mensajes de log del módulo.</p>
                    <p>Deberías ver mensajes como:</p>
                    <ul>
                        <li>"Module initializing v2.0.0"</li>
                        <li>"Hooks registered successfully"</li>
                        <li>"Registering admin pages"</li>
                        <li>"Admin page registered: sray-wpc-remote"</li>
                    </ul>
                </div>
            </div>
            <?php
        }
    );
}, 999); // Prioridad muy alta para que se ejecute al final

// Mostrar un aviso en el admin
add_action('admin_notices', function() {
    $screen = get_current_screen();
    
    // Solo mostrar en páginas del plugin
    if (strpos($screen->id, 'sray') !== false) {
        ?>
        <div class="notice notice-info">
            <p>
                <strong>🔍 Debug disponible:</strong> 
                <a href="<?php echo admin_url('admin.php?page=sray-wpc-test-menu-debug'); ?>">
                    Ver diagnóstico del registro de menú de Remote Connection
                </a>
            </p>
        </div>
        <?php
    }
});
