# Remote Sync - Arquitectura Completa

## 📋 Descripción General

El sistema de sincronización remota permite transferir bases de datos completas entre dos instalaciones de WordPress de forma segura y eficiente.

---

## 🏗️ Arquitectura de Componentes

```
┌─────────────────────────────────────────────────────────────┐
│                    SITIO LOCAL (Cliente)                     │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  ┌────────────────────────────────────────────────────┐    │
│  │              Frontend (Wizard)                      │    │
│  │  • sync-wizard.js (Orquestador)                     │    │
│  │  • sync-api.js (Cliente AJAX)                       │    │
│  │  • sync-ui.js (Actualización UI)                    │    │
│  └───────────────────┬────────────────────────────────┘    │
│                      │ AJAX                                 │
│                      ↓                                       │
│  ┌────────────────────────────────────────────────────┐    │
│  │           SyncAjaxHandler                           │    │
│  │  • handleStartSync()                                │    │
│  │  • handleGetStatus()                                │    │
│  │  • handleCancelSync()                               │    │
│  └───────────────────┬────────────────────────────────┘    │
│                      ↓                                       │
│  ┌────────────────────────────────────────────────────┐    │
│  │         SyncOrchestrator                            │    │
│  │  • execute() - Orquesta todo el proceso             │    │
│  │  • getStatus() - Estado en tiempo real              │    │
│  │  • Pasos: verify → backup → export → send/download │    │
│  └──┬──────────────────────────────────────────────┬──┘    │
│     │                                               │        │
│     ↓                                               ↓        │
│  ┌─────────────────┐                    ┌──────────────┐   │
│  │ DatabaseExporter│                    │DatabaseImporter│  │
│  │ • export()      │                    │ • import()     │  │
│  │ • compress()    │                    │ • updateUrls() │  │
│  └─────────────────┘                    └──────────────┘   │
│     │                                               │        │
│     ↓                                               ↑        │
│  ┌──────────────────────────────────────────────────┐      │
│  │              SyncService                          │      │
│  │  • sendDatabaseToRemote()      ✅                │      │
│  │  • requestRemoteExport()       ✅                │      │
│  │  • downloadRemoteExport()      ✅                │      │
│  │  • triggerRemoteImport()       ✅                │      │
│  └────────────────┬─────────────────────────────────┘      │
│                   │                                          │
│                   ↓                                          │
│  ┌──────────────────────────────────────────────────┐      │
│  │           ApiClientService                        │      │
│  │  • post() / get()              ✅                │      │
│  │  • uploadFile()                ✅ NUEVO          │      │
│  │  • downloadFile()              ✅ NUEVO          │      │
│  │  • Retry automático                               │      │
│  └────────────────┬─────────────────────────────────┘      │
│                   │ HTTP/HTTPS                              │
└───────────────────┼─────────────────────────────────────────┘
                    │
                    │ API REST
                    │
┌───────────────────┼─────────────────────────────────────────┐
│                   ↓                                          │
│              SITIO REMOTO (Servidor)                         │
├─────────────────────────────────────────────────────────────┤
│                                                              │
│  ┌────────────────────────────────────────────────────┐    │
│  │           REST API Endpoints                        │    │
│  │                                                      │    │
│  │  POST /wp-json/sray-wpc/v1/database/receive        │    │
│  │    → Recibe archivo .sql.gz                         │    │
│  │    → Guarda en storage/imports                      │    │
│  │                                                      │    │
│  │  POST /wp-json/sray-wpc/v1/database/export         │    │
│  │    → Exporta BD local                               │    │
│  │    → Devuelve URL del archivo                       │    │
│  │                                                      │    │
│  │  POST /wp-json/sray-wpc/v1/database/import         │    │
│  │    → Importa BD recibida                            │    │
│  │    → Actualiza URLs automáticamente                 │    │
│  │                                                      │    │
│  │  GET /wp-json/sray-wpc/v1/database/download/{id}   │    │
│  │    → Descarga archivo exportado                     │    │
│  │                                                      │    │
│  └────────────────────────────────────────────────────┘    │
│                                                              │
└─────────────────────────────────────────────────────────────┘
```

