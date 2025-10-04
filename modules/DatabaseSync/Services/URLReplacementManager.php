<?php
/**
 * URL Replacement Manager
 * 
 * Gestiona reemplazos múltiples de URLs durante la sincronización.
 * Permite configurar diferentes reemplazos con alcance granular.
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Services
 */

namespace SrayWpCloner\Modules\DatabaseSync\Services;

class URLReplacementManager {
    
    /**
     * Obtener configuración por defecto de reemplazos
     * 
     * @return array
     */
    public static function getDefaultReplacements(): array {
        return [
            'enabled' => false,
            'rules' => [],
            'scope' => [
                'post_content' => ['enabled' => true, 'label' => 'Contenido de posts'],
                'post_excerpt' => ['enabled' => true, 'label' => 'Extractos'],
                'post_meta' => ['enabled' => true, 'label' => 'Custom fields'],
                'options' => ['enabled' => true, 'label' => 'Opciones de WordPress'],
                'widget_content' => ['enabled' => true, 'label' => 'Contenido de widgets'],
                'menu_items' => ['enabled' => true, 'label' => 'URLs en menús'],
                'term_meta' => ['enabled' => false, 'label' => 'Metadatos de taxonomías'],
                'comment_content' => ['enabled' => false, 'label' => 'Contenido de comentarios'],
            ],
            'options' => [
                'case_sensitive' => false,
                'update_guid' => false, // GUID no se recomienda cambiar
                'backup_before' => true,
            ],
        ];
    }
    
    /**
     * Crear regla de reemplazo automática basada en URLs
     * 
     * @param string $oldUrl URL original
     * @param string $newUrl URL nueva
     * @return array Regla de reemplazo
     */
    public static function createAutoRule(string $oldUrl, string $newUrl): array {
        // Limpiar URLs
        $oldUrl = self::normalizeUrl($oldUrl);
        $newUrl = self::normalizeUrl($newUrl);
        
        return [
            'id' => uniqid('rule_'),
            'old_value' => $oldUrl,
            'new_value' => $newUrl,
            'type' => 'url',
            'auto_generated' => true,
            'enabled' => true,
        ];
    }
    
    /**
     * Normalizar URL para comparación
     * 
     * @param string $url URL a normalizar
     * @return string URL normalizada
     */
    public static function normalizeUrl(string $url): string {
        // Remover trailing slash
        $url = rtrim($url, '/');
        
        // Remover protocolo si se pide
        // (para facilitar reemplazos http <-> https)
        
        return $url;
    }
    
    /**
     * Generar variaciones de URL
     * 
     * @param string $url URL base
     * @return array Variaciones de la URL
     */
    public static function generateUrlVariations(string $url): array {
        $variations = [];
        
        // URL original
        $variations[] = $url;
        
        // Con/sin trailing slash
        $variations[] = rtrim($url, '/');
        $variations[] = trailingslashit($url);
        
        // http vs https
        if (strpos($url, 'https://') === 0) {
            $variations[] = str_replace('https://', 'http://', $url);
            $variations[] = str_replace('https://', 'http://', rtrim($url, '/'));
        } else if (strpos($url, 'http://') === 0) {
            $variations[] = str_replace('http://', 'https://', $url);
            $variations[] = str_replace('http://', 'https://', rtrim($url, '/'));
        }
        
        // www vs no-www
        if (strpos($url, '://www.') !== false) {
            $variations[] = str_replace('://www.', '://', $url);
        } else if (preg_match('/^https?:\/\/([^w]|$)/', $url)) {
            $withWww = preg_replace('/^(https?:\/\/)/', '$1www.', $url);
            $variations[] = $withWww;
        }
        
        // Remover duplicados
        return array_unique($variations);
    }
    
