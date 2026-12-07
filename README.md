# WarrantyLoop

MVP para marcas: registro de productos y garantías, reclamos con service técnico, avisos de vencimiento, recalls dirigidos y fidelización con puntos.
Tiene dos partes en una sola app Angular:

- **App del comprador** (`/`): PWA mobile-first. Registra productos escaneando el QR de la caja, ve sus garantías, hace reclamos con fotos, recibe avisos y canjea puntos por extensiones de garantía.
- **Panel de la marca** (`/admin`): modelos y series, QR, cola de revisión, compradores, reclamos, recalls, recompensas y dashboard.

La especificación completa está en [`SPEC.md`](SPEC.md) y las reglas de trabajo en [`CLAUDE.md`](CLAUDE.md).

---

## Requisitos y versiones

| Componente | Versión usada | Notas |
|---|---|---|
| PHP | 8.0.15 (XAMPP) | extensiones `gd`, `exif`, `fileinfo`, `pdo_mysql`, `pdo_sqlite` (para los tests) |
| Composer | 2.7 | |
| Laravel | 9.52 | ver "Decisiones" (Laravel 10 necesita PHP 8.1) |
| MariaDB | 10.4 (XAMPP) | base `warrantyloop` |
| Node | 20.11.0 | |
| Angular | 17.3 (CLI 17.3) + Angular Material | ver "Decisiones" (Angular 18 necesita Node ≥ 20.11.1) |
| Navegador para `ng test` | Chrome | corre en modo headless |

## Instalación

```bash
# 1) Base de datos: encender MySQL desde el panel de XAMPP y crear la base
mysql -uroot -e "CREATE DATABASE warrantyloop CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"

# 2) Backend
cd backend
composer install
cp .env.example .env
php artisan key:generate
php artisan storage:link
php artisan migrate:fresh --seed      # crea tablas y datos de demo (tarda 1-2 minutos)

# 3) Frontend
cd ../frontend
npm install
```

### Variables de `.env` propias del proyecto

| Variable | Para qué |
|---|---|
| `APP_URL` | URL de la API (por defecto `http://localhost:8010`) |
| `FRONTEND_URL` | URL de la app; se usa en los QR y en los links de los mails (por defecto `http://localhost:4200`) |
| `APP_TIMEZONE` | `America/Argentina/Buenos_Aires` |
| `OTP_DEV_ECHO` | `true` muestra el código de ingreso del comprador en pantalla. **Solo tiene efecto con `APP_ENV=local`**; en cualquier otro entorno se ignora (hay un test que lo verifica) |
| `OTP_TTL_MINUTES`, `OTP_MAX_ATTEMPTS`, `OTP_RESEND_SECONDS`, `OTP_MAX_SENDS_PER_EMAIL_HOUR`, `OTP_MAX_SENDS_PER_IP_HOUR` | Límites del código de un solo uso |
| `PUBLIC_RATE_PER_MINUTE` | Límite de pedidos a los endpoints públicos |
| `PHOTO_MAX_KB`, `PHOTO_MAX_SIDE` | Tamaño máximo de fotos y lado máximo al redimensionar |
| `CLAIM_MAX_PHOTOS`, `CLAIM_MIN_DESCRIPTION` | Reglas del formulario de reclamo |
| `RECALL_MAIL_BATCH_SIZE` | Tamaño de cada lote de envío de un recall |
| `CORS_ALLOWED_ORIGINS` | Orígenes permitidos (separados por coma) |
| `MAIL_MAILER=log`, `MAIL_LOG_CHANNEL=mail` | En local los mails no salen: se escriben en `backend/storage/logs/mail.log` |

Los plazos de garantía, anticipaciones de avisos, ventana de registro, aprobación automática, ticket obligatorio, textos legales y oferta de extensión se configuran **por marca** desde el panel (Configuración); los valores por defecto para marcas nuevas están en `backend/config/warrantyloop.php`.

## Cómo levantar todo (4 terminales)

