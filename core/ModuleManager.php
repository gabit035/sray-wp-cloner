<?php

namespace SrayWpCloner\Core;

/**
 * Gestor de módulos del plugin
 * 
 * Maneja el registro, inicialización y gestión del ciclo de vida
 * de los módulos del plugin.
 */
class ModuleManager {
    
    /** @var Container Contenedor de servicios */
    private $container;
    
    /** @var array Módulos registrados */
    private $modules = [];
    
    /** @var array Instancias de módulos */
    private $instances = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Registrar un módulo
     * 
     * @param string $name Nombre del módulo
     * @param string $moduleClass Clase del módulo
     * @throws \Exception Si la clase no existe o no es un módulo válido
     */
    public function register(string $name, string $moduleClass): void {
        if (!class_exists($moduleClass)) {
            throw new \Exception("Module class '{$moduleClass}' does not exist");
        }
        
        if (!is_subclass_of($moduleClass, ModuleInterface::class)) {
            throw new \Exception("Module '{$moduleClass}' must implement ModuleInterface");
        }
        
        $this->modules[$name] = $moduleClass;
    }
    
    /**
     * Inicializar un módulo específico
     * 
     * @param string $name Nombre del módulo
     * @return ModuleInterface
     * @throws \Exception Si el módulo no está registrado
     */
    public function initialize(string $name): ModuleInterface {
        if (!isset($this->modules[$name])) {
            throw new \Exception("Module '{$name}' is not registered");
        }
        
        if (!isset($this->instances[$name])) {
            $moduleClass = $this->modules[$name];
            $this->instances[$name] = new $moduleClass($this->container);
            
            // Registrar servicios del módulo
            $this->instances[$name]->register();
            
            // Inicializar el módulo
            $this->instances[$name]->boot();
            
            // Hook para permitir extensiones
            do_action("sray_wpc_module_{$name}_initialized", $this->instances[$name]);
        }
        
        return $this->instances[$name];
    }
    
    /**
     * Inicializar todos los módulos registrados
     */
    public function initializeAll(): void {
        foreach (array_keys($this->modules) as $name) {
            $this->initialize($name);
        }
    }
    
    /**
     * Obtener un módulo
     * 
     * @param string $name Nombre del módulo
     * @return ModuleInterface|null
     */
    public function get(string $name): ?ModuleInterface {
        if (isset($this->instances[$name])) {
            return $this->instances[$name];
        }
        
        if (isset($this->modules[$name])) {
            return $this->initialize($name);
        }
        
        return null;
    }
    
    /**
     * Verificar si un módulo está registrado
     * 
     * @param string $name Nombre del módulo
     * @return bool
     */
    public function has(string $name): bool {
        return isset($this->modules[$name]);
    }
    
    /**
     * Verificar si un módulo está activo (inicializado)
     * 
     * @param string $name Nombre del módulo
     * @return bool
     */
    public function isActive(string $name): bool {
        return isset($this->instances[$name]);
    }
    
    /**
     * Desactivar un módulo
     * 
     * @param string $name Nombre del módulo
     */
    public function deactivate(string $name): void {
        if (isset($this->instances[$name])) {
            // Llamar al método shutdown del módulo si existe
            if (method_exists($this->instances[$name], 'shutdown')) {
                $this->instances[$name]->shutdown();
            }
            
            // Hook antes de desactivar
            do_action("sray_wpc_module_{$name}_deactivating", $this->instances[$name]);
            
            // Eliminar la instancia
            unset($this->instances[$name]);
        }
    }
    
    /**
     * Obtener todos los módulos registrados
     * 
     * @return array
     */
    public function getRegisteredModules(): array {
        return $this->modules;
    }
    
    /**
     * Obtener todos los módulos activos
     * 
     * @return array
     */
    public function getActiveModules(): array {
        return $this->instances;
    }
    
    /**
     * Cargar un módulo desde el directorio de módulos
     * 
     * @param string $moduleName Nombre del módulo (directorio)
     * @return bool
     */
    public function loadModule(string $moduleName): bool {
        $moduleClass = 'SrayWpCloner\\Modules\\' . $moduleName . '\\' . $moduleName . 'Module';
        
        if (class_exists($moduleClass)) {
            $module = new $moduleClass($this->container);
            if ($module instanceof BaseModule) {
                $moduleKey = $this->camelToSnake($moduleName);
                $this->modules[$moduleKey] = $moduleClass;
                $this->instances[$moduleKey] = $module;
                $module->init();
                return true;
            }
        }
        
        return false;
    }
    
    /**
     * Obtener un módulo por nombre
     * 
     * @param string $name
     * @return ModuleInterface|null
     */
    public function getModule(string $name): ?ModuleInterface {
        return $this->get($name);
    }
    
    /**
     * Convertir CamelCase a snake_case
     * 
     * @param string $input
     * @return string
     */
    private function camelToSnake(string $input): string {
        return strtolower(preg_replace('/(?<!^)[A-Z]/', '_$0', $input));
    }
    
    /**
     * Ejecutar una acción en todos los módulos activos
     * 
     * @param string $method Método a ejecutar
     * @param mixed ...$args Argumentos para el método
     * @return array Resultados de cada módulo
     */
    public function executeOnAll(string $method, ...$args): array {
        $results = [];
        
        foreach ($this->instances as $name => $module) {
            if (method_exists($module, $method)) {
                $results[$name] = call_user_func_array([$module, $method], $args);
            }
        }
        
        return $results;
    }
    
    /**
     * Obtener la configuración de un módulo
     * 
     * @param string $name Nombre del módulo
     * @return array
     */
    public function getModuleConfig(string $name): array {
        $module = $this->get($name);
        
        if ($module && method_exists($module, 'getConfig')) {
            return $module->getConfig();
        }
        
        return [];
    }
}