    /**
     * Ejecutar reemplazos en contenido SQL
     * 
     * @param string $sqlContent Contenido SQL
     * @param array $replacements Configuración de reemplazos
     * @return array Resultado con SQL modificado y estadísticas
     */
    public function executeReplacements(string $sqlContent, array $replacements): array {
        $stats = [
            'replacements_made' => 0,
            'rules_applied' => 0,
            'bytes_changed' => 0,
        ];
        
        if (empty($replacements['enabled']) || empty($replacements['rules'])) {
            return [
                'sql' => $sqlContent,
                'stats' => $stats,
            ];
        }
        
        $modifiedSql = $sqlContent;
        $originalLength = strlen($sqlContent);
        
        // Aplicar cada regla
        foreach ($replacements['rules'] as $rule) {
            if (empty($rule['enabled'])) {
                continue;
            }
            
            $oldValue = $rule['old_value'];
            $newValue = $rule['new_value'];
            
            // Aplicar según tipo
            switch ($rule['type'] ?? 'url') {
                case 'url':
                    $result = $this->replaceUrlInSql($modifiedSql, $oldValue, $newValue, $replacements);
                    break;
                    
                case 'text':
                    $result = $this->replaceTextInSql($modifiedSql, $oldValue, $newValue, $replacements);
                    break;
                    
                case 'serialized':
                    $result = $this->replaceInSerializedData($modifiedSql, $oldValue, $newValue);
                    break;
                    
                default:
                    $result = ['sql' => $modifiedSql, 'count' => 0];
            }
            
            $modifiedSql = $result['sql'];
            $stats['replacements_made'] += $result['count'];
            
            if ($result['count'] > 0) {
                $stats['rules_applied']++;
            }
        }
        
        $stats['bytes_changed'] = abs(strlen($modifiedSql) - $originalLength);
        
        return [
            'sql' => $modifiedSql,
            'stats' => $stats,
        ];
    }
    
    /**
     * Reemplazar URL en SQL
     * 
     * @param string $sql Contenido SQL
     * @param string $oldUrl URL antigua
     * @param string $newUrl URL nueva
     * @param array $config Configuración
     * @return array
     */
    private function replaceUrlInSql(string $sql, string $oldUrl, string $newUrl, array $config): array {
        $count = 0;
        
        // Generar todas las variaciones de la URL
        $oldVariations = self::generateUrlVariations($oldUrl);
        $newVariations = self::generateUrlVariations($newUrl);
        
        // Reemplazar cada variación
        foreach ($oldVariations as $i => $oldVar) {
            $newVar = $newVariations[$i] ?? $newUrl;
            
            // Reemplazo directo
            if (!empty($config['options']['case_sensitive'])) {
                $sql = str_replace($oldVar, $newVar, $sql, $replaceCount);
            } else {
                $sql = str_ireplace($oldVar, $newVar, $sql, $replaceCount);
            }
            
            $count += $replaceCount;
            
            // También reemplazar versiones escapadas para SQL
            $oldEscaped = addslashes($oldVar);
            $newEscaped = addslashes($newVar);
            $sql = str_replace($oldEscaped, $newEscaped, $sql, $replaceCount);
            $count += $replaceCount;
        }
        
        return [
            'sql' => $sql,
            'count' => $count,
        ];
    }
    
    /**
     * Reemplazar texto simple en SQL
     * 
     * @param string $sql Contenido SQL
     * @param string $oldText Texto antiguo
     * @param string $newText Texto nuevo
     * @param array $config Configuración
     * @return array
     */
    private function replaceTextInSql(string $sql, string $oldText, string $newText, array $config): array {
        $count = 0;
        
        if (!empty($config['options']['case_sensitive'])) {
            $sql = str_replace($oldText, $newText, $sql, $count);
        } else {
            $sql = str_ireplace($oldText, $newText, $sql, $count);
        }
        
        return [
            'sql' => $sql,
            'count' => $count,
        ];
    }
    
    /**
     * Reemplazar en datos serializados (más complejo)
     * 
     * @param string $sql Contenido SQL
     * @param string $oldValue Valor antiguo
     * @param string $newValue Valor nuevo
     * @return array
     */
    private function replaceInSerializedData(string $sql, string $oldValue, string $newValue): array {
        $count = 0;
        
        // Buscar datos serializados en el SQL
        // Patrón para detectar datos serializados de PHP
        $pattern = '/s:\d+:"[^"]*' . preg_quote($oldValue, '/') . '[^"]*"/';
        
        if (preg_match_all($pattern, $sql, $matches)) {
            foreach ($matches[0] as $serialized) {
                // Intentar deserializar
                $data = @unserialize($serialized);
                
                if ($data !== false) {
                    // Reemplazar recursivamente
                    $modified = $this->replaceInArray($data, $oldValue, $newValue);
                    
                    // Serializar nuevamente
                    $newSerialized = serialize($modified);
                    
                    // Reemplazar en SQL
                    $sql = str_replace($serialized, $newSerialized, $sql, $replaceCount);
                    $count += $replaceCount;
                }
            }
        }
        
        return [
            'sql' => $sql,
            'count' => $count,
        ];
    }
    
