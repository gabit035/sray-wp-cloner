<?php
/**
 * API Client Service
 * 
 * Cliente HTTP mejorado para comunicación con sitios remotos.
 * Implementa retry automático, manejo robusto de errores y logging detallado.
 * 
 * @package SrayWpCloner
 * @subpackage Modules\RemoteConnection\Services
 */

namespace SrayWpCloner\Modules\RemoteConnection\Services;

use SrayWpCloner\Core\Container;
use WP_Error;

/**
 * Servicio cliente de API
 */
class ApiClientService {
    
    /** @var Container */
    private $container;
    
    /** @var int Timeout por defecto en segundos */
    private $timeout = 30;
    
    /** @var int Número máximo de reintentos */
    private $maxRetries = 3;
    
    /** @var int Tiempo de espera entre reintentos (segundos) */
    private $retryDelay = 2;
    
    /**
     * Constructor
     * 
     * @param Container $container
     */
    public function __construct(Container $container) {
        $this->container = $container;
    }
    
    /**
     * Realizar request GET
     * 
     * @param string $url URL completa
     * @param string $apiKey API key para autenticación
     * @param array $params Parámetros adicionales
     * @return array|WP_Error Respuesta o error
     */
    public function get(string $url, string $apiKey, array $params = []) {
        $url = add_query_arg($params, $url);
        return $this->request('GET', $url, $apiKey);
    }
    
    /**
     * Realizar request POST
     * 
     * @param string $url URL completa
     * @param string $apiKey API key para autenticación
     * @param array $data Datos a enviar
     * @return array|WP_Error Respuesta o error
     */
    public function post(string $url, string $apiKey, array $data = []) {
        // SIEMPRE enviar datos en el body del POST como form data
        // WordPress REST API puede leerlos correctamente con get_body_params()
        return $this->request('POST', $url, $apiKey, $data);
    }
    
    /**
     * Realizar request con retry automático
     * 
     * @param string $method Método HTTP
     * @param string $url URL completa
     * @param string $apiKey API key
     * @param array $data Datos (para POST)
     * @return array|WP_Error Respuesta o error
     */
    private function request(string $method, string $url, string $apiKey, array $data = []) {
        $attempt = 0;
        $lastError = null;
        
        while ($attempt < $this->maxRetries) {
            $attempt++;
            
            $this->log("Request attempt {$attempt}/{$this->maxRetries} to {$url}", 'info');
            
            $result = $this->doRequest($method, $url, $apiKey, $data);
            
            // Si la request fue exitosa, retornar
            if (!is_wp_error($result)) {
                $this->log("Request successful on attempt {$attempt}", 'info');
                return $result;
            }
            
            $lastError = $result;
            
            // Si es un error no recuperable, no reintentar
            if ($this->isNonRetryableError($result)) {
                $this->log("Non-retryable error: " . $result->get_error_message(), 'error');
                break;
            }
            
            // Esperar antes del siguiente intento
            if ($attempt < $this->maxRetries) {
                $this->log("Waiting {$this->retryDelay}s before retry...", 'info');
                sleep($this->retryDelay);
            }
        }
        
        // Si llegamos aquí, todos los intentos fallaron
        $this->log("All {$this->maxRetries} attempts failed", 'error');
        return $lastError ?: new WP_Error(
            'request_failed',
            __('Request failed after multiple attempts', 'sray-wp-cloner')
        );
    }
    
