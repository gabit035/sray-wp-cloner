<?php

namespace SrayWpCloner\Modules\SearchReplace\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Manejador de Datos Serializados
 * 
 * Gestiona de forma segura la búsqueda y reemplazo en datos
 * serializados de PHP, manteniendo la integridad de las estructuras.
 */
class SerializedDataHandler {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var array Estadísticas de procesamiento
     */
    private $stats = [
        'serialized_found' => 0,
        'serialized_updated' => 0,
        'errors' => 0,
    ];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Verificar si un valor es serializado
     * 
     * @param mixed $data
     * @return bool
     */
    public function isSerialized($data): bool {
        // No strings
        if (!is_string($data)) {
            return false;
        }
        
        // Trim whitespace
        $data = trim($data);
        
        // Empty string
        if (empty($data)) {
            return false;
        }
        
        // First character must be valid for serialized data
        if ($data[0] !== 'a' && $data[0] !== 'O' && $data[0] !== 's' && $data[0] !== 'b' && $data[0] !== 'i' && $data[0] !== 'd') {
            return false;
        }
        
        // Try to unserialize
        $test = @unserialize($data);
        
        return $test !== false || $data === 'b:0;';
    }
    
    /**
     * Realizar búsqueda y reemplazo en datos serializados
     * 
     * @param mixed $data
     * @param string $search
     * @param string $replace
     * @param bool $caseSensitive
     * @return mixed
     */
    public function searchReplace($data, string $search, string $replace, bool $caseSensitive = true) {
        // Si no es string, retornar tal cual
        if (!is_string($data)) {
            return $data;
        }
        
        // Si no está serializado, hacer reemplazo simple
        if (!$this->isSerialized($data)) {
            return $caseSensitive 
                ? str_replace($search, $replace, $data)
                : str_ireplace($search, $replace, $data);
        }
        
        // Es serializado, procesar
        $this->stats['serialized_found']++;
        
        try {
            // Deserializar
            $unserialized = @unserialize($data);
            
            if ($unserialized === false && $data !== 'b:0;') {
                throw new Exception('Failed to unserialize data');
            }
            
            // Procesar recursivamente
            $modified = $this->processValue($unserialized, $search, $replace, $caseSensitive);
            
            // Serializar nuevamente
            $result = serialize($modified);
            
            // Verificar que el tamaño sea correcto
            if ($this->isSerialized($result)) {
                $this->stats['serialized_updated']++;
                return $result;
            } else {
                throw new Exception('Serialization produced invalid data');
            }
            
        } catch (Exception $e) {
            $this->stats['errors']++;
            $this->log('Error processing serialized data: ' . $e->getMessage(), 'error');
            
            // Retornar original en caso de error
            return $data;
        }
    }
    
    /**
     * Procesar valor recursivamente
     * 
     * @param mixed $value
     * @param string $search
     * @param string $replace
     * @param bool $caseSensitive
     * @return mixed
     */
    private function processValue($value, string $search, string $replace, bool $caseSensitive) {
        if (is_string($value)) {
            // String simple
            return $caseSensitive 
                ? str_replace($search, $replace, $value)
                : str_ireplace($search, $replace, $value);
                
        } elseif (is_array($value)) {
            // Array
            $result = [];
            foreach ($value as $key => $val) {
                // Procesar key si es string
                $newKey = is_string($key) 
                    ? ($caseSensitive ? str_replace($search, $replace, $key) : str_ireplace($search, $replace, $key))
                    : $key;
                
                // Procesar value recursivamente
                $result[$newKey] = $this->processValue($val, $search, $replace, $caseSensitive);
            }
            return $result;
            
        } elseif (is_object($value)) {
            // Object
            $object = clone $value;
            $reflection = new \ReflectionObject($object);
            
            foreach ($reflection->getProperties() as $property) {
                $property->setAccessible(true);
                $propertyValue = $property->getValue($object);
                $newValue = $this->processValue($propertyValue, $search, $replace, $caseSensitive);
                $property->setValue($object, $newValue);
            }
            
            return $object;
            
        } else {
            // Otros tipos (int, float, bool, null)
            return $value;
        }
    }
    
    /**
     * Corregir longitudes en datos serializados
     * 
     * Útil cuando se han modificado strings dentro de datos serializados
     * 
     * @param string $data
     * @return string
     */
    public function fixSerializedLengths(string $data): string {
        if (!$this->isSerialized($data)) {
            return $data;
        }
        
        try {
            // Deserializar y serializar nuevamente corrige las longitudes
            $unserialized = @unserialize($data);
            if ($unserialized === false && $data !== 'b:0;') {
                return $data;
            }
            return serialize($unserialized);
        } catch (Exception $e) {
            $this->log('Error fixing serialized lengths: ' . $e->getMessage(), 'error');
            return $data;
        }
    }
    
    /**
     * Obtener información de estructura serializada
     * 
     * @param string $data
     * @return array|null
     */
    public function getSerializedInfo(string $data): ?array {
        if (!$this->isSerialized($data)) {
            return null;
        }
        
        try {
            $unserialized = @unserialize($data);
            
            if ($unserialized === false && $data !== 'b:0;') {
                return null;
            }
            
            return [
                'type' => gettype($unserialized),
                'size' => $this->getDataSize($unserialized),
                'depth' => $this->getDataDepth($unserialized),
                'serialized_length' => strlen($data),
            ];
            
        } catch (Exception $e) {
            return null;
        }
    }
    
