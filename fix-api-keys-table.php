<?php
/**
 * Fix API Keys Table - Recreate with correct schema
 * 
 * This script fixes the wp_sray_wpc_api_keys table by recreating it with the correct schema.
 */

// Load WordPress
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php';

// Check if user is admin
if (!current_user_can('manage_options')) {
    die('Unauthorized');
}

global $wpdb;

echo "<h2>Fixing API Keys Table</h2>\n";

$table_name = $wpdb->prefix . 'sray_wpc_api_keys';
$charset_collate = $wpdb->get_charset_collate();

// Get current table structure
$table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table_name'") === $table_name;

if ($table_exists) {
    echo "<p>Table found: $table_name</p>\n";
    echo "<p>Backing up existing data...</p>\n";
    
    // Backup existing data
    $existing_data = $wpdb->get_results("SELECT * FROM $table_name", ARRAY_A);
    echo "<p>Found " . count($existing_data) . " existing records.</p>\n";
    
    // Drop the old table
    echo "<p>Dropping old table...</p>\n";
    $wpdb->query("DROP TABLE IF EXISTS $table_name");
    
    if ($wpdb->last_error) {
        echo "<p style='color: red;'>Error dropping table: " . $wpdb->last_error . "</p>\n";
        exit;
    }
    echo "<p style='color: green;'>✓ Old table dropped.</p>\n";
} else {
    echo "<p>Table does not exist. Creating new table...</p>\n";
    $existing_data = [];
}

// Create table with correct schema
echo "<p>Creating table with correct schema...</p>\n";

$sql = "CREATE TABLE $table_name (
    id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
    name varchar(100) NOT NULL,
    api_key varchar(64) NOT NULL,
    api_secret varchar(128) NOT NULL,
    permissions text,
    last_used_at datetime DEFAULT NULL,
    expires_at datetime DEFAULT NULL,
    status varchar(20) DEFAULT 'active',
    created_at datetime NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY api_key (api_key),
    KEY status (status)
) $charset_collate;";

$result = $wpdb->query($sql);

if ($result === false) {
    echo "<p style='color: red;'>Error creating table: " . $wpdb->last_error . "</p>\n";
    exit;
}

echo "<p style='color: green;'>✓ Table created successfully.</p>\n";

// Restore data if any existed
if (!empty($existing_data)) {
    echo "<p>Restoring " . count($existing_data) . " records...</p>\n";
    
    foreach ($existing_data as $row) {
        // Ensure all required columns exist in the old data
        $insert_data = [
            'id' => $row['id'] ?? null,
            'name' => $row['name'] ?? 'Unknown',
            'api_key' => $row['api_key'] ?? '',
            'api_secret' => $row['api_secret'] ?? '',
            'permissions' => $row['permissions'] ?? '',
            'last_used_at' => $row['last_used_at'] ?? $row['last_used'] ?? null,
            'expires_at' => $row['expires_at'] ?? null,
            'status' => $row['status'] ?? 'active',
            'created_at' => $row['created_at'] ?? current_time('mysql'),
        ];
        
        $wpdb->insert($table_name, $insert_data);
    }
    
    echo "<p style='color: green;'>✓ Data restored successfully.</p>\n";
}

// Verify the fix
$columns_final = $wpdb->get_results("SHOW COLUMNS FROM $table_name");
echo "<h3>Current Table Structure:</h3>\n";
echo "<table border='1' cellpadding='5' cellspacing='0'>\n";
echo "<tr><th>Field</th><th>Type</th><th>Null</th><th>Key</th><th>Default</th></tr>\n";
foreach ($columns_final as $column) {
    echo "<tr>";
    echo "<td>{$column->Field}</td>";
    echo "<td>{$column->Type}</td>";
    echo "<td>{$column->Null}</td>";
    echo "<td>{$column->Key}</td>";
    echo "<td>{$column->Default}</td>";
    echo "</tr>\n";
}
echo "</table>\n";

echo "<p style='color: green; font-weight: bold;'>Migration completed!</p>\n";
echo "<p><a href='" . admin_url('admin.php?page=sray-wpc-remote&tab=api-keys') . "'>Go to API Keys page</a></p>\n";
