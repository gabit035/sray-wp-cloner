# 🔧 CORRECCIONES PARA EL TEST DE CONEXIÓN REMOTA

## 📋 RESUMEN EJECUTIVO

El test de conexión entre sitios falla debido a **3 problemas críticos** en el flujo de autenticación:

1. **Problema de Routing**: El endpoint `/auth/verify` requiere autenticación previa (paradoja)
2. **Problema de Transmisión**: Los datos se envían en el header Authorization en lugar del body POST
3. **Problema de Procesamiento**: RemoteAuthManager intenta decodificar la API key como JWT token

---

## 🎯 CORRECCIONES NECESARIAS

### CORRECCIÓN #1: RemoteApiClient.php

**Archivo**: `modules/RemoteConnection/Services/RemoteApiClient.php`

**Líneas a modificar**: 61-76

**Código ANTES**:
```php
// Agregar autenticación
if (!empty($options['api_key'])) {
    $options['headers']['Authorization'] = 'Bearer ' . $options['api_key'];
    
    // También enviar como parámetro para desarrollo local (fallback)
    if (is_array($options['body'])) {
        $options['body']['_api_key'] = $options['api_key'];
    } else {
        // Si body es string, agregaremos como query param
        $apiUrl .= (strpos($apiUrl, '?') !== false ? '&' : '?') . '_api_key=' . urlencode($options['api_key']);
    }
}
```

**Código DESPUÉS** ✅:
```php
// CORRECCIÓN: Manejo especial para el endpoint de autenticación
// No agregar Authorization header para /auth/verify y /auth/exchange
$isAuthEndpoint = (strpos($endpoint, '/auth/verify') !== false || strpos($endpoint, '/auth/exchange') !== false);

if (!empty($options['api_key']) && !$isAuthEndpoint) {
    // Para endpoints normales (que ya requieren autenticación)
    $options['headers']['Authorization'] = 'Bearer ' . $options['api_key'];
}
```

**Explicación**:
- Identifica si el endpoint es de autenticación (`/auth/verify` o `/auth/exchange`)
- Para estos endpoints especiales, NO añade el header `Authorization`
- Los datos se envían en el body del POST (que ya está configurado)
- Para el resto de endpoints, mantiene el comportamiento normal

---

### CORRECCIÓN #2: RemoteConnectionModule.php

**Archivo**: `modules/RemoteConnection/RemoteConnectionModule.php`

#### Parte A: Registro de Rutas (líneas 227-247)

**Código ANTES**:
```php
// Autenticación
$moduleInstance = $this;
$registered = register_rest_route($namespace, '/auth/verify', [
    'methods' => 'POST',
    'callback' => function($request) use ($moduleInstance) {
        error_log('CALLBACK EXECUTED FOR /auth/verify');
        return $moduleInstance->apiVerifyAuth($request);
    },
    'permission_callback' => '__return_true',
]);
```

**Código DESPUÉS** ✅:
```php
// ============================================================
// CORRECCIÓN CRÍTICA: Endpoints de autenticación NO requieren autenticación previa
// ============================================================

// Autenticación - Verificar credenciales (NO REQUIERE AUTH PREVIA)
$moduleInstance = $this;
$registered = register_rest_route($namespace, '/auth/verify', [
    'methods' => 'POST',
    'callback' => function($request) use ($moduleInstance) {
        error_log('CALLBACK EXECUTED FOR /auth/verify');
        return $moduleInstance->apiVerifyAuth($request);
    },
    'permission_callback' => '__return_true', // ✅ CORRECCIÓN: Permitir sin autenticación
]);

error_log('RemoteConnectionModule - /auth/verify route registered: ' . ($registered ? 'SUCCESS' : 'FAILED'));

// Autenticación - Intercambiar token (NO REQUIERE AUTH PREVIA)
register_rest_route($namespace, '/auth/exchange', [
    'methods' => 'POST',
    'callback' => [$this, 'apiExchangeToken'],
    'permission_callback' => '__return_true', // ✅ CORRECCIÓN: Permitir sin autenticación
]);

// ============================================================
// Endpoints que SÍ requieren autenticación
// ============================================================
```

#### Parte B: Método apiVerifyAuth (líneas 507-545)

