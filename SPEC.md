# WarrantyLoop — Especificación para construir el MVP

> **Para el agente que construye la app.** Este documento es la fuente de verdad. Leelo completo antes de empezar.
> Contexto de producto (opcional): `../fichas/05-warrantyloop-garantias-inteligentes.md` y `../fichas/00-plataforma-base-propia.md`.

---

## 0. Reglas que no se negocian

1. **Todo se desarrolla nativamente con el stack de este documento.** No hay integraciones con plataformas externas de fidelización, sellout, mensajería ni gestión de casos.
2. **Las fechas de garantía se calculan de forma determinista:** inicio = fecha de compra; fin = inicio + meses de garantía del modelo + extensiones. Nada se calcula "a mano" ni con IA.
3. **Un número de serie tiene una sola garantía vigente por marca.** Los intentos de registrar un serie ya registrado se rechazan o van a revisión, nunca se duplican.
4. **Datos personales de compradores:** consentimiento explícito al registrarse (separado del consentimiento de marketing), posibilidad de ver, descargar y eliminar sus datos, exportaciones de marketing **solo** con consentimiento de marketing, y nada de datos personales en logs ni en URLs.
5. **Sin IA en el MVP.** El OCR de tickets queda fuera de alcance.
6. **La app del comprador es una web mobile-first instalable (PWA)**, sin app nativa.
7. **Los tests no acceden a internet.**
8. **Trabajá en el entorno local** (XAMPP en Windows) y en la carpeta de la sección 2. No toques nada fuera de ella, salvo crear la base nueva.
9. **Construí la app completa siguiendo las etapas de la sección 12** sin pedir confirmación entre etapas, con un commit de git por etapa. La etapa 9 (fidelización) es opcional: hacela al final si todo lo anterior está en verde. Pará y preguntá solo si estás bloqueado.
10. No hardcodees plazos de garantía, anticipaciones de avisos, ventanas de registro, reglas antifraude ni textos legales: van en configuración, `.env` o la base.

## 1. Qué es la app

Una plataforma para **fabricantes o marcas** (en la demo: herramientas eléctricas) que quieren **conocer a sus compradores finales**, que hoy compran a través de comercios y no dejan rastro.

**Para el comprador:**
1. Escanea el QR de la caja (o entra a la web de la marca).
2. Se identifica con su mail (código de un solo uso, sin contraseña).
3. Registra el producto: número de serie, fecha de compra, comercio y foto del ticket.
4. Ve "Mis garantías", con la fecha de vencimiento de cada una.
5. Recibe un aviso antes de que venza.
6. Si algo falla, inicia un **reclamo** con fotos y sigue su estado.
7. Si hay un **recall** de su producto, se entera por mail y en su bandeja.

**Para la marca:**
- Base de compradores reales por modelo, número de serie y provincia.
- Validación de registros con control antifraude y cola de revisión.
- Gestión de reclamos asignados a **service técnicos**.
- **Recalls dirigidos** a los compradores afectados, con seguimiento.
- Dashboard de postventa.

**Etapa opcional:** puntos por registrar y canje de puntos por **extensión de garantía**.

## 2. Entorno y estructura

| Ítem | Valor |
|---|---|
| Sistema | Windows + XAMPP (Apache + MySQL/MariaDB). El usuario enciende XAMPP si hace falta. |
| Carpeta raíz | `C:\xampp\htdocs\warrantyloop\` (si XAMPP está en otra ruta, usá su `htdocs`) |
| Backend | `warrantyloop\backend\` (Laravel) |
| Frontend | `warrantyloop\frontend\` (Angular: app del comprador + panel de la marca) |
| Base de datos | **Nueva**: `warrantyloop`, `utf8mb4` / `utf8mb4_unicode_ci`. Usuario por defecto de XAMPP (`root`, sin contraseña) salvo indicación. Sin tocar otras bases. |
| Base de tests | SQLite en memoria si `pdo_sqlite` está habilitado; si no, `warrantyloop_test`. |
| Archivos | Disco privado `storage/app/private/{brand_id}/...` (tickets, fotos de reclamos); logos e imágenes de modelos en disco público |
| Git | Repositorio en la raíz con `.gitignore` adecuado. |

**Cómo se ejecuta en local:**
- API: `php artisan serve` → `http://localhost:8000` (o Apache desde `backend/public`; elegí la opción más simple y documentala).
- Frontend: `ng serve` → `http://localhost:4200`, con proxy `/api`.
- Cola: driver `database`; `php artisan queue:work`.
- Scheduler: `php artisan schedule:work`.
- Mail: `MAIL_MAILER=log` en local.