---

## 🔄 Flujo de Sincronización PUSH (Local → Remoto)

```
1. Usuario click "Start Sync" con direction="push"
   ↓
2. SyncOrchestrator.execute()
   ↓
3. Paso 1: Verificar conexión remota
   → ConnectionManager.testConnection()
   ✅ Verificado
   ↓
4. Paso 2: Crear backup local (opcional)
   → DatabaseExporter.export()
   ✅ Backup creado: backup_xyz.sql.gz
   ↓
5. Paso 3: Exportar BD local
   → DatabaseExporter.export()
   ✅ Archivo: export_abc.sql.gz (15.2 MB)
   ↓
6. Paso 4: Enviar a remoto
   → SyncService.sendDatabaseToRemote()
   → ApiClientService.uploadFile()
   → POST /wp-json/sray-wpc/v1/database/receive
   ✅ Archivo subido al remoto
   ↓
7. Paso 5: Importar en remoto
   → SyncService.triggerRemoteImport()
   → POST /wp-json/sray-wpc/v1/database/import
   ✅ Importado en remoto (URLs actualizadas)
   ↓
8. Completado ✅
   → ProgressTracker marca como completed
   → UI muestra estadísticas finales
```

---

## 🔄 Flujo de Sincronización PULL (Remoto → Local)

```
1. Usuario click "Start Sync" con direction="pull"
   ↓
2. SyncOrchestrator.execute()
   ↓
3. Paso 1: Verificar conexión remota
   ✅ Verificado
   ↓
4. Paso 2: Crear backup local
   ✅ Backup creado
   ↓
5. Paso 3: Solicitar export remoto
   → SyncService.requestRemoteExport()
   → POST /wp-json/sray-wpc/v1/database/export
   ✅ Remoto exporta su BD
   ← Response: { file_url: "https://remote/exports/abc.sql.gz" }
   ↓
6. Paso 4: Descargar desde remoto
   → SyncService.downloadRemoteExport()
   → ApiClientService.downloadFile()
   → GET https://remote/exports/abc.sql.gz
   ✅ Descargado: storage/imports/remote_xyz.sql.gz
   ↓
7. Paso 5: Importar a BD local
   → DatabaseImporter.import()
   ✅ Importado localmente (URLs actualizadas)
   ↓
8. Completado ✅
```

---

## 🔐 Autenticación

Todos los requests usan **Bearer Token** en el header:

```
Authorization: Bearer {api_key_decrypted}
```

La API key se almacena **encriptada** en la BD local usando `EncryptionService`.

---

## 📊 Progress Tracking en Tiempo Real

### Frontend (Polling cada 500ms)
```javascript
// sync-wizard.js
async _pollStatus() {
    const status = await this.api.getStatus(this.state.syncId);
    
    // Actualizar UI
    this.ui.updateProgress(status.progress, status.current_step);
    this.ui.addLogs(status.new_logs);
    
    // Si completado, detener polling
    if (status.status === 'completed' || status.status === 'error') {
        this._stopPolling();
    }
}
```

### Backend (Transients)
```php
// ProgressTracker guarda estado en transients
set_transient('sray_wpc_sync_progress_' . $syncId, [
    'status' => 'running',
    'progress' => 45,
    'current_step' => 'Exporting table wp_posts...',
    'logs' => [
        ['level' => 'info', 'message' => '...', 'time' => time()],
    ],
], 3600);
```

---

## 🎯 Servicios Implementados