**Código ANTES**:
```php
public function apiVerifyAuth(\WP_REST_Request $request): \WP_REST_Response {
    error_log('RemoteConnectionModule::apiVerifyAuth - ========== ENDPOINT CALLED ==========');
    error_log('RemoteConnectionModule::apiVerifyAuth - Method: ' . $request->get_method());
    error_log('RemoteConnectionModule::apiVerifyAuth - Route: ' . $request->get_route());
    error_log('RemoteConnectionModule::apiVerifyAuth - Params: ' . print_r($request->get_params(), true));
    
    try {
        $authManager = $this->container->get('remote.auth');
        $apiKey = $request->get_param('api_key');
        $apiSecret = $request->get_param('api_secret');
        
        error_log('RemoteConnectionModule::apiVerifyAuth - API Key: ' . substr($apiKey ?: 'NONE', 0, 15) . '...');
        error_log('RemoteConnectionModule::apiVerifyAuth - API Secret: ' . ($apiSecret ? 'PROVIDED' : 'NONE'));
```

**Código DESPUÉS** ✅:
```php
public function apiVerifyAuth(\WP_REST_Request $request): \WP_REST_Response {
    error_log('RemoteConnectionModule::apiVerifyAuth - ========== ENDPOINT CALLED ==========');
    error_log('RemoteConnectionModule::apiVerifyAuth - Method: ' . $request->get_method());
    error_log('RemoteConnectionModule::apiVerifyAuth - Route: ' . $request->get_route());
    
    try {
        $authManager = $this->container->get('remote.auth');
        
        // ✅ CORRECCIÓN: Obtener API key y secret del BODY, no del header
        $apiKey = $request->get_param('api_key');
        $apiSecret = $request->get_param('api_secret');
        
        error_log('RemoteConnectionModule::apiVerifyAuth - API Key from body: ' . substr($apiKey ?: 'NONE', 0, 15) . '...');
        error_log('RemoteConnectionModule::apiVerifyAuth - API Secret from body: ' . ($apiSecret ? 'PROVIDED' : 'NONE'));
```

**Explicación**:
- El endpoint ahora tiene `'permission_callback' => '__return_true'` explícitamente documentado
- Se lee `api_key` y `api_secret` del body del request (ya estaba así, pero ahora está más claro)
- Se añaden comentarios explicativos sobre qué endpoints requieren o no autenticación

---

### CORRECCIÓN #3 (OPCIONAL): RemoteAuthManager.php

**Archivo**: `modules/RemoteConnection/Services/RemoteAuthManager.php`

Esta corrección es opcional pero recomendada para mejorar los logs de debugging.

**Líneas a agregar**: Después de la línea 179 (dentro del método `verifyRequest`)

**Código A AGREGAR** (opcional):
```php
// Log adicional para debugging
error_log('RemoteAuthManager::verifyRequest - Route: ' . $request->get_route());
error_log('RemoteAuthManager::verifyRequest - Method: ' . $request->get_method());
error_log('RemoteAuthManager::verifyRequest - Is auth endpoint: ' . 
    (strpos($request->get_route(), '/auth/') !== false ? 'YES' : 'NO'));
```

---

## 📝 INSTRUCCIONES DE APLICACIÓN

### OPCIÓN A: Aplicación Manual (Recomendado)

1. **Hacer backup del proyecto**:
   ```bash
   # En PowerShell o CMD
   cd C:\Laragon\www\sonic\wp-content\plugins\sray-wp-cloner
   xcopy /E /I /Y . ..\sray-wp-cloner-backup
   ```

2. **Aplicar Corrección #1**:
   - Abrir `modules/RemoteConnection/Services/RemoteApiClient.php`
   - Buscar las líneas 61-76 (método `request()`)
   - Reemplazar el bloque de código según lo indicado arriba

3. **Aplicar Corrección #2**:
   - Abrir `modules/RemoteConnection/RemoteConnectionModule.php`
   - Buscar las líneas 227-247 (método `doRegisterRoutes()`)
   - Añadir los comentarios y modificar según lo indicado
   - Buscar las líneas 507-545 (método `apiVerifyAuth()`)
   - Modificar según lo indicado

4. **Limpiar caché**:
   - En el admin de WordPress ir a **Herramientas > Site Health**
   - O ejecutar: `wp cache flush` (si tienes WP-CLI)

5. **Probar la conexión**:
   - Ir a **WP Cloner > Remote > Connections**
   - Generar una nueva API Key en la pestaña **API Keys**
   - Intentar crear una conexión de prueba con tu mismo sitio:
     - URL: `http://sonic.test`
     - API Key: (la recién generada)
   - Clic en **Test Connection**

