<?php

namespace SrayWpCloner\Modules\DatabaseSync\Services;

/**
 * Manejador de datos serializados
 * 
 * Maneja la búsqueda y reemplazo seguro en datos serializados de PHP,
 * manteniendo la integridad de los datos.
 */
class SerializedDataHandler {
    
    /**
     * Realizar búsqueda y reemplazo en datos potencialmente serializados
     * 
     * @param mixed $data Datos a procesar
     * @param array $searchReplace Array de búsqueda => reemplazo
     * @return mixed Datos procesados
     */
    public function searchReplace($data, array $searchReplace) {
        // Si no hay nada que reemplazar, retornar tal cual
        if (empty($searchReplace)) {
            return $data;
        }
        
        // Si es un string, verificar si está serializado
        if (is_string($data)) {
            if ($this->isSerialized($data)) {
                $data = $this->searchReplaceSerializedString($data, $searchReplace);
            } else {
                // Simple búsqueda y reemplazo en string
                foreach ($searchReplace as $search => $replace) {
                    $data = str_replace($search, $replace, $data);
                }
            }
        } elseif (is_array($data)) {
            // Procesar array recursivamente
            foreach ($data as $key => $value) {
                $data[$key] = $this->searchReplace($value, $searchReplace);
            }
        } elseif (is_object($data)) {
            // Procesar objeto
            foreach ($data as $key => $value) {
                $data->$key = $this->searchReplace($value, $searchReplace);
            }
        }
        
        return $data;
    }
    
    /**
     * Verificar si un string está serializado
     * 
     * @param string $data
     * @return bool
     */
    public function isSerialized(string $data): bool {
        // Si no es un string, no está serializado
        if (!is_string($data)) {
            return false;
        }
        
        $data = trim($data);
        
        if ('N;' === $data) {
            return true;
        }
        
        if (strlen($data) < 4) {
            return false;
        }
        
        if (':' !== $data[1]) {
            return false;
        }
        
        if (';' !== substr($data, -1)) {
            return false;
        }
        
        $token = $data[0];
        
        switch ($token) {
            case 's':
                if ('"' !== substr($data, -2, 1)) {
                    return false;
                }
            case 'a':
            case 'O':
                return (bool) preg_match("/^{$token}:[0-9]+:/s", $data);
            case 'b':
            case 'i':
            case 'd':
                $end = '';
                return (bool) preg_match("/^{$token}:[0-9.E+-]+;$/", $data);
        }
        
        return false;
    }
    
    /**
     * Búsqueda y reemplazo en string serializado
     * 
     * @param string $serialized
     * @param array $searchReplace
     * @return string
     */
    private function searchReplaceSerializedString(string $serialized, array $searchReplace): string {
        // Deserializar
        $unserialized = @unserialize($serialized);
        
        if ($unserialized === false && $serialized !== 'b:0;') {
            // No se pudo deserializar, hacer búsqueda/reemplazo simple
            foreach ($searchReplace as $search => $replace) {
                $serialized = str_replace($search, $replace, $serialized);
            }
            return $serialized;
        }
        
        // Procesar recursivamente
        $unserialized = $this->searchReplace($unserialized, $searchReplace);
        
        // Volver a serializar
        return serialize($unserialized);
    }
    
    /**
     * Arreglar datos serializados corruptos
     * 
     * @param string $serialized
     * @return string
     */
    public function fixSerializedString(string $serialized): string {
        // Patrón para encontrar strings serializados
        $pattern = '/s:(\d+):"(.*?)";/s';
        
        return preg_replace_callback($pattern, function($matches) {
            $declaredLength = intval($matches[1]);
            $actualLength = strlen($matches[2]);
            
            if ($declaredLength !== $actualLength) {
                // Corregir la longitud
                return 's:' . $actualLength . ':"' . $matches[2] . '";';
            }
            
            return $matches[0];
        }, $serialized);
    }
    
    /**
     * Validar integridad de datos serializados
     * 
     * @param string $serialized
     * @return bool
     */
    public function validateSerialized(string $serialized): bool {
        $result = @unserialize($serialized);
        return $result !== false || $serialized === 'b:0;';
    }
    
    /**
     * Obtener tipo de dato serializado
     * 
     * @param string $serialized
     * @return string|null
     */
    public function getSerializedType(string $serialized): ?string {
        if (!$this->isSerialized($serialized)) {
            return null;
        }
        
        $type = $serialized[0];
        
        $types = [
            'b' => 'boolean',
            'i' => 'integer',
            'd' => 'double',
            's' => 'string',
            'a' => 'array',
            'O' => 'object',
            'N' => 'null',
        ];
        
        return $types[$type] ?? null;
    }
}
