<?php
/**
 * Script de prueba directa de conexión
 * 
 * Ejecutar desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/test-connection-direct.php
 */

// Cargar WordPress
require_once('../../../wp-load.php');

// Headers
header('Content-Type: text/plain; charset=utf-8');

echo "=== TEST DE CONEXIÓN DIRECTA ===\n\n";

// Verificar que el plugin esté activo
if (!defined('SRAY_WPC_VERSION')) {
    die("ERROR: Plugin no está activo\n");
}

echo "✓ Plugin activo - Versión: " . SRAY_WPC_VERSION . "\n\n";

// Obtener API key de prueba
global $wpdb;
$apiKey = $wpdb->get_row("
    SELECT api_key, name, status 
    FROM {$wpdb->prefix}sray_wpc_api_keys 
    WHERE status = 'active' 
    ORDER BY id DESC 
    LIMIT 1
", ARRAY_A);

if (!$apiKey) {
    die("ERROR: No hay API keys activas en la base de datos\n");
}

echo "✓ API Key encontrada: " . $apiKey['name'] . "\n";
echo "  Key: " . substr($apiKey['api_key'], 0, 20) . "...\n";
echo "  Status: " . $apiKey['status'] . "\n\n";

// URL del sitio
$siteUrl = get_site_url();
echo "✓ URL del sitio: $siteUrl\n\n";

// TEST 1: Verificar que el endpoint /auth/verify esté disponible
echo "--- TEST 1: Verificar endpoint /auth/verify ---\n";

$authUrl = $siteUrl . '/wp-json/sray-wp-cloner/v1/auth/verify';
echo "URL: $authUrl\n";

$response = wp_remote_post($authUrl, [
    'timeout' => 10,
    'headers' => [
        'Content-Type' => 'application/json',
    ],
    'body' => json_encode([
        'api_key' => $apiKey['api_key'],
        'timestamp' => time(),
    ]),
]);

if (is_wp_error($response)) {
    echo "❌ ERROR: " . $response->get_error_message() . "\n\n";
} else {
    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    
    echo "Response Code: $code\n";
    echo "Response Body: $body\n";
    
    if ($code === 200) {
        echo "✅ TEST 1 PASSED\n\n";
    } else {
        echo "❌ TEST 1 FAILED\n\n";
    }
}

// TEST 2: Verificar endpoint /site/info con Authorization header
echo "--- TEST 2: Verificar endpoint /site/info ---\n";

$infoUrl = $siteUrl . '/wp-json/sray-wp-cloner/v1/site/info';
echo "URL: $infoUrl\n";
echo "Authorization: Bearer " . substr($apiKey['api_key'], 0, 20) . "...\n";

$response = wp_remote_get($infoUrl, [
    'timeout' => 10,
    'headers' => [
        'Authorization' => 'Bearer ' . $apiKey['api_key'],
        'Accept' => 'application/json',
    ],
]);

if (is_wp_error($response)) {
    echo "❌ ERROR: " . $response->get_error_message() . "\n\n";
} else {
    $code = wp_remote_retrieve_response_code($response);
    $body = wp_remote_retrieve_body($response);
    
    echo "Response Code: $code\n";
    echo "Response Body: " . substr($body, 0, 200) . "...\n";
    
    if ($code === 200) {
        echo "✅ TEST 2 PASSED\n\n";
    } else {
        echo "❌ TEST 2 FAILED\n";
        echo "Este es el problema que necesitamos solucionar.\n\n";
    }
}

// TEST 3: Test completo usando ConnectionManager
echo "--- TEST 3: Test usando ConnectionManager ---\n";

$plugin = \SrayWpCloner\Core\Plugin::getInstance();
$container = $plugin->getContainer();

if ($container->has('remote.connection_manager')) {
    $connectionManager = $container->get('remote.connection_manager');
    
    echo "Testing connection...\n";
    $result = $connectionManager->testConnection($siteUrl, $apiKey['api_key']);
    
    if ($result['success']) {
        echo "✅ TEST 3 PASSED\n";
        echo "Site: " . ($result['site_info']['site_name'] ?? 'Unknown') . "\n";
        echo "Latency: " . ($result['latency'] ?? 0) . "ms\n";
    } else {
        echo "❌ TEST 3 FAILED\n";
        echo "Error: " . ($result['error'] ?? 'Unknown error') . "\n";
    }
} else {
    echo "❌ ConnectionManager not available\n";
}

echo "\n=== FIN DE LOS TESTS ===\n";
echo "\nRevisa los logs en: storage/logs/sray-wpc-" . date('Y-m-d') . ".log\n";
