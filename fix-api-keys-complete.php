<?php
/**
 * Script de corrección: Agregar columnas faltantes a tabla api_keys
 * 
 * Columnas a agregar:
 * - user_id (bigint unsigned NULL)
 * - usage_count (bigint unsigned DEFAULT 0)
 * 
 * Ejecutar una sola vez y luego eliminar este archivo
 */

// Carga WordPress
require_once('../../../wp-load.php');

global $wpdb;

// Nombre de la tabla
$table_name = $wpdb->prefix . 'sray_wpc_api_keys';

echo "<h2>🔧 Corrección de tabla API Keys</h2>";

// Verificar si la tabla existe
$table_exists = $wpdb->get_var(
    $wpdb->prepare("SHOW TABLES LIKE %s", $table_name)
);

if (!$table_exists) {
    echo "<div style='color: red;'>❌ Error: La tabla {$table_name} no existe.</div>";
    echo "<p>Por favor, reactiva el plugin primero.</p>";
    exit;
}

echo "<p>✓ Tabla encontrada: <strong>{$table_name}</strong></p>";
echo "<hr>";

// Columnas a verificar/agregar
$columns_to_add = [
    'user_id' => [
        'check' => "SHOW COLUMNS FROM {$table_name} LIKE 'user_id'",
        'sql' => "ALTER TABLE {$table_name} 
                  ADD COLUMN user_id bigint(20) unsigned DEFAULT NULL AFTER api_secret,
                  ADD KEY user_id (user_id)",
        'description' => 'ID del usuario que creó la API key'
    ],
    'usage_count' => [
        'check' => "SHOW COLUMNS FROM {$table_name} LIKE 'usage_count'",
        'sql' => "ALTER TABLE {$table_name} 
                  ADD COLUMN usage_count bigint(20) unsigned DEFAULT 0 AFTER last_used_at",
        'description' => 'Contador de usos de la API key'
    ]
];

$changes_made = false;

foreach ($columns_to_add as $column_name => $column_data) {
    echo "<h3>📋 Verificando columna: <code>{$column_name}</code></h3>";
    
    $column_exists = $wpdb->get_var($column_data['check']);
    
    if ($column_exists) {
        echo "<p style='color: green;'>✅ La columna '<strong>{$column_name}</strong>' ya existe.</p>";
        echo "<p style='margin-left: 20px;'><em>{$column_data['description']}</em></p>";
    } else {
        echo "<p style='color: orange;'>⚠️ La columna '<strong>{$column_name}</strong>' no existe. Agregando...</p>";
        
        $result = $wpdb->query($column_data['sql']);
        
        if ($result !== false) {
            echo "<p style='color: green; margin-left: 20px;'>✅ Columna agregada exitosamente.</p>";
            echo "<p style='margin-left: 20px;'><em>{$column_data['description']}</em></p>";
            $changes_made = true;
        } else {
            echo "<p style='color: red; margin-left: 20px;'>❌ Error al agregar la columna: " . $wpdb->last_error . "</p>";
        }
    }
    
    echo "<hr>";
}

// Si se agregó usage_count, inicializar en 0 para keys existentes
if ($changes_made) {
    $wpdb->query("UPDATE {$table_name} SET usage_count = 0 WHERE usage_count IS NULL");
}

// Mostrar estructura final
echo "<h3>📊 Estructura final de la tabla:</h3>";
echo "<table border='1' cellpadding='8' cellspacing='0' style='border-collapse: collapse; font-family: monospace;'>";
echo "<thead style='background: #f5f5f5;'>";
echo "<tr><th>Campo</th><th>Tipo</th><th>Null</th><th>Key</th><th>Default</th></tr>";
echo "</thead>";
echo "<tbody>";

$columns = $wpdb->get_results("DESCRIBE {$table_name}");
foreach ($columns as $column) {
    $highlight = in_array($column->Field, ['user_id', 'usage_count']) ? "style='background: #ffffcc;'" : "";
    echo "<tr {$highlight}>";
    echo "<td><strong>{$column->Field}</strong></td>";
    echo "<td>{$column->Type}</td>";
    echo "<td>{$column->Null}</td>";
    echo "<td>{$column->Key}</td>";
    echo "<td>" . ($column->Default !== null ? $column->Default : 'NULL') . "</td>";
    echo "</tr>";
}

echo "</tbody>";
echo "</table>";

echo "<hr>";
echo "<h3>✅ Proceso completado</h3>";

if ($changes_made) {
    echo "<div style='background: #dff0d8; padding: 15px; border: 1px solid #d6e9c6; border-radius: 4px;'>";
    echo "<strong>✓ Cambios aplicados exitosamente</strong>";
    echo "<p>Ahora puedes:</p>";
    echo "<ol>";
    echo "<li>Recargar la página de Remote Connections</li>";
    echo "<li>Generar una nueva API key sin errores</li>";
    echo "<li>Eliminar este archivo (<code>fix-api-keys-complete.php</code>)</li>";
    echo "</ol>";
    echo "</div>";
} else {
    echo "<div style='background: #d9edf7; padding: 15px; border: 1px solid #bce8f1; border-radius: 4px;'>";
    echo "<strong>ℹ️ No se necesitaron cambios</strong>";
    echo "<p>La tabla ya tiene todas las columnas necesarias.</p>";
    echo "<p>Puedes eliminar este archivo de forma segura.</p>";
    echo "</div>";
}
