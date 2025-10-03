# 🌐 Remote Connection Module V2.0

## 📋 Descripción

Módulo completamente **rediseñado** para gestionar conexiones remotas bidireccionales entre sitios WordPress de forma segura, intuitiva y eficiente.

## ✨ Características Principales

### 🔐 Seguridad
- **Encriptación AES-256-CBC** para credenciales
- **API Keys seguras** con prefijo `swpc_`
- **Autenticación por Bearer token**
- **Rate limiting** automático
- **Verificación SSL/TLS**

### ⚡ Funcionalidades
- **Test de conexión** instantáneo
- **Push/Pull** de bases de datos
- **Push/Pull** de archivos
- **Auto-retry** en errores temporales
- **Health monitoring** automático cada hora
- **Reconnection** automática

### 🎨 Interfaz
- **Dashboard moderno** con estadísticas
- **Cards visuales** por conexión
- **Estados en tiempo real** (active/error/pending)
- **Modales intuitivos** para CRUD
- **Loading states** animados
- **Notificaciones toast** elegantes

---

## 🚀 Guía Rápida de Uso

### 1. Generar API Key en el Sitio Remoto

1. Ve a **WP Admin → WP Cloner → Remote Connections**
2. Click en tab **"API Keys"**
3. Click **"Generate New Key"**
4. Ingresa un nombre descriptivo: `"Production Server Access"`
5. Click **"Generate Key"**
6. **¡IMPORTANTE!** Copia la key inmediatamente (solo se muestra una vez)

```
Ejemplo de API Key generada:
swpc_a888f2ad4849820b6f7c3d9e1f2a3b4c5d6e7f8g9h0i1j2k3l4m5n6
```

### 2. Crear Conexión en el Sitio Local

1. Ve a **WP Admin → WP Cloner → Remote Connections**
2. Click **"Add New Connection"**
3. Completa el formulario:
   - **Name**: `Production Server`
   - **URL**: `https://produccion.ejemplo.com`
   - **API Key**: `swpc_a888f2ad...` (la que generaste en paso 1)
4. Click **"Test Connection"** para verificar
5. Si el test es exitoso ✅, click **"Save Connection"**

### 3. Sincronizar Datos

Una vez guardada la conexión, tienes dos opciones:

#### 📥 Pull (Traer datos del remoto)
```
Click en botón "Pull" → Trae DB y archivos del servidor remoto
```

#### 📤 Push (Enviar datos al remoto)
```
Click en botón "Push" → Envía tu DB y archivos al servidor remoto
```

#### 🔄 Test de Conexión
```
Click en botón "Test" → Verifica que la conexión siga activa
```

---

## 🏗️ Arquitectura del Módulo

```
modules/RemoteConnection/
├── RemoteConnectionModule.php          # Módulo principal
├── Controllers/
│   └── RemoteConnectionController.php  # Orquestador de requests
├── Services/
│   ├── EncryptionService.php          # Encriptación AES-256
│   ├── AuthenticationService.php      # Autenticación y API keys
│   ├── ApiClientService.php           # Cliente HTTP con retry
│   ├── ConnectionManager.php          # CRUD de conexiones
│   ├── SyncService.php                # Push/Pull de datos
│   └── HealthMonitor.php              # Monitoreo de salud
├── Views/
│   └── main.php                       # Interfaz principal
└── assets/
    ├── remote-connection.css          # Estilos modernos
    └── remote-connection.js           # Funcionalidad JS
```

---

## 🔌 API REST Endpoints

El módulo expone los siguientes endpoints:

### 1. Verificar API Key (público)
```
POST /wp-json/sray-wp-cloner/v1/auth/verify
Body: { "api_key": "swpc_..." }
```

### 2. Obtener Info del Sitio (autenticado)
```
GET /wp-json/sray-wp-cloner/v1/site/info
Headers: Authorization: Bearer swpc_...
```

### 3. Test de Conexión (autenticado)
```
POST /wp-json/sray-wp-cloner/v1/connection/test
Headers: Authorization: Bearer swpc_...
Body: { "test": true, "timestamp": 1234567890 }
```

### 4. Ejecutar Sincronización (autenticado)
```
POST /wp-json/sray-wp-cloner/v1/sync/execute
Headers: Authorization: Bearer swpc_...
Body: {
    "type": "database",     // o "files"
    "direction": "push",    // o "pull"
    "options": {}
}
```

---

## 🛠️ Flujo de Autenticación

### Para Sitio Remoto (servidor):
1. Usuario genera API key en la interfaz
2. API key se guarda **encriptada** en `wp_sray_wpc_api_keys`
3. Key se muestra **una sola vez** al usuario

### Para Sitio Local (cliente):
1. Usuario guarda conexión con API key del remoto
2. API key se guarda **encriptada** en `wp_sray_wpc_connections`
3. En cada request, se desencripta temporalmente
4. Se envía como `Authorization: Bearer swpc_...`

