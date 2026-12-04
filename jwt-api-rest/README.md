# Taller práctico: JWT, APIs REST y códigos de estado

Este taller implementa el CRUD de tareas de la guía en dos versiones independientes: Node.js con Express y PHP nativo. Ambas usan `data.json`, emiten JWT al iniciar sesión y protegen las rutas CRUD con Bearer Token.

## Requisitos

- Node.js 18+ y npm para `node-api`.
- PHP 8+ y Composer para `php-api`.
- Postman para ejecutar la colección incluida.

## Seguridad y configuración

La guía de referencia en `docs/` muestra credenciales y una clave de demostración en su ejemplo. El código de este taller las lee de variables locales; no guardes claves reales ni archivos `.env` en Git. Cambia las credenciales de demostración antes de exponer la API.

### Node.js

```powershell
cd node-api
Copy-Item .env.example .env
```

Edita `.env`: define un `JWT_SECRET` aleatorio de al menos 32 caracteres, `ADMIN_USERNAME` y `ADMIN_PASSWORD`. Instala y ejecuta:

```bash
npm install
npm start
```

API: `http://localhost:3000/api`.

### PHP nativo

```bash
cd php-api
composer install
```

En PowerShell define variables para la sesión actual y arranca el servidor:

```powershell
$env:JWT_SECRET = 'pon-aqui-una-clave-aleatoria-de-32-caracteres-o-mas'
$env:ADMIN_USERNAME = 'admin'
$env:ADMIN_PASSWORD = 'elige-una-clave-local'
php -S localhost:8000 router.php
```

En Bash, usa `export JWT_SECRET='...'`, `export ADMIN_USERNAME='admin'` y `export ADMIN_PASSWORD='...'` antes de iniciar. API: `http://localhost:8000/api`.

## Rutas y respuestas

| Método | Ruta | Resultado |
| --- | --- | --- |
| `POST` | `/login` | `200` y token; credenciales incorrectas: `401` |
| `GET` | `/tareas` | `200` y lista; requiere token |
| `POST` | `/tareas` | `201`; `400` si falta título |
| `PUT` | `/tareas/:id` | `200`; `400` si el id o datos son inválidos; `404` si no existe |
| `DELETE` | `/tareas/:id` | `200`; `400` si el id es inválido; `404` si no existe |

Las operaciones protegidas requieren `Authorization: Bearer <token>`. Sin token, con token inválido o expirado, la respuesta es `401`. Las respuestas JSON incluyen `success`, `status`, `message` o `error` y los datos correspondientes.

## Postman

Importa `postman/Taller JWT y APIs REST.postman_collection.json`. El login guarda el token automáticamente. Cambia la variable `baseUrl` a `http://localhost:8000/api` para probar PHP; usa `http://localhost:3000/api` para Node.js. En cada servidor, configura las variables de entorno antes de iniciar.

La colección incluye inicio de sesión, lectura, creación, actualización, eliminación y una solicitud sin token para observar `401`.