    /**
     * Ejecutar request HTTP
     * 
     * @param string $method
     * @param string $url
     * @param string $apiKey
     * @param array $data
     * @return array|WP_Error
     */
    private function doRequest(string $method, string $url, string $apiKey, array $data = []) {
        try {
            // Preparar headers
            $headers = [
                'Authorization' => 'Bearer ' . $apiKey,
                'Accept' => 'application/json',
                'User-Agent' => 'SRAY-WP-Cloner/' . SRAY_WPC_VERSION,
            ];
            
            // Preparar argumentos del request
            $args = [
                'method' => $method,
                'timeout' => $this->timeout,
                'headers' => $headers,
                'sslverify' => true, // Verificar SSL por defecto
            ];
            
            // Agregar body para POST - ENVIAR COMO JSON
            if ($method === 'POST' && !empty($data)) {
                // Enviar como JSON para evitar problemas de parseo
                $headers['Content-Type'] = 'application/json';
                $args['headers'] = $headers;
                $args['body'] = json_encode($data);
            }
            
            // Ejecutar request
            $response = wp_remote_request($url, $args);
            
            // Verificar errores de WordPress
            if (is_wp_error($response)) {
                return $response;
            }
            
            // Obtener código de respuesta
            $statusCode = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);
            
            // Intentar decodificar JSON
            $decoded = json_decode($body, true);
            
            // Verificar códigos de error
            if ($statusCode >= 400) {
                $errorMessage = $decoded['message'] ?? $decoded['error'] ?? 'HTTP Error ' . $statusCode;
                
                // Log adicional para debugging
                $this->log("HTTP error {$statusCode}: {$errorMessage}", 'error', [
                    'url' => $url,
                    'status' => $statusCode,
                    'body_preview' => substr($body, 0, 500),
                    'decoded' => $decoded
                ]);
                
                return new WP_Error(
                    'http_error_' . $statusCode,
                    $errorMessage,
                    ['status' => $statusCode, 'body' => $decoded]
                );
            }
            
            // Si la respuesta no es JSON válido, retornar el body crudo
            if ($decoded === null) {
                return [
                    'success' => true,
                    'data' => $body,
                    'status' => $statusCode
                ];
            }
            
            return [
                'success' => true,
                'data' => $decoded,
                'status' => $statusCode
            ];
            
        } catch (\Exception $e) {
            $this->log('Request exception: ' . $e->getMessage(), 'error');
            return new WP_Error(
                'request_exception',
                $e->getMessage()
            );
        }
    }
    
    /**
     * Verificar si un error es no recuperable
     * 
     * @param WP_Error $error
     * @return bool
     */
    private function isNonRetryableError(WP_Error $error): bool {
        $nonRetryableCodes = [
            'http_error_400', // Bad Request
            'http_error_401', // Unauthorized
            'http_error_403', // Forbidden
            'http_error_404', // Not Found
            'http_error_405', // Method Not Allowed
        ];
        
        return in_array($error->get_error_code(), $nonRetryableCodes);
    }
    
    /**
     * Test de conexión simple
     * 
     * @param string $url URL base del sitio
     * @param string $apiKey API key
     * @return array|WP_Error Resultado del test
     */
    public function testConnection(string $url, string $apiKey) {
        $startTime = microtime(true);
        
        // Limpiar URL
        $url = rtrim($url, '/');
        $endpoint = $url . '/wp-json/sray-wp-cloner/v1/connection/test';
        
        $this->log("Testing connection to {$endpoint}", 'info');
        
        // Hacer request de test
        $result = $this->post($endpoint, $apiKey, [
            'test' => true,
            'timestamp' => time()
        ]);
        
        $elapsed = round((microtime(true) - $startTime) * 1000, 2);
        
        if (is_wp_error($result)) {
            return [
                'success' => false,
                'error' => $result->get_error_message(),
                'elapsed_ms' => $elapsed
            ];
        }
        
        return [
            'success' => true,
            'message' => __('Connection successful', 'sray-wp-cloner'),
            'elapsed_ms' => $elapsed,
            'data' => $result['data'] ?? []
        ];
    }
    
    /**
     * Obtener información del sitio remoto
     * 
     * @param string $url URL base del sitio
     * @param string $apiKey API key
     * @return array|WP_Error Información o error
     */
    public function getSiteInfo(string $url, string $apiKey) {
        $url = rtrim($url, '/');
        $endpoint = $url . '/wp-json/sray-wp-cloner/v1/site/info';
        
        $result = $this->get($endpoint, $apiKey);
        
        if (is_wp_error($result)) {
            return $result;
        }
        
        return $result['data'] ?? [];
    }
    
    /**
     * Subir archivo al sitio remoto
     * 
     * @param string $url URL del endpoint
     * @param string $apiKey API key
     * @param string $filePath Ruta local del archivo
     * @param array $metadata Metadata adicional
     * @return array|WP_Error Respuesta o error
     */
    public function uploadFile(string $url, string $apiKey, string $filePath, array $metadata = []) {
        try {
            $this->log("Uploading file: {$filePath} to {$url}", 'info');
            
            // Validar archivo
            if (!file_exists($filePath)) {
                return new WP_Error('file_not_found', 'File not found: ' . $filePath);
            }
            
            $fileSize = filesize($filePath);
            $fileName = basename($filePath);
            
            $this->log("File size: " . $this->formatFileSize($fileSize), 'info');
            
            // Preparar headers
            $headers = [
                'Authorization' => 'Bearer ' . $apiKey,
                'User-Agent' => 'SRAY-WP-Cloner/' . SRAY_WPC_VERSION,
            ];
            
            // Preparar boundary para multipart
            $boundary = wp_generate_password(24);
            $headers['Content-Type'] = 'multipart/form-data; boundary=' . $boundary;
            
            // Construir body multipart
            $body = $this->buildMultipartBody($filePath, $metadata, $boundary);
            
            // Timeout más largo para archivos grandes (5 minutos)
            $timeout = 300;
            
            $args = [
                'method' => 'POST',
                'timeout' => $timeout,
                'headers' => $headers,
                'body' => $body,
                'sslverify' => true,
            ];
            
            // Ejecutar request
            $response = wp_remote_request($url, $args);
            
            // Verificar errores
            if (is_wp_error($response)) {
                return $response;
            }
            
            $statusCode = wp_remote_retrieve_response_code($response);
            $responseBody = wp_remote_retrieve_body($response);
            $decoded = json_decode($responseBody, true);
            
            if ($statusCode >= 400) {
                $errorMessage = $decoded['message'] ?? 'Upload failed with HTTP ' . $statusCode;
                return new WP_Error('upload_failed', $errorMessage, ['status' => $statusCode]);
            }
            
            $this->log('File uploaded successfully', 'info');
            
            return [
                'success' => true,
                'data' => $decoded,
                'status' => $statusCode
            ];
            
        } catch (\Exception $e) {
            $this->log('Upload exception: ' . $e->getMessage(), 'error');
            return new WP_Error('upload_exception', $e->getMessage());
        }
    }
    
    /**
     * Descargar archivo desde sitio remoto
     * 
     * @param string $url URL del archivo
     * @param string $apiKey API key
     * @param string $localPath Ruta local donde guardar
     * @return array|WP_Error Respuesta o error
     */
    public function downloadFile(string $url, string $apiKey, string $localPath) {
        try {
            $this->log("Downloading file from {$url}", 'info');
            
            // Preparar headers
            $headers = [
                'Authorization' => 'Bearer ' . $apiKey,
                'User-Agent' => 'SRAY-WP-Cloner/' . SRAY_WPC_VERSION,
            ];
            
            // Timeout largo para archivos grandes
            $timeout = 300;
            
            $args = [
                'method' => 'GET',
                'timeout' => $timeout,
                'headers' => $headers,
                'stream' => true, // Stream a archivo para ahorrar memoria
                'filename' => $localPath,
                'sslverify' => true,
            ];
            
            // Ejecutar descarga
            $response = wp_remote_request($url, $args);
            
            // Verificar errores
            if (is_wp_error($response)) {
                return $response;
            }
            
            $statusCode = wp_remote_retrieve_response_code($response);
            
            if ($statusCode >= 400) {
                return new WP_Error(
                    'download_failed',
                    'Download failed with HTTP ' . $statusCode,
                    ['status' => $statusCode]
                );
            }
            
            // Verificar que el archivo se descargó
            if (!file_exists($localPath)) {
                return new WP_Error('download_failed', 'File was not saved: ' . $localPath);
            }
            
            $fileSize = filesize($localPath);
            $this->log("File downloaded: " . $this->formatFileSize($fileSize), 'info');
            
            return [
                'success' => true,
                'local_path' => $localPath,
                'file_size' => $fileSize,
                'status' => $statusCode
            ];
            
        } catch (\Exception $e) {
            $this->log('Download exception: ' . $e->getMessage(), 'error');
            return new WP_Error('download_exception', $e->getMessage());
        }
    }
    
    /**
     * Construir body multipart para upload
     * 
     * @param string $filePath Ruta del archivo
     * @param array $metadata Metadata adicional
     * @param string $boundary Boundary string
     * @return string Body del request
     */
    private function buildMultipartBody(string $filePath, array $metadata, string $boundary): string {
        $body = '';
        $eol = "\r\n";
        
        // Añadir metadata como campos
        foreach ($metadata as $key => $value) {
            $body .= "--{$boundary}{$eol}";
            $body .= "Content-Disposition: form-data; name=\"{$key}\"{$eol}{$eol}";
            $body .= "{$value}{$eol}";
        }
        
        // Añadir archivo
        $fileName = basename($filePath);
        $fileContent = file_get_contents($filePath);
        $mimeType = mime_content_type($filePath) ?: 'application/octet-stream';
        
        $body .= "--{$boundary}{$eol}";
        $body .= "Content-Disposition: form-data; name=\"file\"; filename=\"{$fileName}\"{$eol}";
        $body .= "Content-Type: {$mimeType}{$eol}{$eol}";
        $body .= $fileContent . $eol;
        $body .= "--{$boundary}--{$eol}";
        
        return $body;
    }
    
    /**
     * Formatear tamaño de archivo
     * 
     * @param int $bytes
     * @return string
     */
    private function formatFileSize(int $bytes): string {
        $units = ['B', 'KB', 'MB', 'GB'];
        $factor = floor((strlen((string)$bytes) - 1) / 3);
        return sprintf("%.2f %s", $bytes / pow(1024, $factor), $units[$factor]);
    }
    
    /**
     * Configurar timeout
     * 
     * @param int $timeout Timeout en segundos
     */
    public function setTimeout(int $timeout): void {
        $this->timeout = $timeout;
    }
    
    /**
     * Configurar número máximo de reintentos
     * 
     * @param int $maxRetries
     */
    public function setMaxRetries(int $maxRetries): void {
        $this->maxRetries = $maxRetries;
    }
    
    /**
     * Log de mensajes
     * 
     * @param string $message
     * @param string $level
     * @param array $context
     */
    private function log(string $message, string $level = 'info', array $context = []): void {
        if ($this->container->has('logger')) {
            $logger = $this->container->get('logger');
            $logger->log($level, '[ApiClient] ' . $message, $context);
        }
    }
}