    /**
     * Reemplazar valor en array recursivamente
     * 
     * @param mixed $data Datos
     * @param string $oldValue Valor antiguo
     * @param string $newValue Valor nuevo
     * @return mixed
     */
    private function replaceInArray($data, string $oldValue, string $newValue) {
        if (is_string($data)) {
            return str_replace($oldValue, $newValue, $data);
        }
        
        if (is_array($data)) {
            foreach ($data as $key => $value) {
                $data[$key] = $this->replaceInArray($value, $oldValue, $newValue);
            }
        }
        
        if (is_object($data)) {
            foreach ($data as $key => $value) {
                $data->$key = $this->replaceInArray($value, $oldValue, $newValue);
            }
        }
        
        return $data;
    }
    
    /**
     * Validar reglas de reemplazo
     * 
     * @param array $replacements Configuración de reemplazos
     * @return true|\WP_Error
     */
    public function validateReplacements(array $replacements) {
        if (empty($replacements['enabled'])) {
            return true; // No hay nada que validar
        }
        
        if (empty($replacements['rules'])) {
            return new \WP_Error(
                'no_rules',
                __('Debes agregar al menos una regla de reemplazo', 'sray-wp-cloner')
            );
        }
        
        // Validar cada regla
        foreach ($replacements['rules'] as $i => $rule) {
            if (empty($rule['enabled'])) {
                continue;
            }
            
            if (empty($rule['old_value'])) {
                return new \WP_Error(
                    'invalid_rule',
                    sprintf(__('Regla #%d: Debes especificar un valor a reemplazar', 'sray-wp-cloner'), $i + 1)
                );
            }
            
            if (empty($rule['new_value'])) {
                return new \WP_Error(
                    'invalid_rule',
                    sprintf(__('Regla #%d: Debes especificar el nuevo valor', 'sray-wp-cloner'), $i + 1)
                );
            }
            
            // Validar que no sean iguales
            if ($rule['old_value'] === $rule['new_value']) {
                return new \WP_Error(
                    'invalid_rule',
                    sprintf(__('Regla #%d: Los valores antiguo y nuevo no pueden ser iguales', 'sray-wp-cloner'), $i + 1)
                );
            }
        }
        
        return true;
    }
    
    /**
     * Obtener vista previa de reemplazos
     * 
     * @param string $sampleContent Contenido de muestra
     * @param array $replacements Configuración de reemplazos
     * @param int $maxExamples Máximo de ejemplos a retornar
     * @return array Ejemplos de reemplazos
     */
    public function previewReplacements(string $sampleContent, array $replacements, int $maxExamples = 10): array {
        $examples = [];
        
        if (empty($replacements['enabled']) || empty($replacements['rules'])) {
            return $examples;
        }
        
        foreach ($replacements['rules'] as $rule) {
            if (empty($rule['enabled'])) {
                continue;
            }
            
            $oldValue = $rule['old_value'];
            $newValue = $rule['new_value'];
            
            // Buscar ocurrencias en el contenido de muestra
            $pattern = '/.{0,50}' . preg_quote($oldValue, '/') . '.{0,50}/i';
            
            if (preg_match_all($pattern, $sampleContent, $matches, PREG_OFFSET_CAPTURE)) {
                foreach ($matches[0] as $i => $match) {
                    if (count($examples) >= $maxExamples) {
                        break 2;
                    }
                    
                    $before = $match[0];
                    $after = str_replace($oldValue, $newValue, $before);
                    
                    $examples[] = [
                        'rule' => $oldValue . ' → ' . $newValue,
                        'before' => $before,
                        'after' => $after,
                        'position' => $match[1],
                    ];
                }
            }
        }
        
        return $examples;
    }
}
