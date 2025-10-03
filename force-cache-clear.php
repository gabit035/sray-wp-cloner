<?php
/**
 * Force PHP OpCache Clear
 * 
 * Accede a este archivo directamente desde el navegador para limpiar todos los caches
 */

// Cargar WordPress - 3 niveles arriba desde plugins/sray-wp-cloner
$wp_load = dirname(dirname(dirname(__DIR__))) . DIRECTORY_SEPARATOR . 'wp-load.php';

if (!file_exists($wp_load)) {
    die('ERROR: No se puede encontrar wp-load.php en: ' . $wp_load . '<br>__DIR__ = ' . __DIR__);
}

define('WP_USE_THEMES', false);
require_once($wp_load);

echo "<h2>Limpieza de Caché - SRAY WP Cloner</h2>";

// Clear PHP OpCache
if (function_exists('opcache_reset')) {
    opcache_reset();
    echo "✓ PHP OpCache cleared<br>\n";
} else {
    echo "✗ OpCache not available<br>\n";
}

// Clear WordPress object cache
if (function_exists('wp_cache_flush')) {
    wp_cache_flush();
    echo "✓ WordPress object cache cleared<br>\n";
}

// Clear WordPress transients
global $wpdb;
if (isset($wpdb)) {
    $deleted = $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_transient_%'");
    echo "✓ WordPress transients cleared ($deleted items)<br>\n";
    
    $deleted = $wpdb->query("DELETE FROM {$wpdb->options} WHERE option_name LIKE '_site_transient_%'");
    echo "✓ Site transients cleared ($deleted items)<br>\n";
}

// Clear WP_REST_Server routes cache
delete_option('rest_api_routes');
echo "✓ REST API routes cache cleared<br>\n";

// Force rewrite rules flush
flush_rewrite_rules(true);
echo "✓ Rewrite rules flushed<br>\n";

// Deactivate and reactivate plugin
deactivate_plugins('sray-wp-cloner/sray-wp-cloner.php');
echo "✓ Plugin deactivated<br>\n";

activate_plugin('sray-wp-cloner/sray-wp-cloner.php');
echo "✓ Plugin reactivated<br>\n";

echo "<br><strong style='color: green'>=== ✓ ALL CACHES CLEARED & PLUGIN RELOADED ===</strong><br>\n";
echo "<p>El plugin ha sido reinicializado. Puedes probar la sincronización ahora.</p>\n";
echo "<p><a href='/wp-admin/admin.php?page=sray-wpc-remote'>← Volver a Remote Connection</a></p>\n";