### Versiones
- **Laravel:** la última estable. **Verificá `php -v` antes de instalar**: si el PHP de XAMPP no alcanza, usá la última versión de Laravel compatible y anotalo (o avisá si conviene actualizar PHP).
- **Angular:** la última estable compatible con el Node instalado, con `@angular/pwa` (service worker y manifest).
- Verificá Composer, npm y las extensiones `fileinfo`, `gd` o `imagick` (para redimensionar fotos).

## 3. Stack y decisiones técnicas

| Tema | Decisión |
|---|---|
| API | Laravel, REST JSON bajo `/api/v1` |
| Autenticación del personal | Sanctum con tokens Bearer, guard `staff` |
| Autenticación del comprador | **Código de un solo uso por mail** (6 dígitos, vence en 10 minutos, máximo 5 intentos, límite de envíos por mail e IP). Al validarlo se emite un token Sanctum con guard `buyer`. Sin contraseñas. |
| Desarrollo | Con `APP_ENV=local` y `OTP_DEV_ECHO=true`, la respuesta de "enviar código" incluye el código, para probar sin mail. **Nunca en producción** (con test). |
| Multi-marca | Una sola base; `brand_id` en las tablas de negocio + **global scope**; aislamiento con test. Un comprador existe por marca (mismo mail en dos marcas = dos cuentas independientes). |
| QR | Generado en el backend (`endroid/qr-code` o `bacon/bacon-qr-code`), descargable en PNG y SVG |
| Fotos | Validación de tipo (jpg, png, webp, heic → convertir si es posible), máximo 10 MB, redimensionado a 2000 px de lado mayor, eliminación de metadatos EXIF (ubicación) |
| Frontend | Una sola app Angular con dos áreas de rutas lazy: `/` comprador (mobile-first, PWA) y `/admin` panel. Componentes standalone, signals, **Angular Material**, español (es-AR). |
| Formatos | Fechas dd/mm/aaaa; zona horaria `America/Argentina/Buenos_Aires` |
| Tests | PHPUnit o Pest; tests mínimos de servicios en Angular |
| Calidad | Pint y ESLint; código en inglés, UI en español |

## 4. Roles

| Rol | Área | Qué puede hacer |
|---|---|---|
| `owner` | Panel | Todo en su marca: configuración, usuarios, modelos, series, QR, garantías, revisión, compradores, reclamos, service técnicos, recalls, exportaciones y dashboard |
| `support` (atención) | Panel | Revisar registros, gestionar compradores y reclamos (asignar, cambiar estado, mensajes), ver recalls y dashboard; no configura ni exporta |
| `technician` (service técnico) | Panel | Solo los reclamos asignados a **su** service técnico: ver el detalle, las fotos y el producto; cambiar estado dentro de su parte del flujo y escribir notas o mensajes |
| Comprador | App | Sus garantías, sus reclamos, su bandeja, su perfil; eliminar su cuenta |

## 5. Modelo de datos

Todas las tablas tienen `id`, `created_at` y `updated_at`, con foreign keys indexadas.

### 5.1 Marca, personal y service técnicos
**brands**
- `name`, `slug` (único, va en las URLs públicas), `logo_path`, `primary_color` (por defecto `#C2410C`)
- `support_email`, `support_phone`, `website`
- `warranty_terms_text` (condiciones de garantía visibles al comprador)
- `privacy_text` (texto del consentimiento de datos), `marketing_consent_text`
- `alert_settings` (JSON; por defecto vencimiento `[60, 30, 7]` días antes)
- `registration_window_days` (por defecto **365**: máximo de días entre la compra y el registro)
- `auto_approve` (bool, por defecto `true`: aprobar automáticamente si pasan los chequeos)
- `require_receipt` (bool, por defecto `true`)
- `extension_offer_text`, `extension_offer_url` (nullables: llamado a la acción para comprar una extensión fuera de la app)

**service_centers**: `brand_id`, `name`, `address`, `city`, `province`, `phone`, `email`, `is_active`

**staff_users**: `brand_id`, `service_center_id` (solo technicians), `name`, `email`, `password`, `role` (`owner` | `support` | `technician`), `is_active`