    /**
     * Obtener tamaño de datos (número de elementos)
     * 
     * @param mixed $data
     * @return int
     */
    private function getDataSize($data): int {
        if (is_array($data)) {
            return count($data);
        } elseif (is_object($data)) {
            return count(get_object_vars($data));
        } else {
            return 1;
        }
    }
    
    /**
     * Obtener profundidad de anidamiento
     * 
     * @param mixed $data
     * @param int $currentDepth
     * @return int
     */
    private function getDataDepth($data, int $currentDepth = 0): int {
        if (is_array($data)) {
            if (empty($data)) {
                return $currentDepth;
            }
            
            $maxDepth = $currentDepth;
            foreach ($data as $value) {
                if (is_array($value) || is_object($value)) {
                    $depth = $this->getDataDepth($value, $currentDepth + 1);
                    $maxDepth = max($maxDepth, $depth);
                }
            }
            return $maxDepth;
            
        } elseif (is_object($data)) {
            $properties = get_object_vars($data);
            if (empty($properties)) {
                return $currentDepth;
            }
            
            $maxDepth = $currentDepth;
            foreach ($properties as $value) {
                if (is_array($value) || is_object($value)) {
                    $depth = $this->getDataDepth($value, $currentDepth + 1);
                    $maxDepth = max($maxDepth, $depth);
                }
            }
            return $maxDepth;
            
        } else {
            return $currentDepth;
        }
    }
    
    /**
     * Validar integridad de datos serializados
     * 
     * @param string $data
     * @return array
     */
    public function validateSerialized(string $data): array {
        $result = [
            'valid' => false,
            'can_unserialize' => false,
            'can_reserialize' => false,
            'lengths_match' => false,
            'errors' => [],
        ];
        
        if (!$this->isSerialized($data)) {
            $result['errors'][] = 'Not serialized data';
            return $result;
        }
        
        try {
            // Test 1: Can unserialize?
            $unserialized = @unserialize($data);
            if ($unserialized === false && $data !== 'b:0;') {
                $result['errors'][] = 'Cannot unserialize';
                return $result;
            }
            $result['can_unserialize'] = true;
            
            // Test 2: Can reserialize?
            $reserialized = @serialize($unserialized);
            if ($reserialized === false) {
                $result['errors'][] = 'Cannot reserialize';
                return $result;
            }
            $result['can_reserialize'] = true;
            
            // Test 3: Lengths match?
            if ($this->isSerialized($reserialized)) {
                $result['lengths_match'] = true;
            } else {
                $result['errors'][] = 'Reserialized data has incorrect lengths';
            }
            
            // All tests passed
            if ($result['can_unserialize'] && $result['can_reserialize'] && $result['lengths_match']) {
                $result['valid'] = true;
            }
            
        } catch (Exception $e) {
            $result['errors'][] = 'Validation error: ' . $e->getMessage();
        }
        
        return $result;
    }
    
    /**
     * Búsqueda de patrones en datos serializados
     * 
     * @param string $data
     * @param string $pattern
     * @return array Matches encontrados
     */
    public function searchInSerialized(string $data, string $pattern): array {
        $matches = [];
        
        if (!$this->isSerialized($data)) {
            return $matches;
        }
        
        try {
            $unserialized = @unserialize($data);
            if ($unserialized === false && $data !== 'b:0;') {
                return $matches;
            }
            
            $this->findMatches($unserialized, $pattern, '', $matches);
            
        } catch (Exception $e) {
            $this->log('Error searching in serialized data: ' . $e->getMessage(), 'error');
        }
        
        return $matches;
    }
    
    /**
     * Encontrar matches recursivamente
     * 
     * @param mixed $data
     * @param string $pattern
     * @param string $path
     * @param array &$matches
     */
    private function findMatches($data, string $pattern, string $path, array &$matches): void {
        if (is_string($data)) {
            if (stripos($data, $pattern) !== false) {
                $matches[] = [
                    'path' => $path,
                    'value' => $data,
                    'type' => 'string',
                ];
            }
        } elseif (is_array($data)) {
            foreach ($data as $key => $value) {
                $currentPath = $path . '[' . $key . ']';
                $this->findMatches($value, $pattern, $currentPath, $matches);
            }
        } elseif (is_object($data)) {
            foreach (get_object_vars($data) as $key => $value) {
                $currentPath = $path . '->' . $key;
                $this->findMatches($value, $pattern, $currentPath, $matches);
            }
        }
    }
    
    /**
     * Obtener estadísticas de procesamiento
     * 
     * @return array
     */
    public function getStats(): array {
        return $this->stats;
    }
    
    /**
     * Resetear estadísticas
     */
    public function resetStats(): void {
        $this->stats = [
            'serialized_found' => 0,
            'serialized_updated' => 0,
            'errors' => 0,
        ];
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $context['service'] = 'SerializedDataHandler';
            $logger->log($level, $message, $context);
        }
    }
}
