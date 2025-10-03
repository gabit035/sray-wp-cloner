# 🏗️ Database Sync - Arquitectura Modular

**Fecha**: <?php echo date('Y-m-d H:i'); ?>  
**Versión**: 2.0 - Arquitectura Refactorizada  
**Estado**: ✅ Backend Implementado

---

## 📁 Estructura de Archivos (Modular)

```
modules/DatabaseSync/
├── Ajax/
│   └── SyncAjaxHandler.php          (200 líneas) ← Endpoints AJAX
├── Services/
│   ├── ProgressTracker.php          (150 líneas) ← Tracking de progreso
│   ├── SyncLogger.php               (100 líneas) ← Logging especializado
│   └── SyncOrchestrator.php         (250 líneas) ← Cerebro del sync
├── Controllers/
│   └── DatabaseSyncController.php   (Ya existe)
├── Views/
│   └── main.php                     (Ya existe)
└── DatabaseSyncModule.php           (Actualizado con nuevos servicios)
```

**Total**: 4 archivos nuevos, ~700 líneas limpias y modulares

---

## 🔧 Servicios Implementados

### 1. ProgressTracker (`Services/ProgressTracker.php`)

**Responsabilidad**: Trackear progreso de sincronización en tiempo real

**Métodos públicos**:
```php
start(string $syncId, array $config): bool
update(string $syncId, array $updates): bool
get(string $syncId): array|false
addLog(string $syncId, string $level, string $message): bool
setProgress(string $syncId, int $progress, string $currentStep): bool
complete(string $syncId, array $result): bool
fail(string $syncId, string $error): bool
clear(string $syncId): bool
```

**Almacenamiento**: WordPress Transients (1 hora de duración)

**Ejemplo de uso**:
```php
$tracker = new ProgressTracker();
$tracker->start('sync_123', ['total_tables' => 10]);
$tracker->setProgress('sync_123', 50, 'Exporting database');
$tracker->addLog('sync_123', 'info', 'Processing wp_posts');
$status = $tracker->get('sync_123'); // Obtener estado actual
```

---

### 2. SyncLogger (`Services/SyncLogger.php`)

**Responsabilidad**: Logging especializado para operaciones de sync

**Métodos públicos**:
```php
info(string $message, array $context): void
success(string $message, array $context): void
warning(string $message, array $context): void
error(string $message, array $context): void
progress(string $message, int $progress): void
table(string $tableName, string $message, array $stats): void
```

**Características**:
- Prefijo automático `[Sync]`
- Barra de progreso ASCII
- Formato específico para tablas
- Integración con Logger principal

**Ejemplo de uso**:
```php
$logger = new SyncLogger($container);
$logger->info('Starting synchronization');
$logger->progress('Exporting tables', 45);
$logger->table('wp_posts', 'Processed', ['rows' => 150, 'size' => '2MB']);
$logger->success('Synchronization completed');
```

---

### 3. SyncOrchestrator (`Services/SyncOrchestrator.php`)

**Responsabilidad**: Orquestar todo el proceso de sincronización

**Métodos públicos**:
```php
execute(array $params): array|WP_Error
getStatus(string $syncId): array|false
```

**Parámetros de entrada**:
```php
[
    'connection_id' => 1,              // ID de conexión remota
    'direction' => 'push',             // 'push' o 'pull'
    'tables' => ['wp_posts', ...],    // Array de tablas
    'backup_first' => true,            // Crear backup antes
    'update_urls' => true,             // Actualizar URLs
]
```

**Flujo de ejecución**:

#### Para PUSH (Local → Remote):
1. Verificar conexión remota
2. Crear backup local
3. Exportar base de datos local
4. Enviar datos al remoto
5. Importar en sitio remoto

#### Para PULL (Remote → Local):
1. Verificar conexión remota
2. Crear backup local
3. Solicitar export del remoto
4. Descargar desde remoto
5. Importar en local

**Ejemplo de uso**:
```php
$orchestrator = new SyncOrchestrator($container);

$result = $orchestrator->execute([
    'connection_id' => 1,
    'direction' => 'push',
    'tables' => ['wp_posts', 'wp_postmeta'],
    'backup_first' => true,
    'update_urls' => true,
]);

if (is_wp_error($result)) {
    echo "Error: " . $result->get_error_message();
} else {
    echo "Sync ID: " . $result['sync_id'];
}
```