```bash
# API (el puerto 8000 estaba ocupado en esta máquina, por eso 8010)
cd backend && php artisan serve --port=8010

# Cola: mails, envíos de recalls en lotes
cd backend && php artisan queue:work

# Scheduler: job diario de vencimientos y avisos (08:00, hora de Argentina)
cd backend && php artisan schedule:work

# Frontend (con proxy de /api y /storage hacia el puerto 8010)
cd frontend && npx ng serve
```

> **Sin el scheduler no hay avisos ni expiraciones.** Para probarlo sin esperar a las 08:00:
> `php artisan warranties:daily` (o `php artisan warranties:daily --date=2027-01-14` para simular otra fecha).

Abrir:
- App del comprador: http://localhost:4200
- Panel: http://localhost:4200/admin

## Tests

```bash
cd backend && php artisan test                                  # PHPUnit, SQLite en memoria, sin red
cd frontend && npx ng test --watch=false --browsers=ChromeHeadless
cd backend && ./vendor/bin/pint                                  # formato PHP
cd frontend && npx ng lint                                       # ESLint
```

Los tests del backend usan SQLite en memoria (no tocan la base `warrantyloop`), `Http::preventStrayRequests()` (cualquier pedido HTTP falla) y fakes de mail, cola y discos.

## Usuarios de demo

Datos 100 % ficticios. Contraseñas solo para uso local.

| Usuario | Contraseña | Rol |
|---|---|---|
| `owner@demo.test` | `password` | Dueño de "Herramientas Fuego Austral" |
| `soporte@demo.test` | `password` | Atención (support) |
| `tecnico.cordoba@demo.test` | `password` | Técnico, Service Córdoba |
| `tecnico.caba@demo.test` | `password` | Técnico, Service CABA |
| `owner@electro.test` | `password` | Dueño de "Electro Ejemplo" (segunda marca, para ver el aislamiento) |

**Comprador demo:** entrar en http://localhost:4200/ingresar con `comprador@example.com`. Con `OTP_DEV_ECHO=true` el código aparece en pantalla (y también queda en `storage/logs/mail.log`). Tiene 3 garantías (una por vencer), un reclamo en reparación, un aviso de seguridad pendiente de confirmar y 300 puntos para canjear en **Puntos**.

Los demás compradores (`*.N@example.com`) también pueden entrar con su mail.

## URLs de QR de ejemplo

- **QR de modelo** (va impreso en la caja): `http://localhost:4200/m/{public_token}`
- **QR por unidad** (trae la serie precargada): `http://localhost:4200/u/{unit_token}`

Los tokens se generan al sembrar la base, así que cambian en cada `migrate:fresh --seed`. Para obtenerlos:
- Panel → Modelos y series → un modelo → pestaña **QR** (muestra la URL y descarga PNG/SVG).
- Panel → Modelos y series → un modelo con lista de series → **Exportar QR por unidad** (CSV con serie + URL, para imprenta).
- O por SQL: `SELECT sku, public_token FROM product_models;` y `SELECT serial, unit_token FROM serial_numbers LIMIT 5;`

También hay una entrada sin QR: `http://localhost:4200/b/fuego-austral` (elegir el producto de una lista).

## Probar la PWA en el celular (misma red Wi-Fi)

1. Averiguar la IP de la PC (`ipconfig`, por ejemplo `192.168.0.20`).
2. En `backend/.env`: `FRONTEND_URL=http://192.168.0.20:4200` y agregar ese origen a `CORS_ALLOWED_ORIGINS` (así los QR y links de mails apuntan a la IP). Luego `php artisan config:clear`.
3. Levantar el frontend escuchando en la red: `npx ng serve --host 0.0.0.0` (la API puede seguir en `127.0.0.1:8010`: el proxy de Angular la alcanza desde la PC).
4. Abrir `http://192.168.0.20:4200` en el celular, o escanear un QR de modelo descargado del panel.
5. Si Windows pregunta, permitir Node en el firewall para redes privadas.