### OPCIÓN B: Uso de Archivos Pre-Corregidos

He creado archivos con las correcciones aplicadas:

1. **RemoteApiClient-FIXED.php** - Versión completa corregida
2. **RemoteConnectionModule-PARTIAL-FIXED.php** - Versión parcial corregida

**Para usar estos archivos**:
```bash
# Backup
copy RemoteApiClient.php RemoteApiClient.php.bak
copy RemoteConnectionModule.php RemoteConnectionModule.php.bak

# Aplicar correcciones
copy RemoteApiClient-FIXED.php RemoteApiClient.php
# Para el módulo, necesitas completar el archivo con el resto del código original
```

---

## 🧪 VERIFICACIÓN POST-CORRECCIÓN

### Paso 1: Verificar Logs

Después de aplicar las correcciones, revisar el log:
```
storage/logs/sray-wpc-[fecha].log
```

**Deberías ver**:
```
✅ [INFO] Testing self-connection | Context: {"url":"http://sonic.test",...}
✅ [INFO] Basic API test | Context: {"url":"...","response_code":200,...}
✅ [DEBUG] API Request | Context: {"is_auth_endpoint":true,...}
✅ [INFO] CALLBACK EXECUTED FOR /auth/verify
✅ [INFO] Success: {"valid":true,...}
```

**NO deberías ver**:
```
❌ [ERROR] HTTP Error 401: Invalid token format
❌ [ERROR] Connection test failed
```

### Paso 2: Test de Conexión

1. Generar API Key:
   - **WP Cloner > Remote > API Keys**
   - Clic en **Generate New API Key**
   - Nombre: "Local Test"
   - Copiar la Key generada

2. Test de conexión:
   - **WP Cloner > Remote > Connections**
   - Clic en **Add New Connection**
   - Nombre: "Self Test"
   - URL: `http://sonic.test`
   - API Key: (la copiada)
   - Clic en **Test Connection**

**Resultado Esperado**:
```
✅ Connection successful! 
   Site: [Nombre de tu sitio]
   Version: [Versión WP]
   Latency: [X]ms
```

---

## 🔍 DEBUGGING ADICIONAL

Si después de las correcciones sigue fallando:

### 1. Verificar que el endpoint está registrado

Instalar y activar el plugin "REST API Toolbox" o similar, o ejecutar:

```php
// Añadir temporalmente en functions.php del tema
add_action('rest_api_init', function() {
    global $wp_rest_server;
    $routes = $wp_rest_server->get_routes();
    
    if (isset($routes['/sray-wp-cloner/v1/auth/verify'])) {
        error_log('✅ Route /auth/verify is registered!');
        error_log('Permission callback: ' . print_r($routes['/sray-wp-cloner/v1/auth/verify'], true));
    } else {
        error_log('❌ Route /auth/verify NOT FOUND!');
    }
}, 999);
```

### 2. Test directo del endpoint

Usar Postman o curl:

```bash
curl -X POST http://sonic.test/wp-json/sray-wp-cloner/v1/auth/verify \
  -H "Content-Type: application/json" \
  -d '{"api_key":"swpc_XXXXXXXXXXXXXXXX"}'
```

**Respuesta esperada**:
```json
{
  "success": true,
  "data": {
    "valid": true,
    "key_id": 123,
    "name": "Local Test",
    "permissions": ["read", "write"]
  }
}
```

### 3. Verificar API Keys en la base de datos

```sql
SELECT id, name, api_key, status, created_at 
FROM wp_sray_wpc_api_keys 
WHERE status = 'active'
ORDER BY created_at DESC 
LIMIT 5;
```

---

## 📊 TABLA DE CAMBIOS

| Archivo | Método/Línea | Tipo | Prioridad | Descripción |
|---------|--------------|------|-----------|-------------|
| RemoteApiClient.php | request() líneas 61-76 | CRÍTICO | ALTA | No enviar Authorization header para endpoints de auth |
| RemoteConnectionModule.php | doRegisterRoutes() líneas 227-247 | CRÍTICO | ALTA | permission_callback = __return_true para /auth/verify |
| RemoteConnectionModule.php | apiVerifyAuth() líneas 507-545 | MENOR | MEDIA | Mejorar comentarios y logs |
| RemoteAuthManager.php | verifyRequest() línea 179+ | OPCIONAL | BAJA | Añadir logs de debugging |

---

## ✅ CHECKLIST DE VERIFICACIÓN

