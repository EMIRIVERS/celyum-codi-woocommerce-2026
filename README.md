## Footwear · WordPress Bounty

Celyum Footwear lleva CoDi al checkout de WooCommerce. El cliente elige un par y su talla. El pedido queda pendiente mientras el banco procesa el cobro. Al confirmarse, aparece un ticket con modelo, talla y total. La prueba no incluye envío físico.

- [Abrir el recorrido](https://handoff.celyum.com/hackaton/woocommerce)
- [Ver el video](https://handoff.celyum.com/hackaton/videos/Footwear.mp4)

La infraestructura AWS se define con CDK. La activación en la tienda, el dominio y la configuración de cuentas y secretos se documentan por separado en RECONSTRUCCION.md.

[Componentes y trabajo previo](PRIOR_WORK.md) · [Reconstrucción](RECONSTRUCCION.md)

# CoDi para WooCommerce

Entrada de **Celyum** al bounty de WordPress del Hackatón México 2026 de pey. Cualquier tienda WooCommerce puede aceptar **CoDi** con el API de pey: el cliente recibe la solicitud en su celular (push), escanea un QR o paga con el enlace de pey, y el pedido pasa solo a «Procesando».

Todo el proyecto se despliega con **AWS CDK**; las APIs son **Lambda + API Gateway (HTTP API) en Python** y los datos viven en **DynamoDB**.

## Qué incluye

| Carpeta | Qué es |
|---|---|
| `plugin/pey-codi-woocommerce/` | Plugin de WordPress 6.x + WooCommerce 9.x (PHP): pasarela «Paga con CoDi», checkout clásico y de Bloques, HPOS, página de gracias con push/QR/enlace, cuenta regresiva y reemisión. |
| `backend/` | Python 3.12 (Lambda; el código corre también en 3.11): alta de comercios, cobros, webhook de pey, conciliación y avisos al plugin. Pruebas con pytest. |
| `infra/` | CDK en Python: HTTP API, 4 Lambdas, 3 tablas DynamoDB, KMS, logs, alarmas y, como pila aparte y opcional, una tienda demo WordPress + WooCommerce en Lightsail. |
| `scripts/` | Empaquetado del plugin (`build_plugin_zip.py`) y del `.pot` (`make_pot.py`). |
| `tools/` | Herramientas de verificación local (lint de PHP con WASM, Playground, backend falso de prueba). No forman parte del entregable. |

## Arquitectura

```
Cliente ──► Tienda WooCommerce (plugin) ──► API Gateway ──► Lambda payments ──► api.pey.mx  (con la API key DEL COMERCIO)
                 ▲                                                 │
                 │ aviso firmado (HMAC)                            ▼
                 │                                            DynamoDB (comercios · cobros · eventos)
                 └──────── Lambda webhook ◄── POST /webhooks/pey/{comercio} ◄── pey (Standard Webhooks)
                                ▲
              EventBridge (5 min) ► Lambda reconcile (consulta de respaldo + reintento de avisos)
```

1. **Alta del comercio** (`POST /merchants`): el comercio entrega su API key de pey; el backend la cifra con **KMS** (con `EncryptionContext` atado al comercio) y devuelve `merchantId`, `merchantToken` (solo se guarda su hash SHA-256), `notifySecret` y la URL de su webhook. Luego se registra el secreto `whsec_…` del webhook (`PUT /merchants/{id}/webhook-secret`).
2. **Cobro** (`POST /merchants/{id}/payments`): `method` = `push` (`/codi/pn`), `qr` (`/codi/qr`, con imagen) o `link` (`/payment-link/create`). Cada cobro lleva `metadata.paymentId` y `numRef` propios; el monto se maneja en `Decimal`.
3. **Webhook** (`POST /webhooks/pey/{comercio}`): verifica la firma **Standard Webhooks** con la librería oficial `standardwebhooks` sobre el **body crudo** (ventana de 5 min), deduplica por `webhook-id` (clave en DynamoDB con TTL de 7 días), casa el pago (metadata → `codiQrId` → `transactionId` → `paymentLinkId`, siempre dentro del mismo comercio), valida **monto y referencia**, y hace una actualización **condicional** `PENDING|EXPIRED → PAID`. Si el procesamiento falla, libera la clave para que el reintento de pey sí se procese.
4. **Aviso al plugin**: `POST {tienda}/wp-json/pey-codi/v1/notify` firmado con HMAC-SHA256 sobre `timestamp.nonce.cuerpo`, con 3 intentos con espera exponencial y reintentos posteriores por la Lambda de conciliación. El plugin verifica la firma, la ventana de 5 min y que el nonce no se repita, y valida pedido, cobro y monto antes de `payment_complete()`.
5. **Respaldo**: `GET /transaction/codi/qr/{id}` (o `/transaction/{id}` y `/payment-link/{id}`) cuando un webhook no llega, cada 5 min y también al consultar el estado desde la página de gracias (máx. cada 30 s).

**El dinero nunca pasa por nosotros**: cada comercio cobra con su propia API key, a su propia cuenta CoDi.

### Reglas de dinero que implementa el backend

- Pago con monto distinto al del cobro: **no** se marca como pagado; queda registrado en `anomalies`.
- Un QR puede pagarse varias veces: solo el primer pago marca el cobro y avisa al plugin; los demás se guardan en `extraPayments` para reembolso o conciliación manual.
- Pago que llega después del vencimiento local: se acepta (el dinero ya entró) y se marca `paidLate`.
- Webhook repetido (mismo `webhook-id`): se responde 200 sin reprocesar.

## Supuestos sobre las bases del bounty (aún no publicadas)

Se diseñó para lo más probable: que **cualquier tienda WooCommerce** pueda aceptar CoDi.

1. Se evalúa un plugin instalable (zip) más un backend desplegado con CDK; por eso el plugin no necesita tocar el código de la tienda.
2. Cada tienda es un comercio con su propia cuenta y API key de pey (regla de no concentrar pagos de terceros).
3. El cobro de la demo corre en producción de pey con montos de $0.01 MXN (no hay sandbox). **No existe modo simulador** en este proyecto.
4. Los textos están en español de México; la moneda soportada es MXN (CoDi solo opera en pesos). El plugin no se ofrece con otra moneda.
5. Si gana, el entregable se cede a pey: este repositorio es independiente y no comparte código con otros proyectos de Celyum.
6. El alta del comercio se hace con una llamada al backend (curl o un formulario de la tienda del hackatón); los ajustes del plugin reciben las credenciales resultantes. Un asistente de alta dentro de WordPress queda como mejora.

## Desarrollo

```powershell
python -m venv .venv
.venv\Scripts\pip install -r infra\requirements.txt -r backend\requirements-dev.txt

# Pruebas del backend (59) y de la plantilla CDK (6)
cd backend; ..\.venv\Scripts\python -m pytest -q; cd ..
cd infra;   ..\.venv\Scripts\python -m pytest -q tests; cd ..

# Plantilla CloudFormation sin credenciales de AWS
cd infra; npm install; $env:PATH = "$PWD\..\.venv\Scripts;$env:PATH"; npx cdk synth

# Paquete del plugin y cadenas traducibles
.venv\Scripts\python scripts\make_pot.py
.venv\Scripts\python scripts\build_plugin_zip.py   # dist\pey-codi-woocommerce.zip
```

Despliegue y pasos con cuentas reales: ver [`PENDIENTES-EMI.md`](PENDIENTES-EMI.md). Texto de la entrega: [`ENTREGA.md`](ENTREGA.md). Componentes de terceros: [`PRIOR_WORK.md`](PRIOR_WORK.md).

## Seguridad en breve

- API keys y secretos de webhook cifrados con KMS (rotación anual activa); nunca viajan al navegador ni se guardan en WordPress (solo `merchantToken` y `notifySecret`).
- Webhook: firma sobre el body crudo, ventana de 5 min, idempotencia, validación de monto/referencia y aislamiento por comercio.
- Plugin: llave de pedido (`order_key`) comparada con `hash_equals`, nonce de REST, capacidades (`manage_woocommerce`), escape y sanitización, HMAC con protección contra repetición, textos dinámicos del navegador con `textContent`.
- API Gateway con límite de peticiones; alarmas de CloudWatch por errores y 5xx.

## Experiencia del comprador y capturas

El método de pago, el panel de la página de gracias (elegir, enviar al celular, QR con cuenta regresiva, pagado, vencido y error) y los ajustes del administrador se verificaron en WordPress Playground con un backend simulado local (solo para pruebas, nunca para producción). Las capturas, a deviceScaleFactor 2 en 390×844 (`-movil`) y 1440×900 (`-escritorio`), están en `docs/capturas/despues/` (las anteriores a la auditoría, en `docs/capturas/antes/`). Se regeneran con `tools/e2e/capturas.mjs`; el flujo del checkout clásico completo se prueba con `tools/e2e/classic-flow.mjs`. El video del momento CoDi se graba con `tools/e2e/video.mjs` (queda en `docs/videos/`).

Para levantarlo: `python tools/e2e/fake_backend.py 9500` y, desde `tools/` en PowerShell, `npx wp-playground-cli server --port=9400 --blueprint=playground-blueprint.json --mount-dir <ruta>\plugin\pey-codi-woocommerce /wordpress/wp-content/plugins/pey-codi-woocommerce --mount-dir <ruta>\tools\e2e\sonda /wordpress/pey-e2e --define-bool WP_DEBUG true --login`. La sonda de prueba (`tools/e2e/sonda/probe.php`) solo responde por loopback y con `WP_DEBUG`, se monta aparte y nunca va dentro del plugin ni del zip.
