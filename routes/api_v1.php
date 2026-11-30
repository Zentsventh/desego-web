<?php

/*
 * Rutas de la API REST versionada (/api/v1). Cada módulo define las suyas en routes/api_v1/{modulo}.php;
 * todos los archivos se cargan automáticamente.
 */

foreach (glob(__DIR__.'/api_v1/*.php') ?: [] as $archivo) {
    require $archivo;
}
