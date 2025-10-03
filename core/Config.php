<?php

namespace SrayWpCloner\Core;

/**
 * Gestor de configuración del plugin
 * 
 * Centraliza toda la configuración del plugin y proporciona
 * acceso a las opciones de forma estructurada.
 */
class Config {
    
    /** @var array Configuración cargada */
    private $config = [];
    
    /** @var array Configuración por defecto */
    private $defaults = [
        'version' => SRAY_WPC_VERSION,
        'api' => [
            'enabled' => true,
            'namespace' => 'sray-wpc/v1',
            'auth_required' => true,
            'rate_limit' => 100, // Peticiones por hora
        ],
        'security' => [
            'api_key_length' => 32,
            'token_expiry' => 3600, // 1 hora
            'allowed_ips' => [],
            'blocked_ips' => [],
        ],
        'sync' => [
            'chunk_size' => 1048576, // 1MB
            'timeout' => 300, // 5 minutos
            'retry_attempts' => 3,
            'verify_ssl' => true,
        ],
        'storage' => [
            'max_file_size' => 268435456, // 256MB
            'temp_directory' => 'storage/temp',
            'exports_directory' => 'storage/exports',
            'imports_directory' => 'storage/imports',
            'retention_days' => 30,
        ],
        'logging' => [
            'enabled' => true,
            'level' => 'info', // debug, info, warning, error, critical
            'max_file_size' => 10485760, // 10MB
            'max_files' => 30,
        ],
        'ui' => [
            'items_per_page' => 25,
            'show_advanced_options' => false,
            'enable_dark_mode' => false,
        ],
    ];
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->loadConfig();
    }
    
    /**
     * Cargar configuración
     */
    private function loadConfig(): void {
        // Cargar configuración guardada
        $saved = get_option('sray_wpc_config', []);
        
        // Mezclar con valores por defecto
        $this->config = $this->mergeRecursive($this->defaults, $saved);
        
        // Aplicar filtros para permitir personalización
        $this->config = apply_filters('sray_wpc_config', $this->config);
    }
    
    /**
     * Obtener valor de configuración
     * 
     * @param string $key Clave en notación de punto (ej: 'api.namespace')
     * @param mixed $default Valor por defecto si no existe
     * @return mixed
     */
    public function get(string $key, $default = null) {
        $keys = explode('.', $key);
        $value = $this->config;
        
        foreach ($keys as $k) {
            if (!isset($value[$k])) {
                return $default;
            }
            $value = $value[$k];
        }
        
        return $value;
    }
    
    /**
     * Establecer valor de configuración
     * 
     * @param string $key Clave en notación de punto
     * @param mixed $value Valor a establecer
     */
    public function set(string $key, $value): void {
        $keys = explode('.', $key);
        $config = &$this->config;
        
        foreach ($keys as $i => $k) {
            if ($i === count($keys) - 1) {
                $config[$k] = $value;
            } else {
                if (!isset($config[$k]) || !is_array($config[$k])) {
                    $config[$k] = [];
                }
                $config = &$config[$k];
            }
        }
        
        $this->save();
    }
    
    /**
     * Verificar si existe una clave
     * 
     * @param string $key
     * @return bool
     */
    public function has(string $key): bool {
        return $this->get($key) !== null;
    }
    
    /**
     * Obtener toda la configuración
     * 
     * @return array
     */
    public function all(): array {
        return $this->config;
    }
    
    /**
     * Guardar configuración
     */
    public function save(): void {
        update_option('sray_wpc_config', $this->config);
    }
    
    /**
     * Resetear a valores por defecto
     */
    public function reset(): void {
        $this->config = $this->defaults;
        $this->save();
    }
    
    /**
     * Mezclar arrays recursivamente
     * 
     * @param array $defaults
     * @param array $values
     * @return array
     */
    private function mergeRecursive(array $defaults, array $values): array {
        $merged = $defaults;
        
        foreach ($values as $key => $value) {
            if (is_array($value) && isset($merged[$key]) && is_array($merged[$key])) {
                $merged[$key] = $this->mergeRecursive($merged[$key], $value);
            } else {
                $merged[$key] = $value;
            }
        }
        
        return $merged;
    }
    
    /**
     * Obtener rutas del sistema
     * 
     * @param string $type Tipo de ruta
     * @return string
     */
    public function getPath(string $type): string {
        switch ($type) {
            case 'exports':
                return SRAY_WPC_PLUGIN_DIR . $this->get('storage.exports_directory');
            case 'imports':
                return SRAY_WPC_PLUGIN_DIR . $this->get('storage.imports_directory');
            case 'temp':
                return SRAY_WPC_PLUGIN_DIR . $this->get('storage.temp_directory');
            case 'logs':
                return SRAY_WPC_PLUGIN_DIR . 'storage/logs';
            default:
                return SRAY_WPC_PLUGIN_DIR;
        }
    }
    
    /**
     * Validar configuración
     * 
     * @return array Errores encontrados
     */
    public function validate(): array {
        $errors = [];
        
        // Validar directorios escribibles
        $directories = ['exports', 'imports', 'temp', 'logs'];
        foreach ($directories as $dir) {
            $path = $this->getPath($dir);
            if (!is_writable($path)) {
                $errors[] = sprintf('Directory not writable: %s', $path);
            }
        }
        
        // Validar límites
        if ($this->get('storage.max_file_size') < 1048576) { // 1MB mínimo
            $errors[] = 'Maximum file size must be at least 1MB';
        }
        
        // Validar API
        if ($this->get('api.enabled') && $this->get('api.rate_limit') < 1) {
            $errors[] = 'API rate limit must be at least 1 request per hour';
        }
        
        return $errors;
    }
}
