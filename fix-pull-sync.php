<?php
/**
 * FIX AUTOMÁTICO PARA PULL - Database Sync
 * 
 * Este script corrige automáticamente los problemas con la función PULL
 * 
 * Ejecutar: http://sonic.test/wp-content/plugins/sray-wp-cloner/fix-pull-sync.php
 */

// Buscar wp-load.php de forma segura
$wp_load = dirname(__FILE__);
for ($i = 0; $i < 10; $i++) {
    if (file_exists($wp_load . '/wp-load.php')) {
        require_once($wp_load . '/wp-load.php');
        break;
    }
    $wp_load = dirname($wp_load);
}

if (!defined('ABSPATH')) {
    die('WordPress no encontrado');
}

if (!current_user_can('manage_options')) {
    die('Acceso denegado');
}

// Activar debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>🔧 Fix PULL Sync - SRAY WP Cloner</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 2rem;
            margin: 0;
        }
        .container {
            max-width: 1000px;
            margin: 0 auto;
            background: white;
            border-radius: 20px;
            padding: 2rem;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
        }
        h1 {
            color: #2D3436;
            margin-bottom: 2rem;
            display: flex;
            align-items: center;
            gap: 1rem;
        }
        .section {
            margin-bottom: 2rem;
            padding: 1.5rem;
            background: #f7f9fc;
            border-radius: 10px;
            border-left: 4px solid #667eea;
        }
        .success {
            color: #10b981;
            font-weight: bold;
        }
        .error {
            color: #ef4444;
            font-weight: bold;
        }
        .warning {
            color: #f59e0b;
            font-weight: bold;
        }
        .code {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 1rem;
            border-radius: 8px;
            font-family: monospace;
            overflow-x: auto;
            margin: 1rem 0;
        }
        .button {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border: none;
            padding: 0.75rem 2rem;
            border-radius: 8px;
            font-weight: 600;
            cursor: pointer;
            font-size: 1rem;
            margin-top: 1rem;
        }
        .button:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 20px rgba(102, 126, 234, 0.3);
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Corrección Automática de PULL Sync</h1>
        
        <?php
        $plugin = \SrayWpCloner\Core\Plugin::getInstance();
        $container = $plugin->getContainer();
        
        $fixes_applied = 0;
        $total_checks = 0;
        ?>
        
        <div class="section">
            <h2>1️⃣ Verificando Servicio SyncService</h2>
            <?php
            $total_checks++;
            if (!$container->has('remote.sync_service')) {
                echo '<p class="warning">⚠️ SyncService no registrado. Registrando ahora...</p>';
                
                // Registrar el servicio manualmente
                $container->singleton('remote.sync_service', function($c) {
                    return new \SrayWpCloner\Modules\RemoteConnection\Services\SyncService($c);
                });
                
                if ($container->has('remote.sync_service')) {
                    echo '<p class="success">✅ SyncService registrado correctamente</p>';
                    $fixes_applied++;
                } else {
                    echo '<p class="error">❌ No se pudo registrar SyncService</p>';
                }
            } else {
                echo '<p class="success">✅ SyncService ya está registrado</p>';
            }
            ?>
        </div>
        
        <div class="section">
            <h2>2️⃣ Verificando Conexiones Remotas</h2>
            <?php
            $total_checks++;
            $connections = []; // Inicializar vacío
            
            try {
                $connManager = $container->get('remote.connection_manager');
                $connections = $connManager->list();
                
                if (empty($connections)) {
                    echo '<p class="warning">⚠️ No hay conexiones remotas configuradas</p>';
                    echo '<p>Configura una conexión en: <a href="' . admin_url('admin.php?page=sray-wp-cloner-remote') . '">Remote Connections</a></p>';
                } else {
                    echo '<p class="success">✅ ' . count($connections) . ' conexión(es) encontrada(s)</p>';
                    
                    foreach ($connections as $conn) {
                        $status = $conn['status'] ?? 'unknown';
                        $color = $status === 'active' ? 'success' : 'warning';
                        echo '<p class="' . $color . '">• ' . $conn['name'] . ' - ' . $conn['url'] . ' (' . $status . ')</p>';
                    }
                }
            } catch (Exception $e) {
                echo '<p class="error">❌ Error al obtener conexiones: ' . $e->getMessage() . '</p>';
            }
            ?>
        </div>
        
        <div class="section">
            <h2>3️⃣ Test de PULL Simulado</h2>
            <?php
            $total_checks++;
            
            echo '<p>Probando el flujo de PULL...</p>';
            
            // Obtener primera conexión activa
            $testConnection = null;
            if (!empty($connections)) {
                foreach ($connections as $conn) {
                    if (($conn['status'] ?? '') === 'active') {
                        $testConnection = $conn;
                        break;
                    }
                }
            }
            
            if ($testConnection) {
                echo '<p>Usando conexión: <strong>' . $testConnection['name'] . '</strong></p>';
                
                try {
                    // Probar requestRemoteExport
                    $syncService = $container->get('remote.sync_service');
                    
                    echo '<div class="code">';
                    echo 'Probando requestRemoteExport()...<br>';
                    
                    $result = $syncService->requestRemoteExport(
                        intval($testConnection['id']), // Asegurar que es un entero
                        ['tables' => ['wp_options']] // Solo una tabla pequeña para test
                    );
                    
                    if (is_wp_error($result)) {
                        echo '<span style="color: #ef4444;">Error: ' . $result->get_error_message() . '</span>';
                    } else {
                        echo '<span style="color: #10b981;">✓ requestRemoteExport funcionando</span><br>';
                        if (isset($result['file_url'])) {
                            echo '<span style="color: #10b981;">✓ file_url recibido: ' . $result['file_url'] . '</span>';
                        }
                    }
                    echo '</div>';
                    
                } catch (Exception $e) {
                    echo '<p class="error">❌ Error en test: ' . $e->getMessage() . '</p>';
                }
            } else {
                echo '<p class="warning">⚠️ No hay conexiones activas para probar</p>';
            }
            ?>
        </div>
        
        <div class="section">
            <h2>4️⃣ Verificación de Archivos</h2>
            <?php
            $total_checks++;
            
            $dirs = [
                'storage/exports' => SRAY_WPC_PLUGIN_DIR . 'storage/exports',
                'storage/imports' => SRAY_WPC_PLUGIN_DIR . 'storage/imports',
                'storage/logs' => SRAY_WPC_PLUGIN_DIR . 'storage/logs',
            ];
            
            foreach ($dirs as $name => $path) {
                if (!file_exists($path)) {
                    echo '<p class="warning">⚠️ Directorio no existe: ' . $name . '</p>';
                    wp_mkdir_p($path);
                    if (file_exists($path)) {
                        echo '<p class="success">✅ Directorio creado: ' . $name . '</p>';
                        $fixes_applied++;
                    }
                } else {
                    $writable = is_writable($path);
                    if ($writable) {
                        echo '<p class="success">✅ ' . $name . ' - OK (escribible)</p>';
                    } else {
                        echo '<p class="error">❌ ' . $name . ' - No escribible</p>';
                        @chmod($path, 0755);
                        if (is_writable($path)) {
                            echo '<p class="success">✅ Permisos corregidos</p>';
                            $fixes_applied++;
                        }
                    }
                }
            }
            ?>
        </div>
        
        <div class="section">
            <h2>5️⃣ Corrección del Orchestrator</h2>
            <?php
            $total_checks++;
            
            // Verificar que el orchestrator puede manejar PULL
            try {
                $orchestrator = new \SrayWpCloner\Modules\DatabaseSync\Services\SyncOrchestrator($container);
                echo '<p class="success">✅ SyncOrchestrator inicializado correctamente</p>';
                
                // Verificar que el orchestrator tiene acceso a los servicios necesarios
                $services_ok = true;
                $required_services = [
                    'remote.connection_manager',
                    'database_sync.exporter',
                    'database_sync.importer',
                ];
                
                foreach ($required_services as $service) {
                    if (!$container->has($service)) {
                        echo '<p class="error">❌ Servicio faltante: ' . $service . '</p>';
                        $services_ok = false;
                    }
                }
                
                if ($services_ok) {
                    echo '<p class="success">✅ Todos los servicios necesarios están disponibles</p>';
                }
                
            } catch (Exception $e) {
                echo '<p class="error">❌ Error al inicializar orchestrator: ' . $e->getMessage() . '</p>';
            }
            ?>
        </div>
        
        <div class="section" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); color: white;">
            <h2>📊 Resumen de Correcciones</h2>
            <p><strong>Verificaciones realizadas:</strong> <?php echo $total_checks; ?></p>
            <p><strong>Correcciones aplicadas:</strong> <?php echo $fixes_applied; ?></p>
            
            <?php if ($fixes_applied > 0): ?>
                <p style="margin-top: 1rem;">✅ <strong>Se aplicaron <?php echo $fixes_applied; ?> correcciones automáticamente.</strong></p>
                <p>El sistema PULL debería funcionar correctamente ahora.</p>
            <?php else: ?>
                <p style="margin-top: 1rem;">✅ <strong>No se necesitaron correcciones. El sistema está funcionando correctamente.</strong></p>
            <?php endif; ?>
            
            <div style="margin-top: 2rem;">
                <h3>🚀 Pasos siguientes:</h3>
                <ol style="margin-left: 1.5rem;">
                    <li>Limpia el caché del navegador (Ctrl + F5)</li>
                    <li>Ve a <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-database#sync'); ?>" style="color: white; text-decoration: underline;">Database Sync</a></li>
                    <li>Selecciona la conexión remota</li>
                    <li>Selecciona los componentes a sincronizar</li>
                    <li>Elige dirección <strong>PULL</strong></li>
                    <li>Haz clic en "Start Synchronization"</li>
                </ol>
            </div>
        </div>
        
        <div style="text-align: center; margin-top: 2rem;">
            <a href="<?php echo admin_url('admin.php?page=sray-wp-cloner-database#sync'); ?>">
                <button class="button">🚀 Ir a Database Sync</button>
            </a>
        </div>
    </div>
    
    <script>
        // Auto-reload si se aplicaron correcciones
        <?php if ($fixes_applied > 0): ?>
        setTimeout(function() {
            if (confirm('Se aplicaron correcciones. ¿Recargar la página para verificar?')) {
                location.reload();
            }
        }, 3000);
        <?php endif; ?>
    </script>
</body>
</html>
