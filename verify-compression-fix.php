<?php
/**
 * Script de Verificación: Compresión y Sincronización
 * 
 * Verifica que las correcciones de compresión funcionan correctamente
 * 
 * Uso: Acceder a través del navegador
 * URL: http://tu-sitio.test/wp-content/plugins/sray-wp-cloner/verify-compression-fix.php
 */

// Cargar WordPress
require_once __DIR__ . '/../../../wp-load.php';

// Solo admins
if (!current_user_can('manage_options')) {
    die('Acceso denegado');
}

// Estilos
?>
<!DOCTYPE html>
<html>
<head>
    <title>Verificación de Correcciones de Compresión</title>
    <style>
        body {
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            max-width: 1200px;
            margin: 40px auto;
            padding: 20px;
            background: #f0f0f1;
        }
        .container {
            background: white;
            padding: 30px;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.1);
        }
        h1 {
            color: #1d2327;
            border-bottom: 2px solid #2271b1;
            padding-bottom: 10px;
        }
        h2 {
            color: #2c3338;
            margin-top: 30px;
            border-left: 4px solid #2271b1;
            padding-left: 15px;
        }
        .test-section {
            margin: 20px 0;
            padding: 15px;
            background: #f6f7f7;
            border-radius: 4px;
        }
        .success {
            color: #00a32a;
            font-weight: bold;
        }
        .success::before {
            content: "✓ ";
        }
        .error {
            color: #d63638;
            font-weight: bold;
        }
        .error::before {
            content: "✗ ";
        }
        .warning {
            color: #dba617;
            font-weight: bold;
        }
        .warning::before {
            content: "⚠ ";
        }
        .info {
            color: #2271b1;
        }
        .code {
            background: #1e1e1e;
            color: #d4d4d4;
            padding: 15px;
            border-radius: 4px;
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            overflow-x: auto;
            margin: 10px 0;
        }
        .button {
            background: #2271b1;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            text-decoration: none;
            display: inline-block;
            margin: 5px;
        }
        .button:hover {
            background: #135e96;
        }
        table {
            width: 100%;
            border-collapse: collapse;
            margin: 15px 0;
        }
        th, td {
            padding: 10px;
            text-align: left;
            border-bottom: 1px solid #ddd;
        }
        th {
            background: #f6f7f7;
            font-weight: 600;
        }
        .stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin: 20px 0;
        }
        .stat-box {
            background: #f6f7f7;
            padding: 15px;
            border-radius: 4px;
            text-align: center;
        }
        .stat-value {
            font-size: 24px;
            font-weight: bold;
            color: #2271b1;
        }
        .stat-label {
            font-size: 12px;
            color: #646970;
            margin-top: 5px;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 Verificación de Correcciones de Compresión</h1>
        
        <?php
        // Inicializar resultados
        $results = [
            'passed' => 0,
            'failed' => 0,
            'warnings' => 0,
        ];
        
        echo '<div class="stats">';
        
        // TEST 1: Verificar que el archivo DatabaseExporter existe y es correcto
        echo '<div class="test-section">';
        echo '<h2>1. Verificación de Archivos</h2>';
        
        $exporterPath = SRAY_WPC_PLUGIN_DIR . 'modules/DatabaseSync/Services/DatabaseExporter.php';
        if (file_exists($exporterPath)) {
            echo '<p class="success">DatabaseExporter.php encontrado</p>';
            $results['passed']++;
            
            // Verificar que contiene las correcciones
            $content = file_get_contents($exporterPath);
            
            $checks = [
                'compressFile(): string' => 'Método compressFile retorna string',
                'clearstatcache' => 'Limpieza de caché implementada',
                'finally {' => 'Bloque finally implementado',
                'Starting compression:' => 'Logging de compresión mejorado',
                'substr(uniqid(), -6)' => 'IDs únicos implementados',
            ];
            
            foreach ($checks as $needle => $description) {
                if (strpos($content, $needle) !== false) {
                    echo '<p class="success">' . $description . '</p>';
                    $results['passed']++;
                } else {
                    echo '<p class="error">' . $description . ' - NO ENCONTRADO</p>';
                    $results['failed']++;
                }
            }
        } else {
            echo '<p class="error">DatabaseExporter.php NO encontrado</p>';
            $results['failed']++;
        }
        echo '</div>';
        
        // TEST 2: Verificar directorios
        echo '<div class="test-section">';
        echo '<h2>2. Verificación de Directorios</h2>';
        
        $dirs = [
            'storage/exports' => 'Directorio de exportaciones',
            'storage/imports' => 'Directorio de importaciones',
            'storage/logs' => 'Directorio de logs',
        ];
        
        foreach ($dirs as $dir => $description) {
            $fullPath = SRAY_WPC_PLUGIN_DIR . $dir;
            if (file_exists($fullPath)) {
                $writable = is_writable($fullPath);
                if ($writable) {
                    echo '<p class="success">' . $description . ' - Existe y es escribible</p>';
                    $results['passed']++;
                } else {
                    echo '<p class="warning">' . $description . ' - Existe pero NO es escribible</p>';
                    $results['warnings']++;
                }
            } else {
                echo '<p class="error">' . $description . ' - NO existe</p>';
                $results['failed']++;
            }
        }
        echo '</div>';
        
        // TEST 3: Verificar extensión gzip
        echo '<div class="test-section">';
        echo '<h2>3. Verificación de Extensión gzip</h2>';
        
        if (function_exists('gzopen')) {
            echo '<p class="success">Extensión gzip disponible</p>';
            $results['passed']++;
            
            // Test de compresión
            $testFile = SRAY_WPC_PLUGIN_DIR . 'storage/exports/test-compression-' . time() . '.txt';
            $testContent = 'Test de compresión - ' . str_repeat('ABCDEFGHIJ', 1000);
            file_put_contents($testFile, $testContent);
            
            $source = fopen($testFile, 'rb');
            $dest = gzopen($testFile . '.gz', 'wb9');
            
            if ($source && $dest) {
                while (!feof($source)) {
                    $chunk = fread($source, 1024);
                    gzwrite($dest, $chunk);
                }
                fclose($source);
                gzclose($dest);
                
                if (file_exists($testFile . '.gz') && filesize($testFile . '.gz') > 0) {
                    echo '<p class="success">Test de compresión exitoso</p>';
                    $originalSize = filesize($testFile);
                    $compressedSize = filesize($testFile . '.gz');
                    $ratio = round(($compressedSize / $originalSize) * 100, 2);
                    echo '<p class="info">Original: ' . size_format($originalSize) . ' | Comprimido: ' . size_format($compressedSize) . ' (' . $ratio . '%)</p>';
                    $results['passed']++;
                    
                    // Limpiar
                    unlink($testFile);
                    unlink($testFile . '.gz');
                } else {
                    echo '<p class="error">Test de compresión falló</p>';
                    $results['failed']++;
                }
            } else {
                echo '<p class="error">No se pudo abrir archivos para test</p>';
                $results['failed']++;
            }
        } else {
            echo '<p class="error">Extensión gzip NO disponible</p>';
            $results['failed']++;
        }
        echo '</div>';
        
        // TEST 4: Verificar archivos de log
        echo '<div class="test-section">';
        echo '<h2>4. Verificación de Logs Recientes</h2>';
        
        $logDir = SRAY_WPC_PLUGIN_DIR . 'storage/logs/';
        $logFile = $logDir . 'sray-wpc-' . date('Y-m-d') . '.log';
        
        if (file_exists($logFile)) {
            echo '<p class="success">Log de hoy encontrado</p>';
            $results['passed']++;
            
            // Verificar últimas entradas
            $logContent = file_get_contents($logFile);
            $lines = explode("\n", $logContent);
            $recentLines = array_slice($lines, -20);
            
            echo '<div class="code">';
            echo '<strong>Últimas 20 líneas del log:</strong><br>';
            foreach ($recentLines as $line) {
                if (!empty(trim($line))) {
                    // Colorear según tipo
                    if (strpos($line, '[ERROR]') !== false) {
                        echo '<span style="color: #f48771;">' . htmlspecialchars($line) . '</span><br>';
                    } elseif (strpos($line, '[WARNING]') !== false) {
                        echo '<span style="color: #dcdcaa;">' . htmlspecialchars($line) . '</span><br>';
                    } else {
                        echo htmlspecialchars($line) . '<br>';
                    }
                }
            }
            echo '</div>';
        } else {
            echo '<p class="warning">No hay log de hoy todavía</p>';
            $results['warnings']++;
        }
        echo '</div>';
        
        // TEST 5: Verificar archivos recientes en exports
        echo '<div class="test-section">';
        echo '<h2>5. Archivos de Exportación Recientes</h2>';
        
        $exportDir = SRAY_WPC_PLUGIN_DIR . 'storage/exports/';
        $files = glob($exportDir . '*.{sql,gz}', GLOB_BRACE);
        
        if (!empty($files)) {
            // Ordenar por fecha de modificación
            usort($files, function($a, $b) {
                return filemtime($b) - filemtime($a);
            });
            
            // Mostrar últimos 10
            $recentFiles = array_slice($files, 0, 10);
            
            echo '<table>';
            echo '<thead><tr><th>Archivo</th><th>Tamaño</th><th>Fecha</th><th>Tipo</th></tr></thead>';
            echo '<tbody>';
            
            foreach ($recentFiles as $file) {
                $filename = basename($file);
                $size = size_format(filesize($file), 2);
                $date = date('Y-m-d H:i:s', filemtime($file));
                $ext = pathinfo($file, PATHINFO_EXTENSION);
                $type = ($ext === 'gz') ? 'Comprimido' : 'SQL';
                
                echo '<tr>';
                echo '<td>' . htmlspecialchars($filename) . '</td>';
                echo '<td>' . $size . '</td>';
                echo '<td>' . $date . '</td>';
                echo '<td>' . $type . '</td>';
                echo '</tr>';
            }
            
            echo '</tbody></table>';
            
            // Verificar que hay archivos .gz
            $gzFiles = array_filter($recentFiles, function($file) {
                return pathinfo($file, PATHINFO_EXTENSION) === 'gz';
            });
            
            if (count($gzFiles) > 0) {
                echo '<p class="success">Se encontraron ' . count($gzFiles) . ' archivos comprimidos (.gz)</p>';
                $results['passed']++;
            } else {
                echo '<p class="warning">No se encontraron archivos comprimidos recientes</p>';
                $results['warnings']++;
            }
            
            // Verificar que NO hay archivos .sql sin comprimir recientes
            $sqlFiles = array_filter($recentFiles, function($file) {
                return pathinfo($file, PATHINFO_EXTENSION) === 'sql';
            });
            
            if (count($sqlFiles) === 0) {
                echo '<p class="success">No hay archivos .sql sin comprimir (correcto)</p>';
                $results['passed']++;
            } else {
                echo '<p class="warning">Hay ' . count($sqlFiles) . ' archivos .sql sin comprimir</p>';
                $results['warnings']++;
            }
            
        } else {
            echo '<p class="warning">No hay archivos de exportación</p>';
            $results['warnings']++;
        }
        echo '</div>';
        
        // TEST 6: Simular exportación
        echo '<div class="test-section">';
        echo '<h2>6. Test de Exportación</h2>';
        
        try {
            // Cargar el container a través de Plugin
            $plugin = \SrayWpCloner\Core\Plugin::getInstance();
            $container = $plugin->getContainer();
            
            if ($container->has('database_sync.exporter')) {
                $exporter = $container->get('database_sync.exporter');
                
                echo '<p class="info">Iniciando exportación de prueba...</p>';
                
                // Exportar solo tabla de opciones para rapidez
                $result = $exporter->export([
                    'tables' => [$GLOBALS['wpdb']->prefix . 'options'],
                    'compress' => true,
                ]);
                
                if ($result['success']) {
                    echo '<p class="success">Exportación de prueba exitosa</p>';
                    echo '<p class="info">Archivo: ' . basename($result['file_path']) . '</p>';
                    echo '<p class="info">Tamaño: ' . $result['file_size'] . '</p>';
                    echo '<p class="info">Comprimido: ' . ($result['compressed'] ? 'Sí' : 'No') . '</p>';
                    $results['passed']++;
                    
                    // Verificar que el archivo existe
                    if (file_exists($result['file_path'])) {
                        echo '<p class="success">Archivo verificado en disco</p>';
                        $results['passed']++;
                        
                        // Limpiar
                        unlink($result['file_path']);
                        echo '<p class="info">Archivo de prueba eliminado</p>';
                    } else {
                        echo '<p class="error">Archivo NO encontrado en disco</p>';
                        $results['failed']++;
                    }
                } else {
                    echo '<p class="error">Exportación de prueba falló</p>';
                    $results['failed']++;
                }
            } else {
                echo '<p class="warning">Servicio de exportación no disponible</p>';
                $results['warnings']++;
            }
        } catch (\Exception $e) {
            echo '<p class="error">Error en test de exportación: ' . htmlspecialchars($e->getMessage()) . '</p>';
            $results['failed']++;
        }
        
        echo '</div>';
        
        // Resumen final
        echo '<div class="test-section" style="background: #f0f6fc; border: 2px solid #2271b1;">';
        echo '<h2>📊 Resumen de Verificación</h2>';
        
        $total = $results['passed'] + $results['failed'] + $results['warnings'];
        $percentage = $total > 0 ? round(($results['passed'] / $total) * 100) : 0;
        
        echo '<div class="stats">';
        echo '<div class="stat-box">';
        echo '<div class="stat-value" style="color: #00a32a;">' . $results['passed'] . '</div>';
        echo '<div class="stat-label">Tests Exitosos</div>';
        echo '</div>';
        
        echo '<div class="stat-box">';
        echo '<div class="stat-value" style="color: #d63638;">' . $results['failed'] . '</div>';
        echo '<div class="stat-label">Tests Fallidos</div>';
        echo '</div>';
        
        echo '<div class="stat-box">';
        echo '<div class="stat-value" style="color: #dba617;">' . $results['warnings'] . '</div>';
        echo '<div class="stat-label">Advertencias</div>';
        echo '</div>';
        
        echo '<div class="stat-box">';
        echo '<div class="stat-value">' . $percentage . '%</div>';
        echo '<div class="stat-label">Tasa de Éxito</div>';
        echo '</div>';
        echo '</div>';
        
        if ($results['failed'] === 0) {
            echo '<p class="success" style="font-size: 18px; text-align: center; margin-top: 20px;">';
            echo '¡Todas las correcciones están funcionando correctamente!';
            echo '</p>';
        } else {
            echo '<p class="error" style="font-size: 18px; text-align: center; margin-top: 20px;">';
            echo 'Se encontraron ' . $results['failed'] . ' problemas. Revisa los detalles arriba.';
            echo '</p>';
        }
        
        echo '</div>';
        
        // Botones de acción
        echo '<div style="text-align: center; margin-top: 30px;">';
        echo '<a href="' . admin_url('admin.php?page=sray-wpc-database-sync') . '" class="button">Ir a Database Sync</a>';
        echo '<a href="' . admin_url() . '" class="button">Volver al Dashboard</a>';
        echo '<a href="' . $_SERVER['PHP_SELF'] . '" class="button">Actualizar</a>';
        echo '</div>';
        ?>
    </div>
</body>
</html>