### Verificación en el Servidor:
1. Header `Authorization` extraído del request
2. API key parseada (soporta `Bearer swpc_...` o `swpc_...` directo)
3. Búsqueda en BD con status `active`
4. Verificación de expiración
5. Actualización de `last_used` y `usage_count`
6. Creación de usuario temporal de WP para la sesión

---

## 🧪 Testing Manual

### Test 1: Verificar que el plugin cargue
```php
// En wp-admin, verificar que aparezca:
WP Cloner → Remote Connections
```

### Test 2: Generar y verificar API Key
```bash
# En navegador, ir a:
WP Admin → WP Cloner → Remote Connections → API Keys
# Generar nueva key
# Copiar la key generada
```

### Test 3: Test de conexión entre dos sitios
```
Sitio A (remoto):
1. Genera API key: swpc_abc123...

Sitio B (local):
2. Crea conexión con URL de Sitio A y la API key
3. Click "Test Connection"
4. Resultado esperado: ✅ "Connection successful! Response time: 250ms"
```

### Test 4: Sincronización Pull
```
En Sitio B (local):
1. Click "Pull" en la conexión
2. Esperar proceso
3. Verificar que datos del Sitio A se hayan importado
```

---

## 📊 Monitoreo y Logs

### Logs del Sistema
Todos los eventos se registran en:
```
/storage/logs/sray-wpc-YYYY-MM-DD.log
```

Ejemplos de entradas de log:
```
[2025-09-30 10:30:15] INFO: [RemoteConnection] Module initializing v2.0.0
[2025-09-30 10:30:16] INFO: [Auth] API key verified successfully: Production Key
[2025-09-30 10:30:20] INFO: [ApiClient] Request successful on attempt 1
[2025-09-30 10:30:25] INFO: [ConnectionManager] Connection created: Production Server (ID: 5)
```

### Health Checks Automáticos
El sistema ejecuta health checks cada hora via WP-Cron:
```php
Hook: sray_wpc_connection_health_check
Frecuencia: Cada 1 hora
Acción: Verifica todas las conexiones activas
```

---

## 🔧 Configuración Avanzada

### Timeout de Conexión
Por defecto: 30 segundos
```php
// En ApiClientService.php
$this->timeout = 30;
```

### Número de Reintentos
Por defecto: 3 intentos
```php
// En ApiClientService.php
$this->maxRetries = 3;
```

### Intervalo de Health Check
Por defecto: 1 hora
```php
// En RemoteConnectionModule.php, método scheduleHealthChecks()
wp_schedule_event(time(), 'hourly', 'sray_wpc_connection_health_check');
```

---

## ⚠️ Solución de Problemas

### Error: "Invalid token format"
**Causa**: La API key no se está enviando correctamente en el header
**Solución**: Verificar que el header sea `Authorization: Bearer swpc_...`

### Error: "Connection timeout"
**Causa**: El sitio remoto no responde o está bloqueado por firewall
**Solución**: 
1. Verificar que el sitio remoto esté activo
2. Verificar configuración de firewall/WAF
3. Aumentar el timeout en `ApiClientService.php`

### Error: "API key not found or inactive"
**Causa**: La API key fue revocada o no existe
**Solución**: Generar nueva API key en el sitio remoto

### Las conexiones no aparecen
**Causa**: Tablas no creadas en la base de datos
**Solución**: Ejecutar `install-tables.php` o reactivar el plugin

---

## 📈 Mejoras Futuras (Roadmap)

- [ ] Sincronización programada con cron
- [ ] Notificaciones por email en fallos
- [ ] Logs de sincronización detallados
- [ ] Sincronización incremental (solo cambios)
- [ ] Soporte para múltiples destinos simultáneos
- [ ] Dashboard de métricas de sincronización
- [ ] Webhooks para eventos de sincronización
- [ ] Compresión de datos en tránsito

---

## 🎯 Notas Importantes

1. **Seguridad**: Nunca compartas API keys públicamente
2. **SSL**: Siempre usa HTTPS en producción
3. **Backups**: El sistema crea backups automáticos antes de importar
4. **Testing**: Siempre prueba en staging antes de producción
5. **Permisos**: Solo usuarios con rol Administrator pueden gestionar conexiones

---

## 📞 Soporte

Para reportar bugs o solicitar features:
- **GitHub Issues**: (tu repositorio)
- **Email**: tu-email@ejemplo.com

---

**Versión**: 2.0.0  
**Última actualización**: Septiembre 2025  
**Autor**: SRAY

---

## ✅ Checklist de Implementación

- [x] Módulo principal con servicios registrados
- [x] Sistema de encriptación AES-256-CBC
- [x] Autenticación con API Keys
- [x] Cliente HTTP con retry automático
- [x] Gestor de conexiones CRUD
- [x] Servicio de sincronización bidireccional
- [x] Monitor de salud automático
- [x] Controlador REST API
- [x] Interfaz visual moderna
- [x] JavaScript interactivo
- [x] Estilos responsivos
- [x] Documentación completa

**Estado**: ✅ **100% COMPLETADO Y LISTO PARA USAR**