### 5.2 Catálogo y series
**product_models**
- `brand_id`, `sku` (único por marca), `name`, `category`, `image_path`, `description`
- `warranty_months` (por defecto 12), `launch_date` (nullable)
- `serial_validation` (`none` | `pattern` | `list`), `serial_pattern` (regex, nullable), `serial_hint` ("Lo encontrás en la etiqueta plateada debajo del mango")
- `public_token` (32 caracteres aleatorios: va en el QR del modelo), `is_registrable`, `is_active`

**serial_numbers** (series fabricadas, para validación `list`)
- `brand_id`, `product_model_id`, `serial` (único por marca), `batch` (lote), `manufactured_at`
- `unit_token` (nullable, 32 caracteres: QR por unidad con el serie precargado)
- `status` (`available` | `registered` | `blocked`)

**serial_imports**: `brand_id`, `user_id`, `file_path`, `status` (`preview` | `applied` | `rolled_back` | `failed`), `rows_total`, `rows_ok`, `rows_error`, `errors` (JSON)

### 5.3 Compradores y garantías
**buyers**
- `brand_id`, `email` (único por marca), `name`, `phone`, `province`, `city`
- `privacy_consent_at` (obligatorio), `marketing_consent` (bool), `marketing_consent_at`
- `last_login_at`, `deleted_requested_at` (nullable)

**buyer_login_codes**: `brand_id`, `email`, `code_hash`, `expires_at`, `attempts`, `used_at`, `ip_hash`

**warranties**
- `brand_id`, `buyer_id`, `product_model_id`, `serial_number_id` (nullable si la validación no es `list`), `serial` (texto normalizado: mayúsculas, sin espacios)
- `purchase_date`, `retailer_name`, `retailer_city` (nullables), `receipt_path`, `receipt_sha256`
- `status`: `pending_review` | `active` | `rejected` | `expired` | `voided`
- `warranty_start` (= `purchase_date`), `warranty_end` (calculada, ver 6.2), `registered_at`
- `source` (`qr_model` | `qr_unit` | `web` | `staff`)
- `review_flags` (JSON: motivos por los que fue a revisión), `reviewed_by`, `reviewed_at`, `rejection_reason`
- Índice único lógico: un solo registro `active` o `pending_review` por (`brand_id`, `serial`).

**warranty_extensions**: `warranty_id`, `months`, `source` (`goodwill` | `promo` | `points` | `purchase_external`), `reference`, `created_by` (staff, nullable), `notes`

### 5.4 Reclamos
**problem_categories**: `brand_id`, `label`, `sort_order`, `is_active`. Seed: No enciende · Pierde potencia · Ruido o vibración anormal · Recalienta · Batería o cargador · Rotura de pieza · Otro.

**claims**
- `brand_id`, `number` (secuencial por marca: `R-2026-00001`), `warranty_id`, `buyer_id`
- `problem_category_id`, `description`, `failure_date`
- `in_warranty` (bool, calculado al crear: la fecha de falla cae dentro de la garantía)
- `status`: `submitted` → `in_review` → `approved` | `rejected` → `in_repair` → `ready` → `closed`
- `resolution` (`repair` | `replacement` | `refund` | `rejected` | `out_of_warranty_quote`, nullable)
- `service_center_id`, `assigned_user_id` (nullables)
- `first_response_at`, `closed_at`

**claim_attachments**: `claim_id`, `uploaded_by_type` (`buyer` | `staff`), `uploaded_by_id`, `path`, `mime`, `size`

**claim_messages**: `claim_id`, `author_type` (`buyer` | `staff`), `author_id`, `body`, `visibility` (`public` = la ve el comprador | `internal` = solo el personal)

**claim_status_history**: `claim_id`, `actor_type`, `actor_id`, `from_status`, `to_status`, `note`

### 5.5 Recalls, avisos y métricas
**recalls**
- `brand_id`, `title`, `description`, `instructions` (qué tiene que hacer el comprador), `severity` (`info` | `important` | `safety`)
- `criteria` (JSON: `product_model_ids`, `batches`, `serial_from`/`serial_to`, `manufactured_from`/`manufactured_to`)
- `status` (`draft` | `published` | `closed`), `published_at`

**recall_notices**: `recall_id`, `warranty_id`, `buyer_id`, `sent_at`, `seen_at`, `acknowledged_at`, `resolved_at`

