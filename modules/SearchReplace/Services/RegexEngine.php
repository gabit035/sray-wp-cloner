<?php

namespace SrayWpCloner\Modules\SearchReplace\Services;

use SrayWpCloner\Core\Container;

/**
 * Motor de expresiones regulares
 * 
 * Gestiona la validación y procesamiento de expresiones regulares
 * para búsqueda y reemplazo avanzado.
 */
class RegexEngine {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var array Patrones comunes predefinidos
     */
    private $commonPatterns = [
        'email' => '/[a-zA-Z0-9._%+-]+@[a-zA-Z0-9.-]+\.[a-zA-Z]{2,}/',
        'url' => '/https?:\/\/(www\.)?[-a-zA-Z0-9@:%._\+~#=]{1,256}\.[a-zA-Z0-9()]{1,6}\b([-a-zA-Z0-9()@:%_\+.~#?&\/\/=]*)/',
        'ip' => '/\b(?:[0-9]{1,3}\.){3}[0-9]{1,3}\b/',
        'phone' => '/(\+?[0-9]{1,3}[\s.-]?)?(\(?[0-9]{1,4}\)?[\s.-]?)?[0-9]{1,4}[\s.-]?[0-9]{1,4}/',
        'html_tag' => '/<([a-z]+)([^<]+)*(?:>(.*)<\/\1>|\s+\/>)/',
        'css_class' => '/class\s*=\s*["\']([^"\']+)["\']/',
        'wordpress_shortcode' => '/\[([a-z_-]+)([^\]]*)\](?:([^\[]*)\[\/\1\])?/',
        'sql_table' => '/`?([a-z_][a-z0-9_]*)`?/i',
        'hex_color' => '/#([A-Fa-f0-9]{6}|[A-Fa-f0-9]{3})/',
        'date' => '/\d{4}-\d{2}-\d{2}/',
    ];
    
    /**
     * @var array Modificadores permitidos
     */
    private $allowedModifiers = ['i', 'm', 's', 'x', 'u', 'U', 'A', 'D'];
    
    /**
     * @var int Límite de backtracking
     */
    private $backtrackLimit = 1000000;
    
