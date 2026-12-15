# Trabajo previo y componentes de terceros

El plugin de CoDi, el servicio de conciliación y la infraestructura de cobro se desarrollaron para el hackatón. La tienda de demostración reutiliza el aparador, las animaciones, el catálogo y los recursos visuales de Celyum Footwear. La guía usa narración de ElevenLabs. Se usaron herramientas de IA para desarrollo, pruebas y presentación. Las marcas y los recursos de terceros pertenecen a sus titulares.

## Librerías y plataformas de terceros

| Componente | Uso | Licencia |
|---|---|---|
| WordPress 6.x y WooCommerce 9.x | Plataforma sobre la que corre el plugin (no se incluyen en el repositorio) | GPL-2.0-or-later |
| `standardwebhooks` (Python) | Verificación oficial de la firma de los webhooks de pey | MIT |
| `requests` | Llamadas HTTP desde las Lambdas | Apache-2.0 |
| `boto3` / `botocore` | Cliente de AWS (incluido en el runtime de Lambda) | Apache-2.0 |
| `aws-cdk-lib`, `constructs`, `aws-cdk` (CLI) | Infraestructura como código | Apache-2.0 |
| `pytest`, `pytest-cov`, `moto`, `responses` | Pruebas del backend | MIT / Apache-2.0 |
| `@php-wasm/node`, `@php-wasm/cli`, `@wp-playground/cli` | Solo verificación local del plugin (lint y Playground); no se distribuyen | GPL-2.0-or-later |

El plugin no incluye librerías de JavaScript ni de PHP de terceros: usa únicamente las API de WordPress, WooCommerce y los globales de WooCommerce Blocks (`wc.wcBlocksRegistry`, `wc.wcSettings`, `wp.element`).

## Servicios externos

- API de pey (`https://api.pey.mx`), con la API key de cada comercio.
- Servicios de AWS: API Gateway, Lambda, DynamoDB, KMS, EventBridge, CloudWatch, SNS y (opcional, solo la tienda demo) Lightsail.
