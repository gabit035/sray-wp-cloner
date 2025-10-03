<?php

namespace SrayWpCloner\Core;

/**
 * Clase base abstracta para los módulos
 * 
 * Proporciona la implementación base común para todos los módulos,
 * simplificando la creación de nuevos módulos.
 */
abstract class BaseModule implements ModuleInterface {
    
    /** @var Container Contenedor de servicios */
    protected $container;
    
    /** @var string Nombre del módulo */
    protected $name = '';
    
    /** @var string Versión del módulo */
    protected $version = '1.0.0';
    
    /** @var string Descripción del módulo */
    protected $description = '';
    
    /** @var bool Estado del módulo */
    protected $enabled = true;
    
    /** @var array Dependencias del módulo */
    protected $dependencies = [];
    
    /** @var array Configuración del módulo */
    protected $config = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        $this->loadConfig();
    }
    
    /**
     * Cargar configuración del módulo
     * 
     * Carga la configuración desde la base de datos o archivos
     */
    protected function loadConfig(): void {
        $savedConfig = get_option('sray_wpc_module_' . $this->getSlug(), []);
        $this->config = wp_parse_args($savedConfig, $this->getDefaultConfig());
    }
    
    /**
     * Guardar configuración del módulo
     */
    protected function saveConfig(): void {
        update_option('sray_wpc_module_' . $this->getSlug(), $this->config);
    }
    
    /**
     * Obtener configuración por defecto
     * 
     * @return array
     */
    protected function getDefaultConfig(): array {
        return [];
    }
    
    /**
     * Obtener el slug del módulo
     * 
     * @return string
     */
    public function getSlug(): string {
        return sanitize_key($this->name);
    }
    
    /**
     * {@inheritdoc}
     */
    public function getName(): string {
        return $this->name;
    }
    
    /**
     * {@inheritdoc}
     */
    public function getVersion(): string {
        return $this->version;
    }
    
    /**
     * {@inheritdoc}
     */
    public function getDescription(): string {
        return $this->description;
    }
    
    /**
     * {@inheritdoc}
     */
    public function isEnabled(): bool {
        return $this->enabled;
    }
    
    /**
     * {@inheritdoc}
     */
    public function getDependencies(): array {
        return $this->dependencies;
    }
    
    /**
     * Obtener configuración del módulo
     * 
     * @param string|null $key Clave específica o null para toda la configuración
     * @param mixed $default Valor por defecto
     * @return mixed
     */
    public function getConfig(?string $key = null, $default = null) {
        if ($key === null) {
            return $this->config;
        }
        
        return $this->config[$key] ?? $default;
    }
    
    /**
     * Establecer configuración del módulo
     * 
     * @param string $key Clave de configuración
     * @param mixed $value Valor
     */
    public function setConfig(string $key, $value): void {
        $this->config[$key] = $value;
        $this->saveConfig();
    }
    
    /**
     * Registrar un hook de WordPress
     * 
     * @param string $hook Nombre del hook
     * @param callable $callback Callback
     * @param int $priority Prioridad
     * @param int $acceptedArgs Número de argumentos aceptados
     */
    protected function addAction(string $hook, $callback, int $priority = 10, int $acceptedArgs = 1): void {
        add_action($hook, $callback, $priority, $acceptedArgs);
    }
    
    /**
     * Registrar un filtro de WordPress
     * 
     * @param string $hook Nombre del filtro
     * @param callable $callback Callback
     * @param int $priority Prioridad
     * @param int $acceptedArgs Número de argumentos aceptados
     */
    protected function addFilter(string $hook, $callback, int $priority = 10, int $acceptedArgs = 1): void {
        add_filter($hook, $callback, $priority, $acceptedArgs);
    }
    
    /**
     * Registrar rutas de la API REST
     */
    protected function registerApiRoutes(): void {
        // Implementar en módulos hijos si es necesario
    }
    
    /**
     * Registrar páginas de administración
     */
    protected function registerAdminPages(): void {
        // Implementar en módulos hijos si es necesario
    }
    
    /**
     * Obtener un servicio del contenedor
     * 
     * @param string $service Nombre del servicio
     * @return mixed
     */
    protected function get(string $service) {
        return $this->container->get($service);
    }
    
    /**
     * Log de mensajes
     * 
     * @param string $message Mensaje
     * @param string $level Nivel de log (info, warning, error)
     * @param array $context Contexto adicional
     */
    protected function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['module'] = $this->getName();
            $logger->log($level, $message, $context);
        }
    }
}
