# Arquitectura de LegalCloud AI

## Límites principales

- `app/Http/Controllers/Api/V1`: orquestación HTTP.
- `app/Http/Requests/Api/V1`: validación y autorización de entrada.
- `app/Http/Resources/Api/V1`: representación pública estable en camelCase.
- `app/Domain/Identity`, `app/Domain/Audit` y `app/Domain/AI`: servicios y contratos desacoplados.
- `app/Models`, `database/migrations` y `app/Jobs`: persistencia transaccional MySQL y procesamiento en segundo plano.
- `config/database.php` connection `vector` y `app/Domain/AI/VectorIndexService`: índice semántico PostgreSQL/pgvector separado.
- `docs/openapi.yaml`: contrato API-first versionado.

## Aislamiento y almacenamiento

Cada usuario pertenece a una organización (sin multi-membership). El tenant se resuelve desde el usuario autenticado vía `TenantContext` / `BindTenantContext`, nunca desde un ID elegido por el cliente. Eloquent usa `BelongsToTenant` (fail-closed) y `SoftBelongsToTenant` en `User`. Tablas hijas denormalizan `organization_id` con `EnforcesParentOrganization`. Los originales viven en el disco privado bajo `organizations/{organization_id}/...`. Detalle de la auditoría final: [multitenancy-paso8.md](multitenancy-paso8.md).

## Flujo documental e IA

La carga crea una versión inmutable con checksum y extrae el texto de PDF y DOCX. MySQL conserva texto y permisos; los embeddings siguen en PostgreSQL/pgvector cuando el proveedor está activo. Sin clave de OpenAI, el asistente responde citando los fragmentos recuperados. El detalle del esquema RAG está en [rag.md](rag.md).

## Servicios

El primer servicio separado es **Identidad e inquilinos** (`services/iam`). Tiene su propia base y es la fuente de verdad de organizaciones, usuarios, roles, planes y tokens. El navegador sigue hablando solo con la aplicación Laravel. Esa aplicación reenvía el alta pública, el inicio y el cierre de sesión cuando `IAM_BASE_URL` está definido, y copia el inquilino en su base para que expedientes y documentos conserven la clave foránea.

`GET /v1/sesion` es la puerta para los servicios que vengan después: devuelve el usuario, su organización y los permisos ya recortados por el plan. El inquilino sale del token. Un cliente no puede elegir `plan`, `organization_id` ni unirse a un espacio existente. La alta pública crea siempre un espacio Free. El alta con plan Pro o Enterprise queda en `POST /v1/interno/inquilinos`, protegida con `X-Legalcloud-Service-Token`.

Con `IAM_BASE_URL` vacío, la aplicación sigue autenticando en su propia base. Expedientes, documentos, búsqueda y el panel de superadmin todavía no son servicios.

## Deploy

`services/iam` se arranca con el servidor embebido de PHP o con su `docker-compose.yml`. `deploy/docker`, `deploy/terraform` y `deploy/kubernetes` siguen reservados para el despliegue de toda la plataforma. Las instrucciones locales están en el README de la raíz.