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

GitHub Actions ejecuta **Quality checks**, incluida una prueba de la portada, la carta y el inicio de sesi?n del personal en Chromium. **Build cPanel production assets** verifica el manifiesto de Vite y publica los archivos compilados en `main` cuando termina la comprobaci?n del mismo commit. El directorio de despliegue es `/home/zentdev/public_html/desego`. El checkout privado y su `.env` est?n en `/home/zentdev/repositories/desego-web`.

- **Manual**. Cuando est?n publicados los archivos compilados, abre **Git Version Control ? Pull or Deploy** y pulsa **Update from Remote** y **Deploy HEAD Commit**. El segundo bot?n tambi?n permite reparar el mismo commit. Consulta `/home/zentdev/logs/desego-deploy.log` en el Administrador de archivos si cPanel informa un fallo.
- **Autom?tico**. Si administras los despliegues por Cron, el comando es `/bin/bash /home/zentdev/repositories/desego-web/deploy-cpanel.sh --auto`. El script espera una compilaci?n v?lida antes de avanzar el checkout y reintenta mientras el commit remoto siga pendiente de verificaci?n. Ambos modos usan el mismo bloqueo.

Cada despliegue guarda Laravel y su cach? en una versi?n privada en `/home/zentdev/.desego-deploy/releases`. Comparte el `.env` y `storage` del checkout, y conserva el directorio p?blico de cargas y el controlador PHP de cPanel. Copia primero los assets de Vite y comprueba sus tipos MIME por HTTPS. El cambio de `build/manifest.json` activa juntos Laravel y Vite mediante una operaci?n at?mica. Las comprobaciones de portada, carta y accesos determinan cu?ndo se registra el despliegue como exitoso. Si fallan, se recuperan los archivos publicados previamente. Los recursos con huella de versiones anteriores quedan disponibles para navegadores con pesta?as abiertas.

Si hay una migraci?n aprobada pendiente, el script crea primero el respaldo cifrado de la aplicaci?n. La migraci?n del QR es la actualmente aprobada. Al incorporar nuevas migraciones, revisa que sean compatibles con la versi?n anterior y actualiza la lista del despliegue. La reversi?n de archivos conserva la base de datos tras una migraci?n, y los respaldos cifrados quedan disponibles para recuperaci?n desde las herramientas existentes.

El hosting utiliza PHP 8.3 o posterior con PDO MySQL. Si necesitas preparar `vendor/` en otro entorno, ejecuta **Preparar DESEGO para cPanel** en GitHub Actions y extrae `vendor/` del ZIP dentro del checkout privado desde el Administrador de archivos. Revisa peri?dicamente el espacio de versiones privadas y archivos antiguos. Conserva siempre la versi?n activa y la inmediatamente anterior junto con sus assets y respaldos.

## Pagos Niubiz

Las reservas con anticipo usan el checkout web de Niubiz y solo se confirman después de verificar la autorización del proveedor. Para pruebas, configura `NIUBIZ_ENV=sandbox`, las credenciales sandbox y el código de comercio de prueba publicado por Niubiz. Consulta la [información oficial de pruebas](https://desarrolladores.niubiz.com.pe/docs/data-para-pruebas) y la documentación de [Botón de Pago Web](https://desarrolladores.niubiz.com.pe/docs/bot%C3%B3n-de-pago-1). Mantén las credenciales del servidor fuera del navegador, del repositorio y de los registros.

Niubiz no publica una tarjeta ni un OTP de prueba en su documentación general; solicita esos datos directamente al proveedor. Antes de habilitar producción, configura por separado las credenciales y el código de comercio de producción y confirma con Niubiz la habilitación de la [API de autorización](https://desarrolladores.niubiz.com.pe/docs/api-de-autorizaci%C3%B3n-copy) y los requisitos de seguridad aplicables a la cuenta.
