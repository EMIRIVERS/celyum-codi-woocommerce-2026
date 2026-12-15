## Footwear · WordPress Bounty

Celyum Footwear lleva CoDi al checkout de WooCommerce. El cliente elige un par y su talla. El pedido queda pendiente mientras el banco procesa el cobro. Al confirmarse, aparece un ticket con modelo, talla y total. La prueba no incluye envío físico.

- [Abrir el recorrido](https://handoff.celyum.com/hackaton/woocommerce)
- [Ver el video](https://handoff.celyum.com/hackaton/videos/Footwear.mp4)

La infraestructura AWS se define con CDK. La activación en la tienda, el dominio y la configuración de cuentas y secretos se documentan por separado en RECONSTRUCCION.md.

[Componentes y trabajo previo](PRIOR_WORK.md) · [Reconstrucción](RECONSTRUCCION.md)

# CoDi para WooCommerce

Entrada de **Celyum** al bounty de WordPress del Hackatón México 2026 de pey. Cualquier tienda WooCommerce puede aceptar **CoDi** con el API de pey: el cliente recibe la solicitud en su celular (push), escanea un QR o paga con el enlace de pey, y el pedido pasa solo a «Procesando».

La infraestructura se despliega con **AWS CDK**; las APIs son **Lambda + API Gateway (HTTP API) en Python** y los datos viven en **DynamoDB**.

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

## Alcance

CoDi opera en MXN. Cada comercio configura su propia cuenta de pey. El plugin puede instalarse sin el escaparate de ejemplo. La colección de doce pares utiliza un pago real de un centavo y no genera envíos físicos. El instalador de esa colección es exclusivo de una tienda vacía.

## Seguridad en breve

- API keys y secretos de webhook cifrados con KMS (rotación anual activa); nunca viajan al navegador ni se guardan en WordPress (solo `merchantToken` y `notifySecret`).
- Webhook: firma sobre el body crudo, ventana de 5 min, idempotencia, validación de monto/referencia y aislamiento por comercio.
- Plugin: llave de pedido (`order_key`) comparada con `hash_equals`, nonce de REST, capacidades (`manage_woocommerce`), escape y sanitización, HMAC con protección contra repetición, textos dinámicos del navegador con `textContent`.
- API Gateway con límite de peticiones; alarmas de CloudWatch por errores y 5xx.

## Instalación y verificación

[Reconstruir desde un clon limpio](RECONSTRUCCION.md) · [Alcance y video](ENTREGA.md) · [Trabajo previo](PRIOR_WORK.md)
