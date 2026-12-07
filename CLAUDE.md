# CLAUDE.md — WarrantyLoop

Instrucciones para el agente que construye y mantiene esta app.

## Antes de empezar
- Leé `SPEC.md` completo. Es la fuente de verdad del proyecto.
- Al crear el repositorio en `C:\xampp\htdocs\warrantyloop\`, copiá `SPEC.md` y este `CLAUDE.md` a la raíz del repo.

## Reglas
- **Todo se desarrolla nativamente con el stack de `SPEC.md`.** No hay integraciones con plataformas externas de fidelización, sellout, mensajería ni gestión de casos.
- **Fechas de garantía deterministas** (compra + meses del modelo + extensiones), con tests de fin de mes y años bisiestos.
- **Un serie = una sola garantía vigente por marca.** Duplicados rechazados; casos dudosos a la cola de revisión.
- **Privacidad:** consentimiento de datos obligatorio y de marketing separado; exportaciones solo con consentimiento de marketing; descarga y eliminación de datos del comprador; archivos privados por endpoint autorizado; fotos sin metadatos EXIF; nada de datos personales en logs ni en URLs.
- **Login del comprador sin contraseña** (código por mail, guardado con hash, con límites). `OTP_DEV_ECHO` solo con `APP_ENV=local`.
- **Los mensajes internos de un reclamo nunca llegan al comprador.**
- **Sin IA y sin push en el MVP.**
- **Los datos de demo son ficticios** (marcas, personas, series y mails `@example.com`).
- **Los tests no acceden a internet.**
- Trabajá solo dentro de `C:\xampp\htdocs\warrantyloop\` y en la base `warrantyloop` (y `warrantyloop_test` si hace falta). No modifiques otras bases ni otras carpetas de `htdocs`.
- Seguí las etapas de `SPEC.md` (sección 12) sin pedir confirmación entre etapas. Un commit por etapa, con un mensaje claro en español. La etapa 9 (fidelización) es opcional: hacela solo si todo lo anterior está en verde.
- Preguntá solo si estás bloqueado (MySQL/Apache apagados, versión de PHP o Node incompatible, faltan Composer, npm o extensiones). Si es MySQL, pedile al usuario que encienda XAMPP.
- Si tomás una decisión distinta a la de `SPEC.md`, documentala en el README (sección "Decisiones").

## Convenciones
- Código, tablas y variables en inglés; textos de la interfaz en español (es-AR), con fechas dd/mm/aaaa.
- Backend: Controllers delgados, Form Requests, Policies, guards separados `staff` y `buyer`; la lógica en Services (`BuyerOtpService`, `SerialValidator`, `WarrantyRegistrar`, `WarrantyDateCalculator`, `ExpiryAlertDispatcher`, `ClaimWorkflow`, `RecallService`, `PrivacyService`, `PhotoProcessor`, `SerialImportService`, y en la etapa 9 `PointsLedger` y `RedemptionService`); envíos masivos por cola.
- Frontend: una app Angular con áreas lazy (`/` comprador mobile-first PWA, `/admin` panel), componentes standalone, signals, interceptor de token por área, guards por rol, Angular Material.
- Formato: `./vendor/bin/pint` en PHP y ESLint en Angular antes de cada commit.

## Comandos útiles (completar al instalar)
```
# backend
cd backend
php artisan serve
php artisan queue:work
php artisan schedule:work
php artisan test
php artisan migrate:fresh --seed

# frontend
cd frontend
ng serve
ng test
ng build   # para probar la PWA instalable
```

## Definición de terminado (por etapa)
- La funcionalidad de la etapa anda de punta a punta en local (panel y app del comprador).
- Hay tests para la lógica nueva y todos los tests pasan sin red.
- Sin errores en la consola del navegador ni en `storage/logs`.
- Commit hecho.
