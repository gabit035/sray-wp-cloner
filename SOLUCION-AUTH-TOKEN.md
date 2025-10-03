# Solución al Problema de Autenticación con API Keys

## Diagnóstico del Problema

El error **"Invalid token format"** ocurre porque:

1. WordPress REST API intenta autenticar la petición usando el filtro `rest_authentication_errors`
2. El método `authenticate()` en `RemoteAuthManager` no está obteniendo correctamente el header `Authorization`
3. Apache/FastCGI puede no pasar `$_SERVER['HTTP_AUTHORIZATION']` correctamente
4. Cuando no encuentra el header, o cuando lo procesa incorrectamente, intenta decodificarlo como JWT

## Archivos a Modificar

### 1. RemoteAuthManager.php - Método authenticate()

**Problema:** La extracción del header Authorization es demasiado simple y falla en ciertos entornos.

**Solución:** Mejorar la extracción del header con múltiples fallbacks.

### 2. RemoteConnectionModule.php - Filtro rest_authentication_errors

**Problema:** El filtro se ejecuta siempre, incluso para endpoints que no son del plugin.

**Solución:** Verificar que la petición sea para nuestros endpoints antes de intentar autenticar.

## Implementación de la Solución

Ver archivo adjunto: `fix-auth-token.php`