---

### 4. SyncAjaxHandler (`Ajax/SyncAjaxHandler.php`)

**Responsabilidad**: Manejar peticiones AJAX del frontend

**Endpoints registrados**:

#### 1. `wp_ajax_sray_wpc_start_sync`
Inicia la sincronización

**Parámetros POST**:
```javascript
{
    nonce: 'xxx',
    connection_id: 1,
    direction: 'push',
    tables: ['wp_posts', 'wp_postmeta'],
    backup_first: true,
    update_urls: true
}
```

**Respuesta exitosa**:
```json
{
    "success": true,
    "data": {
        "message": "Synchronization started",
        "sync_id": "sync_abc123_1234567890",
        "data": {
            "success": true,
            "sync_id": "sync_abc123_1234567890",
            "tables_synced": 2,
            "direction": "push"
        }
    }
}
```

#### 2. `wp_ajax_sray_wpc_get_sync_status`
Obtiene el estado actual de la sincronización

**Parámetros POST**:
```javascript
{
    nonce: 'xxx',
    sync_id: 'sync_abc123_1234567890'
}
```

**Respuesta exitosa**:
```json
{
    "success": true,
    "data": {
        "sync_id": "sync_abc123_1234567890",
        "status": "running",
        "progress": 65,
        "current_step": "Sending data to remote",
        "total_tables": 10,
        "processed_tables": 6,
        "logs": [
            {
                "time": 1234567890,
                "level": "INFO",
                "message": "Starting synchronization"
            },
            {
                "time": 1234567895,
                "level": "SUCCESS",
                "message": "Connection verified"
            }
        ],
        "started_at": 1234567890,
        "updated_at": 1234567900
    }
}
```

#### 3. `wp_ajax_sray_wpc_cancel_sync`
Cancela una sincronización en curso

**Parámetros POST**:
```javascript
{
    nonce: 'xxx',
    sync_id: 'sync_abc123_1234567890'
}
```

---

## 🔌 Integración Frontend

### JavaScript necesario (ya creado en el artifact)

**Flujo completo**:

```javascript
// 1. Iniciar sincronización
function startSync() {
    var params = {
        action: 'sray_wpc_start_sync',
        nonce: sraySync.nonces.start_sync,
        connection_id: $('#connection-select').val(),
        direction: $('input[name="sync_direction"]:checked').val(),
        tables: getSelectedTables(),
        backup_first: $('input[name="backup_first"]').is(':checked'),
        update_urls: $('input[name="update_urls"]').is(':checked')
    };
    
    $.post(ajaxurl, params, function(response) {
        if (response.success) {
            syncId = response.data.sync_id;
            pollSyncStatus(syncId);
        }
    });
}

// 2. Polling de estado (cada 500ms)
function pollSyncStatus(syncId) {
    syncInterval = setInterval(function() {
        $.post(ajaxurl, {
            action: 'sray_wpc_get_sync_status',
            nonce: sraySync.nonces.get_status,
            sync_id: syncId
        }, function(response) {
            if (response.success) {
                updateUI(response.data);
                
                if (response.data.status === 'completed' || 
                    response.data.status === 'failed') {
                    clearInterval(syncInterval);
                }
            }
        });
    }, 500);
}

// 3. Actualizar UI
function updateUI(status) {
    $('#sync-progress-bar').css('width', status.progress + '%');
    $('#sync-progress-text').text(status.progress + '%');
    $('#sync-status-text').text(status.current_step);
    
    // Agregar nuevos logs
    status.logs.forEach(function(log) {
        if (!isLogDisplayed(log.time)) {
            addLogEntry(log.level, log.message);
        }
    });
}
```

---

## ✅ Checklist de Implementación

### Backend (✅ Completado)
- [x] ProgressTracker creado
- [x] SyncLogger creado
- [x] SyncOrchestrator creado
- [x] SyncAjaxHandler creado
- [x] Servicios registrados en DatabaseSyncModule
- [x] AJAX handlers registrados

