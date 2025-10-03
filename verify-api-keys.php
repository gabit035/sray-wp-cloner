<?php
/**
 * Script de verificación de API Keys
 * 
 * Ejecutar desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/verify-api-keys.php
 */

// Cargar WordPress
require_once '../../../../../wp-load.php';

// Verificar que sea admin
if (!current_user_can('manage_options')) {
    wp_die('No tienes permisos para acceder a esta página');
}

global $wpdb;
$table = $wpdb->prefix . 'sray_wpc_api_keys';

echo '<h1>🔐 Verificación de API Keys</h1>';
echo '<hr>';

// 1. Verificar que la tabla existe
echo '<h2>1. Verificando tabla...</h2>';
$tableExists = $wpdb->get_var("SHOW TABLES LIKE '{$table}'") === $table;

if (!$tableExists) {
    echo '<p style="color:red">❌ La tabla no existe. Creando...</p>';
    
    $sql = "CREATE TABLE IF NOT EXISTS {$table} (
        id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
        name varchar(255) NOT NULL,
        api_key varchar(255) NOT NULL UNIQUE,
        user_id bigint(20) unsigned NOT NULL DEFAULT 0,
        permissions text,
        status varchar(20) NOT NULL DEFAULT 'active',
        created_at datetime NOT NULL,
        last_used_at datetime DEFAULT NULL,
        expires_at datetime DEFAULT NULL,
        usage_count int(11) NOT NULL DEFAULT 0,
        PRIMARY KEY (id),
        KEY user_id (user_id),
        KEY status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);
    
    echo '<p style="color:green">✅ Tabla creada correctamente</p>';
} else {
    echo '<p style="color:green">✅ La tabla existe</p>';
}

// 2. Listar API keys existentes
echo '<h2>2. API Keys existentes:</h2>';
$keys = $wpdb->get_results("SELECT * FROM {$table} ORDER BY created_at DESC", ARRAY_A);

if (empty($keys)) {
    echo '<p style="color:orange">⚠️ No hay API keys. Generando una nueva...</p>';
    
    // Generar API key
    $apiKey = 'swpc_' . bin2hex(random_bytes(20));
    $userId = get_current_user_id();
    
    $wpdb->insert(
        $table,
        [
            'name' => 'Sonic',
            'api_key' => $apiKey,
            'user_id' => $userId,
            'permissions' => json_encode(['read', 'write', 'sync']),
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ],
        ['%s', '%s', '%d', '%s', '%s', '%s']
    );
    
    echo '<p style="color:green">✅ API Key generada correctamente</p>';
    echo '<div style="background:#f0f0f0;padding:15px;margin:10px 0;border-left:4px solid #2271b1">';
    echo '<strong>🔑 API Key:</strong><br>';
    echo '<code style="font-size:14px;background:#fff;padding:8px;display:block;margin-top:5px;">' . $apiKey . '</code>';
    echo '</div>';
    echo '<p><strong>⚠️ IMPORTANTE:</strong> Copia esta API key y úsala en tu conexión remota en cloner.test</p>';
    
    // Actualizar lista
    $keys = $wpdb->get_results("SELECT * FROM {$table} ORDER BY created_at DESC", ARRAY_A);
}

// Mostrar tabla de API keys
echo '<table style="width:100%;border-collapse:collapse;margin-top:10px;">';
echo '<tr style="background:#f0f0f0;border-bottom:2px solid #ccc;">';
echo '<th style="padding:10px;text-align:left;">ID</th>';
echo '<th style="padding:10px;text-align:left;">Nombre</th>';
echo '<th style="padding:10px;text-align:left;">API Key</th>';
echo '<th style="padding:10px;text-align:left;">Estado</th>';
echo '<th style="padding:10px;text-align:left;">Usos</th>';
echo '<th style="padding:10px;text-align:left;">Último uso</th>';
echo '</tr>';

foreach ($keys as $key) {
    $statusColor = $key['status'] === 'active' ? 'green' : 'red';
    echo '<tr style="border-bottom:1px solid #ddd;">';
    echo '<td style="padding:10px;">' . $key['id'] . '</td>';
    echo '<td style="padding:10px;"><strong>' . esc_html($key['name']) . '</strong></td>';
    echo '<td style="padding:10px;"><code>' . esc_html($key['api_key']) . '</code></td>';
    echo '<td style="padding:10px;color:' . $statusColor . ';">' . strtoupper($key['status']) . '</td>';
    echo '<td style="padding:10px;">' . $key['usage_count'] . '</td>';
    echo '<td style="padding:10px;">' . ($key['last_used_at'] ?? 'Nunca') . '</td>';
    echo '</tr>';
}
echo '</table>';

// 3. Verificar conexiones
echo '<h2>3. Conexiones remotas:</h2>';
$connections = $wpdb->get_results(
    "SELECT * FROM {$wpdb->prefix}sray_wpc_connections ORDER BY created_at DESC",
    ARRAY_A
);

if (empty($connections)) {
    echo '<p style="color:orange">⚠️ No hay conexiones remotas configuradas</p>';
} else {
    echo '<table style="width:100%;border-collapse:collapse;margin-top:10px;">';
    echo '<tr style="background:#f0f0f0;border-bottom:2px solid #ccc;">';
    echo '<th style="padding:10px;text-align:left;">ID</th>';
    echo '<th style="padding:10px;text-align:left;">Nombre</th>';
    echo '<th style="padding:10px;text-align:left;">URL</th>';
    echo '<th style="padding:10px;text-align:left;">Estado</th>';
    echo '</tr>';
    
    foreach ($connections as $conn) {
        $statusColor = $conn['status'] === 'active' ? 'green' : 'orange';
        echo '<tr style="border-bottom:1px solid #ddd;">';
        echo '<td style="padding:10px;">' . $conn['id'] . '</td>';
        echo '<td style="padding:10px;"><strong>' . esc_html($conn['name']) . '</strong></td>';
        echo '<td style="padding:10px;">' . esc_html($conn['url']) . '</td>';
        echo '<td style="padding:10px;color:' . $statusColor . ';">' . strtoupper($conn['status']) . '</td>';
        echo '</tr>';
    }
    echo '</table>';
}

echo '<hr>';
echo '<h2>✅ Verificación completada</h2>';
echo '<p><a href="' . admin_url('admin.php?page=sray-wpc-remote') . '">← Volver a Remote Connections</a></p>';
