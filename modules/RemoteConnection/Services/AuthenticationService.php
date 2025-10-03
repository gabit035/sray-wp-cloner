<?php
/**
 * Authentication Service
 * 
 * Servicio mejorado para autenticación de API requests.
 * Soporta API Keys con validación simple y directa.
 * 
 * @package SrayWpCloner
 * @subpackage Modules\RemoteConnection\Services
 */

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;
use WP_User;
use WP_Error;

/**
 * Servicio de autenticación
 */
class AuthenticationService {
    
    /** @var Container */
    private $container;
    
    /** @var string Nombre de la tabla de API keys */
    private $table;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
        
        global $wpdb;
        $this->table = $wpdb->prefix . 'sray_wpc_api_keys';
    }
    
    /**
     * Autenticar request entrante
     * 
     * Verifica el header Authorization y valida la API key
     * 
     * @return WP_User|WP_Error|null
     */
    public function authenticateRequest() {
        // Obtener header de autorización
        $authHeader = $this->getAuthorizationHeader();
        
        if (empty($authHeader)) {
            return null; // No hay header, continuar con auth normal de WP
        }
        
        // Extraer API key del header
        $apiKey = $this->extractApiKey($authHeader);
        
        if (!$apiKey) {
            return new WP_Error(
                'invalid_auth_header',
                __('Invalid authorization header format', 'sray-wp-cloner'),
                ['status' => 401]
            );
        }
        
        // Verificar API key
        $keyData = $this->verifyApiKey($apiKey);
        
        if (is_wp_error($keyData)) {
            return $keyData;
        }
        
        // Crear usuario temporal para la request
        return $this->createTemporaryUser($keyData);
    }
    
    /**
     * Obtener header de autorización
     * 
     * @return string|null
     */
    private function getAuthorizationHeader(): ?string {
        // Intentar diferentes formas de obtener el header
        $headers = [
            'HTTP_AUTHORIZATION',
            'REDIRECT_HTTP_AUTHORIZATION',
            'Authorization'
        ];
        
        foreach ($headers as $header) {
            if (isset($_SERVER[$header]) && !empty($_SERVER[$header])) {
                return $_SERVER[$header];
            }
        }
        
        // Intentar desde getallheaders() si está disponible
        if (function_exists('getallheaders')) {
            $headers = getallheaders();
            if (isset($headers['Authorization'])) {
                return $headers['Authorization'];
            }
        }
        
        return null;
    }
    
    /**
     * Extraer API key del header de autorización
     * 
     * @param string $authHeader
     * @return string|null
     */
    private function extractApiKey(string $authHeader): ?string {
        // Soportar formato: "Bearer <api_key>"
        if (preg_match('/Bearer\s+(.+)$/i', $authHeader, $matches)) {
            return trim($matches[1]);
        }
        
        // También soportar API key directa sin "Bearer"
        if (preg_match('/^swpc_[a-f0-9]+$/i', $authHeader)) {
            return $authHeader;
        }
        
        return null;
    }
    
    /**
     * Verificar API key en la base de datos
     * 
     * @param string $apiKey
     * @return array|WP_Error Datos de la key o error
     */
    public function verifyApiKey(string $apiKey) {
        global $wpdb;
        
        try {
            // Buscar API key en la base de datos
            $key = $wpdb->get_row($wpdb->prepare(
                "SELECT * FROM {$this->table} WHERE api_key = %s AND status = 'active'",
                $apiKey
            ), ARRAY_A);
            
            if (!$key) {
                $this->log('API key not found or inactive: ' . substr($apiKey, 0, 20) . '...', 'warning');
                return new WP_Error(
                    'invalid_api_key',
                    __('Invalid or inactive API key', 'sray-wp-cloner'),
                    ['status' => 401]
                );
            }
            
            // Verificar si ha expirado
            if (!empty($key['expires_at'])) {
                $expiresAt = strtotime($key['expires_at']);
                if ($expiresAt < time()) {
                    $this->log('API key expired: ' . $key['name'], 'warning');
                    return new WP_Error(
                        'expired_api_key',
                        __('API key has expired', 'sray-wp-cloner'),
                        ['status' => 401]
                    );
                }
            }
            
            // Actualizar último uso
            $wpdb->update(
                $this->table,
                [
                    'last_used_at' => current_time('mysql'),
                    'usage_count' => intval($key['usage_count'] ?? 0) + 1
                ],
                ['id' => $key['id']],
                ['%s', '%d'],
                ['%d']
            );
            
            $this->log('API key verified successfully: ' . $key['name'], 'info');
            
            return $key;
            
        } catch (\Exception $e) {
            $this->log('Error verifying API key: ' . $e->getMessage(), 'error');
            return new WP_Error(
                'auth_error',
                __('Authentication error', 'sray-wp-cloner'),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Crear usuario temporal para la sesión
     * 
     * @param array $keyData Datos de la API key
     * @return WP_User
     */
    private function createTemporaryUser(array $keyData): WP_User {
        // Obtener el usuario asociado a la key
        $userId = intval($keyData['user_id']);
        
        if ($userId > 0) {
            $user = get_user_by('id', $userId);
            if ($user) {
                return $user;
            }
        }
        
        // Si no hay usuario específico, crear uno temporal con permisos de administrador
        $user = new WP_User(0);
        $user->ID = 0;
        $user->user_login = 'api_user_' . $keyData['name'];
        $user->display_name = 'API: ' . $keyData['name'];
        $user->roles = ['administrator'];
        $user->allcaps = ['manage_options' => true, 'edit_posts' => true];
        
        return $user;
    }
    
    /**
     * Generar nueva API key
     * 
     * @param array $data Datos de la key
     * @return array|WP_Error Key generada o error
     */
    public function generateApiKey(array $data) {
        global $wpdb;
        
        try {
            $encryption = $this->container->get('remote.encryption');
            
            // Generar API key única
            $apiKey = 'swpc_' . $encryption->generateToken(20);
            
            // Preparar datos
            $insertData = [
                'name' => sanitize_text_field($data['name'] ?? 'New API Key'),
                'api_key' => $apiKey,
                'user_id' => get_current_user_id(),
                'permissions' => wp_json_encode($data['permissions'] ?? ['read', 'write']),
                'status' => 'active',
                'created_at' => current_time('mysql'),
                'expires_at' => !empty($data['expires_at']) ? $data['expires_at'] : null,
            ];
            
            // Insertar en base de datos
            $result = $wpdb->insert(
                $this->table,
                $insertData,
                ['%s', '%s', '%d', '%s', '%s', '%s', '%s']
            );
            
            if ($result === false) {
                throw new \Exception('Failed to insert API key into database');
            }
            
            $insertData['id'] = $wpdb->insert_id;
            
            $this->log('API key generated: ' . $insertData['name'], 'info');
            
            return $insertData;
            
        } catch (\Exception $e) {
            $this->log('Error generating API key: ' . $e->getMessage(), 'error');
            return new WP_Error(
                'generation_error',
                $e->getMessage(),
                ['status' => 500]
            );
        }
    }
    
    /**
     * Revocar API key
     * 
     * @param int $keyId ID de la key
     * @return bool|WP_Error
     */
    public function revokeApiKey(int $keyId) {
        global $wpdb;
        
        try {
            $result = $wpdb->update(
                $this->table,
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
            
        } catch (\Exception $e) {
            $this->log('Error revoking API key: ' . $e->getMessage(), 'error');
            return new WP_Error('revoke_error', $e->getMessage());
        }
    }
    
    /**
     * Listar API keys
     * 
     * @param array $args Argumentos de filtrado
     * @return array
     */
    public function listApiKeys(array $args = []): array {
        global $wpdb;
        
        $where = '1=1';
        $values = [];
        
        if (!empty($args['status'])) {
            $where .= ' AND status = %s';
            $values[] = $args['status'];
        }
        
        if (!empty($args['user_id'])) {
            $where .= ' AND user_id = %d';
            $values[] = $args['user_id'];
        }
        
        $query = "SELECT * FROM {$this->table} WHERE {$where} ORDER BY created_at DESC";
        
        if (!empty($values)) {
            $query = $wpdb->prepare($query, $values);
        }
        
        return $wpdb->get_results($query, ARRAY_A) ?: [];
    }
    
    /**
     * Log de mensajes
     * 
     * @param string $message
     * @param string $level
     */
    private function log(string $message, string $level = 'info'): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $logger->log($level, '[Auth] ' . $message);
        }
    }
}
