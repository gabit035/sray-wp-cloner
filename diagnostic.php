<?php
/**
 * Script de diagnóstico para SRAY WP Cloner
 * 
 * Ejecutar este script para verificar que todos los archivos necesarios están en su lugar
 */

// Colores para la salida en consola
$red = "\033[31m";
$green = "\033[32m";
$yellow = "\033[33m";
$reset = "\033[0m";

echo "=================================\n";
echo "SRAY WP Cloner - Diagnostic Tool\n";
echo "=================================\n\n";

$baseDir = __DIR__ . '/';
$errors = 0;
$warnings = 0;

// Verificar archivos críticos
$criticalFiles = [
    'sray-wp-cloner.php' => 'Main plugin file',
    'composer.json' => 'Composer configuration',
    'autoload-manual.php' => 'Manual autoloader',
    'core/Plugin.php' => 'Core Plugin class',
    'core/Container.php' => 'Service Container',
    'core/ModuleManager.php' => 'Module Manager',
    'core/ModuleInterface.php' => 'Module Interface',
    'core/BaseModule.php' => 'Base Module class',
    'core/Logger.php' => 'Logger system',
    'core/Config.php' => 'Configuration manager',
    'core/Database.php' => 'Database handler',
    'core/AuthManager.php' => 'Authentication manager',
    'core/Installer.php' => 'Plugin installer',
    'app/Controllers/ApiController.php' => 'API Controller',
    'app/Controllers/DashboardController.php' => 'Dashboard Controller',
    'modules/DatabaseSync/DatabaseSyncModule.php' => 'Database Sync Module',
    'modules/DatabaseSync/Controllers/DatabaseSyncController.php' => 'Database Sync Controller',
    'modules/DatabaseSync/Services/DatabaseExporter.php' => 'Database Exporter',
    'modules/DatabaseSync/Services/DatabaseImporter.php' => 'Database Importer',
    'modules/DatabaseSync/Services/SerializedDataHandler.php' => 'Serialized Data Handler',
    'modules/DatabaseSync/Services/TableMapper.php' => 'Table Mapper',
];

echo "Checking critical files:\n";
echo "------------------------\n";

foreach ($criticalFiles as $file => $description) {
    $fullPath = $baseDir . $file;
    if (file_exists($fullPath)) {
        echo "{$green}✓{$reset} {$file} - {$description}\n";
    } else {
        echo "{$red}✗{$reset} {$file} - {$description} {$red}[MISSING]{$reset}\n";
        $errors++;
    }
}

// Verificar directorios
echo "\nChecking directories:\n";
echo "---------------------\n";

$directories = [
    'core',
    'app',
    'app/Controllers',
    'app/Models',
    'app/Views',
    'modules',
    'modules/DatabaseSync',
    'modules/DatabaseSync/Controllers',
    'modules/DatabaseSync/Models',
    'modules/DatabaseSync/Services',
    'modules/DatabaseSync/Views',
    'assets',
    'assets/css',
    'assets/js',
    'storage',
    'storage/logs',
    'languages',
    'tests',
];

foreach ($directories as $dir) {
    $fullPath = $baseDir . $dir;
    if (is_dir($fullPath)) {
        echo "{$green}✓{$reset} {$dir}/\n";
    } else {
        echo "{$red}✗{$reset} {$dir}/ {$red}[MISSING]{$reset}\n";
        $errors++;
    }
}

// Verificar permisos de escritura
echo "\nChecking write permissions:\n";
echo "---------------------------\n";

$writableDirectories = [
    'storage',
    'storage/logs',
];

foreach ($writableDirectories as $dir) {
    $fullPath = $baseDir . $dir;
    if (is_dir($fullPath) && is_writable($fullPath)) {
        echo "{$green}✓{$reset} {$dir}/ is writable\n";
    } elseif (is_dir($fullPath)) {
        echo "{$yellow}⚠{$reset} {$dir}/ is not writable {$yellow}[WARNING]{$reset}\n";
        $warnings++;
    }
}

// Verificar PHP version
echo "\nSystem requirements:\n";
echo "--------------------\n";

$phpVersion = phpversion();
if (version_compare($phpVersion, '7.4', '>=')) {
    echo "{$green}✓{$reset} PHP Version: {$phpVersion}\n";
} else {
    echo "{$red}✗{$reset} PHP Version: {$phpVersion} {$red}[REQUIRES 7.4+]{$reset}\n";
    $errors++;
}

// Verificar extensiones PHP
$requiredExtensions = ['mysqli', 'json', 'zlib'];
foreach ($requiredExtensions as $ext) {
    if (extension_loaded($ext)) {
        echo "{$green}✓{$reset} PHP Extension: {$ext}\n";
    } else {
        echo "{$red}✗{$reset} PHP Extension: {$ext} {$red}[MISSING]{$reset}\n";
        $errors++;
    }
}

// Verificar Composer
echo "\nComposer status:\n";
echo "----------------\n";

if (file_exists($baseDir . 'vendor/autoload.php')) {
    echo "{$green}✓{$reset} Composer autoloader found\n";
} else {
    echo "{$yellow}⚠{$reset} Composer autoloader not found {$yellow}[Run 'composer install']{$reset}\n";
    echo "  The plugin will use the manual autoloader as fallback\n";
    $warnings++;
}

// Resumen
echo "\n=================================\n";
echo "Diagnostic Summary\n";
echo "=================================\n";

if ($errors === 0 && $warnings === 0) {
    echo "{$green}✓ All checks passed!{$reset}\n";
    echo "The plugin is ready to be activated.\n";
} elseif ($errors === 0) {
    echo "{$yellow}⚠ Checks passed with {$warnings} warning(s){$reset}\n";
    echo "The plugin can be activated but some features might not work optimally.\n";
    echo "\nRecommended actions:\n";
    echo "1. Run 'composer install' to install dependencies\n";
    echo "2. Check directory permissions\n";
} else {
    echo "{$red}✗ Found {$errors} error(s) and {$warnings} warning(s){$reset}\n";
    echo "Please fix the errors before activating the plugin.\n";
    echo "\nRequired actions:\n";
    echo "1. Make sure all files were copied correctly\n";
    echo "2. Check PHP version and extensions\n";
    echo "3. Run 'composer install' if possible\n";
}

echo "\n";
