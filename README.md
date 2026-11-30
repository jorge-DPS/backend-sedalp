<p align="center"><a href="https://laravel.com" target="_blank"><img src="https://raw.githubusercontent.com/laravel/art/master/logo-lockup/5%20SVG/2%20CMYK/1%20Full%20Color/laravel-logolockup-cmyk-red.svg" width="400" alt="Laravel Logo"></a></p>

<p align="center">
<a href="https://github.com/laravel/framework/actions"><img src="https://github.com/laravel/framework/workflows/tests/badge.svg" alt="Build Status"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/dt/laravel/framework" alt="Total Downloads"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/v/laravel/framework" alt="Latest Stable Version"></a>
<a href="https://packagist.org/packages/laravel/framework"><img src="https://img.shields.io/packagist/l/laravel/framework" alt="License"></a>
</p>

## Cartografía SIMRED

### Servidor y verificación

El módulo usa PHP 8.5 con ZipArchive y PDO PostgreSQL, Laravel 13, PostgreSQL con PostGIS y GDAL con los drivers ESRI Shapefile y GeoJSON. Configura **MAPS_OGR2OGR_BINARY** si el ejecutable está fuera del PATH. Usa **MAPS_GDAL_DATA** y **MAPS_PROJ_DATA** cuando se necesite indicar los directorios de datos, incluido **proj.db**. El conversor trabaja sin acceso a la red de PROJ. Las geometrías se reproyectan a EPSG:4326. La integración de referencia usa GDAL 3.9.2.

Acepta ZIP real de una sola capa con **.shp**, **.shx**, **.dbf** y **.prj**, o GeoJSON EPSG:4326. El límite de carga es 10 MiB y el ZIP puede expandirse hasta 40 MiB. La conversión dispone de 60 segundos y hasta 20 MiB de GeoJSON. Para delimitaciones admite 500 entidades, 40.000 posiciones por entidad y 300.000 por conjunto. Las capas temáticas mantienen su límite de 200.000 posiciones. Configura también los límites de PHP y del servidor HTTP para que permitan el archivo y los demás campos del formulario.

~~~powershell
php artisan test --compact --display-skipped
php artisan route:list --path=territorial-boundaries --no-interaction
php artisan route:list --path=map-layers --no-interaction
php artisan route:list --path=boundaries --no-interaction
~~~

La suite requiere **sedalp_testing** con PostGIS. Para repetir la integración con archivos reales, define **SIMRED_BOUNDARY_ARCHIVE_DIR** con los ZIP de regiones, provincias y el ZIP municipal corregido. **SIMRED_BOUNDARY_MUNICIPAL_ORIGINAL** permite comprobar también el rechazo del RAR5 mal etiquetado cuando está disponible. **SIMRED_BOUNDARY_SPATIAL_REPORT=1** emite un extracto de la verificación. La prueba espera 7, 20 y 87 entidades, 111.831, 133.092 y 215.828 posiciones, respectivamente, y origen EPSG:32719.

### Excepción cartográfica de Cajuata

El catálogo institucional conserva a Cajuata en Inquisivi y Región Valles Interandinos Sur. Copacabana está en Manco Kapac y Región Altiplano Norte. La opción **SIMRED_CAJUATA_PROVISIONAL_YUNGAS** tiene valor **false** por defecto. Solo surte efecto cuando **APP_ENV** es **local**, **development**, **demo**, **staging** o **testing**. PHPUnit la activa explícitamente para sus pruebas. Fuera de esos entornos, el seeder aplica el catálogo institucional.

Para activar la excepción en una base de desarrollo o demostración autorizada, indica **SIMRED_CAJUATA_PROVISIONAL_YUNGAS=true**, confirma el destino de la conexión y ejecuta el seeder explícitamente. El arranque de Laravel no escribe estos registros.

~~~powershell
php artisan config:clear --no-interaction
php artisan db:seed --class='Database\Seeders\Territory\TerritoryCatalogSeeder' --no-interaction
~~~

Para retirar la excepción, establece el valor en **false** y repite los mismos comandos. El seeder usa la fila existente y devuelve a Cajuata a Valles Interandinos Sur cuando carece de historial. Si existe un período abierto o cerrado, avisa y conserva la región actual junto con su historial. Ese caso requiere revisión institucional. Los IDs, la provincia y los vínculos con inversiones, POA y autoridades se conservan en ambos sentidos.