**buyer_inbox** (bandeja del comprador): `buyer_id`, `type` (`expiry_reminder` | `recall` | `claim_update` | `points`), `title`, `body`, `link`, `read_at`

**sent_alerts** (anti-duplicado): `warranty_id`, `type`, `offset_days`, `sent_at`. Único por (`warranty_id`, `type`, `offset_days`).

**usage_events**: `brand_id`, `type` (`WARRANTY_REGISTERED`, `WARRANTY_APPROVED`, `WARRANTY_REJECTED`, `CLAIM_CREATED`, `CLAIM_CLOSED`, `RECALL_PUBLISHED`, `EXPIRY_ALERT_SENT`, `POINTS_EARNED`, `POINTS_REDEEMED`), `payload` (JSON)

**data_requests**: `brand_id`, `buyer_id`, `type` (`export` | `delete`), `status`, `processed_at`

Además, las tablas estándar de Laravel: `personal_access_tokens`, `jobs`, `failed_jobs` y `cache`.

### 5.6 Fidelización (solo etapa 9)
- **points_ledger**: `brand_id`, `buyer_id`, `delta` (puede ser negativo), `reason` (`registration` | `redemption` | `expiry` | `adjustment`), `reference_type`, `reference_id`, `expires_at` (nullable). Es inmutable: el saldo se calcula.
- **rewards**: `brand_id`, `name`, `type` (`warranty_extension`), `months`, `points_cost`, `applicable_categories` (JSON, nullable), `is_active`
- **redemptions**: `buyer_id`, `reward_id`, `warranty_id`, `points`, `warranty_extension_id`, `created_at`
- En `brands`: `points_per_registration` (por defecto 100), `points_expiry_months` (por defecto 12).

## 6. Reglas de negocio

### 6.1 Registro de un producto (chequeos deterministas, con tests)
Al enviar el formulario:
1. Normalizar el serie (mayúsculas, sin espacios ni guiones repetidos).
2. Validar el serie según el modelo:
   - `pattern`: tiene que coincidir con la regex.
   - `list`: tiene que existir en `serial_numbers` para ese modelo y no estar `blocked`.
   - `none`: se acepta.
3. **Duplicado:** si el serie ya tiene una garantía `active` o `pending_review` en la marca → se rechaza con el mensaje "Este producto ya fue registrado. Si creés que es un error, contactá a soporte" (con link a soporte) y se registra el intento.
4. `purchase_date` no puede ser futura ni anterior a `launch_date` (si existe). Si es anterior a `registration_window_days` → va a revisión con la marca `late_registration`.
5. Ticket obligatorio si `require_receipt`. Si el `receipt_sha256` ya se usó en otra garantía de otro comprador → va a revisión con la marca `receipt_reused`.
6. Si pasa todo y `auto_approve` → `active`. Si no → `pending_review` con `review_flags`.
7. Al activar: se calcula `warranty_end`, el serie de la lista pasa a `registered`, se registra `WARRANTY_REGISTERED`, se envía un mail de confirmación con las condiciones y, en la etapa 9, se acreditan puntos.

### 6.2 Fechas de garantía
- `warranty_start = purchase_date`.
- `warranty_end = purchase_date + warranty_months + Σ meses de extensiones − 1 día`. Si el día no existe en el mes de destino, se usa el último día del mes.
- Se recalcula al agregar una extensión.
- Un job diario pasa a `expired` las garantías con `warranty_end < hoy`.

### 6.3 Avisos de vencimiento (job diario)
- Para cada garantía `active`, si `warranty_end − hoy` coincide con un valor de `alert_settings`, se envía un mail y un mensaje a la bandeja ("Tu garantía del Taladro Percutor 650W vence el 15/03/2027"), con las condiciones y, si existe, la oferta de extensión (`extension_offer_text` / `extension_offer_url`; en la etapa 9, también el canje por puntos).
- Sin duplicados (`sent_alerts`). Si el job no corrió algún día, se envía como atrasado el aviso pendiente más cercano, una sola vez.