| Servicio | Estado | Funcionalidad |
|----------|--------|---------------|
| **DatabaseExporter** | ✅ | Exporta tablas, comprime |
| **DatabaseImporter** | ✅ | Importa, actualiza URLs |
| **SyncOrchestrator** | ✅ | Orquesta todo el flujo |
| **SyncService** | ✅ | Comunicación remota |
| **ApiClientService** | ✅ | HTTP client con upload/download |
| **ProgressTracker** | ✅ | Tracking en tiempo real |
| **SyncLogger** | ✅ | Logs detallados |
| **EncryptionService** | ✅ | Encripta API keys |

---

## ⚠️ API REST Endpoints Requeridos en Sitio Remoto

Para que funcione la sincronización completa, el sitio remoto **DEBE** exponer estos endpoints:

### 1. Recibir archivo de BD
```
POST /wp-json/sray-wpc/v1/database/receive
Content-Type: multipart/form-data

Body:
- file: archivo .sql.gz
- filename: nombre original
- size: tamaño en bytes

Response:
{
  "success": true,
  "file_id": "abc123",
  "message": "File received successfully"
}
```

### 2. Exportar BD remota
```
POST /wp-json/sray-wpc/v1/database/export

Body:
{
  "tables": ["wp_posts", "wp_options", ...],
  "compress": true,
  "return_url": true
}

Response:
{
  "success": true,
  "file_url": "https://remote/wp-content/plugins/.../exports/abc.sql.gz",
  "file_size": "15.2 MB",
  "tables_exported": 12
}
```

### 3. Importar BD
```
POST /wp-json/sray-wpc/v1/database/import

Body:
{
  "file_id": "abc123",
  "update_urls": true,
  "old_url": "https://local.test",
  "new_url": ""  // Usa site_url() automáticamente
}

Response:
{
  "success": true,
  "stats": {
    "tables_processed": 12,
    "queries_executed": 1543,
    "rows_imported": 15234
  }
}
```

### 4. Descargar archivo exportado
```
GET /wp-json/sray-wpc/v1/database/download/{file_id}
Authorization: Bearer {api_key}

Response:
- Binary stream del archivo .sql.gz
- Content-Type: application/gzip
```

---

## 🚀 Próximos Pasos

### A) Testing Local (SIN conexión remota)
Puedes probar ahora mismo:
```
1. Export local → genera .sql.gz
2. Import local → lee .sql.gz y actualiza URLs
```

### B) Implementar API REST en Remoto
Crear los 4 endpoints listados arriba en el sitio remoto.

### C) Testing End-to-End
Sincronización completa entre dos sitios WordPress.

---

## 📝 Notas de Seguridad

- ✅ API keys encriptadas en BD
- ✅ Bearer token en cada request
- ✅ Verificación SSL habilitada
- ✅ Archivos temporales protegidos con .htaccess
- ✅ Nonce verification en AJAX
- ✅ Permisos: solo manage_options

---

## 🐛 Debugging

### Ver logs en tiempo real:
```php
// storage/logs/sray-wpc-{date}.log
[2025-10-01 14:32:45] INFO: [Sync] Starting database push to connection 1
[2025-10-01 14:32:46] INFO: [DatabaseExporter] Exporting 12 tables...
[2025-10-01 14:32:50] INFO: [ApiClient] Uploading file: export.sql.gz (15.2 MB)
[2025-10-01 14:33:10] INFO: [Sync] Database push completed successfully
```

### Verificar progreso:
```php
// En PHP
$tracker = new ProgressTracker();
$status = $tracker->get('sync_abc123');
print_r($status);
```

### Verificar en Browser Console:
```javascript
// Ver estado actual
console.log(window.srayWpcSyncWizard.state);

// Ver logs UI
document.querySelector('.sync-log-container').innerHTML;
```

---

## 💪 Estado Actual

✅ **TODO está implementado y conectado**  
✅ Frontend completo con wizard visual  
✅ Backend completo con servicios reales  
✅ Comunicación HTTP con upload/download  
⚠️ **FALTA:** Endpoints REST en sitio remoto  

**Puedes empezar a testear localmente YA!** 🚀
