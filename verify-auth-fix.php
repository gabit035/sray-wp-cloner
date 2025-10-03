<?php
/**
 * Verificación de Corrección de Autenticación
 * 
 * Este script verifica que las correcciones aplicadas funcionan correctamente
 * 
 * Ejecutar desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/verify-auth-fix.php
 */

// Cargar WordPress
require_once('../../../wp-load.php');

// Headers
header('Content-Type: text/html; charset=utf-8');

?>
<!DOCTYPE html>
<html>
<head>
    <title>Verificación de Corrección Auth - SRAY WP Cloner</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
            max-width: 900px;
            margin: 40px auto;
            padding: 20px;
            background: #f5f5f5;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        h1 {
            color: #2c3e50;
            border-bottom: 3px solid #3498db;
            padding-bottom: 10px;
        }
        .status {
            padding: 15px;
            margin: 15px 0;
            border-radius: 5px;
            font-weight: bold;
        }
        .success {
            background: #d4edda;
            border: 1px solid #c3e6cb;
            color: #155724;
        }
        .error {
            background: #f8d7da;
            border: 1px solid #f5c6cb;
            color: #721c24;
        }
        .info {
            background: #d1ecf1;
            border: 1px solid #bee5eb;
            color: #0c5460;
        }
        .test-result {
            padding: 20px;
            margin: 20px 0;
            border-radius: 5px;
            border-left: 5px solid;
        }
        .test-passed {
            background: #d4edda;
            border-color: #28a745;
        }
        .test-failed {
            background: #f8d7da;
            border-color: #dc3545;
        }
        pre {
            background: #f8f9fa;
            padding: 10px;
            border-radius: 3px;
            overflow-x: auto;
            font-size: 12px;
        }
        .button {
            display: inline-block;
            padding: 10px 20px;
            background: #3498db;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin: 10px 5px 10px 0;
        }
        .button:hover {
            background: #2980b9;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>✅ Verificación de Corrección de Autenticación</h1>
        
        <div class="status info">
            <strong>Estado del Sistema:</strong><br>
            Plugin: SRAY WP Cloner v<?php echo SRAY_WPC_VERSION; ?><br>
            WordPress: <?php echo get_bloginfo('version'); ?><br>
            PHP: <?php echo PHP_VERSION; ?><br>
            Servidor: <?php echo $_SERVER['SERVER_SOFTWARE'] ?? 'Unknown'; ?>
        </div>

        <h2>1. Verificación de Archivos</h2>
        
        <?php
        $authManagerFile = SRAY_WPC_PLUGIN_DIR . 'modules/RemoteConnection/Services/RemoteAuthManager.php';
        $backupFile = SRAY_WPC_PLUGIN_DIR . 'modules/RemoteConnection/Services/RemoteAuthManager.php.backup';
        $htaccessFile = SRAY_WPC_PLUGIN_DIR . '.htaccess';
        
        $filesOk = true;
        ?>
        
        <div class="test-result <?php echo file_exists($authManagerFile) ? 'test-passed' : 'test-failed'; ?>">
            <strong><?php echo file_exists($authManagerFile) ? '✅' : '❌'; ?> RemoteAuthManager.php</strong><br>
            <?php
            if (file_exists($authManagerFile)) {
                $content = file_get_contents($authManagerFile);
                $hasNewMethod = strpos($content, 'getAuthorizationHeader') !== false;
                $hasUpdatedAuth = strpos($content, '$this->getAuthorizationHeader()') !== false;
                
                if ($hasNewMethod && $hasUpdatedAuth) {
                    echo "Método getAuthorizationHeader(): <span style='color:green'>✓ ENCONTRADO</span><br>";
                    echo "Método authenticate() actualizado: <span style='color:green'>✓ CORRECTO</span>";
                } else {
                    echo "❌ El archivo no contiene las correcciones necesarias";
                    $filesOk = false;
                }
            } else {
                echo "El archivo no existe";
                $filesOk = false;
            }
            ?>
        </div>

        <div class="test-result <?php echo file_exists($backupFile) ? 'test-passed' : 'test-failed'; ?>">
            <strong><?php echo file_exists($backupFile) ? '✅' : '❌'; ?> Backup del archivo original</strong><br>
            <?php
            if (file_exists($backupFile)) {
                echo "Backup creado: " . basename($backupFile);
            } else {
                echo "No se encontró el backup";
            }
            ?>
        </div>

        <div class="test-result <?php echo file_exists($htaccessFile) ? 'test-passed' : 'test-failed'; ?>">
            <strong><?php echo file_exists($htaccessFile) ? '✅' : '⚠️'; ?> Archivo .htaccess</strong><br>
            <?php
            if (file_exists($htaccessFile)) {
                $htaccess = file_get_contents($htaccessFile);
                if (strpos($htaccess, 'HTTP_AUTHORIZATION') !== false) {
                    echo "Configuración para Authorization header: <span style='color:green'>✓ CONFIGURADO</span>";
                } else {
                    echo "⚠️ El .htaccess existe pero no contiene la configuración necesaria";
                }
            } else {
                echo "⚠️ No se encontró .htaccess (puede no ser necesario en tu configuración)";
            }
            ?>
        </div>

        <?php if ($filesOk): ?>
            <h2>2. Test de Conexión</h2>
            
            <?php
            // Obtener API key de prueba
            global $wpdb;
            $apiKey = $wpdb->get_row("
                SELECT api_key, name, status 
                FROM {$wpdb->prefix}sray_wpc_api_keys 
                WHERE status = 'active' 
                ORDER BY id DESC 
                LIMIT 1
            ", ARRAY_A);
            
            if (!$apiKey) {
                echo '<div class="status error">❌ No hay API keys activas en la base de datos</div>';
            } else {
                echo '<div class="status success">✅ API Key encontrada: ' . $apiKey['name'] . '</div>';
                
                // TEST 1: /auth/verify
                $siteUrl = get_site_url();
                $authUrl = $siteUrl . '/wp-json/sray-wp-cloner/v1/auth/verify';
                
                echo '<h3>Test 1: Endpoint /auth/verify</h3>';
                
                $response = wp_remote_post($authUrl, [
                    'timeout' => 10,
                    'headers' => [
                        'Content-Type' => 'application/json',
                    ],
                    'body' => json_encode([
                        'api_key' => $apiKey['api_key'],
                    ]),
                ]);
                
                $test1Passed = false;
                if (!is_wp_error($response)) {
                    $code = wp_remote_retrieve_response_code($response);
                    $body = wp_remote_retrieve_body($response);
                    $test1Passed = ($code === 200);
                    
                    echo '<div class="test-result ' . ($test1Passed ? 'test-passed' : 'test-failed') . '">';
                    echo '<strong>' . ($test1Passed ? '✅' : '❌') . ' Test /auth/verify</strong><br>';
                    echo 'Código: ' . $code . '<br>';
                    echo '<pre>' . htmlspecialchars(substr($body, 0, 200)) . '</pre>';
                    echo '</div>';
                } else {
                    echo '<div class="test-result test-failed">';
                    echo '<strong>❌ Test /auth/verify</strong><br>';
                    echo 'Error: ' . $response->get_error_message();
                    echo '</div>';
                }
                
                // TEST 2: /site/info (el que estaba fallando)
                echo '<h3>Test 2: Endpoint /site/info (con Authorization header)</h3>';
                
                $infoUrl = $siteUrl . '/wp-json/sray-wp-cloner/v1/site/info';
                
                $response = wp_remote_get($infoUrl, [
                    'timeout' => 10,
                    'headers' => [
                        'Authorization' => 'Bearer ' . $apiKey['api_key'],
                        'Accept' => 'application/json',
                    ],
                ]);
                
                $test2Passed = false;
                if (!is_wp_error($response)) {
                    $code = wp_remote_retrieve_response_code($response);
                    $body = wp_remote_retrieve_body($response);
                    $test2Passed = ($code === 200);
                    
                    echo '<div class="test-result ' . ($test2Passed ? 'test-passed' : 'test-failed') . '">';
                    echo '<strong>' . ($test2Passed ? '✅' : '❌') . ' Test /site/info</strong><br>';
                    echo 'Código: ' . $code . '<br>';
                    
                    if ($test2Passed) {
                        $data = json_decode($body, true);
                        echo '<strong>🎉 ¡LA CORRECCIÓN FUNCIONA!</strong><br>';
                        echo 'Sitio: ' . ($data['site_name'] ?? 'N/A') . '<br>';
                        echo 'URL: ' . ($data['site_url'] ?? 'N/A');
                    } else {
                        echo '<pre>' . htmlspecialchars($body) . '</pre>';
                        echo '<strong>⚠️ Aún hay un problema. Revisa los logs.</strong>';
                    }
                    echo '</div>';
                } else {
                    echo '<div class="test-result test-failed">';
                    echo '<strong>❌ Test /site/info</strong><br>';
                    echo 'Error: ' . $response->get_error_message();
                    echo '</div>';
                }
                
                // Resumen final
                if ($test1Passed && $test2Passed) {
                    echo '<div class="status success">';
                    echo '<h2>🎉 ¡CORRECCIÓN EXITOSA!</h2>';
                    echo '<p>Todos los tests pasaron correctamente. El problema de autenticación está resuelto.</p>';
                    echo '</div>';
                } elseif ($test1Passed && !$test2Passed) {
                    echo '<div class="status error">';
                    echo '<h2>⚠️ Problema Parcialmente Resuelto</h2>';
                    echo '<p>El endpoint /auth/verify funciona, pero /site/info aún falla.</p>';
                    echo '<p>Revisa los logs en: <code>storage/logs/sray-wpc-' . date('Y-m-d') . '.log</code></p>';
                    echo '</div>';
                } else {
                    echo '<div class="status error">';
                    echo '<h2>❌ Aún hay Problemas</h2>';
                    echo '<p>Los tests no pasaron. Revisa la configuración del servidor.</p>';
                    echo '</div>';
                }
            }
            ?>
            
        <?php else: ?>
            <div class="status error">
                <strong>❌ ERROR:</strong> Los archivos no están correctamente modificados. 
                Ejecuta primero el script de corrección.
            </div>
        <?php endif; ?>

        <h2>Acciones</h2>
        <a href="test-connection-direct.php" class="button" target="_blank">▶️ Ejecutar Test Completo</a>
        <a href="<?php echo admin_url('admin.php?page=sray-wpc-remote'); ?>" class="button">⚙️ Panel de Conexiones</a>
        
        <h2>Logs para Debugging</h2>
        <p>Si hay problemas, revisa:</p>
        <ul>
            <li><code>storage/logs/sray-wpc-<?php echo date('Y-m-d'); ?>.log</code></li>
            <li><code>wp-content/debug.log</code> (si WP_DEBUG está habilitado)</li>
        </ul>
    </div>
</body>
</html>