### 6.4 Reclamos
- Solo se puede reclamar sobre garantías propias `active` o `expired` (en este último caso, `in_warranty = false` y la UI avisa "Fuera de garantía: la marca puede ofrecerte un presupuesto de reparación").
- Requiere categoría, descripción (mínimo 20 caracteres), fecha de falla y **al menos una foto** (máximo 6).
- Al crearlo: estado `submitted`, mail de confirmación con el número de reclamo y aviso al personal de `support`.
- **Asignación:** `support` u `owner` asignan el service técnico (sugerido: el de la misma provincia del comprador) y, opcionalmente, un técnico.
- **Transiciones permitidas:**
  - `support`/`owner`: `submitted → in_review`, `in_review → approved | rejected`, `ready → closed`, y reabrir de `closed` a `in_review` (solo `owner`).
  - `technician`: `approved → in_repair → ready`.
  - Rechazar o cerrar requiere `resolution` y un mensaje público al comprador.
- Cada cambio de estado notifica al comprador (mail + bandeja) con un texto entendible ("Tu reclamo R-2026-00012 está en reparación en Service Fuego Austral Córdoba").
- `first_response_at` = primer mensaje público o primer cambio de estado del personal.
- Los mensajes `internal` nunca son visibles para el comprador (con test).

### 6.5 Recalls
- Se crea en `draft` con los criterios. Una vista previa muestra **cuántas garantías y compradores alcanza** y una lista paginada.
- Al publicar: se crean los `recall_notices` para todas las garantías `active` y `expired` que coincidan, se envían mails por cola en lotes y mensajes a la bandeja. La severidad `safety` lleva un banner destacado en la app del comprador hasta que lo confirme ("Leí el aviso").
- Seguimiento por recall: enviados, vistos, confirmados y resueltos (la marca marca "resuelto" por comprador, por ejemplo cuando se reemplazó la pieza).
- Un recall publicado no se puede editar en sus criterios; se puede cerrar.

### 6.6 Privacidad
- Consentimiento de datos obligatorio (checkbox con `privacy_text`) y consentimiento de marketing **separado y opcional**.
- El comprador puede **descargar sus datos** (JSON) y **eliminar su cuenta**. Al eliminar, se anonimizan nombre, mail, teléfono y localidad, y se eliminan los tickets y fotos. Las garantías y reclamos quedan anónimos para las estadísticas de la marca.
- La exportación CSV de compradores (`owner`) incluye **solo** a quienes tienen `marketing_consent = true`, y queda registrada.
- Archivos privados servidos por endpoint autorizado (el comprador solo los suyos; el personal solo los de su marca; el técnico solo los de reclamos asignados a su service).

## 7. API (`/api/v1`)

JSON; errores de validación en el formato 422 de Laravel; listados paginados (máximo 100 por página).

### Públicos (sin autenticación)
| Método | Ruta | Descripción |
|---|---|---|
| GET | `/public/brands/{slug}` | Marca: nombre, logo, color, textos de condiciones y privacidad, soporte |
| GET | `/public/brands/{slug}/models` | Modelos registrables (para "elegí tu producto") |
| GET | `/public/qr/model/{public_token}` | Marca + modelo del QR de la caja |
| GET | `/public/qr/unit/{unit_token}` | Marca + modelo + serie precargado |

### Autenticación del comprador
`POST /buyer/auth/request-code` (`brand_slug`, `email`) · `POST /buyer/auth/verify` (`brand_slug`, `email`, `code`, y al crear la cuenta `name`, `privacy_consent`, `marketing_consent?`) → token · `POST /buyer/auth/logout`

### Comprador (guard `buyer`)
| Método | Ruta | Descripción |
|---|---|---|
| GET/PUT | `/buyer/me` | Perfil y consentimientos |
| POST | `/buyer/me/export` · `DELETE /buyer/me` | Descargar sus datos y eliminar su cuenta |
| GET | `/buyer/warranties` | Mis garantías |
| POST | `/buyer/warranties` | Registrar un producto (multipart con el ticket) |
| GET | `/buyer/warranties/{id}` | Detalle: fechas, estado, extensiones, reclamos, recalls |
| GET | `/buyer/warranties/{id}/receipt` | Ver el ticket propio |
| POST | `/buyer/claims` | Iniciar un reclamo (multipart con fotos) |
| GET | `/buyer/claims` · `/buyer/claims/{id}` | Reclamos con mensajes públicos e historial |
| POST | `/buyer/claims/{id}/messages` | Responder (con foto opcional) |
| GET | `/buyer/inbox` · `POST /buyer/inbox/{id}/read` | Bandeja |
| POST | `/buyer/recall-notices/{id}/acknowledge` | "Leí el aviso" |

