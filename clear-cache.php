<?php
/**
 * Script para limpiar caché de PHP y Opcache
 * Ejecutar desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/clear-cache.php
 */

header('Content-Type: text/plain; charset=utf-8');

echo "=== LIMPIANDO CACHÉ DE PHP ===\n\n";

// Limpiar opcache si está habilitado
if (function_exists('opcache_reset')) {
    if (opcache_reset()) {
        echo "✅ Opcache limpiado exitosamente\n";
    } else {
        echo "❌ No se pudo limpiar opcache\n";
    }
} else {
    echo "ℹ️  Opcache no está habilitado\n";
}

// Información de opcache
if (function_exists('opcache_get_status')) {
    $status = opcache_get_status();
    echo "\nOpcache Status:\n";
    echo "  Enabled: " . ($status['opcache_enabled'] ? 'YES' : 'NO') . "\n";
    echo "  Cache full: " . ($status['cache_full'] ? 'YES' : 'NO') . "\n";
    echo "  Cached scripts: " . $status['opcache_statistics']['num_cached_scripts'] . "\n";
}

// Limpiar caché de realpath
if (function_exists('clearstatcache')) {
    clearstatcache(true);
    echo "\n✅ Realpath cache limpiado\n";
}

echo "\n=== CACHÉ LIMPIADO ===\n";
echo "\nAhora intenta el test de conexión nuevamente.\n";
