# Paso 8/8 — Auditoría y validación integral multitenancy

Fecha: 2026-12-13 · Producto: LegalCloud AI (`Legalcc2`)

## Veredicto

El aislamiento Shared Schema por `organization_id` queda **validado en suite** (129 tests OK, 2 skipped por infraestructura opcional). Los hallazgos pendientes del Paso 7 quedaron **corregidos**. PostgreSQL/pgvector y MySQL real no se ejecutaron en este entorno (sin `pdo_pgsql`; usuario MySQL sin privilegio `CREATE DATABASE` para IT). RLS **no** se implementó (justificación abajo).

## Resultados de pruebas

| Suite | Resultado |
| --- | --- |
| `php artisan test` (SQLite in-memory) | **131** tests · **129** passed · **682** assertions · **2** skipped |
| `MysqlTenantIntegrationTest` | Skipped — requiere `LEGALCLOUD_MYSQL_INTEGRATION=1` y usuario con `CREATE DATABASE` |
| `PgvectorTenantIntegrationTest` | Skipped — falta extensión PHP `pdo_pgsql` y/o `VECTOR_DB_ENABLED=false` |

Cobertura de aislamiento ejercitada (Feature):

- API listings, show/update cruzados, expedientes, documentos, versiones, conversaciones, mensajes, notificaciones, auditoría, dashboard
- Búsqueda keyword / RAG (mocks) sin fuga de texto de otro tenant
- SavedSearch usable + aislamiento por org/usuario
- `storeInCase` sobre expediente ajeno → **404** (ya no 500)
- Global scopes fail-closed + SoftBelongsToTenant en `User`
- Jobs OCR/embeddings con `TenantContext::runAs`
- Org suspendida → token existente responde `403 organization_unavailable`
- Headers `X-Organization-Id` / `X-Tenant-Id` ignorados
- Admin de organización (usuarios, roles, desactivación)

## Arquitectura multitenant (estado final)

```
Bearer token → auth:api → BindTenantContext
                              ├─ strip X-Organization-Id / X-Tenant-Id
                              ├─ Organization.status === active
                              ├─ TenantContext.bootFromUser(user)
                              └─ terminate → TenantContext.clear()

Eloquent:
  BelongsToTenant          → fail-closed (0 rows sin contexto)
  SoftBelongsToTenant      → User: filtra solo si hay contexto (login/token OK)
  EnforcesParentOrganization → hijos alinean organization_id con padre

Workers:
  ProcessDocumentOcr / IndexDocumentEmbeddings
    → queryWithoutTenant bootstrap → runAs(organization_id) → scoped work

Vectores:
  PostgreSQL document_vectors.organization_id
    verificado con TenantContext.assertOrganization / organizationId()
  MySQL sigue siendo fuente de verdad documental
```

Storage: rutas `organizations/{organization_id}/documents/...` en disco privado; OCR usa temporales `0600` borrados al finalizar.

## Cambios realizados en Paso 8

1. **SavedSearch::query()** — eliminado `Attribute::query()`; cifrado vía `VersionedEncryptedString` cast (`app/Casts/VersionedEncryptedString.php`).
2. **storeInCase 500** — resolución previa con `RecordScope` + `UploadDocumentRequest::validateResolved()`.
3. **User sin scope** — `SoftBelongsToTenant` + `BelongsToOrganizationWhenResolvedScope`; auth usa `queryWithoutTenant` / `PersonalAccessToken::user()` sin scope.
4. **Vectores históricos** — comando `php artisan legalcloud:repair-vector-tenancy [--dry-run]` alinea `document_vectors.organization_id` con el documento MySQL y elimina huérfanos.
5. **Índice** — migración `users_organization_id_public_id_index`.
6. **Tests** — actualizados `TenantIsolationTest` / `TenantGlobalScopeTest`; IT opcionales MySQL y pgvector.

## Auditoría jobs / workers / TenantContext

| Área | Estado |
| --- | --- |
| `ProcessDocumentOcr` | `runAs(job.organization_id)`; carga job unscoped; notificaciones con org del job |
| `IndexDocumentEmbeddings` | Resuelve org desde job/versión unscoped; indexa bajo `runAs` |
| `TenantContext` | Scoped binding + `clear()` en `terminate` y `reject`; `runAs` restaura previo |
| Storage OCR | Path tenant-prefixed; temp file local no compartido entre requests |
| Embedding search | `assertOrganization` — el `organizationId` del caller no puede sustituir el contexto |

