<?php
/**
 * Script de corrección: Crear tabla wp_sray_wpc_connections
 * 
 * Ejecutar una sola vez y luego eliminar este archivo
 */

// Carga WordPress
require_once('../../../wp-load.php');

global $wpdb;

// Nombre de la tabla que falta
$table_name = $wpdb->prefix . 'sray_wpc_connections';
$charset_collate = $wpdb->get_charset_collate();

// SQL para crear la tabla
$sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    name varchar(100) NOT NULL,
    url varchar(255) NOT NULL,
    api_key text NOT NULL,
    status varchar(20) NOT NULL DEFAULT 'pending',
    last_checked datetime DEFAULT NULL,
    last_error text,
    created_at datetime NOT NULL,
    created_by bigint(20) unsigned NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY name (name),
    KEY status (status),
    KEY last_checked (last_checked)
) $charset_collate;";

// Ejecutar
require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
dbDelta($sql);

// Verificar si se creó
$table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table_name}'");

if ($table_exists) {
    echo "✅ Tabla creada correctamente: {$table_name}<br>";
    echo "<br><strong>Ahora puedes:</strong><br>";
    echo "1. Recargar tu página de administración<br>";
    echo "2. Eliminar este archivo (fix-connections-table.php)<br>";
} else {
    echo "❌ Error al crear la tabla. Revisa los logs de MySQL.<br>";
    echo "Error: " . $wpdb->last_error;
}
