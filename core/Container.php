<?php

namespace SrayWpCloner\Core;

/**
 * Contenedor de servicios simple pero efectivo
 * 
 * Implementa un contenedor de inyección de dependencias para gestionar
 * servicios y sus dependencias de forma centralizada.
 */
class Container {
    
    /** @var array Servicios registrados */
    private $services = [];
    
    /** @var array Instancias singleton */
    private $singletons = [];
    
    /** @var array Bindings de interfaces a implementaciones */
    private $bindings = [];
    
    /**
     * Registrar un servicio
     * 
     * @param string $name Nombre del servicio
     * @param callable $resolver Función que resuelve el servicio
     */
    public function register(string $name, callable $resolver): void {
        $this->services[$name] = $resolver;
    }
    
    /**
     * Registrar un servicio singleton
     * 
     * @param string $name Nombre del servicio
     * @param callable $resolver Función que resuelve el servicio
     */
    public function singleton(string $name, callable $resolver): void {
        $this->services[$name] = function() use ($name, $resolver) {
            if (!isset($this->singletons[$name])) {
                $this->singletons[$name] = $resolver($this);
            }
            return $this->singletons[$name];
        };
    }
    
    /**
     * Vincular una interfaz a una implementación
     * 
     * @param string $abstract Interfaz o clase abstracta
     * @param string $concrete Implementación concreta
     */
    public function bind(string $abstract, string $concrete): void {
        $this->bindings[$abstract] = $concrete;
    }
    
    /**
     * Resolver un servicio del contenedor
     * 
     * @param string $name Nombre del servicio
     * @return mixed
     * @throws \Exception Si el servicio no está registrado
     */
    public function get(string $name) {
        // Verificar si es un binding
        if (isset($this->bindings[$name])) {
            $name = $this->bindings[$name];
        }
        
        // Si existe como servicio registrado
        if (isset($this->services[$name])) {
            return call_user_func($this->services[$name], $this);
        }
        
        // Intentar auto-resolver la clase
        if (class_exists($name)) {
            return $this->resolve($name);
        }
        
        throw new \Exception("Service '{$name}' not found in container");
    }
    
    /**
     * Verificar si un servicio existe
     * 
     * @param string $name Nombre del servicio
     * @return bool
     */
    public function has(string $name): bool {
        return isset($this->services[$name]) || 
               isset($this->bindings[$name]) || 
               class_exists($name);
    }
    
    /**
     * Resolver automáticamente una clase con sus dependencias
     * 
     * @param string $className Nombre de la clase
     * @return object
     * @throws \Exception
     */
    public function resolve(string $className) {
        $reflectionClass = new \ReflectionClass($className);
        
        if (!$reflectionClass->isInstantiable()) {
            throw new \Exception("Class '{$className}' is not instantiable");
        }
        
        $constructor = $reflectionClass->getConstructor();
        
        if ($constructor === null) {
            return new $className;
        }
        
        $parameters = $constructor->getParameters();
        $dependencies = [];
        
        foreach ($parameters as $parameter) {
            $dependency = $parameter->getType();
            
            if ($dependency === null) {
                if ($parameter->isDefaultValueAvailable()) {
                    $dependencies[] = $parameter->getDefaultValue();
                } else {
                    throw new \Exception("Cannot resolve parameter '{$parameter->getName()}' in class '{$className}'");
                }
            } else {
                $dependencyName = $dependency->getName();
                $dependencies[] = $this->get($dependencyName);
            }
        }
        
        return $reflectionClass->newInstanceArgs($dependencies);
    }
    
    /**
     * Ejecutar un método con inyección de dependencias
     * 
     * @param callable|array $callback Callback a ejecutar
     * @param array $parameters Parámetros adicionales
     * @return mixed
     */
    public function call($callback, array $parameters = []) {
        if (is_array($callback)) {
            list($object, $method) = $callback;
            $reflectionMethod = new \ReflectionMethod($object, $method);
            $methodParameters = $reflectionMethod->getParameters();
        } else {
            $reflectionFunction = new \ReflectionFunction($callback);
            $methodParameters = $reflectionFunction->getParameters();
        }
        
        $dependencies = [];
        
        foreach ($methodParameters as $parameter) {
            $parameterName = $parameter->getName();
            
            if (isset($parameters[$parameterName])) {
                $dependencies[] = $parameters[$parameterName];
            } else {
                $dependency = $parameter->getType();
                
                if ($dependency !== null) {
                    $dependencyName = $dependency->getName();
                    $dependencies[] = $this->get($dependencyName);
                } elseif ($parameter->isDefaultValueAvailable()) {
                    $dependencies[] = $parameter->getDefaultValue();
                } else {
                    throw new \Exception("Cannot resolve parameter '{$parameterName}'");
                }
            }
        }
        
        return call_user_func_array($callback, $dependencies);
    }
}
