<?php
/**
 * Parche de compatibilidad PHP 8.1+
 * 
 * Suprime avisos deprecated causados por WordPress core
 * Este parche NO usa funciones de WordPress para poder cargarse temprano
 */

// Solo aplicar en PHP 8.1 o superior
if (PHP_VERSION_ID >= 80100) {
    // Registrar manejador de errores personalizado
    set_error_handler(function($errno, $errstr, $errfile, $errline) {
        // Ignorar solo deprecation notices de functions.php de WordPress
        if ($errno === E_DEPRECATED && 
            (strpos($errfile, 'wp-includes' . DIRECTORY_SEPARATOR . 'functions.php') !== false)) {
            return true; // Suprimir el error
        }
        
        // Para otros errores, comportamiento por defecto
        return false;
    }, E_DEPRECATED);
}