### Personal (guard `staff`)
- **Autenticación:** `POST /auth/register` (marca + owner) · `POST /auth/login` · `POST /auth/logout` · `GET /auth/me`
- **Configuración (`owner`):** `GET/PUT /brand` · `CRUD /staff-users` · `CRUD /service-centers` · `CRUD /problem-categories`
- **Modelos (`owner`):**
  - `CRUD /models`
  - `GET /models/{id}/qr?format=png|svg`
  - `POST /models/{id}/regenerate-token`
- **Series (`owner`):**
  - `GET /serial-imports/template`
  - `POST /serial-imports` (vista previa) · `POST /serial-imports/{id}/apply` · `POST /serial-imports/{id}/rollback`
  - `GET /models/{id}/serials`
  - `POST /models/{id}/unit-qr-export` (CSV con serie + URL del QR por unidad, para imprenta)
  - `PATCH /serials/{id}` (bloquear o desbloquear)
- **Garantías:**
  - `GET /warranties` (filtros: `status`, `model`, `province`, `from`, `to`, `expiring_in_days`, `q` por serie o mail)
  - `GET /warranties/{id}`
  - `POST /warranties/{id}/approve` · `POST /warranties/{id}/reject` (`reason`) · `POST /warranties/{id}/void`
  - `POST /warranties/{id}/extensions`
  - `GET /warranties/{id}/receipt`
- **Compradores:** `GET /buyers` · `GET /buyers/{id}` · `GET /buyers/export` (`owner`, solo con consentimiento de marketing)
- **Reclamos:**
  - `GET /claims` (filtros: `status`, `service_center_id`, `assigned_user_id`, `in_warranty`, `from`, `to`; el `technician` ve solo los de su service)
  - `GET /claims/{id}`
  - `PATCH /claims/{id}/status`
  - `PATCH /claims/{id}/assign`
  - `POST /claims/{id}/messages` (`visibility`)
  - `POST /claims/{id}/attachments`
- **Recalls:**
  - `CRUD /recalls` (solo en `draft`)
  - `GET /recalls/{id}/preview`
  - `POST /recalls/{id}/publish` · `POST /recalls/{id}/close`
  - `GET /recalls/{id}/notices`
  - `PATCH /recall-notices/{id}` (marcar resuelto)
- **Dashboard:** `GET /dashboard?from=&to=&model_id=`
- **Etapa 9:** `CRUD /rewards` (`owner`) · `GET /buyer/points` · `GET /buyer/rewards` · `POST /buyer/redemptions` (`reward_id`, `warranty_id`)

## 8. Pantallas (Angular)

### 8.1 App del comprador (mobile-first, PWA instalable, con la marca de la empresa)
- **Landing del QR** (`/m/:modelToken` y `/u/:unitToken`): foto y nombre del producto, plazo de garantía, botón "Registrar mi producto". Si se entra sin QR, `/b/:brandSlug` permite elegir el modelo.
- **Identificación:** mail → código de 6 dígitos (con reenvío después de 60 segundos) → si es nuevo, nombre + consentimientos.
- **Registro:**
  - serie (con `serial_hint` y foto de ayuda; precargado si viene de un QR por unidad);
  - fecha de compra;
  - comercio y localidad (opcionales);
  - **foto del ticket** con `<input type="file" accept="image/*" capture="environment">` y vista previa;
  - confirmación con la **fecha de vencimiento** ("Tu garantía vence el 14/03/2028") o "En revisión: te avisamos por mail".
- **Mis garantías:** tarjetas por producto con estado, días restantes (barra de progreso), alertas de recall y botón "Tengo un problema".
- **Detalle de garantía:** fechas, ticket, extensiones, condiciones, reclamos y recalls.
- **Nuevo reclamo:** categoría, descripción, fecha de falla y fotos (hasta 6), con aviso si está fuera de garantía.
- **Mis reclamos:** línea de tiempo del estado, mensajes públicos, posibilidad de responder.
- **Bandeja:** avisos de vencimiento, recalls, novedades de reclamos.
- **Perfil:** datos, consentimiento de marketing, descargar mis datos, eliminar mi cuenta (con confirmación).
- **Etapa 9:** "Mis puntos" (saldo, movimientos, vencimientos) y "Extender mi garantía con puntos".
- Estados vacíos, errores y modo sin conexión básico (el service worker cachea la estructura de la app; los formularios piden conexión).

