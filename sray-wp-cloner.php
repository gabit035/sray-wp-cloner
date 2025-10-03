<?php
/**
 * Plugin Name:       SRAY WP Cloner
 * Plugin URI:        https://github.com/yourusername/sray-wp-cloner
 * Description:       Professional WordPress migration and cloning solution with modular architecture
 * Version:           1.0.1
 * Requires at least: 5.8
 * Requires PHP:      7.4
 * Author:            Your Name
 * Author URI:        https://yourwebsite.com
 * License:           GPL v2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sray-wp-cloner
 * Domain Path:       /languages
 */

// Evitar acceso directo
if (!defined('ABSPATH')) {
    exit;
}

// Cargar parche de compatibilidad PHP 8.1+
require_once __DIR__ . '/php81-compatibility-patch.php';

// Definir constantes del plugin
define('SRAY_WPC_VERSION', '1.0.1');
define('SRAY_WPC_PLUGIN_FILE', __FILE__);
define('SRAY_WPC_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SRAY_WPC_PLUGIN_URL', plugin_dir_url(__FILE__));
define('SRAY_WPC_PLUGIN_BASENAME', plugin_basename(__FILE__));

// Suprimir notice de carga temprana de traducciones (WordPress 6.7+)
// Este notice no afecta la funcionalidad y es normal en plugins modulares
add_filter('doing_it_wrong_trigger_error', function($trigger, $function_name, $message, $version) {
    if ($function_name === '_load_textdomain_just_in_time') {
        // Verificar si el dominio es el nuestro
        if (strpos($message, 'sray-wp-cloner') !== false) {
            return false;
        }
    }
    return $trigger;
}, 10, 4);

// Cargar autoloader de Composer o usar el manual temporal
if (file_exists(SRAY_WPC_PLUGIN_DIR . 'vendor/autoload.php')) {
    require_once SRAY_WPC_PLUGIN_DIR . 'vendor/autoload.php';
} else {
    require_once SRAY_WPC_PLUGIN_DIR . 'autoload-manual.php';
}

// Cargar el núcleo del plugin
use SrayWpCloner\Core\Plugin;

/**
 * Función principal para obtener la instancia del plugin
 * Implementa el patrón Singleton para asegurar una única instancia
 */
function sray_wp_cloner() {
    return Plugin::getInstance();
}

// Hooks de activación y desactivación
register_activation_hook(__FILE__, [Plugin::class, 'activate']);
register_deactivation_hook(__FILE__, [Plugin::class, 'deactivate']);
register_uninstall_hook(__FILE__, [Plugin::class, 'uninstall']);

// Inicializar el plugin
add_action('plugins_loaded', function() {
    sray_wp_cloner()->init();
});

// PARCHE TEMPORAL: Asegurar que los menús se registren correctamente
add_action('admin_menu', function() {
    try {
        // Solo si el menú principal ya existe
        global $menu;
        $menu_exists = false;
        
        foreach ($menu as $item) {
            if (isset($item[2]) && $item[2] === 'sray-wp-cloner') {
                $menu_exists = true;
                break;
            }
        }
        
        if ($menu_exists && function_exists('sray_wp_cloner')) {
            $plugin = sray_wp_cloner();
            $container = $plugin->getContainer();
            
            // Verificar si el module_manager está disponible
            if ($container->has('module_manager')) {
                $moduleManager = $container->get('module_manager');
                $databaseModule = $moduleManager->get('database_sync');
                
                if ($databaseModule) {
                    // Verificar si el submenú ya existe
                    global $submenu;
                    $submenu_exists = false;
                    
                    if (isset($submenu['sray-wp-cloner'])) {
                        foreach ($submenu['sray-wp-cloner'] as $sub) {
                            if ($sub[2] === 'sray-wp-cloner-database') {
                                $submenu_exists = true;
                                break;
                            }
                        }
                    }
                    
                    if (!$submenu_exists) {
                        add_submenu_page(
                            'sray-wp-cloner',
                            __('Database Sync', 'sray-wp-cloner'),
                            __('Database', 'sray-wp-cloner'),
                            'manage_options',
                            'sray-wp-cloner-database',
                            function() use ($databaseModule) {
                                $databaseModule->renderAdminPage();
                            }
                        );
                    }
                }
            }
        }
    } catch (Exception $e) {
        // Silenciar errores en el parche temporal
        error_log('SRAY WP Cloner: Error en parche temporal de menú - ' . $e->getMessage());
    }
}, 999); // Prioridad muy baja para asegurar que se ejecute al final