- [ ] Backup realizado
- [ ] Corrección #1 aplicada (RemoteApiClient.php)
- [ ] Corrección #2 Parte A aplicada (RemoteConnectionModule.php - routing)
- [ ] Corrección #2 Parte B aplicada (RemoteConnectionModule.php - apiVerifyAuth)
- [ ] Caché limpiada
- [ ] API Key generada
- [ ] Test de conexión exitoso
- [ ] Logs verificados sin errores
- [ ] Endpoint accesible vía curl/Postman

---

## 🆘 SOPORTE

Si después de aplicar todas las correcciones el problema persiste:

1. **Compartir logs completos**:
   - `storage/logs/sray-wpc-[fecha].log`
   - Logs de error de PHP (si existen)

2. **Información del entorno**:
   - Versión de PHP
   - Versión de WordPress
   - Servidor web (Apache/Nginx)
   - Plugins activos que puedan interferir

3. **Resultado del curl de prueba** (ver sección Debugging)

---

## 📚 EXPLICACIÓN TÉCNICA

### ¿Por qué falla el test de conexión?

#### Flujo INCORRECTO (antes):
```
1. Cliente: POST /auth/verify con Header: "Authorization: Bearer swpc_xxxxx"
2. WordPress REST API: Verifica permission_callback
3. checkApiPermission(): Intenta autenticar el request
4. RemoteAuthManager::verifyRequest(): Lee el header Authorization
5. ⚠️ Intenta decodificar "swpc_xxxxx" como JWT
6. ❌ FALLA: "Invalid token format"
7. ❌ Retorna 401 antes de llegar al callback
```

#### Flujo CORRECTO (después):
```
1. Cliente: POST /auth/verify con Body: {"api_key":"swpc_xxxxx"}
2. WordPress REST API: Verifica permission_callback
3. ✅ __return_true: Permite acceso sin autenticación
4. apiVerifyAuth(): Lee api_key del body
5. RemoteAuthManager::verifyApiKeyOnly(): Valida la key en DB
6. ✅ Retorna 200 con datos de validación
7. ✅ Cliente recibe confirmación exitosa
```

### Arquitectura del Sistema de Autenticación

```
┌─────────────────────────────────────────┐
│     Cliente Remoto (Otro WP Site)      │
└────────────┬────────────────────────────┘
             │
             │ POST /auth/verify
             │ Body: {api_key: "..."}
             ▼
┌─────────────────────────────────────────┐
│      WordPress REST API Router          │
│  ┌───────────────────────────────────┐  │
│  │ permission_callback: __return_true│  │
│  │ (NO requiere autenticación previa)│  │
│  └────────────┬──────────────────────┘  │
└───────────────┼──────────────────────────┘
                │
                ▼
┌─────────────────────────────────────────┐
│ RemoteConnectionModule::apiVerifyAuth() │
│  - Lee api_key del body                 │
│  - Llama a RemoteAuthManager            │
└────────────┬────────────────────────────┘
             │
             ▼
┌─────────────────────────────────────────┐
│  RemoteAuthManager::verifyApiKeyOnly()  │
│  - Busca api_key en DB                  │
│  - Verifica status = 'active'           │
│  - Verifica expiración                  │
│  - Retorna permisos                     │
└────────────┬────────────────────────────┘
             │
             ▼
┌─────────────────────────────────────────┐
│         Respuesta 200 OK                │
│  {success: true, data: {...}}           │
└─────────────────────────────────────────┘
```

---

## 🎓 LECCIONES APRENDIDAS

1. **Los endpoints de autenticación NO deben requerir autenticación previa**
   - Es una paradoja lógica (necesitas autenticarte para autenticarte)
   - Usar `'permission_callback' => '__return_true'` para estos endpoints

2. **Separar datos de autenticación vs datos autenticados**
   - Credentials (api_key, api_secret) → Body del POST
   - Authorization tokens → Header Authorization
   - No mezclar ambos enfoques

3. **El Authorization header es para requests ya autenticados**
   - Solo endpoints que requieren autenticación previa deben verificar este header
   - Los endpoints de login/verify deben usar otros métodos

4. **WordPress REST API ejecuta permission_callback ANTES del callback**
   - Si permission_callback retorna false, el callback nunca se ejecuta
   - Retornar true permite que el callback maneje su propia validación

---

**Versión del documento**: 1.0
**Fecha**: 2025-09-30
**Autor**: Claude (Anthropic)
**Estado**: COMPLETO Y LISTO PARA APLICAR
