<?php
/**
 * Progress Tracker Service
 * 
 * Servicio ligero para trackear el progreso de sincronización.
 * Guarda el estado en transients de WordPress para acceso rápido.
 * 
 * @package SrayWpCloner
 * @subpackage DatabaseSync\Services
 */

namespace SrayWpCloner\Modules\DatabaseSync\Services;

class ProgressTracker {
    
    /** @var string Prefijo para transients */
    private const TRANSIENT_PREFIX = 'sray_wpc_sync_progress_';
    
    /** @var int Duración de transients (1 hora) */
    private const TRANSIENT_DURATION = 3600;
    
    /**
     * Iniciar tracking de progreso
     * 
     * @param string $syncId ID único de la sincronización
     * @param array $config Configuración inicial
     * @return bool
     */
    public function start(string $syncId, array $config = []): bool {
        $data = [
            'sync_id' => $syncId,
            'status' => 'initializing',
            'progress' => 0,
            'current_step' => '',
            'total_tables' => $config['total_tables'] ?? 0,
            'processed_tables' => 0,
            'logs' => [],
            'started_at' => time(),
            'updated_at' => time(),
        ];
        
        return set_transient(
            $this->getTransientKey($syncId),
            $data,
            self::TRANSIENT_DURATION
        );
    }
    
    /**
     * Actualizar progreso
     * 
     * @param string $syncId ID de sincronización
     * @param array $updates Datos a actualizar
     * @return bool
     */
    public function update(string $syncId, array $updates): bool {
        $data = $this->get($syncId);
        
        if (!$data) {
            return false;
        }
        
        // Merge updates
        $data = array_merge($data, $updates);
        $data['updated_at'] = time();
        
        return set_transient(
            $this->getTransientKey($syncId),
            $data,
            self::TRANSIENT_DURATION
        );
    }
    
    /**
     * Obtener estado actual
     * 
     * @param string $syncId ID de sincronización
     * @return array|false
     */
    public function get(string $syncId) {
        return get_transient($this->getTransientKey($syncId));
    }
    
    /**
     * Agregar log entry
     * 
     * @param string $syncId ID de sincronización
     * @param string $level Nivel (info, success, warning, error)
     * @param string $message Mensaje
     * @return bool
     */
    public function addLog(string $syncId, string $level, string $message): bool {
        $data = $this->get($syncId);
        
        if (!$data) {
            return false;
        }
        
        $data['logs'][] = [
            'time' => time(),
            'level' => strtoupper($level),
            'message' => $message,
        ];
        
        // Mantener solo los últimos 50 logs
        if (count($data['logs']) > 50) {
            $data['logs'] = array_slice($data['logs'], -50);
        }
        
        return $this->update($syncId, ['logs' => $data['logs']]);
    }
    
    /**
     * Actualizar progreso (porcentaje)
     * 
     * @param string $syncId ID de sincronización
     * @param int $progress Porcentaje (0-100)
     * @param string $currentStep Paso actual
     * @return bool
     */
    public function setProgress(string $syncId, int $progress, string $currentStep = ''): bool {
        $updates = [
            'progress' => min(100, max(0, $progress)),
            'status' => $progress >= 100 ? 'completed' : 'running',
        ];
        
        if ($currentStep) {
            $updates['current_step'] = $currentStep;
        }
        
        return $this->update($syncId, $updates);
    }
    
    /**
     * Marcar como completado
     * 
     * @param string $syncId ID de sincronización
     * @param array $result Resultado final
     * @return bool
     */
    public function complete(string $syncId, array $result = []): bool {
        return $this->update($syncId, [
            'status' => 'completed',
            'progress' => 100,
            'result' => $result,
            'completed_at' => time(),
        ]);
    }
    
    /**
     * Marcar como fallido
     * 
     * @param string $syncId ID de sincronización
     * @param string $error Mensaje de error
     * @return bool
     */
    public function fail(string $syncId, string $error): bool {
        return $this->update($syncId, [
            'status' => 'failed',
            'error' => $error,
            'failed_at' => time(),
        ]);
    }
    
    /**
     * Establecer metadata adicional
     * 
     * @param string $syncId ID de sincronización
     * @param string $key Clave del metadata
     * @param mixed $value Valor
     * @return bool
     */
    public function setMetadata(string $syncId, string $key, $value): bool {
        $data = $this->get($syncId);
        
        if (!$data) {
            return false;
        }
        
        if (!isset($data['metadata'])) {
            $data['metadata'] = [];
        }
        
        $data['metadata'][$key] = $value;
        
        return $this->update($syncId, ['metadata' => $data['metadata']]);
    }
    
    /**
     * Obtener metadata
     * 
     * @param string $syncId ID de sincronización
     * @param string|null $key Clave específica (null para todo)
     * @return mixed
     */
    public function getMetadata(string $syncId, ?string $key = null) {
        $data = $this->get($syncId);
        
        if (!$data || !isset($data['metadata'])) {
            return $key ? null : [];
        }
        
        if ($key) {
            return $data['metadata'][$key] ?? null;
        }
        
        return $data['metadata'];
    }
    
    /**
     * Limpiar progreso
     * 
     * @param string $syncId ID de sincronización
     * @return bool
     */
    public function clear(string $syncId): bool {
        return delete_transient($this->getTransientKey($syncId));
    }
    
    /**
     * Obtener clave de transient
     * 
     * @param string $syncId ID de sincronización
     * @return string
     */
    private function getTransientKey(string $syncId): string {
        return self::TRANSIENT_PREFIX . $syncId;
    }
}
