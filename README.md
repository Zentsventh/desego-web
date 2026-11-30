# DESEGO Cevichería

Aplicación web para la tienda, pedidos, reservas y operación interna de DESEGO. Está construida con Laravel 13, PHP 8.3+, Inertia, React y TypeScript.

## Requisitos

- PHP 8.3 o superior y Composer 2.
- Node.js 22 y npm.
- MySQL para producción. Las pruebas backend usan SQLite en memoria.
- Extensiones PHP habituales de Laravel, además de `pdo_mysql` en producción.

## Preparar un entorno local

```bash
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Configura una base MySQL local y los valores de `.env`. Para inicializar el catálogo y el primer administrador, establece `DESEGO_ADMIN_EMAIL` y `DESEGO_ADMIN_PASSWORD` (mínimo 12 caracteres) y ejecuta:

```bash
php artisan migrate --seed
```

En terminales separadas, inicia Laravel y Vite:

```bash
php artisan serve
npm run dev
```

No uses credenciales reales de producción en desarrollo ni subas archivos `.env` al repositorio.

## Comprobaciones locales

```bash
composer test
npm run lint
npm run typecheck
npm run format:check
npm run test:frontend
npm run build
```

El workflow **Quality checks** ejecuta estas comprobaciones en pull requests y al actualizar `main`. Configura protección de rama para exigir sus trabajos `Backend tests` y `Frontend checks`. El workflow de assets publica un commit generado por GitHub Actions en `main`; habilita permisos de escritura para el token de Actions y permite esa escritura en las reglas de la rama, o cambia el proceso de publicación antes de activar el bloqueo.

Oxlint conserva una línea base temporal de 81 advertencias existentes y falla si aparece una nueva. Reduce ese límite al corregir advertencias, especialmente las de accesibilidad, hasta llegar a cero.

## Despliegue en cPanel

El workflow **Build cPanel production assets** compila los assets solo después de que el workflow de calidad termine correctamente. Descarga el artefacto de esa ejecución de calidad, publica un commit con los archivos compilados y registra la revisión fuente usada para generarlos. El script de despliegue rechaza assets ausentes o asociados a otra revisión.

Antes de habilitar el despliegue:

1. Revisa y configura las rutas del repositorio, document root y binario PHP en `deploy-cpanel.sh` para la cuenta de hosting.
2. Instala `vendor/` con dependencias de producción. El hosting debe usar PHP 8.3+ y tener las extensiones que requiere Laravel.
3. Configura el `.env` del servidor fuera del repositorio: `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL` HTTPS, `APP_KEY`, `DB_CONNECTION=mysql`, `SESSION_SECURE_COOKIE=true`, `SESSION_HTTP_ONLY=true` y `DESEGO_UPLOAD_PATH` con la ruta absoluta a `<document-root>/uploads`. Esa carpeta debe ser escribible por PHP para que las imágenes queden visibles sin esperar otro despliegue.
4. Asegura que `storage`, `bootstrap/cache` y el document root sean escribibles por la cuenta de despliegue.
5. Programa un respaldo verificable de la base de datos y los archivos subidos antes del primer despliegue y antes de cambios de esquema importantes. Conserva una vía de restauración probada.
6. Espera a que finalicen los workflows de calidad y compilación antes de ejecutar el despliegue. El script prepara el nuevo contenido en un directorio temporal junto al document root, aplica las migraciones con `php artisan migrate --force` y sustituye el document root conservando el anterior como `*.previous-<commit>`. Si la sustitución falla, intenta restaurar la raíz anterior.
7. Configura el cron de Laravel Scheduler cada minuto con el usuario y la versión de PHP del hosting. El scheduler procesa expiraciones de reservas y ejecuta tareas de respaldo y limpieza.

El despliegue conserva copias completas del document root anterior, incluidas las cargas de `uploads`; vigila el espacio disponible y define una retención antes de automatizar su limpieza. Esta restauración cubre archivos públicos, no revierte cambios de base de datos ni el código actualizado en el checkout del repositorio. Trata cada migración como una operación de producción: respalda primero la base de datos y comprueba que el esquema siga siendo compatible con la versión anterior y la nueva de la aplicación.

## Pagos Niubiz

Las reservas con anticipo usan el checkout web de Niubiz y solo se confirman después de verificar la autorización del proveedor. Para pruebas, configura `NIUBIZ_ENV=sandbox`, las credenciales sandbox y el código de comercio de prueba publicado por Niubiz. Consulta la [información oficial de pruebas](https://desarrolladores.niubiz.com.pe/docs/data-para-pruebas) y la documentación de [Botón de Pago Web](https://desarrolladores.niubiz.com.pe/docs/bot%C3%B3n-de-pago-1). Mantén las credenciales del servidor fuera del navegador, del repositorio y de los registros.

Niubiz no publica una tarjeta ni un OTP de prueba en su documentación general; solicita esos datos directamente al proveedor. Antes de habilitar producción, configura por separado las credenciales y el código de comercio de producción y confirma con Niubiz la habilitación de la [API de autorización](https://desarrolladores.niubiz.com.pe/docs/api-de-autorizaci%C3%B3n-copy) y los requisitos de seguridad aplicables a la cuenta.
