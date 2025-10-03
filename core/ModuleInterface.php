<?php

namespace SrayWpCloner\Core;

/**
 * Interfaz que deben implementar todos los módulos del plugin
 * 
 * Define el contrato que cada módulo debe cumplir para integrarse
 * correctamente con el sistema de módulos.
 */
interface ModuleInterface {
    
    /**
     * Constructor del módulo
     * 
     * @param Container $container Contenedor de servicios
     */
    public function __construct(Container $container);
    
    /**
     * Registrar servicios del módulo
     * 
     * Aquí se registran todos los servicios que el módulo
     * proporciona al contenedor de servicios.
     */
    public function register(): void;
    
    /**
     * Inicializar el módulo
     * 
     * Se ejecuta después de que todos los servicios han sido registrados.
     * Aquí se configuran hooks, filtros y otras inicializaciones.
     */
    public function boot(): void;
    
    /**
     * Obtener el nombre del módulo
     * 
     * @return string
     */
    public function getName(): string;
    
    /**
     * Obtener la versión del módulo
     * 
     * @return string
     */
    public function getVersion(): string;
    
    /**
     * Obtener la descripción del módulo
     * 
     * @return string
     */
    public function getDescription(): string;
    
    /**
     * Verificar si el módulo está habilitado
     * 
     * @return bool
     */
    public function isEnabled(): bool;
    
    /**
     * Obtener las dependencias del módulo
     * 
     * @return array Lista de módulos requeridos
     */
    public function getDependencies(): array;
}
