<?php
/**
 * Script de diagnóstico de servicios del container
 * 
 * Verifica qué servicios están disponibles en el container
 */

// Cargar WordPress
require_once dirname(dirname(dirname(dirname(__FILE__)))) . '/wp-load.php';

if (!defined('ABSPATH')) {
    die('No se pudo cargar WordPress');
}

echo "\n";
echo "========================================\n";
echo "  DIAGNÓSTICO DE SERVICIOS - Container\n";
echo "========================================\n\n";

$plugin = sray_wp_cloner();
$container = $plugin->getContainer();

echo "📦 Servicios registrados en el Container:\n";
echo "─────────────────────────────────────────\n";

// Lista de servicios esperados
$expectedServices = [
    'logger',
    'config',
    'database',
    'auth',
    'module_manager',
    'remote.encryption',
    'remote.auth',
    'remote.api_client',
    'remote.connection_manager',
    'remote.sync_service',
    'remote.health',
    'remote.controller',
    'database_sync.exporter',
    'database_sync.importer',
    'database_sync.serializer',
    'database_sync.mapper',
    'database_sync.progress_tracker',
    'database_sync.logger',
    'database_sync.orchestrator',
    'database_sync.ajax_handler',
];

foreach ($expectedServices as $service) {
    $exists = $container->has($service);
    $status = $exists ? '✅' : '❌';
    echo sprintf("%s %s\n", $status, $service);
}

echo "\n";
echo "🔍 Diagnóstico completado!\n";
echo "========================================\n\n";

// Si falta algún servicio crítico, mostrar advertencia
$criticalServices = ['remote.sync_service', 'database_sync.orchestrator'];
$missingCritical = [];

foreach ($criticalServices as $service) {
    if (!$container->has($service)) {
        $missingCritical[] = $service;
    }
}

if (!empty($missingCritical)) {
    echo "⚠️  ADVERTENCIA: Servicios críticos faltantes:\n";
    foreach ($missingCritical as $service) {
        echo "   - $service\n";
    }
    echo "\n";
    echo "   Esto puede causar errores durante la sincronización.\n";
    echo "   Por favor, verifica que los módulos estén cargados correctamente.\n\n";
}
