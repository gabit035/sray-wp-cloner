<?php

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;

/**
 * Gestor de Autenticación Remota
 * 
 * Maneja la autenticación, autorización y seguridad
 * para las conexiones remotas entre sitios WordPress.
 */
class RemoteAuthManager {
    
    /**
     * Container de servicios
     * 
     * @var Container
     */
    private $container;
    
    /**
     * Tiempo de vida del token (segundos)
     * 
     * @var int
     */
    private $tokenLifetime = 3600; // 1 hora
    
    /**
     * Límite de rate por IP
     * 
     * @var int
     */
    private $rateLimit = 60; // peticiones por hora
    
    /**
     * Cache de tokens
     * 
     * @var array
     */
    private $tokenCache = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        
        // Configurar lifetime del token
        $this->tokenLifetime = get_option('sray_wpc_token_lifetime', 3600);
        $this->rateLimit = get_option('sray_wpc_rate_limit', 60);
    }
    
    /**
     * Generar nueva API key
     * 
     * @param array $options
     * @return array
     * @throws \Exception
     */
    public function generateApiKey(array $options = []): array {
        global $wpdb;
        
        // Generar key y secret únicos
        $apiKey = $this->generateUniqueKey();
        $apiSecret = $this->generateSecret();
        
        // Preparar datos
        $data = [
            'name' => sanitize_text_field($options['name'] ?? 'API Key ' . date('Y-m-d')),
            'api_key' => $apiKey,
            'api_secret' => $this->hashSecret($apiSecret),
            'permissions' => maybe_serialize($options['permissions'] ?? ['read', 'write']),
            'expires_at' => isset($options['expires']) ? $options['expires'] : null,
            'status' => 'active',
            'created_at' => current_time('mysql'),
        ];
        
        // Insertar en base de datos
        $result = $wpdb->insert(
            $wpdb->prefix . 'sray_wpc_api_keys',
            $data
        );
        
        if ($result === false) {
            error_log("RemoteAuthManager::generateApiKey - Failed to insert: " . $wpdb->last_error);
            throw new \Exception('Failed to generate API key');
        }
        
        $this->log('API key generated: ' . $data['name'], 'info');
        
        return [
            'id' => $wpdb->insert_id,
            'key' => $apiKey,
            'secret' => $apiSecret, // Devolver sin hash para que el usuario lo guarde
            'name' => $data['name'],
            'expires' => $data['expires_at'],
        ];
    }
    
    /**
     * Verificar credenciales de API
     * 
     * @param string $apiKey
     * @param string $apiSecret
     * @return array
     * @throws \Exception
     */
    public function verifyCredentials(string $apiKey, string $apiSecret): array {
        global $wpdb;
        
        // Buscar API key
        $keyData = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sray_wpc_api_keys WHERE api_key = %s AND status = 'active'",
                $apiKey
            ),
            ARRAY_A
        );
        
        if (!$keyData) {
            throw new \Exception('Invalid API key');
        }
        
        // Verificar secret
        if (!$this->verifySecret($apiSecret, $keyData['api_secret'])) {
            throw new \Exception('Invalid API secret');
        }
        
        // Verificar expiración
        if ($keyData['expires_at'] && strtotime($keyData['expires_at']) < time()) {
            throw new \Exception('API key has expired');
        }
        
        // Actualizar último uso
        $wpdb->update(
            $wpdb->prefix . 'sray_wpc_api_keys',
            ['last_used_at' => current_time('mysql')],
            ['id' => $keyData['id']],
            ['%s'],
            ['%d']
        );
        
        return [
            'valid' => true,
            'key_id' => $keyData['id'],
            'name' => $keyData['name'],
            'permissions' => maybe_unserialize($keyData['permissions']),
            'expires' => $keyData['expires_at'],
        ];
    }
    
    /**
     * Verificar solo API key (sin secret) - para compatibilidad
     * 
     * @param string $apiKey
     * @return array
     * @throws \Exception
     */
    public function verifyApiKeyOnly(string $apiKey): array {
        global $wpdb;
        
        // Buscar API key
        $keyData = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}sray_wpc_api_keys WHERE api_key = %s AND status = 'active'",
                $apiKey
            ),
            ARRAY_A
        );
        
        if (!$keyData) {
            throw new \Exception('Invalid API key');
        }
        
        // Verificar expiración
        if ($keyData['expires_at'] && strtotime($keyData['expires_at']) < time()) {
            throw new \Exception('API key has expired');
        }
        
        // Actualizar último uso
        $wpdb->update(
            $wpdb->prefix . 'sray_wpc_api_keys',
            ['last_used_at' => current_time('mysql')],
            ['id' => $keyData['id']],
            ['%s'],
            ['%d']
        );
        
        return [
            'valid' => true,
            'key_id' => $keyData['id'],
            'name' => $keyData['name'],
            'permissions' => maybe_unserialize($keyData['permissions']),
            'expires' => $keyData['expires_at'],
        ];
    }
    
    /**
     * Intercambiar credenciales por token temporal
     * 
     * @param string $apiKey
     * @param string $apiSecret
     * @return string Token JWT
     * @throws \Exception
     */
    public function exchangeToken(string $apiKey, string $apiSecret): string {
        // Verificar credenciales
        $credentials = $this->verifyCredentials($apiKey, $apiSecret);
        
        // Generar token JWT
        $token = $this->generateJWT([
            'key_id' => $credentials['key_id'],
            'permissions' => $credentials['permissions'],
            'exp' => time() + $this->tokenLifetime,
            'iat' => time(),
            'iss' => get_site_url(),
            'sub' => $apiKey,
        ]);
        
        // Guardar en cache
        $this->cacheToken($token, $credentials);
        
        $this->log('Token exchanged for API key: ' . $credentials['name'], 'info');
        
        return $token;
    }
    
    /**
     * Verificar token JWT
     * 
     * @param string $token
     * @return array
     * @throws \Exception
     */
    public function verifyToken(string $token): array {
        // Verificar en cache primero
        if (isset($this->tokenCache[$token])) {
            $cached = $this->tokenCache[$token];
            if ($cached['expires'] > time()) {
                return $cached['data'];
            }
            unset($this->tokenCache[$token]);
        }
        
        // Decodificar JWT
        $payload = $this->decodeJWT($token);
        
        // Verificar expiración
        if (!isset($payload['exp']) || $payload['exp'] < time()) {
            throw new \Exception('Token has expired');
        }
        
        // Verificar emisor
        if (!isset($payload['iss']) || $payload['iss'] !== get_site_url()) {
            throw new \Exception('Invalid token issuer');
        }
        
        return [
            'valid' => true,
            'key_id' => $payload['key_id'],
            'permissions' => $payload['permissions'],
            'expires' => $payload['exp'],
        ];
    }
    
    /**
     * Verificar solicitud REST API
     * 
     * @param \WP_REST_Request $request
     * @return bool
     */
    public function verifyRequest(\WP_REST_Request $request): bool {
        error_log('========== RemoteAuthManager::verifyRequest START ==========');
        error_log('Route: ' . $request->get_route());
        error_log('Method: ' . $request->get_method());
        
        try {
            // Obtener token del header Authorization (múltiples métodos)
            $authorization = $request->get_header('authorization');
            error_log('Authorization from get_header: ' . ($authorization ?: 'EMPTY'));
            
            // Fallback: intentar obtener de $_SERVER
            if (!$authorization) {
                $authorization = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
            }
            
            // Fallback: Apache puede pasar como REDIRECT_HTTP_AUTHORIZATION
            if (!$authorization) {
                $authorization = $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
            }
            
            // Fallback: intentar con PHP's getallheaders si existe
            if (!$authorization && function_exists('getallheaders')) {
                $headers = getallheaders();
                $authorization = $headers['Authorization'] ?? $headers['authorization'] ?? '';
            }
            
            // Fallback final: verificar si viene como parámetro en el request
            if (!$authorization) {
                $apiKey = $request->get_param('api_key') ?: $request->get_param('_api_key');
                if ($apiKey) {
                    $authorization = 'Bearer ' . $apiKey;
                    error_log('RemoteAuthManager::verifyRequest - Using API key from request param: ' . substr($apiKey, 0, 15) . '...');
                }
            }
            
            error_log('RemoteAuthManager::verifyRequest - Authorization header: ' . ($authorization ?: 'NONE'));
            
            if (!$authorization) {
                error_log('RemoteAuthManager::verifyRequest - No authorization header found');
                return false;
            }
            
            // Extraer el token/key del header
            $token = '';
            if (preg_match('/Bearer\s+(.*)$/i', $authorization, $matches)) {
                $token = $matches[1];
            } else {
                $token = $authorization;
            }
            
            error_log('RemoteAuthManager::verifyRequest - Token extracted: ' . substr($token, 0, 15) . '...');
            error_log('RemoteAuthManager::verifyRequest - Token starts with swpc_: ' . (strpos($token, 'swpc_') === 0 ? 'YES' : 'NO'));
            
            // CORRECCIÓN: Verificar si es un JWT token o API key basado en el formato
            if (strpos($token, 'swpc_') === 0) {
                // Es una API key (empieza con swpc_)
                error_log('RemoteAuthManager::verifyRequest - Detected API key, using verifyApiKeyOnly');
                try {
                    $tokenData = $this->verifyApiKeyOnly($token);
                    error_log('RemoteAuthManager::verifyRequest - API key verification SUCCESS: ' . print_r($tokenData, true));
                } catch (\Exception $e) {
                    error_log('RemoteAuthManager::verifyRequest - API key verification FAILED: ' . $e->getMessage());
                    throw $e;
                }
            } else {
                // Es un JWT token
                error_log('RemoteAuthManager::verifyRequest - Detected JWT token: ' . substr($token, 0, 15) . '...');
                $tokenData = $this->verifyToken($token);
            }
            
            // Verificar permisos para el endpoint
            $route = $request->get_route();
            $method = $request->get_method();
            
            if (!$this->hasPermission($tokenData['permissions'], $route, $method)) {
                error_log('RemoteAuthManager::verifyRequest - Permission denied for route: ' . $route . ', method: ' . $method);
                return false;
            }
            
            // Agregar datos del token al request
            $request->set_param('_auth_data', $tokenData);
            
            return true;
            
        } catch (\Exception $e) {
            error_log('RemoteAuthManager::verifyRequest - Exception: ' . $e->getMessage());
            $this->log('Request verification failed', 'error', ['error' => $e->getMessage(), 'trace' => $e->getTraceAsString()]);
            return false;
        }
    }
    
    /**
     * Autenticar solicitud REST
     * 
     * @return mixed
     */
    public function authenticate() {
        // Obtener authorization header con múltiples fallbacks
        $authorization = $this->getAuthorizationHeader();
        
        if (empty($authorization)) {
            error_log('RemoteAuthManager::authenticate - No authorization header found');
            return null;
        }
        
        // Extraer token/key
        if (preg_match('/Bearer\s+(.*)$/i', $authorization, $matches)) {
            $token = trim($matches[1]);
        } else {
            $token = trim($authorization);
        }
        
        error_log('RemoteAuthManager::authenticate - Token extracted: ' . substr($token, 0, 15) . '...');
        
        try {
            // CORRECCIÓN: Detectar si es API key o JWT
            if (strpos($token, 'swpc_') === 0) {
                // Es una API key
                error_log('RemoteAuthManager::authenticate - Detected API key format');
                $tokenData = $this->verifyApiKeyOnly($token);
                
                // Crear usuario temporal para la sesión
                return $this->createTemporaryUser($tokenData);
            } else {
                // Es un JWT token
                error_log('RemoteAuthManager::authenticate - Detected JWT token format');
                $tokenData = $this->verifyToken($token);
                
                // Crear usuario temporal para la sesión
                return $this->createTemporaryUser($tokenData);
            }
        } catch (\Exception $e) {
            error_log('RemoteAuthManager::authenticate - Failed: ' . $e->getMessage());
            return new \WP_Error(
                'invalid_token',
                $e->getMessage(),
                ['status' => 401]
            );
        }
    }
    
    /**
     * Verificar límite de rate
     * 
     * @param \WP_REST_Request $request
     * @return bool
     */
    public function checkRateLimit(\WP_REST_Request $request): bool {
        $ip = $this->getClientIp();
        $key = 'sray_wpc_rate_' . md5($ip);
        
        // Obtener contador actual
        $count = get_transient($key);
        
        if ($count === false) {
            // Primera petición
            set_transient($key, 1, HOUR_IN_SECONDS);
            return true;
        }
        
        if ($count >= $this->rateLimit) {
            $this->log('Rate limit exceeded for IP: ' . $ip, 'warning');
            return false;
        }
        
        // Incrementar contador
        set_transient($key, $count + 1, HOUR_IN_SECONDS);
        
        return true;
    }
    
    /**
     * Verificar permiso para endpoint
     * 
     * @param array $permissions
     * @param string $route
     * @param string $method
     * @return bool
     */
    private function hasPermission(array $permissions, string $route, string $method): bool {
        // Si tiene permiso 'all', puede todo
        if (in_array('all', $permissions)) {
            return true;
        }
        
        // Mapeo de rutas a permisos
        $routePermissions = [
            '/site/info' => ['read'],
            '/site/capabilities' => ['read'],
            '/auth/verify' => ['read'],
            '/auth/exchange' => ['read'],
            '/heartbeat' => ['read'],
            '/sync/status' => ['read'],
            '/transfer/database' => ['write', 'sync'],
            '/transfer/files' => ['write', 'sync'],
            '/transfer/chunk' => ['write', 'sync'],
            '/sync/start' => ['sync'],
            '/sync/cancel' => ['sync'],
        ];
        
        // Buscar permiso requerido para la ruta
        foreach ($routePermissions as $routePattern => $requiredPermissions) {
            if (strpos($route, $routePattern) !== false) {
                foreach ($requiredPermissions as $required) {
                    if (in_array($required, $permissions)) {
                        return true;
                    }
                }
                return false;
            }
        }
        
        // Por defecto, requiere permiso 'read' para GET y 'write' para otros
        if ($method === 'GET') {
            return in_array('read', $permissions);
        } else {
            return in_array('write', $permissions);
        }
    }
    
    /**
     * Generar key única
     * 
     * @return string
     */
    private function generateUniqueKey(): string {
        do {
            $key = 'swpc_' . bin2hex(random_bytes(16));
            global $wpdb;
            $exists = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM {$wpdb->prefix}sray_wpc_api_keys WHERE api_key = %s",
                    $key
                )
            );
        } while ($exists > 0);
        
        return $key;
    }
    
    /**
     * Generar secret
     * 
     * @return string
     */
    private function generateSecret(): string {
        return bin2hex(random_bytes(32));
    }
    
    /**
     * Hash secret para almacenamiento
     * 
     * @param string $secret
     * @return string
     */
    private function hashSecret(string $secret): string {
        return wp_hash_password($secret);
    }
    
    /**
     * Verificar secret contra hash
     * 
     * @param string $secret
     * @param string $hash
     * @return bool
     */
    private function verifySecret(string $secret, string $hash): bool {
        return wp_check_password($secret, $hash);
    }
    
    /**
     * Generar JWT
     * 
     * @param array $payload
     * @return string
     */
    private function generateJWT(array $payload): string {
        $header = json_encode([
            'typ' => 'JWT',
            'alg' => 'HS256',
        ]);
        
        $payload = json_encode($payload);
        
        $base64Header = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($header));
        $base64Payload = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($payload));
        
        $signature = hash_hmac('sha256', $base64Header . '.' . $base64Payload, $this->getJWTSecret(), true);
        $base64Signature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
        
        return $base64Header . '.' . $base64Payload . '.' . $base64Signature;
    }
    
    /**
     * Decodificar JWT
     * 
     * @param string $token
     * @return array
     * @throws \Exception
     */
    private function decodeJWT(string $token): array {
        $parts = explode('.', $token);
        
        if (count($parts) !== 3) {
            throw new \Exception('Invalid token format');
        }
        
        $header = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[0])), true);
        $payload = json_decode(base64_decode(str_replace(['-', '_'], ['+', '/'], $parts[1])), true);
        $signatureProvided = $parts[2];
        
        // Verificar algoritmo
        if (!isset($header['alg']) || $header['alg'] !== 'HS256') {
            throw new \Exception('Unsupported algorithm');
        }
        
        // Verificar firma
        $base64Header = $parts[0];
        $base64Payload = $parts[1];
        
        $signature = hash_hmac('sha256', $base64Header . '.' . $base64Payload, $this->getJWTSecret(), true);
        $base64Signature = str_replace(['+', '/', '='], ['-', '_', ''], base64_encode($signature));
        
        if (!hash_equals($base64Signature, $signatureProvided)) {
            throw new \Exception('Invalid signature');
        }
        
        return $payload;
    }
    
    /**
     * Obtener secret para JWT
     * 
     * @return string
     */
    private function getJWTSecret(): string {
        $secret = get_option('sray_wpc_jwt_secret');
        
        if (!$secret) {
            $secret = wp_salt('auth') . NONCE_SALT;
            update_option('sray_wpc_jwt_secret', $secret);
        }
        
        return $secret;
    }
    
    /**
     * Cache de token
     * 
     * @param string $token
     * @param array $data
     */
    private function cacheToken(string $token, array $data): void {
        $this->tokenCache[$token] = [
            'expires' => time() + $this->tokenLifetime,
            'data' => $data,
        ];
        
        // También guardar en transient para persistencia
        set_transient('sray_wpc_token_' . md5($token), $data, $this->tokenLifetime);
    }
    
    /**
     * Crear usuario temporal para la sesión
     * 
     * @param array $tokenData
     * @return \WP_User|null
     */
    private function createTemporaryUser(array $tokenData) {
        // Crear un objeto de usuario temporal con capacidades limitadas
        $user = new \WP_User();
        $user->ID = 0;
        $user->user_login = 'api_user_' . $tokenData['key_id'];
        $user->display_name = 'API User';
        
        // Asignar capacidades según permisos
        if (in_array('all', $tokenData['permissions']) || in_array('admin', $tokenData['permissions'])) {
            $user->add_cap('manage_options');
        }
        
        if (in_array('sync', $tokenData['permissions'])) {
            $user->add_cap('sray_wpc_sync_remote');
        }
        
        if (in_array('write', $tokenData['permissions'])) {
            $user->add_cap('edit_posts');
        }
        
        if (in_array('read', $tokenData['permissions'])) {
            $user->add_cap('read');
        }
        
        return $user;
    }
    
    /**
     * Obtener IP del cliente
     * 
     * @return string
     */
    private function getClientIp(): string {
        $ipKeys = ['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP', 'REMOTE_ADDR'];
        
        foreach ($ipKeys as $key) {
            if (isset($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                
                // Si hay múltiples IPs (proxy), tomar la primera
                if (strpos($ip, ',') !== false) {
                    $ip = explode(',', $ip)[0];
                }
                
                $ip = trim($ip);
                
                // Validar IP
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * Revocar API key
     * 
     * @param int $keyId
     * @return bool
     * @throws \Exception
     */
    public function revokeApiKey(int $keyId): bool {
        global $wpdb;
        
        $result = $wpdb->update(
            $wpdb->prefix . 'sray_wpc_api_keys',
            ['status' => 'revoked'],
            ['id' => $keyId],
            ['%s'],
            ['%d']
        );
        
        if ($result === false) {
            throw new \Exception('Failed to revoke API key');
        }
        
        $this->log('API key revoked: ID ' . $keyId, 'info');
        
        return true;
    }
    
    /**
     * Listar API keys
     * 
     * @param array $filters
     * @return array
     */
    public function listApiKeys(array $filters = []): array {
        global $wpdb;
        
        $where = ['1=1'];
        $params = [];
        
        if (!empty($filters['status'])) {
            $where[] = 'status = %s';
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['active_only'])) {
            $where[] = 'status = %s';
            $params[] = 'active';
            $where[] = '(expires_at IS NULL OR expires_at > NOW())';
        }
        
        $sql = "SELECT id, name, api_key, permissions, last_used_at, expires_at, status, created_at 
                FROM {$wpdb->prefix}sray_wpc_api_keys 
                WHERE " . implode(' AND ', $where) . "
                ORDER BY created_at DESC";
        
        $query = empty($params) ? $sql : $wpdb->prepare($sql, $params);
        $keys = $wpdb->get_results($query, ARRAY_A);
        
        // Debug eliminado - funciona correctamente
        
        // Mapear y formatear datos
        foreach ($keys as &$key) {
            // Deserializar permisos
            $key['permissions'] = maybe_unserialize($key['permissions']);
            
            // Mapear campos para compatibilidad con la vista
            $key['key'] = $key['api_key'];
            $key['is_active'] = ($key['status'] === 'active');
        }
        
        return $keys;
    }
    
    /**
     * Eliminar API key permanentemente
     * 
     * @param int $keyId
     * @return bool
     * @throws \Exception
     */
    public function deleteApiKey(int $keyId): bool {
        global $wpdb;
        
        $result = $wpdb->delete(
            $wpdb->prefix . 'sray_wpc_api_keys',
            ['id' => $keyId],
            ['%d']
        );
        
        if ($result === false) {
            throw new \Exception('Failed to delete API key');
        }
        
        $this->log('API key deleted: ID ' . $keyId, 'info');
        
        return $result > 0;
    }
    
    /**
     * Limpiar API keys expiradas y revocadas
     * 
     * @return int Número de keys eliminadas
     */
    public function cleanupExpiredKeys(): int {
        global $wpdb;
        
        $result = $wpdb->query("
            DELETE FROM {$wpdb->prefix}sray_wpc_api_keys 
            WHERE status = 'revoked' 
            OR (expires_at IS NOT NULL AND expires_at < NOW())
        ");
        
        $this->log('API keys cleanup: ' . $result . ' keys deleted', 'info');
        
        return $result;
    }
    
    /**
     * Limpiar tokens expirados
     */
    public function cleanupExpiredTokens(): void {
        // Limpiar cache en memoria
        foreach ($this->tokenCache as $token => $data) {
            if ($data['expires'] < time()) {
                unset($this->tokenCache[$token]);
            }
        }
        
        // Limpiar API keys expiradas
        global $wpdb;
        $wpdb->query(
            "UPDATE {$wpdb->prefix}sray_wpc_api_keys 
             SET status = 'expired' 
             WHERE status = 'active' 
             AND expires_at IS NOT NULL 
             AND expires_at < NOW()"
        );
    }
    
    /**
     * Obtener header de autorización con múltiples fallbacks
     * Soporta Apache, nginx, FastCGI, mod_rewrite, etc.
     * 
     * @return string
     */
    private function getAuthorizationHeader(): string {
        // Método 1: Apache/mod_php
        if (isset($_SERVER['HTTP_AUTHORIZATION'])) {
            return $_SERVER['HTTP_AUTHORIZATION'];
        }
        
        // Método 2: Apache con mod_rewrite
        if (isset($_SERVER['REDIRECT_HTTP_AUTHORIZATION'])) {
            return $_SERVER['REDIRECT_HTTP_AUTHORIZATION'];
        }
        
        // Método 3: nginx/PHP-FPM
        if (isset($_SERVER['Authorization'])) {
            return $_SERVER['Authorization'];
        }
        
        // Método 4: Usando getallheaders()
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (isset($headers['Authorization'])) {
                return $headers['Authorization'];
            }
            if (isset($headers['authorization'])) {
                return $headers['authorization'];
            }
        }
        
        // Método 5: CGI/FastCGI
        if (isset($_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'])) {
            return $_SERVER['REDIRECT_REDIRECT_HTTP_AUTHORIZATION'];
        }
        
        error_log('RemoteAuthManager::getAuthorizationHeader - No authorization header found in any method');
        return '';
    }
    
    /**
     * Log helper
     * 
     * @param string $message
     * @param string $level
     */
    private function log(string $message, string $level = 'info'): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $logger->log($level, '[RemoteAuth] ' . $message);
        }
    }
}
