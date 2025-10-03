<?php
/**
 * Script de Verificación del Módulo RemoteConnection V2.0
 * 
 * Este script verifica que todos los archivos y servicios estén correctamente instalados.
 * 
 * Uso: Navega a esta URL en tu navegador:
 * http://tu-sitio.test/wp-content/plugins/sray-wp-cloner/modules/RemoteConnection/verify.php
 * 
 * @package SrayWpCloner
 */

// Seguridad básica
if (!isset($_SERVER['HTTP_HOST'])) {
    die('Este script solo puede ejecutarse vía web');
}

// Definir constantes necesarias
define('SRAY_WPC_MODULE_DIR', __DIR__);

?>
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verificación RemoteConnection V2.0</title>
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }
        .container {
            max-width: 900px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
        }
        .header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 40px;
            text-align: center;
        }
        .header h1 {
            font-size: 32px;
            margin-bottom: 10px;
        }
        .header p {
            opacity: 0.9;
            font-size: 16px;
        }
        .content {
            padding: 40px;
        }
        .section {
            margin-bottom: 40px;
        }
        .section h2 {
            font-size: 22px;
            color: #1d2327;
            margin-bottom: 20px;
            padding-bottom: 10px;
            border-bottom: 2px solid #f0f0f1;
        }
        .check-item {
            display: flex;
            align-items: center;
            padding: 12px 16px;
            margin-bottom: 8px;
            border-radius: 6px;
            background: #f9f9f9;
        }
        .check-item.success {
            background: #e7f5ec;
            border-left: 4px solid #2ab566;
        }
        .check-item.error {
            background: #fce8e8;
            border-left: 4px solid #d63638;
        }
        .check-icon {
            width: 24px;
            height: 24px;
            margin-right: 12px;
            font-size: 18px;
            font-weight: bold;
        }
        .check-icon.success { color: #2ab566; }
        .check-icon.error { color: #d63638; }
        .check-label {
            flex: 1;
            font-size: 14px;
            color: #1d2327;
        }
        .check-detail {
            font-size: 12px;
            color: #646970;
            margin-left: 36px;
            margin-top: 4px;
        }
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-top: 30px;
        }
        .stat-card {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 24px;
            border-radius: 8px;
            text-align: center;
        }
        .stat-value {
            font-size: 36px;
            font-weight: bold;
            margin-bottom: 8px;
        }
        .stat-label {
            font-size: 14px;
            opacity: 0.9;
        }
        .summary {
            margin-top: 40px;
            padding: 24px;
            border-radius: 8px;
            text-align: center;
        }
        .summary.success {
            background: #e7f5ec;
            border: 2px solid #2ab566;
        }
        .summary.error {
            background: #fce8e8;
            border: 2px solid #d63638;
        }
        .summary h3 {
            font-size: 24px;
            margin-bottom: 10px;
        }
        .summary.success h3 { color: #1d7a3e; }
        .summary.error h3 { color: #b32d2e; }
        .code-block {
            background: #2d2d2d;
            color: #f8f8f2;
            padding: 16px;
            border-radius: 6px;
            font-family: 'Courier New', monospace;
            font-size: 13px;
            overflow-x: auto;
            margin-top: 12px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>🔍 Verificación del Módulo</h1>
            <p>RemoteConnection V2.0 - Sistema de Diagnóstico</p>
        </div>
        
        <div class="content">
            <?php
            $checks = [];
            $errors = [];
            $warnings = [];
            
            // ==================== VERIFICAR ARCHIVOS ====================
            echo '<div class="section">';
            echo '<h2>📁 Verificación de Archivos</h2>';
            
            $requiredFiles = [
                'RemoteConnectionModule.php' => 'Módulo principal',
                'Controllers/RemoteConnectionController.php' => 'Controlador principal',
                'Services/EncryptionService.php' => 'Servicio de encriptación',
                'Services/AuthenticationService.php' => 'Servicio de autenticación',
                'Services/ApiClientService.php' => 'Cliente API',
                'Services/ConnectionManager.php' => 'Gestor de conexiones',
                'Services/SyncService.php' => 'Servicio de sincronización',
                'Services/HealthMonitor.php' => 'Monitor de salud',
                'Views/main.php' => 'Vista principal',
                'assets/remote-connection.css' => 'Estilos CSS',
                'assets/remote-connection.js' => 'JavaScript',
                'README.md' => 'Documentación',
            ];
            
            foreach ($requiredFiles as $file => $description) {
                $path = SRAY_WPC_MODULE_DIR . '/' . $file;
                $exists = file_exists($path);
                $checks[] = $exists;
                
                $class = $exists ? 'success' : 'error';
                $icon = $exists ? '✓' : '✗';
                
                echo '<div class="check-item ' . $class . '">';
                echo '<span class="check-icon ' . $class . '">' . $icon . '</span>';
                echo '<span class="check-label">' . htmlspecialchars($description) . '</span>';
                echo '</div>';
                
                if ($exists) {
                    $size = filesize($path);
                    $lines = count(file($path));
                    echo '<div class="check-detail">Tamaño: ' . number_format($size) . ' bytes | Líneas: ' . number_format($lines) . '</div>';
                } else {
                    $errors[] = "Archivo faltante: $file";
                }
            }
            
            echo '</div>';
            
            // ==================== VERIFICAR ESTRUCTURA ====================
            echo '<div class="section">';
            echo '<h2>🏗️ Verificación de Estructura</h2>';
            
            $requiredDirs = [
                'Controllers' => 'Directorio de controladores',
                'Services' => 'Directorio de servicios',
                'Views' => 'Directorio de vistas',
                'assets' => 'Directorio de assets',
            ];
            
            foreach ($requiredDirs as $dir => $description) {
                $path = SRAY_WPC_MODULE_DIR . '/' . $dir;
                $exists = is_dir($path);
                $checks[] = $exists;
                
                $class = $exists ? 'success' : 'error';
                $icon = $exists ? '✓' : '✗';
                
                echo '<div class="check-item ' . $class . '">';
                echo '<span class="check-icon ' . $class . '">' . $icon . '</span>';
                echo '<span class="check-label">' . htmlspecialchars($description) . '</span>';
                echo '</div>';
                
                if ($exists) {
                    $fileCount = count(glob($path . '/*'));
                    echo '<div class="check-detail">Archivos dentro: ' . $fileCount . '</div>';
                } else {
                    $errors[] = "Directorio faltante: $dir";
                }
            }
            
            echo '</div>';
            
            // ==================== VERIFICAR CONTENIDO DE CLASES ====================
            echo '<div class="section">';
            echo '<h2>🔧 Verificación de Clases</h2>';
            
            $moduleFile = SRAY_WPC_MODULE_DIR . '/RemoteConnectionModule.php';
            if (file_exists($moduleFile)) {
                $content = file_get_contents($moduleFile);
                
                $classChecks = [
                    'class RemoteConnectionModule extends BaseModule' => 'Clase principal definida',
                    'public function register()' => 'Método register() implementado',
                    'public function boot()' => 'Método boot() implementado',
                    'remote.encryption' => 'Servicio de encriptación registrado',
                    'remote.auth' => 'Servicio de autenticación registrado',
                    'remote.api_client' => 'Cliente API registrado',
                    'remote.connection_manager' => 'Gestor de conexiones registrado',
                ];
                
                foreach ($classChecks as $needle => $description) {
                    $exists = strpos($content, $needle) !== false;
                    $checks[] = $exists;
                    
                    $class = $exists ? 'success' : 'error';
                    $icon = $exists ? '✓' : '✗';
                    
                    echo '<div class="check-item ' . $class . '">';
                    echo '<span class="check-icon ' . $class . '">' . $icon . '</span>';
                    echo '<span class="check-label">' . htmlspecialchars($description) . '</span>';
                    echo '</div>';
                    
                    if (!$exists) {
                        $errors[] = "Falta en módulo: $description";
                    }
                }
            } else {
                $errors[] = "No se puede verificar el módulo principal (archivo no encontrado)";
            }
            
            echo '</div>';
            
            // ==================== ESTADÍSTICAS ====================
            echo '<div class="section">';
            echo '<h2>📊 Estadísticas del Módulo</h2>';
            
            $totalFiles = 0;
            $totalLines = 0;
            $totalSize = 0;
            
            $iterator = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator(SRAY_WPC_MODULE_DIR, RecursiveDirectoryIterator::SKIP_DOTS)
            );
            
            foreach ($iterator as $file) {
                if ($file->isFile() && $file->getExtension() === 'php') {
                    $totalFiles++;
                    $totalSize += $file->getSize();
                    $totalLines += count(file($file->getPathname()));
                }
            }
            
            echo '<div class="stats-grid">';
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . $totalFiles . '</div>';
            echo '<div class="stat-label">Archivos PHP</div>';
            echo '</div>';
            
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . number_format($totalLines) . '</div>';
            echo '<div class="stat-label">Líneas de Código</div>';
            echo '</div>';
            
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . number_format($totalSize / 1024, 1) . 'KB</div>';
            echo '<div class="stat-label">Tamaño Total</div>';
            echo '</div>';
            
            $successRate = (count(array_filter($checks)) / count($checks)) * 100;
            echo '<div class="stat-card">';
            echo '<div class="stat-value">' . number_format($successRate, 1) . '%</div>';
            echo '<div class="stat-label">Completitud</div>';
            echo '</div>';
            echo '</div>';
            
            echo '</div>';
            
            // ==================== RESUMEN FINAL ====================
            $allSuccess = count($errors) === 0;
            $summaryClass = $allSuccess ? 'success' : 'error';
            $summaryIcon = $allSuccess ? '✓' : '✗';
            $summaryTitle = $allSuccess ? '¡Módulo Verificado Correctamente!' : 'Se Encontraron Problemas';
            $summaryMessage = $allSuccess 
                ? 'Todos los archivos y configuraciones están en su lugar. El módulo RemoteConnection V2.0 está listo para usarse.'
                : 'Algunos archivos o configuraciones están faltando. Revisa los errores arriba.';
            
            echo '<div class="summary ' . $summaryClass . '">';
            echo '<h3>' . $summaryIcon . ' ' . $summaryTitle . '</h3>';
            echo '<p>' . $summaryMessage . '</p>';
            
            if (!$allSuccess && !empty($errors)) {
                echo '<div class="code-block">';
                echo '<strong>Errores encontrados:</strong><br>';
                foreach ($errors as $error) {
                    echo '• ' . htmlspecialchars($error) . '<br>';
                }
                echo '</div>';
            }
            
            if ($allSuccess) {
                echo '<div class="code-block">';
                echo '<strong>Próximo paso:</strong><br>';
                echo '1. Ve a WP Admin → WP Cloner → Remote Connections<br>';
                echo '2. Genera tu primera API Key<br>';
                echo '3. Crea tu primera conexión<br>';
                echo '<br>';
                echo '<strong>Documentación:</strong><br>';
                echo 'Lee el README.md para instrucciones detalladas';
                echo '</div>';
            }
            
            echo '</div>';
            ?>
            
        </div>
    </div>
</body>
</html>