Verifica los conteos con una consulta de lectura sobre la misma conexión.

~~~sql
SELECT r.name, count(m.id) AS municipios
FROM regions r
LEFT JOIN municipalities m ON m.region_id = r.id AND m.deleted_at IS NULL
WHERE r.deleted_at IS NULL
GROUP BY r.id, r.name
ORDER BY r.name;

SELECT (SELECT count(*) FROM regions WHERE deleted_at IS NULL) AS regiones,
       (SELECT count(*) FROM provinces WHERE deleted_at IS NULL) AS provincias,
       (SELECT count(*) FROM municipalities WHERE deleted_at IS NULL) AS municipios;
~~~

| Región | Institucional | Excepción aplicada |
|---|---:|---:|
| Metropolitana | 8 | 8 |
| Valles Interandinos Sur | 11 | 10 |
| Valles Interandinos Norte | 11 | 11 |
| Yungas | 7 | 8 |
| Altiplano Sur | 22 | 22 |
| Altiplano Norte | 19 | 19 |
| Amazónica | 9 | 9 |

En ambos casos el catálogo reúne 7 regiones, 20 provincias y 87 municipios.

### API administrativa

Las rutas administrativas utilizan autenticación y cuenta activa.

| Método y ruta | Campos o comportamiento | Permiso |
|---|---|---|
| POST /api/admin/territorial-boundaries/preview | Archivo y parámetros multipart. Devuelve **data** con el informe y el token si procede | **maps.create** o **maps.update** según exista la capa y permiso de actualización del nivel |
| POST /api/admin/territorial-boundaries/import | Multipart con **file** y **token**. HTTP 201 con capa y versión actual | Igual que vista previa |
| GET /api/admin/territorial-boundaries/{level}/{territory} | Feature GeoJSON actual. **territory** es el ID de catálogo | **maps.view** y permiso de consulta del nivel |
| GET /api/admin/map-layers | Listado. Filtros **search**, **region_id**, **per_page** | **maps.view** |
| GET /api/admin/map-layers/{id} | Capa, versión actual y versión publicada | **maps.view** |
| GET /api/admin/map-layers/{id}/geojson | FeatureCollection de la versión actual con **version_id** | **maps.view** |
| GET /api/admin/map-layers/{id}/versions | Versiones paginadas desde la más reciente | **maps.view** |
| PUT /api/admin/map-layers/{id}/publication | **expected_version_id**, **expected_published_version_id** presente y anulable, y **category**. Usa **boundaries** para delimitaciones | **maps.view** y **maps.publish** |
| DELETE /api/admin/map-layers/{id}/publication | Las dos versiones esperadas | **maps.view** y **maps.publish** |
| PATCH /api/admin/regions/{id}, /api/admin/provinces/{id} o /api/admin/municipalities/{id} | JSON con **color** HEX de seis dígitos | **regions.update**, **provinces.update** o **municipalities.update** |

Para la vista previa son obligatorios **file**, **level** y **mode**. Los niveles son **region**, **province** y **municipality**. **complete** requiere todos los territorios del nivel sin borrado lógico. **individual** requiere **territory_id** y una entidad del archivo. Son opcionales **name_attribute**, **code_attribute** y **matches[posición]**, con posiciones desde 1 e IDs del catálogo. La API devuelve **attributes**, **summary**, **territories**, **issues**, **expected_version_id**, **can_confirm** y **token**.

~~~powershell
curl.exe -X POST "$ApiBase/api/admin/territorial-boundaries/preview" -H "Authorization: Bearer $BearerToken" -H "Accept: application/json" -F "file=@limites.zip" -F "level=municipality" -F "mode=complete" -F "name_attribute=MUN_TIOC" -F "code_attribute=C_UT"
curl.exe -X POST "$ApiBase/api/admin/territorial-boundaries/import" -H "Authorization: Bearer $BearerToken" -H "Accept: application/json" -F "file=@limites.zip" -F "token=$PreviewToken"
~~~

Repite la vista previa con **matches[12]=34**, por ejemplo, para resolver un nombre desconocido o elegir entre candidatos ambiguos. El backend revisa también los campos de código reconocidos aunque se seleccione otro atributo o se deje **code_attribute** nulo. Una contradicción conserva el estado **conflict** y se incluye en **issues.conflicts**. Un código de un territorio archivado bloquea la confirmación con **archived_code**. Un código de origen aún ausente del catálogo se informa como **unknown_code** en **territories[].warnings**. Puede usarse una identidad compatible si el territorio aún carece de código registrado. Los códigos se tratan como texto y no se escriben automáticamente en el catálogo.