### Frontend (⏳ Pendiente)
- [ ] JavaScript para iniciar sync
- [ ] Polling de estado cada 500ms
- [ ] Actualizar barra de progreso
- [ ] Renderizar logs en tiempo real
- [ ] Manejar completado/error
- [ ] Botón de cancelar

---

## 🎯 Próximos Pasos

### Paso 1: Crear JavaScript modular
Archivo: `Views/partials/wizard-scripts.php`
- Función `startRealSync()` que llame al endpoint
- Polling cada 500ms con `sray_wpc_get_sync_status`
- Actualizar UI basado en respuesta

### Paso 2: Conectar SyncOrchestrator con servicios reales
Actualmente tiene TODOs para:
- DatabaseExporter real
- DatabaseImporter real
- SyncService para comunicación remota

### Paso 3: Implementar backup real
En `stepCreateBackup()` del Orchestrator

### Paso 4: Testing end-to-end
- Probar Push completo
- Probar Pull completo
- Verificar logs
- Verificar progreso

---

## 📊 Flujo Completo (Diagrama)

```
Frontend (JavaScript)
    ↓ [1. Click "Start Sync"]
    ↓
SyncAjaxHandler::handleStartSync()
    ↓ [Validar params]
    ↓
SyncOrchestrator::execute()
    ↓ [Generar sync_id]
    ↓
ProgressTracker::start()
    ↓ [Guardar en transient]
    ↓
SyncOrchestrator::runSyncSteps()
    ├── stepVerifyConnection()
    │   ├── SyncLogger::info()
    │   └── ProgressTracker::setProgress(10%)
    ├── stepCreateBackup()
    │   ├── SyncLogger::info()
    │   └── ProgressTracker::setProgress(25%)
    ├── stepExportLocal() / stepRequestRemoteExport()
    │   ├── SyncLogger::table()
    │   └── ProgressTracker::setProgress(50%)
    ├── stepSendToRemote() / stepDownloadFromRemote()
    │   ├── SyncLogger::progress()
    │   └── ProgressTracker::setProgress(75%)
    └── stepImportOnRemote() / stepImportLocal()
        ├── SyncLogger::success()
        └── ProgressTracker::complete(100%)
    ↓
Retornar resultado al AJAX
    ↓
Frontend (JavaScript)
    ├── [2. Poll cada 500ms]
    ├── SyncAjaxHandler::handleGetStatus()
    ├── ProgressTracker::get()
    ├── Actualizar barra de progreso
    ├── Renderizar nuevos logs
    └── [Si 100%] Mostrar mensaje de éxito
```

---

## 🔐 Seguridad Implementada

1. **Verificación de nonce** en todos los endpoints AJAX
2. **Verificación de permisos** (`manage_options`)
3. **Sanitización de inputs** en `getParams()`
4. **Validación de parámetros** en `validateParams()`
5. **Transients con duración** (1 hora, se autolimpian)

---

## 🎨 Principios de Diseño Aplicados

✅ **Separación de responsabilidades** - Cada clase tiene un propósito único  
✅ **Archivos pequeños** - Ningún archivo supera 300 líneas  
✅ **Inyección de dependencias** - Usa Container  
✅ **Fácil testing** - Servicios desacoplados  
✅ **Escalable** - Fácil agregar nuevos pasos o features  
✅ **Documentado** - Cada método tiene su propósito claro  

---

## 📝 Notas para Futuras Conversaciones

**Si necesitas recordar esto**:
1. Busca este archivo: `ARCHITECTURE-DATABASE-SYNC.md`
2. Estructura: 4 servicios modulares en `Services/` y `Ajax/`
3. Flujo: Frontend → SyncAjaxHandler → SyncOrchestrator → ProgressTracker
4. Estado: Backend completo, falta conectar con servicios reales

**Archivos clave**:
- `Ajax/SyncAjaxHandler.php` - Endpoints AJAX
- `Services/SyncOrchestrator.php` - Lógica principal
- `Services/ProgressTracker.php` - Estado en transients
- `Services/SyncLogger.php` - Logs especializados

**TODOs marcados en código**:
- Busca `// TODO:` en SyncOrchestrator para pasos pendientes
- Implementar backup real
- Conectar con DatabaseExporter/Importer reales
- Conectar con SyncService para comunicación remota

---

**Fin del documento**
