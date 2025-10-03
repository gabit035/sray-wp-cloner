<?php

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;
use Exception;

/**
 * Cliente API Remoto - VERSIÓN CORREGIDA
 * 
 * Maneja las comunicaciones con sitios WordPress remotos
 * a través de la API REST del plugin.
 * 
 * CORRECCIÓN: Manejo especial del endpoint /auth/verify
 */
class RemoteApiClient {
    
    /**
     * @var Container
     */
    private $container;
    
    /**
     * @var int Timeout por defecto en segundos
     */
    private $timeout = 30;
    
    /**
     * @var array Cache de respuestas
     */
    private $responseCache = [];
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Realizar petición a sitio remoto
     * 
     * @param string $url URL base del sitio
     * @param string $endpoint Endpoint de la API
     * @param array $options Opciones de la petición
     * @return array
     * @throws Exception
     */
    public function request(string $url, string $endpoint, array $options = []): array {
        // Construir URL completa
        $apiUrl = trailingslashit($url) . 'wp-json/sray-wp-cloner/v1/' . ltrim($endpoint, '/');
        
        // Opciones por defecto
        $defaults = [
            'method' => 'GET',
            'timeout' => $this->timeout,
            'headers' => [
                'Accept' => 'application/json',
                'Content-Type' => 'application/json',
            ],
            'body' => null,
            'cache' => false,
        ];
        
        $options = wp_parse_args($options, $defaults);
        
        // Verificar cache si está habilitado
        if ($options['cache']) {
            $cacheKey = md5($apiUrl . serialize($options));
            if (isset($this->responseCache[$cacheKey])) {
                return $this->responseCache[$cacheKey];
            }
        }
        
        // Add API key to request body if provided
        if (!empty($options['api_key'])) {
            if (is_array($options['body'])) {
                $options['body']['api_key'] = $options['api_key'];
            } else if (empty($options['body'])) {
                $options['body'] = ['api_key' => $options['api_key']];
            }
        }
        
        // Convertir body a JSON si es array
        if (is_array($options['body'])) {
            $options['body'] = json_encode($options['body']);
        }
        
        // Determinar si es un endpoint de autenticación
        $isAuthEndpoint = strpos($endpoint, 'auth/verify') !== false || 
                         strpos($endpoint, 'auth/authenticate') !== false;
        
        // Log de petición
        $this->log('API Request', 'debug', [
            'url' => $apiUrl,
            'method' => $options['method'],
            'endpoint' => $endpoint,
            'is_auth_endpoint' => $isAuthEndpoint,
            'has_api_key' => !empty($options['api_key']),
        ]);
        
        // Realizar petición
        $response = wp_remote_request($apiUrl, $options);
        
        // Manejar errores de WP
        if (is_wp_error($response)) {
            $this->log('API Request failed', 'error', [
                'error' => $response->get_error_message(),
            ]);
            throw new Exception('API Request failed: ' . $response->get_error_message());
        }
        
        // Obtener respuesta
        $body = wp_remote_retrieve_body($response);
        $code = wp_remote_retrieve_response_code($response);
        $headers = wp_remote_retrieve_headers($response);
        
        // Log de respuesta para debugging
        $this->log('API Response', 'debug', [
            'code' => $code,
            'body_preview' => substr($body, 0, 200),
        ]);
        
        // Verificar código de respuesta
        if ($code >= 400) {
            $errorMessage = "HTTP Error $code";
            
            // Intentar obtener mensaje de error del body
            if ($body) {
                $data = json_decode($body, true);
                if (isset($data['message'])) {
                    $errorMessage .= ': ' . $data['message'];
                } elseif (isset($data['error'])) {
                    $errorMessage .= ': ' . $data['error'];
                } elseif (isset($data['data']['message'])) {
                    $errorMessage .= ': ' . $data['data']['message'];
                }
            }
            
            $this->log('API Error Response', 'error', [
                'code' => $code,
                'body' => $body,
                'error_message' => $errorMessage,
            ]);
            
            throw new Exception($errorMessage);
        }
        
        // Decodificar respuesta JSON
        $data = json_decode($body, true);
        
        if (json_last_error() !== JSON_ERROR_NONE) {
            throw new Exception('Invalid JSON response: ' . json_last_error_msg());
        }
        
        // Agregar metadatos de respuesta
        $result = [
            'data' => $data,
            'code' => $code,
            'headers' => $headers,
        ];
        
        // Guardar en cache si está habilitado
        if ($options['cache']) {
            $this->responseCache[$cacheKey] = $result;
        }
        
        $this->log('API Response received successfully', 'debug', [
            'code' => $code,
            'data_size' => strlen($body),
        ]);
        
        return $result;
    }
    
    /**
     * GET request helper
     * 
     * @param string $url
     * @param string $endpoint
     * @param array $params
     * @param string $apiKey
     * @return array
     */
    public function get(string $url, string $endpoint, array $params = [], string $apiKey = ''): array {
        // Add API key to params if provided
        if (!empty($apiKey)) {
            $params['api_key'] = $apiKey;
        }
        
        if (!empty($params)) {
            $endpoint .= '?' . http_build_query($params);
        }
        
        return $this->request($url, $endpoint, [
            'method' => 'GET',
            'api_key' => $apiKey,
            'cache' => true,
        ]);
    }
    
    /**
     * POST request helper
     * 
     * @param string $url
     * @param string $endpoint
     * @param array $data
     * @param string $apiKey
     * @return array
     */
    public function post(string $url, string $endpoint, array $data = [], string $apiKey = ''): array {
        // Add API key to data if provided
        if (!empty($apiKey)) {
            $data['api_key'] = $apiKey;
        }
        
        return $this->request($url, $endpoint, [
            'method' => 'POST',
            'body' => $data,
            'api_key' => $apiKey,
        ]);
    }
    