**issues** contiene **attributes**, **unmatched**, **ambiguous**, **conflicts**, **source_codes**, **duplicates**, **missing**, **invalid_matches**, **invalid_geometries** y **territorial_discrepancies**. Las discrepancias de pertenencia son advertencias. Una vista previa procesable con problemas bloqueantes devuelve HTTP 200, **can_confirm=false** y **token=null**. El token dura 20 minutos y vincula el usuario, el archivo, el informe y la versión revisados. En la confirmación se revalidan los datos. HTTP 422 indica entrada o token inválidos. HTTP 409 indica un cambio incompatible de versión o catálogo. HTTP 401 y 403 se reservan para autenticación y permisos. HTTP 404 indica un recurso inexistente o que no está disponible. HTTP 429 indica exceso de solicitudes y HTTP 503 indica que el conversor o el almacenamiento no están disponibles.

Las filas desconocidas, ambiguas y en conflicto llevan **position** y **candidate_ids**. Los códigos inválidos o duplicados indican **code**, **positions** y **reason**. Los territorios duplicados indican **territory_id** y **positions**. Las asociaciones manuales inválidas indican **position**, **territory_id** y, cuando procede, **reason**. Las geometrías inválidas incluyen **position** y **message**.

Este extracto corresponde a la vista previa del ZIP municipal corregido en la integración aislada.

~~~json
{"summary":{"feature_count":87,"position_count":215828,"source_srid":32719,"srid":4326,"automatic_count":87,"manual_count":0},"issues":{"territorial_discrepancies":[]},"can_confirm":true}
~~~

Para una capa territorial gestionada, **properties** de cada Feature contiene el ID estable del catálogo, nombre, código y color. En municipios añade relaciones de provincia y región. **source_properties** contiene todos los atributos originales, incluso los que coinciden con un campo de catálogo. Los atributos originales sin colisión siguen en propiedades de primer nivel. Una capa temática conserva su estructura anterior. **Feature.id** identifica la geometría versionada. Usa **properties.region_id**, **province_id** o **municipality_id** en selecciones y filtros.

Estas propiedades se verificaron en la misma integración. Los IDs corresponden al catálogo sembrado en ese esquema.

~~~json
{
  "municipality_id": 75,
  "name": "Ayo Ayo",
  "color": "#B3669A",
  "official_code": null,
  "province_id": 36,
  "province_name": "AROMA",
  "region_id": 25,
  "region_name": "REGIÓN ALTIPLANO SUR",
  "source_properties": {"C_UT": "021303", "MUN_TIOC": "Ayo Ayo"}
}
~~~

### Publicación, compatibilidad y seguridad

**GET /api/public/region-boundaries**, **GET /api/public/province-boundaries** y **GET /api/public/municipality-boundaries** sirven exclusivamente geometrías publicadas en formato **FeatureCollection**. La proyección pública omite atributos originales y rutas de archivo. En capas gestionadas excluye territorios desactivados y archivados. Una capa publicada puede devolver una colección vacía si todos sus territorios dejan de estar disponibles. La inspección administrativa de la versión conserva sus entidades para diagnóstico. Un territorio archivado bloquea la republicación de esa versión. Los límites regionales heredados conservan su filtro por borrado lógico.

La confirmación crea un borrador. Una carga individual conserva los demás territorios de la versión actual. Publicar selecciona la versión revisada y retira, en la misma transacción, las capas regionales heredadas superpuestas. El comando **territory:import-region-boundary** y las cargas regionales antiguas son flujos de compatibilidad para una sola región identificable, que puede tener varias partes. Las cargas completas y las actualizaciones de una región ya gestionada usan el flujo territorial.

El color manual se conserva al reemplazar geometrías. Si el catálogo carece de color, aplica la paleta determinista por nivel e ID. Territorios vecinos pueden compartir color. Un esquema de adyacencias requeriría definir cómo tratar bordes que apenas se tocan o no comparten vértices, y cuándo persistir los colores iniciales. Esa mejora queda fuera del cierre.

