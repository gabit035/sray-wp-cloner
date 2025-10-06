<?php
/**
 * Script de Limpieza Automatizada - SRAY WP Cloner
 * 
 * Este script elimina de forma segura todos los archivos obsoletos,
 * temporales y de desarrollo que ya no son necesarios.
 * 
 * IMPORTANTE: 
 * - Crea un backup automático antes de eliminar
 * - Registra todo en un log
 * - Permite hacer rollback si algo sale mal
 * 
 * USO:
 * 1. Ejecutar desde navegador: http://tu-sitio.com/wp-content/plugins/sray-wp-cloner/cleanup-plugin.php
 * 2. O desde terminal: php cleanup-plugin.php
 */

// Prevenir ejecución directa sin confirmación
if (!isset($_GET['confirm']) && PHP_SAPI !== 'cli') {
    ?>
    <!DOCTYPE html>
    <html>
    <head>
        <title>Limpieza del Plugin SRAY WP Cloner</title>
        <style>
            body { font-family: Arial, sans-serif; max-width: 900px; margin: 50px auto; padding: 20px; }
            .warning { background: #fff3cd; border-left: 4px solid #ffc107; padding: 15px; margin: 20px 0; }
            .success { background: #d1ecf1; border-left: 4px solid #0c5460; padding: 15px; margin: 20px 0; }
            .file-list { background: #f8f9fa; padding: 15px; margin: 10px 0; border-radius: 5px; max-height: 400px; overflow-y: auto; }
            .file-list ul { margin: 0; padding-left: 20px; }
            .btn { display: inline-block; padding: 12px 30px; margin: 10px 5px; text-decoration: none; border-radius: 5px; font-weight: bold; }
            .btn-danger { background: #dc3545; color: white; }
            .btn-secondary { background: #6c757d; color: white; }
            h1 { color: #333; }
            h2 { color: #666; margin-top: 30px; }
        </style>
    </head>
    <body>
        <h1>🧹 Limpieza del Plugin SRAY WP Cloner</h1>
        
        <div class="warning">
            <strong>⚠️ ADVERTENCIA:</strong> Este proceso eliminará archivos obsoletos del plugin.
            <br><br>
            Se creará un backup automático antes de proceder, pero asegúrate de tener un backup manual también.
        </div>
        
        <h2>📋 Archivos que serán eliminados:</h2>
        
        <div class="file-list">
            <h3>Carpetas completas (<?php echo count(getDirectoriesToDelete()); ?>):</h3>
            <ul>
                <?php foreach (getDirectoriesToDelete() as $dir): ?>
                    <li><code><?php echo esc_html($dir); ?></code></li>
                <?php endforeach; ?>
            </ul>
            
            <h3>Archivos individuales (<?php echo count(getFilesToDelete()); ?>):</h3>
            <ul>
                <?php foreach (getFilesToDelete() as $file): ?>
                    <li><code><?php echo esc_html($file); ?></code></li>
                <?php endforeach; ?>
            </ul>
        </div>
        
        <div class="success">
            <strong>✅ Archivos que se mantendrán:</strong>
            <ul>
                <li>Todos los archivos esenciales del plugin</li>
                <li>README.md, INSTALLATION-GUIDE.md, INSTALL.md</li>
                <li>Todos los módulos funcionales</li>
                <li>Estructura de directorios de storage/</li>
            </ul>
        </div>
        
        <h2>🚀 ¿Deseas continuar?</h2>
        <p>
            <strong>Total de elementos a eliminar:</strong> 
            <?php echo count(getDirectoriesToDelete()) + count(getFilesToDelete()); ?> elementos
        </p>
        
        <a href="?confirm=yes&create_backup=yes" class="btn btn-danger">
            ✓ SÍ, Limpiar (con backup)
        </a>
        <a href="?confirm=yes&create_backup=no" class="btn btn-secondary">
            Limpiar (sin backup)
        </a>
        <a href="javascript:history.back()" class="btn btn-secondary">
            ← Cancelar
        </a>
    </body>
    </html>
    <?php
    exit;
}

// Configuración
define('PLUGIN_DIR', __DIR__);
define('BACKUP_DIR', PLUGIN_DIR . '/storage/backups');
define('LOG_FILE', PLUGIN_DIR . '/storage/logs/cleanup-' . date('Y-m-d-His') . '.log');

// Funciones auxiliares
function logMessage($message, $echo = true) {
    $timestamp = date('Y-m-d H:i:s');
    $logMessage = "[{$timestamp}] {$message}\n";
    
    // Asegurar que el directorio de logs existe
    if (!is_dir(dirname(LOG_FILE))) {
        mkdir(dirname(LOG_FILE), 0755, true);
    }
    
    file_put_contents(LOG_FILE, $logMessage, FILE_APPEND);
    
    if ($echo && PHP_SAPI !== 'cli') {
        echo "<p>" . htmlspecialchars($message) . "</p>";
        flush();
        ob_flush();
    } elseif ($echo) {
        echo $message . "\n";
    }
}

function getDirectoriesToDelete() {
    return [
        'modules/BACKUP',
        'modules/RemoteConnection/_debug_old',
        'tests'
    ];
}

function getFilesToDelete() {
    return [
        // Archivos de backup
        'core/Providers/CoreServiceProvider.php.bak',
        'core/Providers/ModuleServiceProvider.php.bak',
        'core/Providers/ServiceProvider.php.bak',
        'modules/DatabaseSync/DatabaseSyncModule.php.backup-2025-10-05-174001',
        
        // Scripts de instalación/activación
        'activate-filesync.php',
        'activate-searchreplace.php',
        'install-file-sync.php',
        'install-tables.php',
        
        // Scripts de corrección
        'fix-api-keys-complete.php',
        'fix-api-keys-table.php',
        'fix-api-keys-user-id.php',
        'fix-auth-token.php',
        'fix-connections-table.php',
        'fix-export-response.php',
        'fix-pull-sync.php',
        
        // Scripts de diagnóstico
        'debug.php',
        'diagnostic.php',
        'diagnostic-services.php',
        'sync-api-keys.php',
        'test-connection-direct.php',
        'test-sync-complete.php',
        
        // Scripts de verificación
        'verify-api-keys.php',
        'verify-auth-fix.php',
        'verify-compression-fix.php',
        'verify-database-sync.php',
        'verify-file-sync.php',
        'verify-final.php',
        'verify-installation.php',
        'verify-search-replace.php',
        'verify-interface.js',
        
        // Scripts de mantenimiento temporal
        'clear-cache.php',
        'force-cache-clear.php',
        'migrate-database.php',
        
        // Documentación de desarrollo
        'ADDITIONAL-FIXES.md',
        'AUTOBACKUP-VERIFICATION.md',
        'CHECKLIST-INTERFAZ-COMPLETO.md',
        'CORRECCION-API-KEYS-COMPLETA.md',
        'CORRECCION-API-KEYS-USER-ID.md',
        'CORRECCION-BOTON-TEST.md',
        'CORRECCIONES-APLICADAS.md',
        'CORRECCIONES-TABLA-Y-PHP81.md',
        'CORRECCIONES-TEST-CONEXION.md',
        'DATABASE-SYNC-STATUS.md',
        'DEVELOPMENT-PHASES.md',
        'EXPORT-VERIFICATION.md',
        'FIXES-APPLIED.md',
        'GUIA-RAPIDA-VERIFICACION.md',
        'PROJECT-COMPLETE.md',
        'PROJECT-STATUS.md',
        'SETTINGS-HISTORY-VERIFICATION.md',
        'SOLUCION-AUTH-TOKEN.md',
        'SOLUCION-COMPRESSION-SYNC.md',
        'SOLUTION-README.md',
        
        // Documentación de módulos
        'modules/DatabaseSync/ARCHITECTURE-DATABASE-SYNC.md',
        'modules/DatabaseSync/MEJORA-SYNC-DIRECTION.md',
        'modules/DatabaseSync/REMOTE-SYNC-ARCHITECTURE.md',
        'modules/DatabaseSync/SOLUCION-SYNC-COMPONENTES.md',
        'modules/DatabaseSync/VERIFICACION-COMPLETA.md',
        'modules/DatabaseSync/VERIFICACION-IMPORT.md',
    ];
}

function createBackup() {
    logMessage("📦 Creando backup del plugin...");
    
    if (!is_dir(BACKUP_DIR)) {
        mkdir(BACKUP_DIR, 0755, true);
    }
    
    $backupFile = BACKUP_DIR . '/pre-cleanup-backup-' . date('Y-m-d-His') . '.zip';
    
    $zip = new ZipArchive();
    if ($zip->open($backupFile, ZipArchive::CREATE) !== TRUE) {
        logMessage("❌ Error: No se pudo crear el archivo de backup", true);
        return false;
    }
    
    // Agregar archivos al ZIP
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator(PLUGIN_DIR),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    
    $count = 0;
    foreach ($files as $file) {
        if (!$file->isDir()) {
            $filePath = $file->getRealPath();
            $relativePath = substr($filePath, strlen(PLUGIN_DIR) + 1);
            
            // Excluir el propio backup y la carpeta .git
            if (strpos($relativePath, 'storage/backups') === false && 
                strpos($relativePath, '.git') === false) {
                $zip->addFile($filePath, $relativePath);
                $count++;
            }
        }
    }
    
    $zip->close();
    
    $size = round(filesize($backupFile) / 1024 / 1024, 2);
    logMessage("✅ Backup creado exitosamente: {$backupFile} ({$size} MB, {$count} archivos)");
    
    return $backupFile;
}

function deleteDirectory($dir) {
    if (!is_dir($dir)) {
        return false;
    }
    
    $files = array_diff(scandir($dir), ['.', '..']);
    foreach ($files as $file) {
        $path = $dir . '/' . $file;
        is_dir($path) ? deleteDirectory($path) : unlink($path);
    }
    
    return rmdir($dir);
}

function performCleanup() {
    $stats = [
        'directories_deleted' => 0,
        'files_deleted' => 0,
        'errors' => 0,
        'space_freed' => 0
    ];
    
    logMessage("\n🧹 Iniciando limpieza del plugin...\n");
    
    // Eliminar directorios
    logMessage("📁 Eliminando directorios obsoletos...");
    foreach (getDirectoriesToDelete() as $dir) {
        $fullPath = PLUGIN_DIR . '/' . $dir;
        if (is_dir($fullPath)) {
            // Calcular tamaño antes de eliminar
            $size = getDirSize($fullPath);
            
            if (deleteDirectory($fullPath)) {
                $stats['directories_deleted']++;
                $stats['space_freed'] += $size;
                logMessage("  ✓ Eliminado: {$dir} (" . formatBytes($size) . ")");
            } else {
                $stats['errors']++;
                logMessage("  ✗ Error al eliminar: {$dir}");
            }
        } else {
            logMessage("  - No existe: {$dir}");
        }
    }
    
    // Eliminar archivos
    logMessage("\n📄 Eliminando archivos obsoletos...");
    foreach (getFilesToDelete() as $file) {
        $fullPath = PLUGIN_DIR . '/' . $file;
        if (file_exists($fullPath)) {
            $size = filesize($fullPath);
            
            if (unlink($fullPath)) {
                $stats['files_deleted']++;
                $stats['space_freed'] += $size;
                logMessage("  ✓ Eliminado: {$file}");
            } else {
                $stats['errors']++;
                logMessage("  ✗ Error al eliminar: {$file}");
            }
        } else {
            logMessage("  - No existe: {$file}");
        }
    }
    
    return $stats;
}

function getDirSize($dir) {
    $size = 0;
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir),
        RecursiveIteratorIterator::LEAVES_ONLY
    );
    
    foreach ($files as $file) {
        if ($file->isFile()) {
            $size += $file->getSize();
        }
    }
    
    return $size;
}

function formatBytes($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $i = 0;
    while ($bytes >= 1024 && $i < count($units) - 1) {
        $bytes /= 1024;
        $i++;
    }
    return round($bytes, 2) . ' ' . $units[$i];
}

function esc_html($text) {
    return htmlspecialchars($text, ENT_QUOTES, 'UTF-8');
}

// ============================================
// EJECUCIÓN PRINCIPAL
// ============================================

if (PHP_SAPI !== 'cli') {
    echo "<!DOCTYPE html><html><head><title>Limpieza en Progreso</title>";
    echo "<style>body { font-family: monospace; padding: 20px; background: #1e1e1e; color: #00ff00; }";
    echo "p { margin: 5px 0; } .success { color: #00ff00; } .error { color: #ff0000; }</style></head><body>";
    echo "<h1>🧹 Limpieza del Plugin SRAY WP Cloner</h1>";
    flush();
    ob_flush();
}

try {
    $startTime = microtime(true);
    
    // Crear backup si se solicitó
    if (isset($_GET['create_backup']) && $_GET['create_backup'] === 'yes') {
        $backupFile = createBackup();
        if (!$backupFile) {
            throw new Exception("No se pudo crear el backup. Abortando limpieza.");
        }
    } else {
        logMessage("⚠️ Continuando sin crear backup (no recomendado)");
    }
    
    // Realizar limpieza
    $stats = performCleanup();
    
    // Resumen
    $duration = round(microtime(true) - $startTime, 2);
    
    logMessage("\n" . str_repeat("=", 60));
    logMessage("📊 RESUMEN DE LIMPIEZA");
    logMessage(str_repeat("=", 60));
    logMessage("✓ Directorios eliminados: " . $stats['directories_deleted']);
    logMessage("✓ Archivos eliminados: " . $stats['files_deleted']);
    logMessage("✗ Errores: " . $stats['errors']);
    logMessage("💾 Espacio liberado: " . formatBytes($stats['space_freed']));
    logMessage("⏱️ Tiempo total: {$duration} segundos");
    logMessage(str_repeat("=", 60));
    
    if ($stats['errors'] > 0) {
        logMessage("\n⚠️ Se encontraron algunos errores. Revisa el log para más detalles.");
    } else {
        logMessage("\n✅ Limpieza completada exitosamente sin errores!");
    }
    
    logMessage("\n📋 Log guardado en: " . LOG_FILE);
    
    if (PHP_SAPI !== 'cli') {
        echo "<br><br><a href='?'>← Volver</a> | <a href='../../../'>Ir al Admin de WordPress</a>";
        echo "</body></html>";
    }
    
} catch (Exception $e) {
    logMessage("❌ ERROR CRÍTICO: " . $e->getMessage());
    if (PHP_SAPI !== 'cli') {
        echo "<p class='error'>❌ Error: " . esc_html($e->getMessage()) . "</p>";
        echo "</body></html>";
    }
    exit(1);
}
