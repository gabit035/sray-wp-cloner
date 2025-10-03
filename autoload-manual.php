<?php
/**
 * Autoloader manual temporal para SRAY WP Cloner
 * 
 * Este archivo es temporal hasta que se ejecute composer install
 */

spl_autoload_register(function ($class) {
    // Prefijo del namespace del plugin
    $prefix = 'SrayWpCloner\\';
    
    // Directorio base para el namespace
    $base_dir = __DIR__ . '/';
    
    // ¿La clase usa el prefijo del namespace?
    $len = strlen($prefix);
    if (strncmp($prefix, $class, $len) !== 0) {
        // No, pasar al siguiente autoloader registrado
        return;
    }
    
    // Obtener el nombre relativo de la clase
    $relative_class = substr($class, $len);
    
    // Mapear el namespace a la estructura de directorios
    $mappings = [
        'Core\\' => 'core/',
        'App\\Controllers\\' => 'app/Controllers/',
        'App\\Models\\' => 'app/Models/',
        'App\\Views\\' => 'app/Views/',
        'Modules\\' => 'modules/',
    ];
    
    $file = null;
    
    foreach ($mappings as $namespace => $directory) {
        if (strpos($relative_class, $namespace) === 0) {
            $class_file = substr($relative_class, strlen($namespace));
            $file = $base_dir . $directory . str_replace('\\', '/', $class_file) . '.php';
            break;
        }
    }
    
    // Si no se encontró en los mappings específicos, intentar en src/
    if (!$file) {
        $file = $base_dir . 'src/' . str_replace('\\', '/', $relative_class) . '.php';
    }
    
    // Si el archivo existe, cargarlo
    if (file_exists($file)) {
        require $file;
    }
});