    /**
     * @var int Límite de recursión
     */
    private $recursionLimit = 100000;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        
        // Configurar límites seguros
        ini_set('pcre.backtrack_limit', $this->backtrackLimit);
        ini_set('pcre.recursion_limit', $this->recursionLimit);
    }
    
    /**
     * Validar expresión regular
     * 
     * @param string $pattern
     * @return array
     */
    public function validate(string $pattern): array {
        $result = [
            'valid' => false,
            'error' => null,
            'warnings' => [],
            'info' => [],
        ];
        
        // Verificar si está vacío
        if (empty($pattern)) {
            $result['error'] = 'Pattern cannot be empty';
            return $result;
        }
        
        // Extraer delimitador y modificadores
        $parts = $this->parsePattern($pattern);
        if (!$parts) {
            $result['error'] = 'Invalid pattern format. Pattern must start and end with delimiters';
            return $result;
        }
        
        // Validar modificadores
        if (!empty($parts['modifiers'])) {
            $invalidModifiers = $this->validateModifiers($parts['modifiers']);
            if (!empty($invalidModifiers)) {
                $result['error'] = 'Invalid modifiers: ' . implode(', ', $invalidModifiers);
                return $result;
            }
        }
        
        // Probar la expresión regular
        $testResult = $this->testPattern($pattern);
        if (!$testResult['valid']) {
            $result['error'] = $testResult['error'];
            return $result;
        }
        
        // Verificar complejidad
        $complexity = $this->analyzeComplexity($parts['body']);
        if ($complexity['score'] > 8) {
            $result['warnings'][] = 'Pattern is very complex and may cause performance issues';
        }
        
        // Verificar posibles problemas
        $issues = $this->checkPotentialIssues($parts['body']);
        if (!empty($issues)) {
            $result['warnings'] = array_merge($result['warnings'], $issues);
        }
        
        // Pattern es válido
        $result['valid'] = true;
        $result['info'] = [
            'delimiter' => $parts['delimiter'],
            'modifiers' => $parts['modifiers'],
            'complexity' => $complexity,
            'estimated_performance' => $this->estimatePerformance($complexity),
        ];
        
        return $result;
    }
    
    /**
     * Parsear patrón
     * 
     * @param string $pattern
     * @return array|null
     */
    private function parsePattern(string $pattern): ?array {
        if (strlen($pattern) < 2) {
            return null;
        }
        
        $delimiter = $pattern[0];
        
        // Verificar delimitador válido
        if (!in_array($delimiter, ['/', '#', '~', '!', '@', '|', '%', '`'])) {
            return null;
        }
        
        // Buscar el delimitador de cierre
        $lastDelimiterPos = strrpos($pattern, $delimiter);
        if ($lastDelimiterPos === 0) {
            return null;
        }
        
        $body = substr($pattern, 1, $lastDelimiterPos - 1);
        $modifiers = substr($pattern, $lastDelimiterPos + 1);
        
        return [
            'delimiter' => $delimiter,
            'body' => $body,
            'modifiers' => $modifiers,
        ];
    }
    
    /**
     * Validar modificadores
     * 
     * @param string $modifiers
     * @return array
     */
    private function validateModifiers(string $modifiers): array {
        $invalid = [];
        
        for ($i = 0; $i < strlen($modifiers); $i++) {
            $modifier = $modifiers[$i];
            if (!in_array($modifier, $this->allowedModifiers)) {
                $invalid[] = $modifier;
            }
        }
        
        return $invalid;
    }
    
    /**
     * Probar patrón
     * 
     * @param string $pattern
     * @return array
     */
    private function testPattern(string $pattern): array {
        $result = ['valid' => false, 'error' => null];
        
        // Deshabilitar errores temporalmente
        $oldErrorReporting = error_reporting(0);
        
        try {
            // Intentar ejecutar el patrón con una cadena de prueba vacía
            $test = @preg_match($pattern, '');
            
            if ($test === false) {
                $error = error_get_last();
                $result['error'] = $error ? $this->parseRegexError($error['message']) : 'Invalid regular expression';
            } else {
                $result['valid'] = true;
            }
        } catch (\Exception $e) {
            $result['error'] = 'Pattern validation failed: ' . $e->getMessage();
        }
        
        // Restaurar reporte de errores
        error_reporting($oldErrorReporting);
        
        return $result;
    }
    
    /**
     * Analizar complejidad
     * 
     * @param string $body
     * @return array
     */
    private function analyzeComplexity(string $body): array {
        $complexity = [
            'score' => 0,
            'factors' => [],
        ];
        
        // Contar grupos de captura
        $captureGroups = substr_count($body, '(') - substr_count($body, '(?:');
        if ($captureGroups > 0) {
            $complexity['score'] += $captureGroups;
            $complexity['factors'][] = "$captureGroups capture groups";
        }
        
        // Contar alternativas
        $alternatives = substr_count($body, '|');
        if ($alternatives > 0) {
            $complexity['score'] += $alternatives * 2;
            $complexity['factors'][] = "$alternatives alternatives";
        }
        
        // Contar cuantificadores
        preg_match_all('/[*+?]/', $body, $matches);
        $quantifiers = count($matches[0]);
        if ($quantifiers > 0) {
            $complexity['score'] += $quantifiers;
            $complexity['factors'][] = "$quantifiers quantifiers";
        }
        
        // Contar cuantificadores codiciosos
        preg_match_all('/\{[\d,]+\}/', $body, $matches);
        $greedyQuantifiers = count($matches[0]);
        if ($greedyQuantifiers > 0) {
            $complexity['score'] += $greedyQuantifiers * 2;
            $complexity['factors'][] = "$greedyQuantifiers greedy quantifiers";
        }
        
        // Contar lookaheads/lookbehinds
        preg_match_all('/\(\?[=!<]/', $body, $matches);
        $lookArounds = count($matches[0]);
        if ($lookArounds > 0) {
            $complexity['score'] += $lookArounds * 3;
            $complexity['factors'][] = "$lookArounds lookarounds";
        }
        
        // Longitud del patrón
        if (strlen($body) > 100) {
            $complexity['score'] += 2;
            $complexity['factors'][] = "Pattern length > 100";
        }
        
        return $complexity;
    }
    
    /**
     * Verificar problemas potenciales
     * 
     * @param string $body
     * @return array
     */
    private function checkPotentialIssues(string $body): array {
        $issues = [];
        
        // Verificar backtracking catastrófico
        if (preg_match('/(\.\*)+/', $body)) {
            $issues[] = 'Pattern may cause catastrophic backtracking';
        }
        
        // Verificar grupos anidados excesivos
        $nestingLevel = $this->calculateNestingLevel($body);
        if ($nestingLevel > 3) {
            $issues[] = "Deep nesting detected (level $nestingLevel)";
        }
        
        // Verificar rangos amplios
        if (preg_match('/\[\^[^\]]{20,}\]/', $body)) {
            $issues[] = 'Large character class detected';
        }
        
        // Verificar uso de .* al inicio
        if (strpos($body, '.*') === 0) {
            $issues[] = 'Pattern starts with .* which may be inefficient';
        }
        
        return $issues;
    }
    
    /**
     * Calcular nivel de anidamiento
     * 
     * @param string $body
     * @return int
     */
    private function calculateNestingLevel(string $body): int {
        $maxLevel = 0;
        $currentLevel = 0;
        
        for ($i = 0; $i < strlen($body); $i++) {
            if ($body[$i] === '(' && ($i === 0 || $body[$i-1] !== '\\')) {
                $currentLevel++;
                $maxLevel = max($maxLevel, $currentLevel);
            } elseif ($body[$i] === ')' && ($i === 0 || $body[$i-1] !== '\\')) {
                $currentLevel--;
            }
        }
        
        return $maxLevel;
    }
    
    /**
     * Estimar rendimiento
     * 
     * @param array $complexity
     * @return string
     */
    private function estimatePerformance(array $complexity): string {
        $score = $complexity['score'];
        
        if ($score <= 2) {
            return 'excellent';
        } elseif ($score <= 5) {
            return 'good';
        } elseif ($score <= 8) {
            return 'moderate';
        } elseif ($score <= 12) {
            return 'poor';
        } else {
            return 'very poor';
        }
    }
    
    /**
     * Parsear error de regex
     * 
     * @param string $error
     * @return string
     */
    private function parseRegexError(string $error): string {
        // Mapeo de errores comunes
        $errorMap = [
            'Delimiter must not be alphanumeric' => 'Invalid delimiter. Use /, #, ~, etc.',
            'No ending delimiter' => 'Pattern must end with the same delimiter it starts with',
            'Unknown modifier' => 'Invalid modifier in pattern',
            'Compilation failed' => 'Pattern compilation failed. Check syntax',
            'nothing to repeat' => 'Invalid quantifier usage',
            'unmatched parentheses' => 'Unmatched parentheses in pattern',
            'missing )' => 'Missing closing parenthesis',
            'missing ]' => 'Missing closing bracket in character class',
        ];
        
        foreach ($errorMap as $key => $message) {
            if (stripos($error, $key) !== false) {
                return $message;
            }
        }
        
        // Extraer solo la parte relevante del error
        if (preg_match('/preg_match\(\): (.+)/', $error, $matches)) {
            return $matches[1];
        }
        
        return $error;
    }
    
    /**
     * Escapar string para uso en regex
     * 
     * @param string $string
     * @param string $delimiter
     * @return string
     */
    public function escape(string $string, string $delimiter = '/'): string {
        return preg_quote($string, $delimiter);
    }
    
    /**
     * Construir patrón desde string
     * 
     * @param string $string
     * @param array $options
     * @return string
     */
    public function buildPattern(string $string, array $options = []): string {
        $delimiter = $options['delimiter'] ?? '/';
        $modifiers = '';
        
        // Escapar el string
        $escaped = $this->escape($string, $delimiter);
        
        // Agregar modificadores
        if ($options['case_insensitive'] ?? false) {
            $modifiers .= 'i';
        }
        
        if ($options['multiline'] ?? false) {
            $modifiers .= 'm';
        }
        
        if ($options['dotall'] ?? false) {
            $modifiers .= 's';
        }
        
        if ($options['unicode'] ?? false) {
            $modifiers .= 'u';
        }
        
        return $delimiter . $escaped . $delimiter . $modifiers;
    }
    
    /**
     * Obtener patrones comunes
     * 
     * @return array
     */
    public function getCommonPatterns(): array {
        return $this->commonPatterns;
    }
    
    /**
     * Agregar patrón común
     * 
     * @param string $name
     * @param string $pattern
     */
    public function addCommonPattern(string $name, string $pattern): void {
        $this->commonPatterns[$name] = $pattern;
    }
    
    /**
     * Aplicar patrón común
     * 
     * @param string $name
     * @param string $subject
     * @param string $replacement
     * @return string|null
     */
    public function applyCommonPattern(string $name, string $subject, string $replacement = ''): ?string {
        if (!isset($this->commonPatterns[$name])) {
            return null;
        }
        
        return preg_replace($this->commonPatterns[$name], $replacement, $subject);
    }
    
    /**
     * Extraer coincidencias
     * 
     * @param string $pattern
     * @param string $subject
     * @param int $limit
     * @return array
     */
    public function extractMatches(string $pattern, string $subject, int $limit = -1): array {
        $matches = [];
        
        if ($limit === -1) {
            preg_match_all($pattern, $subject, $matches, PREG_SET_ORDER);
        } else {
            preg_match_all($pattern, $subject, $matches, PREG_SET_ORDER, 0, $limit);
        }
        
        return $matches;
    }
    
    /**
     * Generar pattern para URLs de WordPress
     * 
     * @param string $oldDomain
     * @param bool $includeProtocol
     * @return string
     */
    public function generateUrlPattern(string $oldDomain, bool $includeProtocol = true): string {
        $escaped = $this->escape($oldDomain, '/');
        
        if ($includeProtocol) {
            return '/https?:\/\/' . $escaped . '/i';
        } else {
            return '/' . $escaped . '/i';
        }
    }
    
    /**
     * Generar pattern para shortcodes de WordPress
     * 
     * @param string $shortcode
     * @return string
     */
    public function generateShortcodePattern(string $shortcode): string {
        $escaped = $this->escape($shortcode, '/');
        return '/\[' . $escaped . '([^\]]*)\](?:([^\[]*)\[\/' . $escaped . '\])?/';
    }
}
