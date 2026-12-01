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

## Panel Estratégico de inversiones

### Rutas administrativas

| Método y ruta | Respuesta |
| --- | --- |
| `GET /api/admin/investment/projects` | Ficha de consulta paginada, con `annual_budget` si se envía `fiscal_year`. |
| `GET /api/admin/investment/projects/{project}` | Detalle, con la misma selección de gestión. |
| `GET /api/admin/investment/dashboard` | Indicadores de GADLP, ABC y la cartera combinada. |
| `GET /api/admin/investment/distributions` | Distribuciones por institución, sector, estado, eje GADLP y tipo ABC, más un consolidado general. |
| `GET /api/admin/investment/territories/{territoryType}` | Consolidado paginado, con `regions`, `provinces` o `municipalities`. |

Las rutas requieren autenticación en la API y `investment.projects.view`. Si la solicitud incluye `fiscal_year`, también exige `investment.budgets.view`. Una solicitud sin autenticación recibe `401`, un permiso insuficiente recibe `403`, un recurso inexistente recibe `404` y los parámetros inválidos reciben `422` con `errors` por campo. Las rutas de presupuestos y sus revisiones conservan sus permisos y su contrato.

En listado, indicadores, distribuciones y consolidado se admiten `region_id`, `province_id`, `municipality_id`, `institution_id`, `sector_id`, `strategic_axis_id`, `intervention_type_id`, `project_status_id`, `search` (nombre o código, máximo 150 caracteres), `source_year` y `fiscal_year`. Los años son enteros entre 1900 y 2100. `source_year` filtra la fuente del proyecto y `fiscal_year` selecciona el presupuesto que se mide, incluyendo los proyectos sin registro presupuestario. Con `region_id`, se puede enviar `region_date` (`YYYY-MM-DD`) para consultar la pertenencia histórica.

El listado y el consolidado territorial admiten `page` (desde 1) y `per_page` (1 a 100, por defecto 15). El listado acepta `sort_by` con `id`, `name`, `source_code`, `source_year`, `total_cost_bob`, `created_at` o `updated_at`, y `sort_direction` con `asc` o `desc`. Conserva el orden predeterminado por creación e ID descendentes.

### Ficha de consulta

`provinces` conserva las asociaciones explícitas. `effective_provinces` reúne las provincias explícitas y las de los municipios asociados, sin duplicados. `municipalities` muestra los municipios beneficiarios registrados. El administrador conserva `is_published` y `published_at`. Cuando se omite la gestión, se omite `annual_budget` de la ficha administrativa.

Ejemplos completos del campo `annual_budget` en `GET /api/admin/investment/projects?fiscal_year=2027` y en el detalle para esa gestión.

```json
[
  {"fiscal_year": 2027, "recorded": true, "availability_status": "reported", "amount_bob": "302000.00"},
  {"fiscal_year": 2027, "recorded": true, "availability_status": "reported", "amount_bob": "0.00"},
  {"fiscal_year": 2027, "recorded": true, "availability_status": "not_available", "amount_bob": null},
  {"fiscal_year": 2027, "recorded": false, "availability_status": null, "amount_bob": null}
]
```

### Indicadores y distribuciones

Los valores monetarios son cadenas decimales en bolivianos. Un monto `null` indica ausencia de un valor conocido. `annual_budget` en los indicadores vale `null` si se omite la gestión. Las métricas de nivel superior combinan GADLP y ABC. El objeto `institutions` desglosa ambas carteras. Los indicadores administrativos incluyen borradores. El portal conserva los proyectos publicados de las instituciones disponibles y la forma de sus respuestas.

Respuesta de `GET /api/admin/investment/dashboard?fiscal_year=2027` sobre la carga inicial verificada.

```json
{
  "data": {
    "project_count": 206,
    "has_registered_data": true,
    "total_cost": {"known_amount_bob": "12367536996.50", "reported_positive_count": 202, "reported_zero_count": 4, "unknown_count": 0},
    "annual_budget": {"fiscal_year": 2027, "known_amount_bob": "381321827.00", "recorded_count": 206, "reported_positive_count": 123, "reported_zero_count": 0, "unavailable_count": 83, "missing_record_count": 0},
    "conditions": {"new_count": 75, "continuing_count": 131, "unknown_count": 0},
    "institutions": {
      "gadlp": {
        "project_count": 123,
        "has_registered_data": true,
        "total_cost": {"known_amount_bob": "1956201168.05", "reported_positive_count": 123, "reported_zero_count": 0, "unknown_count": 0},
        "annual_budget": {"fiscal_year": 2027, "known_amount_bob": "381321827.00", "recorded_count": 123, "reported_positive_count": 123, "reported_zero_count": 0, "unavailable_count": 0, "missing_record_count": 0},
        "conditions": {"new_count": 36, "continuing_count": 87, "unknown_count": 0},
        "delayed_count": 34
      },
      "abc": {
        "project_count": 83,
        "has_registered_data": true,
        "total_cost": {"known_amount_bob": "10411335828.45", "reported_positive_count": 79, "reported_zero_count": 4, "unknown_count": 0},
        "annual_budget": {"fiscal_year": 2027, "known_amount_bob": null, "recorded_count": 83, "reported_positive_count": 0, "reported_zero_count": 0, "unavailable_count": 83, "missing_record_count": 0},
        "conditions": {"new_count": 39, "continuing_count": 44, "unknown_count": 0},
        "in_execution_count": 28,
        "financing_or_pipeline_count": 31
      }
    }
  },
  "meta": {
    "coverage": "available_administrative_records",
    "description": "Cartera registrada de GADLP y ABC, publicada y sin publicar. La ausencia de registros no certifica ausencia de proyectos en la realidad.",
    "currency": "BOB",
    "source_year": null,
    "fiscal_year": 2027,
    "region_date": null,
    "budget_year_selection": "La gestión selecciona el presupuesto medido; conserva los proyectos sin registro presupuestario.",
    "territorial_totals_are_additive": false,
    "territorial_amounts": "Cada territorio muestra el importe completo de sus proyectos identificados. Las filas pueden superponerse y no deben sumarse para reconstruir el total general."
  }
}
```

