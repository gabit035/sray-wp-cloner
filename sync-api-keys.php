<?php
/**
 * Script para sincronizar API keys entre sitios local y remoto
 * 
 * Ejecutar este script desde la raíz del plugin para copiar las API keys
 * de la base de datos local a la remota.
 * 
 * USO: php sync-api-keys.php
 */

// Cargar WordPress
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php';

if (!defined('ABSPATH')) {
    die('No se pudo cargar WordPress');
}

global $wpdb;

echo "\n";
echo "========================================\n";
echo "  SYNC API KEYS - SRAY WP Cloner\n";
echo "========================================\n\n";

// Tabla de API keys
$table = $wpdb->prefix . 'sray_wpc_api_keys';

// Verificar que la tabla existe
$tableExists = $wpdb->get_var("SHOW TABLES LIKE '$table'") === $table;

if (!$tableExists) {
    die("❌ Error: La tabla $table no existe. Por favor, activa el plugin primero.\n");
}

// Obtener todas las API keys activas
$apiKeys = $wpdb->get_results(
    "SELECT * FROM $table WHERE status = 'active'",
    ARRAY_A
);

if (empty($apiKeys)) {
    echo "⚠️  No se encontraron API keys activas.\n";
    echo "   Generando una nueva API key...\n\n";
    
    // Generar una nueva API key
    $plugin = sray_wp_cloner();
    $container = $plugin->getContainer();
    $authService = $container->get('remote.auth');
    
    $result = $authService->generateApiKey([
        'name' => 'Sonic',
        'permissions' => ['read', 'write'],
    ]);
    
    if (is_wp_error($result)) {
        die("❌ Error al generar API key: " . $result->get_error_message() . "\n");
    }
    
    $apiKeys = [$result];
    echo "✅ API key generada exitosamente!\n\n";
}

echo "📋 API Keys encontradas:\n";
echo "─────────────────────────────────────────\n";

foreach ($apiKeys as $key) {
    echo sprintf(
        "ID: %d | Nombre: %s\n",
        $key['id'],
        $key['name']
    );
    echo sprintf(
        "Key: %s\n",
        $key['api_key']
    );
    echo sprintf(
        "Creada: %s\n",
        $key['created_at']
    );
    echo "─────────────────────────────────────────\n";
}

echo "\n";
echo "📝 INSTRUCCIONES:\n";
echo "─────────────────────────────────────────\n";
echo "1. Copia el código SQL generado abajo\n";
echo "2. Ejecuta ese SQL en la base de datos del sitio remoto (cloner)\n";
echo "3. Usa las API keys listadas arriba en las conexiones\n";
echo "\n";

// Generar SQL para insertar en el sitio remoto
echo "-- SQL para ejecutar en el sitio remoto:\n";
echo "-- ======================================\n\n";

foreach ($apiKeys as $key) {
    echo $wpdb->prepare(
        "INSERT INTO {$table} (name, api_key, user_id, permissions, status, created_at, last_used_at, usage_count, expires_at)\n" .
        "VALUES (%s, %s, %d, %s, 'active', %s, NULL, 0, NULL)\n" .
        "ON DUPLICATE KEY UPDATE status = 'active';\n\n",
        $key['name'],
        $key['api_key'],
        $key['user_id'] ?? 1,
        $key['permissions'] ?? '["read","write"]',
        $key['created_at']
    );
}

echo "\n";
echo "✅ Proceso completado!\n";
echo "========================================\n\n";
