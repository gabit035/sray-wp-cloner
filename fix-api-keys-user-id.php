<?php
/**
 * Script de corrección: Agregar columna user_id a tabla api_keys
 * 
 * Ejecutar una sola vez y luego eliminar este archivo
 */

// Carga WordPress
require_once('../../../wp-load.php');

global $wpdb;

// Nombre de la tabla
$table_name = $wpdb->prefix . 'sray_wpc_api_keys';

// Verificar si la tabla existe
$table_exists = $wpdb->get_var(
    $wpdb->prepare("SHOW TABLES LIKE %s", $table_name)
);

if (!$table_exists) {
    echo "❌ Error: La tabla {$table_name} no existe.<br>";
    echo "Por favor, reactiva el plugin primero.<br>";
    exit;
}

// Verificar si la columna ya existe
$column_exists = $wpdb->get_var(
    "SHOW COLUMNS FROM {$table_name} LIKE 'user_id'"
);

if ($column_exists) {
    echo "✅ La columna 'user_id' ya existe en la tabla.<br>";
    echo "<br><strong>No se necesitan cambios.</strong><br>";
} else {
    // Agregar la columna
    $sql = "ALTER TABLE {$table_name} 
            ADD COLUMN user_id bigint(20) unsigned DEFAULT NULL AFTER api_secret,
            ADD KEY user_id (user_id)";
    
    $result = $wpdb->query($sql);
    
    if ($result !== false) {
        echo "✅ Columna 'user_id' agregada correctamente a {$table_name}<br>";
        echo "<br><strong>Ahora puedes:</strong><br>";
        echo "1. Recargar la página de Remote Connections<br>";
        echo "2. Generar una nueva API key<br>";
        echo "3. Eliminar este archivo (fix-api-keys-user-id.php)<br>";
    } else {
        echo "❌ Error al agregar la columna: " . $wpdb->last_error . "<br>";
    }
}

// Mostrar estructura actual de la tabla
echo "<br><br><strong>Estructura actual de la tabla:</strong><br>";
echo "<pre>";
$columns = $wpdb->get_results("DESCRIBE {$table_name}");
foreach ($columns as $column) {
    echo sprintf(
        "%-20s %-30s %s\n",
        $column->Field,
        $column->Type,
        $column->Null === 'YES' ? 'NULL' : 'NOT NULL'
    );
}
echo "</pre>";