**Instalable / sin conexión:** el service worker solo se activa en un build de producción (`npx ng build`) y en un origen seguro (HTTPS o `localhost`). Por IP de la red local el navegador lo bloquea; para probar la instalación en el celular sirve servir `frontend/dist/frontend/browser` detrás de un túnel HTTPS, o en Chrome Android habilitar `chrome://flags/#unsafely-treat-insecure-origin-as-secure` con la URL de la PC. En `localhost` (PC) se puede instalar directamente desde Chrome.

## Fidelización (etapa 9)

- Cada registro aprobado suma `points_per_registration` puntos (configurable por marca en **Configuración**, 100 por defecto), una sola vez por garantía, y vencen a los `points_expiry_months` meses (12 por defecto; 0 = no vencen).
- El libro de puntos (`points_ledger`) es inmutable: el saldo es siempre la suma de los movimientos (registro, canje, vencimiento). Los vencimientos se escriben como movimientos propios en el job diario.
- El dueño de la marca define recompensas en **Panel → Recompensas** (extensión de N meses por X puntos, opcionalmente solo para ciertas categorías).
- El comprador canjea desde **Puntos**: elige la recompensa y la garantía vigente, confirma, y la extensión se aplica al instante (la nueva fecha de fin se recalcula con `WarrantyDateCalculator`).
- El mail de aviso de vencimiento agrega una línea con el saldo y la recompensa que le alcanza, si hay alguna.

## Estructura

```
backend/    Laravel 9 (API /api/v1, guards Sanctum staff y buyer, Services, Policies, Jobs, tests)
frontend/   Angular 17 (áreas lazy / y /admin, standalone, signals, Material, PWA)
SPEC.md     especificación (fuente de verdad)
CLAUDE.md   reglas para el agente
```

Lógica principal (en `backend/app/Services`): `BuyerOtpService`, `SerialValidator`, `WarrantyRegistrar`, `WarrantyDateCalculator`, `ExpiryAlertDispatcher`, `ClaimWorkflow`, `RecallService`, `PrivacyService`, `PhotoProcessor`, `SerialImportService` (y `BuyerNotifier`, `QrCodeService`, `BrandProvisioner`, `Hooks`).

## Decisiones

Diferencias o precisiones respecto de `SPEC.md`:

1. **Laravel 9 en lugar de 10/11** y **Angular 17 en lugar de 18+**: la máquina tiene PHP 8.0.15 (XAMPP) y Node 20.11.0. Laravel 10 exige PHP 8.1 y Angular 18 exige Node ≥ 20.11.1. Se eligieron las últimas versiones compatibles para no tocar la instalación de XAMPP. Por PHP 8.0 no se usan enums ni el cast `hashed` (la contraseña del personal se hashea con un mutator).
2. **API en el puerto 8010** (el 8000 estaba ocupado). El proxy de Angular (`frontend/proxy.conf.json`) apunta ahí.
3. **HEIC/HEIF rechazados con un mensaje claro** ("Elegí la foto en JPG o sacá una captura de pantalla"): no hay `imagick` y GD no los lee. Todas las fotos se re-codifican (JPEG/PNG) con GD, lo que elimina el EXIF; antes se aplica la orientación EXIF y se redimensiona a `PHOTO_MAX_SIDE`.
4. **Unicidad de garantía vigente a nivel base de datos:** columna `warranties.serial_lock` (= serie cuando el estado es `active` o `pending_review`, si no `NULL`) con índice único `(brand_id, serial_lock)`. Así ni dos pedidos simultáneos pueden crear dos garantías vigentes. Una garantía **vencida** libera el lock.
5. **`in_warranty` del reclamo** se calcula por la **fecha de falla** declarada (dentro de `warranty_start..warranty_end`), no por la fecha del reclamo.
6. **Transiciones de reclamo:** además de los roles del SPEC, el `owner` puede hacer las transiciones del técnico (por si la marca no tiene técnicos cargados) y puede reabrir un reclamo cerrado (vuelve a "En revisión").
7. **Usuarios del personal**: no se borran, se desactivan (conservan el historial de reclamos).
8. **Rollback de una importación de series**: elimina las series de esa importación que no fueron registradas; las ya registradas se conservan (tienen garantías asociadas) y se informa cuántas quedaron.
9. **Tokens de QR por unidad** se generan al importar cada serie.
10. **Eventos de uso adicionales**: `REGISTRATION_DUPLICATE_ATTEMPT` (intento de registrar una serie con garantía vigente) y `BUYERS_EXPORTED` (exportación CSV de compradores; guarda solo el usuario y la cantidad de filas, sin datos personales).
11. **Mails en local**: canal de log propio (`storage/logs/mail.log`) para no mezclarlos con `laravel.log`. Las excepciones de dominio (validaciones de negocio) no se registran en `laravel.log`.
12. **Avisos de vencimiento**: si el job no corrió el día exacto, se envía el aviso pendiente **más cercano al vencimiento**, una sola vez, y los anteriores ya no se envían (no tiene sentido mandar "faltan 60 días" cuando faltan 20). Se registra en `usage_events` con `late: true`.
13. **Rango de series en recalls**: la comparación de `serial_from`/`serial_to` es alfabética sobre la serie normalizada (mayúsculas, sin espacios). Funciona bien con series de largo fijo como las de la demo.
14. **Recalls**: crear, publicar, cerrar y marcar "resuelto" es solo del `owner`; `support` los ve. Un recall publicado también alcanza garantías vencidas. Abrir el detalle de la garantía cuenta como "visto". Los mails de un recall se envían por cola en lotes (`SendRecallNotices`).
15. **Extensiones manuales**: las puede cargar `owner` o `support`. Si una garantía vencida queda con fecha de fin futura, vuelve a `active`.
16. **Eliminación de cuenta del comprador**: se anonimizan nombre, mail, teléfono y localidad (se conserva la provincia para las estadísticas), se borran tickets, fotos de reclamos, bandeja y sesiones, y se pide escribir `ELIMINAR` para confirmar. El hash del ticket también se borra.
17. **Fechas en inputs**: se usan `<input type="date">` nativos, que muestran el formato del dispositivo (en un navegador en inglés puede verse mm/dd/aaaa). Todas las fechas que muestra la app están en dd/mm/aaaa.
18. **Gráficos del dashboard**: barras simples en HTML/CSS de un solo color, con tooltip y vista de tabla, sin librería de gráficos.
19. **Traducciones**: se agregaron los mensajes de validación en español (`backend/lang/es`).
20. **Imágenes de demo**: generadas con GD al sembrar (ilustraciones genéricas, tickets marcados "TICKET DE EJEMPLO" y fotos abstractas "Foto de ejemplo"); el seeder tarda 1-2 minutos por eso.
21. **Columnas de fecha obligatorias como `dateTime`**: en MariaDB una columna `timestamp NOT NULL` recibe un `ON UPDATE CURRENT_TIMESTAMP` implícito, que reescribía `expires_at` del código de ingreso al sumar un intento fallido (y lo daba por vencido). Se pasaron a `dateTime` y un test (`MigrationSchemaTest`) impide volver a declarar `timestamp` obligatorios.
22. **Vencimiento de puntos FIFO**: los canjes consumen primero los créditos que vencen antes; vence solo la parte no consumida de cada crédito.
23. **Canje con bloqueo**: el canje corre en una transacción con `lockForUpdate` sobre el comprador, así dos canjes simultáneos no pueden gastar los mismos puntos. Queda registrado en `redemptions` y como extensión de garantía con origen "puntos".
24. **Recompensas con canjes no se borran**: se desactivan, para conservar el historial.
25. **Puntos sin mail**: sumar puntos deja un mensaje en la bandeja pero no manda mail (para no duplicar el mail de "garantía registrada").

## Pendientes

- Integración real de mail (SMTP o proveedor): hoy los mails van al log en local.
- Soporte HEIC (requiere `imagick` con libheif).
- Despliegue con HTTPS para que la PWA sea instalable desde cualquier celular.
- Paginación del tablero de reclamos cuando hay más de 100 reclamos abiertos (hoy el tablero muestra hasta 100 por filtro; la vista de lista y los filtros cubren el resto).
- Tests end-to-end del frontend (hay tests unitarios de servicios y componentes clave).