El flujo cruza tres límites de confianza. La carga autenticada entrega datos no confiables al conversor GDAL. La confirmación convierte un informe revisado en filas y archivos privados. La publicación selecciona el conjunto disponible al público. El backend valida formato, tamaño, extracción y geometrías, restringe el driver GDAL y limpia los temporales. Las claves foráneas y la unicidad por versión protegen la identidad de cada geometría. La confirmación y publicación coordinan escrituras con transacciones y bloqueos. Las credenciales de despliegue, la protección del almacenamiento privado y el origen oficial de los archivos corresponden al entorno operador.

~~~mermaid
flowchart LR
    A["Administrador"] --> B["API autenticada"]
    B --> C["Conversión GDAL"]
    B --> D["PostGIS y almacenamiento privado"]
    D --> E["GeoJSON publicado"]
    E --> F["Portal"]
~~~

| Impacto revisado | Tratamiento |
|---|---|
| Alto. Identidad territorial contradictoria | El matcher conserva el conflicto ante selección manual, atributos alternativos y columnas heterogéneas. Preview y confirmación usan la misma regla |
| Alto. Asociación regional incorrecta en el flujo heredado | Cada parte debe identificar inequívocamente la misma región antes de la unión. El flujo gestionado tiene precedencia |
| Medio. Exposición o sobreescritura de atributos al integrar el GeoJSON | La proyección administrativa mantiene los atributos originales en **source_properties**. La proyección pública excluye ese objeto |
| Medio. Versión obsoleta o doble envío | El token vincula el usuario y el archivo, se compara la versión de base y se revalida con locks dentro de la transacción |

Para integrar **admin-sedalp**, conserva el archivo mientras muestras el informe, habilita confirmación con **can_confirm**, y publica con ambos IDs de versión obtenidos de la capa. En **public-sedalp**, usa solo la colección publicada e identifica cada polígono con el ID de catálogo para cruzarlo con los filtros de inversiones.
## About Laravel

Laravel is a web application framework with expressive, elegant syntax. We believe development must be an enjoyable and creative experience to be truly fulfilling. Laravel takes the pain out of development by easing common tasks used in many web projects, such as:

- [Simple, fast routing engine](https://laravel.com/docs/routing).
- [Powerful dependency injection container](https://laravel.com/docs/container).
- Multiple back-ends for [session](https://laravel.com/docs/session) and [cache](https://laravel.com/docs/cache) storage.
- Expressive, intuitive [database ORM](https://laravel.com/docs/eloquent).
- Database agnostic [schema migrations](https://laravel.com/docs/migrations).
- [Robust background job processing](https://laravel.com/docs/queues).
- [Real-time event broadcasting](https://laravel.com/docs/broadcasting).

Laravel is accessible, powerful, and provides tools required for large, robust applications.

## Learning Laravel

Laravel has the most extensive and thorough [documentation](https://laravel.com/docs) and video tutorial library of all modern web application frameworks, making it a breeze to get started with the framework.

In addition, [Laracasts](https://laracasts.com) contains thousands of video tutorials on a range of topics including Laravel, modern PHP, unit testing, and JavaScript. Boost your skills by digging into our comprehensive video library.

You can also watch bite-sized lessons with real-world projects on [Laravel Learn](https://laravel.com/learn), where you will be guided through building a Laravel application from scratch while learning PHP fundamentals.

## Agentic Development

Laravel's predictable structure and conventions make it ideal for AI coding agents like Claude Code, Cursor, and GitHub Copilot. Install [Laravel Boost](https://laravel.com/docs/ai) to supercharge your AI workflow:

```bash
composer require laravel/boost --dev

php artisan boost:install
```

Boost provides your agent 15+ tools and skills that help agents build Laravel applications while following best practices.

## Contributing

Thank you for considering contributing to the Laravel framework! The contribution guide can be found in the [Laravel documentation](https://laravel.com/docs/contributions).

## Code of Conduct

In order to ensure that the Laravel community is welcoming to all, please review and abide by the [Code of Conduct](https://laravel.com/docs/contributions#code-of-conduct).

## Security Vulnerabilities

If you discover a security vulnerability within Laravel, please send an e-mail to Taylor Otwell via [taylor@laravel.com](mailto:taylor@laravel.com). All security vulnerabilities will be promptly addressed.

## License

The Laravel framework is open-sourced software licensed under the [MIT license](https://opensource.org/licenses/MIT).