### 8.2 Panel de la marca (`/admin`)
- **Dashboard:**
  - registros por día;
  - garantías activas;
  - vencen en 30 días;
  - **compradores identificados por modelo y por provincia** (tabla + gráfico);
  - cola de revisión pendiente;
  - reclamos abiertos por estado;
  - tiempo promedio de primera respuesta y de cierre;
  - top categorías de problema;
  - tasa de reclamos por modelo (reclamos / garantías);
  - avance de los recalls activos.
- **Modelos:** ABM con imagen, plazo, validación de serie, descarga de QR, importación de series con vista previa y rollback, exportación de QR por unidad.
- **Garantías:** listado con filtros; **cola de revisión** con motivos (`review_flags`), ticket a la vista y acciones aprobar o rechazar; detalle con extensiones.
- **Compradores:** listado y detalle (garantías, reclamos, consentimientos); exportación (`owner`).
- **Reclamos:** vista de tablero por estado y vista de lista; detalle con datos del producto y la garantía, fotos, mensajes públicos e internos (diferenciados visualmente), asignación y cambio de estado.
- **Service técnicos y usuarios:** ABM.
- **Recalls:** editor de criterios con vista previa de alcance, publicación con confirmación y seguimiento (enviados, vistos, confirmados y resueltos).
- **Configuración:** marca (logo, color, textos legales y de condiciones), avisos, ventana de registro, aprobación automática, ticket obligatorio, oferta de extensión, categorías de problema; en la etapa 9, puntos y recompensas.

## 9. Datos de demo (seeders)

Datos **ficticios** (nombres, mails `@example.com`, series inventadas). Fechas relativas a la fecha del seed.

- Marca "Herramientas Fuego Austral" (ficticia), con personal (credenciales de prueba, solo para local):
  - `owner@demo.test` / `password`
  - `soporte@demo.test` / `password`
  - `tecnico.cordoba@demo.test` / `password`
  - `tecnico.caba@demo.test` / `password`
- 3 service técnicos: CABA, Córdoba y Rosario.
- 5 modelos (con validaciones distintas):
  - Taladro percutor 650 W: 12 meses, `list`
  - Amoladora angular 115 mm: 12 meses, `list`
  - Atornillador inalámbrico 12 V: 18 meses, `pattern`
  - Sierra circular 185 mm: 12 meses, `pattern`
  - Hidrolavadora 1600 W: 6 meses, `none`
- Unos 2.000 números de serie en lotes (`FA-TP650-2601-000001`, etc.), algunos bloqueados.
- Unos 200 compradores en distintas provincias, con unas 260 garantías distribuidas en el último año y medio: muchas activas, algunas por vencer en los próximos días (para ver avisos), vencidas, algunas en revisión (registro tardío y ticket repetido) y 2 rechazadas.
- Unos 30 reclamos en todos los estados, con mensajes públicos e internos y fotos de ejemplo (imágenes genéricas generadas, sin marcas reales).
- Un recall publicado ("Revisión de protector en amoladoras del lote 2603", severidad `safety`) con avisos en distintos estados, y otro en borrador.
- Un comprador demo para la app: `comprador@example.com` (entrando con el código que muestra `OTP_DEV_ECHO`) con 3 garantías, un reclamo abierto y el aviso de recall pendiente.
- Una segunda marca "Electro Ejemplo", con datos propios, para probar el aislamiento.

## 10. Calidad, tests y seguridad

### 10.1 Tests obligatorios (sin red)
- Autenticación del personal y roles; **aislamiento entre marcas** en todos los recursos.
- **Login del comprador:** código válido, vencido, ya usado y con intentos excedidos; límite de envíos; `OTP_DEV_ECHO` nunca activo fuera de `local`; un comprador no ve datos de otro.
- **Registro:** validación de serie (`none`, `pattern`, `list`, bloqueado); duplicado rechazado; fecha futura o anterior al lanzamiento; registro tardío → revisión; ticket repetido → revisión; aprobación automática; ticket obligatorio.
- **Fechas:** cálculo de `warranty_end` con meses de distinto largo, fin de mes y años bisiestos; recálculo con extensiones; expiración automática.
- **Avisos:** envío en las anticipaciones configuradas, sin duplicados, recuperación de atrasados.
- **Reclamos:** `in_warranty` según la fecha de falla; transiciones permitidas por rol; el técnico solo ve los de su service; los mensajes internos nunca llegan al comprador; notificaciones al comprador por cada cambio de estado; resolución obligatoria al rechazar o cerrar.
- **Recalls:** la vista previa coincide con los alcanzados al publicar (por modelo, lote, rango de series y fechas de fabricación); no se editan criterios publicados; confirmación de lectura.
- **Privacidad:** la exportación incluye solo a quienes tienen consentimiento de marketing; la eliminación anonimiza y borra archivos; la descarga de datos contiene solo lo del comprador; los archivos privados no son accesibles sin autorización.
- **Fotos:** tipo y tamaño validados; se eliminan los metadatos EXIF.
- **Etapa 9:** acreditación por registro, saldo calculado desde el libro, vencimiento de puntos, canje que aplica la extensión y recalcula `warranty_end`, sin saldo suficiente → error, sin doble canje concurrente (transacción con bloqueo).

