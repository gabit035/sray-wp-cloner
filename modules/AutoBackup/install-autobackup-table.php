<?php
/**
 * Instalador de tabla para Auto Backup Module
 * 
 * Ejecutar este archivo una sola vez para crear la tabla de backups
 */

if (!defined('ABSPATH')) {
    define('ABSPATH', dirname(dirname(dirname(dirname(__DIR__)))) . '/');
}

require_once ABSPATH . 'wp-load.php';

if (!is_admin() || !current_user_can('manage_options')) {
    die('Access denied');
}

global $wpdb;

$table_name = $wpdb->prefix . 'sray_wpc_backups';
$charset_collate = $wpdb->get_charset_collate();

$sql = "CREATE TABLE IF NOT EXISTS {$table_name} (
    id bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
    backup_id varchar(100) NOT NULL,
    type varchar(20) NOT NULL DEFAULT 'manual' COMMENT 'manual, scheduled, pre_restore',
    filename varchar(255) NOT NULL,
    filepath text NOT NULL,
    size bigint(20) UNSIGNED NOT NULL DEFAULT 0,
    checksum varchar(64) NOT NULL,
    compression varchar(20) NOT NULL DEFAULT 'gzip',
    description text,
    metadata longtext,
    created_at datetime NOT NULL,
    duration decimal(10,2) DEFAULT NULL,
    status varchar(20) NOT NULL DEFAULT 'completed' COMMENT 'completed, failed, in_progress',
    PRIMARY KEY (id),
    UNIQUE KEY backup_id (backup_id),
    KEY type (type),
    KEY created_at (created_at),
    KEY status (status)
) {$charset_collate};";

require_once ABSPATH . 'wp-admin/includes/upgrade.php';
dbDelta($sql);

// Verificar que la tabla fue creada
$table_exists = $wpdb->get_var("SHOW TABLES LIKE '{$table_name}'") === $table_name;

if ($table_exists) {
    echo "✓ Tabla '{$table_name}' creada exitosamente.\n\n";
    
    // Mostrar estructura
    echo "Estructura de la tabla:\n";
    $columns = $wpdb->get_results("DESCRIBE {$table_name}");
    foreach ($columns as $column) {
        echo "  - {$column->Field} ({$column->Type})\n";
    }
    
    echo "\n";
    echo "La tabla está lista para usarse con el módulo Auto Backup.\n";
    echo "Puedes eliminar este archivo ahora: install-autobackup-table.php\n";
} else {
    echo "✗ Error: No se pudo crear la tabla.\n";
    echo "Verifica los permisos de base de datos.\n";
}