    /**
     * Upload file to remote site
     * 
     * @param string $url
     * @param string $filePath
     * @param string $apiKey
     * @param array $metadata
     * @return array
     */
    public function uploadFile(string $url, string $filePath, string $apiKey, array $metadata = []): array {
        if (!file_exists($filePath)) {
            throw new Exception('File not found: ' . $filePath);
        }
        
        $boundary = wp_generate_password(24);
        $headers = [
            'Authorization' => 'Bearer ' . $apiKey,
            'Content-Type' => 'multipart/form-data; boundary=' . $boundary,
        ];
        
        // Construir body multipart
        $body = $this->buildMultipartBody([
            'file' => [
                'name' => basename($filePath),
                'type' => mime_content_type($filePath),
                'content' => file_get_contents($filePath),
            ],
            'metadata' => json_encode($metadata),
        ], $boundary);
        
        $apiUrl = trailingslashit($url) . 'wp-json/sray-wp-cloner/v1/transfer/upload';
        
        $response = wp_remote_post($apiUrl, [
            'timeout' => 300, // 5 minutos para uploads grandes
            'headers' => $headers,
            'body' => $body,
        ]);
        
        if (is_wp_error($response)) {
            throw new Exception('Upload failed: ' . $response->get_error_message());
        }
        
        $code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        if ($code !== 200) {
            throw new Exception('Upload failed with code ' . $code . ': ' . $body);
        }
        
        return json_decode($body, true);
    }
    
    /**
     * Download file from remote site
     * 
     * @param string $url
     * @param string $remoteFile
     * @param string $localPath
     * @param string $apiKey
     * @return bool
     */
    public function downloadFile(string $url, string $remoteFile, string $localPath, string $apiKey): bool {
        $apiUrl = trailingslashit($url) . 'wp-json/sray-wp-cloner/v1/transfer/download';
        
        $response = wp_remote_get($apiUrl, [
            'timeout' => 300,
            'headers' => [
                'Authorization' => 'Bearer ' . $apiKey,
            ],
            'body' => [
                'file' => $remoteFile,
            ],
            'stream' => true,
            'filename' => $localPath,
        ]);
        
        if (is_wp_error($response)) {
            throw new Exception('Download failed: ' . $response->get_error_message());
        }
        
        return file_exists($localPath);
    }
    
    /**
     * Test connection to remote site
     * 
     * @param string $url
     * @param string $apiKey
     * @return array
     */
    public function testConnection(string $url, string $apiKey): array {
        try {
            $startTime = microtime(true);
            
            // Obtener información del sitio
            $response = $this->get($url, 'site/info', [], $apiKey);
            
            $latency = round((microtime(true) - $startTime) * 1000, 2);
            
            if (!isset($response['data']['site_url'])) {
                throw new Exception('Invalid response from remote site');
            }
            
            return [
                'success' => true,
                'site_info' => $response['data'],
                'latency' => $latency,
                'code' => $response['code'],
            ];
            
        } catch (Exception $e) {
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }
    
    /**
     * Send data in chunks
     * 
     * @param string $url
     * @param string $taskId
     * @param string $data
     * @param string $apiKey
     * @param int $chunkSize
     * @return array
     */
    public function sendChunkedData(string $url, string $taskId, string $data, string $apiKey, int $chunkSize = 1048576): array {
        $totalSize = strlen($data);
        $chunks = ceil($totalSize / $chunkSize);
        $results = [];
        
        for ($i = 0; $i < $chunks; $i++) {
            $chunk = substr($data, $i * $chunkSize, $chunkSize);
            
            $response = $this->post($url, 'transfer/chunk', [
                'task_id' => $taskId,
                'chunk_index' => $i,
                'total_chunks' => $chunks,
                'data' => base64_encode($chunk),
                'is_last' => ($i === $chunks - 1),
            ], $apiKey);
            
            $results[] = $response;
            
            // Notificar progreso
            if ($this->container->has('remote.synchronizer')) {
                $synchronizer = $this->container->get('remote.synchronizer');
                $progress = round(($i + 1) / $chunks * 100);
                $synchronizer->updateProgress($taskId, $progress);
            }
        }
        
        return $results;
    }
    
    /**
     * Build multipart body
     * 
     * @param array $fields
     * @param string $boundary
     * @return string
     */
    private function buildMultipartBody(array $fields, string $boundary): string {
        $body = '';
        
        foreach ($fields as $name => $field) {
            $body .= '--' . $boundary . "\r\n";
            
            if (is_array($field) && isset($field['name'])) {
                // File field
                $body .= 'Content-Disposition: form-data; name="' . $name . '"; filename="' . $field['name'] . '"' . "\r\n";
                $body .= 'Content-Type: ' . $field['type'] . "\r\n\r\n";
                $body .= $field['content'] . "\r\n";
            } else {
                // Regular field
                $body .= 'Content-Disposition: form-data; name="' . $name . '"' . "\r\n\r\n";
                $body .= $field . "\r\n";
            }
        }
        
        $body .= '--' . $boundary . '--';
        
        return $body;
    }
    
    /**
     * Set timeout
     * 
     * @param int $seconds
     */
    public function setTimeout(int $seconds): void {
        $this->timeout = $seconds;
    }
    
    /**
     * Clear response cache
     */
    public function clearCache(): void {
        $this->responseCache = [];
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
            $context['component'] = 'RemoteApiClient';
            $logger->log($level, $message, $context);
        }
    }
}