### 10.2 Seguridad
- Contraseñas con hash; códigos de un solo uso guardados con hash; Form Requests; Policies en todos los recursos.
- Límite de pedidos en el login del comprador y en los endpoints públicos.
- CORS solo para `http://localhost:4200` en local (configurable).
- Tokens de QR aleatorios (nunca IDs secuenciales).
- Nada de datos personales en logs ni en URLs; contenido ingresado por usuarios siempre escapado.

## 11. PWA
- `@angular/pwa` con manifest (nombre, íconos y color de la marca demo) y service worker para la estructura de la app.
- Instalable desde el celular ("Agregar a pantalla de inicio").
- **Sin notificaciones push** en el MVP: los avisos van por mail y bandeja.

## 12. Etapas (un commit al terminar cada una)

1. **Preparación:** verificar PHP, Composer, Node, npm y extensiones; estructura, git y base `warrantyloop`; instalar Laravel y Angular (con PWA); API ↔ frontend con proxy.
2. **Base:** migraciones completas, modelos, global scope multi-marca, autenticación del personal (roles) y del comprador (código por mail); seeders de marca, personal y service técnicos; tests de autenticación, aislamiento y login del comprador.
3. **Catálogo:** modelos con imagen y validación de serie; importación de series con vista previa y rollback; QR por modelo y exportación de QR por unidad; pantallas del panel; tests.
4. **Registro del comprador:** landing del QR, identificación, formulario de registro con foto del ticket, chequeos antifraude, aprobación automática o cola de revisión, "Mis garantías" y detalle; revisión en el panel; mail de confirmación; tests.
5. **Reclamos:** creación con fotos desde la app; tablero y detalle en el panel; asignación a service técnico; transiciones por rol; mensajes públicos e internos; notificaciones; tests.
6. **Avisos, bandeja y recalls:** job diario de vencimiento y expiración; bandeja del comprador; recalls con vista previa, publicación por cola, banner de seguridad, confirmación y seguimiento; extensiones manuales; tests.
7. **Dashboard y privacidad:** dashboard completo; exportación con consentimiento; descarga y eliminación de datos del comprador; tests.
8. **Cierre:** demo completa con los seeders; PWA instalable; README; revisión de textos, estados vacíos y errores; Pint y ESLint; todos los tests en verde.
9. **(Opcional) Fidelización:** libro de puntos, puntos por registro, vencimiento, recompensas de extensión y canje desde la app; aviso de vencimiento con la opción de canje; tests de 10.1.

## 13. Entregables

- App funcionando en `C:\xampp\htdocs\warrantyloop\`.
- `README.md` con:
  - requisitos y versiones
  - instalación, base y `.env` (incluido `OTP_DEV_ECHO`)
  - comandos para levantar la API, el frontend, la cola y el scheduler (y nota: **sin el scheduler no hay avisos ni expiraciones**)
  - cómo correr los tests
  - usuarios de demo del panel y cómo entrar como comprador demo
  - URLs de ejemplo de QR (modelo y unidad)
  - cómo probar la PWA en el celular dentro de la misma red
  - decisiones que difieran de este documento
  - pendientes
- Todos los tests en verde.
- Un commit por etapa.

## 14. Fuera de alcance (no construir)

- Carga de ventas por parte de los comercios (API o planillas de retailers).
- Venta y cobro de extensiones de garantía dentro de la app (solo link externo; el canje por puntos es la etapa 9).
- OCR o IA para leer tickets.
- Notificaciones push, SMS y WhatsApp.
- App nativa.
- Logística de envíos al service, repuestos y stock.
- Integraciones con e-commerce, ERP o CRM.
- Integraciones con plataformas externas de fidelización o mensajería.
