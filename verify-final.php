<?php
/**
 * Verificación Final - Sistema de Autenticación Completo
 * 
 * Ejecutar desde: http://sonic.test/wp-content/plugins/sray-wp-cloner/verify-final.php
 */

// Cargar WordPress
require_once('../../../wp-load.php');

// Limpiar cache de opcache si existe
if (function_exists('opcache_reset')) {
    opcache_reset();
}

header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html>
<head>
    <title>Verificación Final - Sistema Corregido</title>
    <style>
        body { font-family: system-ui; max-width: 1000px; margin: 40px auto; padding: 20px; background: #f5f5f5; }
        .container { background: white; padding: 30px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1 { color: #2c3e50; border-bottom: 3px solid #3498db; padding-bottom: 10px; }
        .status { padding: 15px; margin: 15px 0; border-radius: 5px; }
        .success { background: #d4edda; border: 1px solid #c3e6cb; color: #155724; }
        .error { background: #f8d7da; border: 1px solid #f5c6cb; color: #721c24; }
        .warning { background: #fff3cd; border: 1px solid #ffeaa7; color: #856404; }
        .info { background: #d1ecf1; border: 1px solid #bee5eb; color: #0c5460; }
        pre { background: #f8f9fa; padding: 15px; border-radius: 5px; overflow-x: auto; }
        .button { display: inline-block; padding: 10px 20px; background: #3498db; color: white; text-decoration: none; border-radius: 5px; margin: 5px; }
        .button:hover { background: #2980b9; }
        .step { margin: 20px 0; padding: 20px; background: #f8f9fa; border-left: 4px solid #3498db; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🎯 Verificación Final del Sistema</h1>
        
        <?php
        // Test 1: Verificar archivos modificados
        echo '<div class="step">';
        echo '<h2>1. Verificación de Archivos Modificados</h2>';
        
        $authManagerFile = SRAY_WPC_PLUGIN_DIR . 'modules/RemoteConnection/Services/RemoteAuthManager.php';
        $moduleFile = SRAY_WPC_PLUGIN_DIR . 'modules/RemoteConnection/RemoteConnectionModule.php';
        
        $authManagerContent = file_get_contents($authManagerFile);
        $moduleContent = file_get_contents($moduleFile);
        
        $checks = [
            'RemoteAuthManager tiene getAuthorizationHeader()' => strpos($authManagerContent, 'getAuthorizationHeader') !== false,
            'RemoteAuthManager usa $this->getAuthorizationHeader()' => strpos($authManagerContent, '$this->getAuthorizationHeader()') !== false,
            'RemoteConnectionModule tiene logging mejorado' => strpos($moduleContent, 'AJAX Test Connection - URL:') !== false,
            'RemoteConnectionModule verifica resultado correctamente' => strpos($moduleContent, "isset(\$result['success'])") !== false,
        ];
        
        $allGood = true;
        foreach ($checks as $check => $passed) {
            if ($passed) {
                echo "<div class='status success'>✅ $check</div>";
            } else {
                echo "<div class='status error'>❌ $check</div>";
                $allGood = false;
            }
        }
        echo '</div>';
        
        if (!$allGood) {
            echo '<div class="status error"><strong>ERROR:</strong> Los archivos no están correctamente modificados. Verifica que los cambios se aplicaron correctamente.</div>';
            die();
        }
        
        // Test 2: Ejecutar test de conexión real
        echo '<div class="step">';
        echo '<h2>2. Test de Conexión Real</h2>';
        
        global $wpdb;
        $apiKey = $wpdb->get_row("
            SELECT api_key, name, status 
            FROM {$wpdb->prefix}sray_wpc_api_keys 
            WHERE status = 'active' 
            ORDER BY id DESC 
            LIMIT 1
        ", ARRAY_A);
        
        if (!$apiKey) {
            echo '<div class="status error">❌ No hay API keys activas</div>';
        } else {
            echo '<div class="status info">📍 Usando API Key: ' . $apiKey['name'] . '</div>';
            
            $plugin = \SrayWpCloner\Core\Plugin::getInstance();
            $container = $plugin->getContainer();
            $connectionManager = $container->get('remote.connection_manager');
            
            $siteUrl = get_site_url();
            $result = $connectionManager->testConnection($siteUrl, $apiKey['api_key']);
            
            echo '<pre>Resultado del test:
' . print_r($result, true) . '</pre>';
            
            if ($result['success']) {
                echo '<div class="status success">';
                echo '<h3>✅ CONEXIÓN EXITOSA</h3>';
                echo 'Sitio: ' . ($result['site_info']['site_name'] ?? 'Unknown') . '<br>';
                echo 'URL: ' . ($result['site_info']['site_url'] ?? 'Unknown') . '<br>';
                echo 'WP Version: ' . ($result['site_info']['wp_version'] ?? 'Unknown') . '<br>';
                echo 'Plugin Version: ' . ($result['site_info']['plugin_version'] ?? 'Unknown') . '<br>';
                echo 'Latencia: ' . ($result['latency'] ?? 0) . 'ms';
                echo '</div>';
            } else {
                echo '<div class="status error">';
                echo '<h3>❌ CONEXIÓN FALLIDA</h3>';
                echo 'Error: ' . ($result['error'] ?? $result['message'] ?? 'Unknown error');
                echo '</div>';
            }
        }
        echo '</div>';
        
        // Test 3: Instrucciones para test manual
        echo '<div class="step">';
        echo '<h2>3. Test Manual con JavaScript</h2>';
        
        if ($apiKey) {
            echo '<div class="status info">';
            echo '<p>Abre la consola del navegador (F12) y ejecuta este comando:</p>';
            echo '<pre style="background: #282c34; color: #abb2bf; padding: 15px; border-radius: 5px;">';
            echo htmlspecialchars("
jQuery.ajax({
    url: '" . admin_url('admin-ajax.php') . "',
    type: 'POST',
    data: {
        action: 'sray_wpc_test_connection',
        nonce: '" . wp_create_nonce('sray_wpc_remote') . "',
        url: '" . $siteUrl . "',
        api_key: '" . $apiKey['api_key'] . "'
    },
    success: function(response) {
        console.log('✅ SUCCESS:', response);
        if (response.success) {
            console.log('Site:', response.data.site_info.site_name);
            console.log('Latency:', response.data.latency + 'ms');
        }
    },
    error: function(xhr, status, error) {
        console.error('❌ ERROR:', error);
        console.error('Response:', xhr.responseText);
    }
});
");
            echo '</pre>';
            echo '</div>';
        }
        echo '</div>';
        
        // Test 4: Verificar logs recientes
        echo '<div class="step">';
        echo '<h2>4. Logs Recientes</h2>';
        $logFile = SRAY_WPC_PLUGIN_DIR . 'storage/logs/sray-wpc-' . date('Y-m-d') . '.log';
        
        if (file_exists($logFile)) {
            $logs = file($logFile);
            $recentLogs = array_slice($logs, -20); // Últimas 20 líneas
            
            echo '<pre>';
            foreach ($recentLogs as $log) {
                echo htmlspecialchars($log);
            }
            echo '</pre>';
        } else {
            echo '<div class="status info">No hay logs de hoy</div>';
        }
        echo '</div>';
        ?>
        
        <div class="step">
            <h2>🔄 Pasos Siguientes</h2>
            
            <ol>
                <li><strong>Limpia el caché del navegador</strong> - Presiona Ctrl+F5 (o Cmd+Shift+R en Mac)</li>
                <li><strong>Recarga la página de Remote Connections</strong> en el WordPress admin</li>
                <li><strong>Abre las herramientas de desarrollo</strong> (F12) en la pestaña Console</li>
                <li><strong>Intenta crear una nueva conexión</strong> y haz clic en "Test Connection"</li>
                <li><strong>Revisa la consola</strong> para ver si hay errores de JavaScript</li>
            </ol>
            
            <a href="<?php echo admin_url('admin.php?page=sray-wpc-remote'); ?>" class="button">
                🔗 Ir a Remote Connections
            </a>
            
            <a href="test-connection-direct.php" class="button" target="_blank">
                🧪 Ejecutar Test Directo
            </a>
        </div>
        
        <div class="status <?php echo $result['success'] ? 'success' : 'warning'; ?>">
            <h3>Resumen</h3>
            <?php if ($result['success']): ?>
                <p>✅ El backend funciona correctamente. Si el botón "Test Connection" en el formulario sigue fallando:</p>
                <ul>
                    <li>Limpia el caché del navegador (Ctrl+F5)</li>
                    <li>Verifica la consola JavaScript (F12)</li>
                    <li>Asegúrate de que no hay errores de red en las herramientas de desarrollo</li>
                </ul>
            <?php else: ?>
                <p>⚠️ Hay un problema en el test de conexión. Revisa los logs arriba para más detalles.</p>
            <?php endif; ?>
        </div>
        
        <div class="status info">
            <h3>📝 Cambios Aplicados</h3>
            <ol>
                <li><strong>RemoteAuthManager.php</strong> - Método authenticate() mejorado con getAuthorizationHeader()</li>
                <li><strong>RemoteAuthManager.php</strong> - Nuevo método getAuthorizationHeader() con 5 fallbacks</li>
                <li><strong>RemoteConnectionModule.php</strong> - Método ajaxTestConnection() mejorado con logging</li>
                <li><strong>.htaccess</strong> - Reglas para Apache agregadas</li>
            </ol>
        </div>
    </div>
</body>
</html>