Sin fugas detectadas entre requests en el modelo actual (un proceso HTTP + clear en terminate). Riesgo residual en Octane si `terminate` no corre: mitigado parcialmente porque auth carga `User` sin soft-scope.

## Migraciones e integridad

- Hijos (`document_versions`, `document_chunks`, `case_participants`, `assistant_messages`, `citations`): `organization_id` NOT NULL + FK + índices compuestos (Paso 5).
- Consistencia padre/hijo: **aplicación** (`EnforcesParentOrganization`), no triggers DB.
- No hay FK cruzada MySQL↔PostgreSQL (conexiones distintas); repair command cubre drift de vectores.

## Sesiones, tokens y admin

- Org `suspended` / inexistente: middleware responde **403** `organization_unavailable` y limpia contexto.
- Login rechaza usuarios de org inactiva (`AuthController`).
- Tokens no se revocan en masa al suspender (riesgo documentado); cada request revalida estado de org.
- Permisos siguen en `RoleCatalog` + overrides por organización; no hay multi-membership.

## RLS — no implementado (justificado)

PostgreSQL RLS aportaría defensa en profundidad en el store vectorial, pero:

1. El producto usa **dos motores** (MySQL + pgvector); RLS no unifica el modelo.
2. Workers/pool de conexiones requieren `SET app.organization_id` fiable por job; hoy `TenantContext::runAs` + filtros SQL ya fall-closed.
3. Coste operativo (migraciones de políticas, tests duales) sin cerrar el hueco MySQL.

**Recomendación:** reevaluar RLS solo en el connection `vector` si el threat model exige defense-in-depth a nivel DB tras habilitar pgvector en producción.

## Riesgos residuales (no resueltos aquí)

1. **Tokens tras suspensión** — siguen existiendo hasta TTL/logout; cada request falla, pero no hay purge automático.
2. **Soft scope User** — sin contexto, `User::query()` es global (necesario para login). Código CLI/malicioso sin disciplina puede listar usuarios cross-tenant; usar `queryWithoutTenant` solo de forma consciente.
3. **Drift padre/hijo** — sin constraint DB que compare `child.organization_id` con `parent.organization_id` (MySQL no soporta fácilmente checks cross-table en todas las versiones); la app lo impone en `saving`.
4. **pgvector deshabilitado localmente** — RAG vectorial no ejercitado end-to-end en este host.
5. **Octane / workers persistentes** — depender de `terminate` + `runAs` finally; monitorizar si se adopta Octane.
6. **Privilegios IT MySQL** — el usuario de aplicación suele no poder crear schemas desechables; CI debe usar un rol de test dedicado.

## Recomendaciones de despliegue

1. `php artisan migrate --force`
2. Si `VECTOR_DB_ENABLED=true`: instalar `pdo_pgsql`, `php artisan legalcloud:vector-migrate`, luego `php artisan legalcloud:repair-vector-tenancy --dry-run` y sin flag.
3. Queue workers dedicados a `document-processing`; un solo job a la vez por worker es suficiente con `runAs`.
4. No confiar en headers de tenant en proxies/WAF (ya se eliminan en app).
5. Tras suspender una organización, opcionalmente revocar tokens (`personal_access_tokens` por `user_id` de la org) — script operativo, no feature nueva.
6. CI: suite SQLite siempre; job opcional MySQL con `LEGALCLOUD_MYSQL_INTEGRATION=1`; job opcional pgvector con extensión y DB provisionada.
7. Monitorear logs `organization_unavailable` y fallos `tenant_unavailable` / `ParentOrganizationMismatch`.

## Cómo re-ejecutar

```powershell
php artisan test
$env:LEGALCLOUD_MYSQL_INTEGRATION='1'; php artisan test --filter=MysqlTenantIntegrationTest
# Con VECTOR_DB_ENABLED=true y pdo_pgsql:
php artisan test --filter=PgvectorTenantIntegrationTest
php artisan legalcloud:repair-vector-tenancy --dry-run
```