Distribuciones devuelve `data.institutions`, `data.sectors`, `data.project_statuses`, `data.strategic_axes` y `data.intervention_types` como listas de categorías. `data.totals` tiene el mismo esquema que `data` de indicadores. `meta` mantiene el esquema de los indicadores. Cada categoría tiene `id`, `name`, `code` y `traffic_light`, con `null` cuando el dato no aplica. La categoría con ID `null` conserva la cartera sin clasificación. Para estados, `category.code` identifica el estado y `category.traffic_light` proviene del catálogo vigente. `metrics` tiene el esquema de los indicadores y proporciona los conteos e importes combinados y por institución en cada fila.

En los ejes GADLP, `participation_percentage` divide el presupuesto conocido del eje entre el presupuesto conocido total GADLP. En los tipos ABC, divide el costo conocido del tipo entre el costo conocido de la cartera ABC. Se aplica el mismo conjunto de filtros al numerador y al denominador. El resultado es una cadena con dos decimales, por ejemplo `"37.50"`, `"0.00"` cuando el numerador conocido es cero o `null` si falta un importe conocido o el denominador es cero.

### Consolidado territorial

Cada fila de `data` contiene `territory: {id, name}`, `metrics` con el mismo esquema que indicadores y `dialogue_priority`. La respuesta paginada incluye `links`, `meta` y `unassigned`, con las métricas de proyectos sin relación válida en ese nivel. `meta` añade `territorial_scope`. Se incluyen territorios del catálogo sin registros en el ámbito, con `has_registered_data: false`, montos `null` y `dialogue_priority: null`.

`territorial_scope=department` es el valor predeterminado y omite los tres filtros de ID territorial. Los demás filtros se aplican. Puede usarse `region_date` sin `region_id` para consultar todo el consolidado regional histórico. Con `territorial_scope=filtered`, se usa la cartera de proyectos que satisface los filtros geográficos y cada proyecto se contabiliza en sus territorios válidos. El alcance y la elegibilidad de la cartera no cambian los límites del catálogo mostrado.

La prioridad aplica este orden cuando hay registros.

1. Tres o más proyectos GADLP paralizados o retrasados dan `Destrabar obras`.
2. Hasta dos proyectos GADLP y ABC combinados dan `Ampliar cobertura`.
3. Un proyecto GADLP paralizado o retrasado, o más, da `Seguimiento`.
4. Los demás casos dan `Normal`.

Cada proyecto cuenta una sola vez por territorio y una sola vez en el indicador general. Si cubre varias provincias, puede aparecer en cada provincia que beneficia con el importe completo. La presencia de una provincia no permite inferir municipios beneficiarios. Usa `dashboard` para el total general, porque las filas territoriales pueden superponerse.

### Conectar admin-sedalp

1. Envía los filtros de la ficha a `projects`, `dashboard` y `distributions`. Envía `fiscal_year` solo si el usuario tiene `investment.budgets.view`.
2. Carga el mapa y su tabla con `territories/{territoryType}?territorial_scope=department&fiscal_year=2027` para conservar la vista departamental al elegir una provincia en la ficha. Agrega `territorial_scope=filtered` cuando el usuario quiera limitar la cartera del mapa mediante la selección geográfica.
3. Usa los IDs de catálogo para cruzar las geometrías y `dialogue_priority` para la prioridad. Muestra por separado el importe informado, el cero, el no disponible y el que carece de registro. Conserva en Laravel los porcentajes, los totales y la prioridad.
4. Usa las rutas públicas existentes para previsualizar la cartera publicada.

### Referencia del Excel

La pestaña `Panel_Estrategico` con el selector en `TODAS` guarda 127 proyectos GADLP y 85 ABC. El conjunto inicial de PostgreSQL excluye cuatro proyectos GADLP y dos ABC pendientes de validación. Por eso registra 123 GADLP y 83 ABC. El presupuesto GADLP 2027 pasa de Bs 404.373.595,00 en el Excel a Bs 381.321.827,00 en la carga inicial. El costo combinado pasa de Bs 13.050.439.181,46 a Bs 12.367.536.996,50. La API expresa los importes en bolivianos con precisión decimal. Para una selección provincial, se utiliza la cobertura explícita o por municipios que registra SIMRED, incluida la cobertura multiprovincial. El Excel usa una sola etiqueta provincial y reserva las filas multiprovinciales o departamentales para `TODAS`.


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
