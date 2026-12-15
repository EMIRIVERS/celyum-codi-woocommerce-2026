# Reproducir CoDi para WooCommerce

## Revisión sin cuenta AWS ni pagos

Se requiere Git, Python 3.11, Node 24 y npm. Ejecuta desde la raíz de un clon limpio. Los comandos descargan dependencias y ejecutan pruebas locales. La verificación desactiva el perfil AWS y no invoca un despliegue.

```sh
python -m venv .venv
# Linux o macOS
. .venv/bin/activate
# En PowerShell usa en su lugar .\.venv\Scripts\Activate.ps1
python -m pip install -c infra/constraints.txt -r infra/requirements.txt -r backend/requirements-dev.txt
npm ci --prefix infra --no-audit --no-fund
python scripts/verificar.py
```

Para repetir solo la síntesis y validación del paquete, usa `python scripts/verificar.py --solo-paquete`. Las plantillas, activos de Lambda y el paquete de tienda quedan en `infra/cdk.out/`. CDK gestiona la infraestructura AWS. El paquete de tienda se instala con las herramientas de la plataforma. Las credenciales, el dominio y las autorizaciones pertenecen al operador. No subas las salidas de una cuenta real al repositorio.

La verificación ejecuta 78 pruebas del backend y 16 de infraestructura. Comprueba cuatro funciones Python 3.12, HTTP API, tres tablas DynamoDB, la instancia opcional de Lightsail y el contenido del paquete de tienda. La prueba de repetibilidad genera dos paquetes de Lambda desde cero y compara cada archivo por SHA-256. El empaquetador descarta lanzadores de la máquina local y rehace el paquete si cambian el código o las dependencias. La instalación normal utiliza solo `dist/pey-codi-woocommerce.zip`. La tienda de ejemplo utiliza `infra/cdk.out/footwear.zip`, que incluye la pasarela, dos plugins visuales, imágenes y doce productos.

## Prueba del aparador sin banco

Tras verificar los paquetes, ejecuta `npm install --prefix tools --no-audit --no-fund` y `python scripts/validar_tienda.py`. La prueba descarga WordPress y WooCommerce en Playground, activa los tres plugins en una instalación temporal, ejecuta el importador y verifica 12 productos con imagen y 94 variantes virtuales de un centavo. Emula el contexto de WP-CLI dentro de PHP. No crea pedidos ni configura pey.

## Despliegue con cuenta propia

Los siguientes pasos pueden consumir recursos facturables, en especial Lightsail. Usa una cuenta aislada con CDK bootstrap y credenciales del operador. Activa el entorno anterior. Para instalar únicamente el backend ejecuta en `infra/` el comando `npx cdk deploy PeyCodiBackend -c region=us-east-2`. Para incluir el aparador define DEMO_DOMAIN con el dominio de tu prueba, sin protocolo ni ruta. Ejemplo para shell POSIX:

```sh
: "${DEMO_DOMAIN:?Define un dominio de prueba propio}"
cd infra
npx cdk diff -c region=us-east-2 -c demo_store=true -c demo_domain="$DEMO_DOMAIN"
npx cdk deploy --all -c region=us-east-2 -c demo_store=true -c demo_domain="$DEMO_DOMAIN"
cd ..
```

1. Apunta el registro A a StoreIpAddress y configura HTTPS en el servidor. Comprueba que WordPress usa esa URL sin barra final, WooCommerce está activo, la moneda es MXN y el tema es Storefront. Espera a que termine el arranque. Comprueba las páginas de tienda, carrito y pago.
2. Para una tienda existente, instala únicamente el ZIP de la pasarela desde Plugins. Para el aparador, usa **solo una tienda vacía dedicada a la prueba**. Transfiere el ZIP generado con tu dominio y descomprímelo fuera de la raíz web. Con WP-CLI en el PATH ejecuta `WP_ROOT=/ruta/a/wordpress bash instalar.sh` como el usuario de WordPress con permisos de escritura. El script comprueba dominio, moneda, catálogo vacío y que no sobrescribe plugins instalados.
3. En WooCommerce, Ajustes, Pagos, configura CoDi con la salida ApiUrl. Recupera el código de registro desde RegistrationCodeSecretArn en Secrets Manager. Introduce la llave de pey en el panel del comercio. Registra la URL de webhook del comercio en pey y configura el secreto de firma. Activa el método cuando la conexión esté verificada.
4. Comprueba los 12 modelos, talla y total de $0.01 MXN en el checkout sin enviar un pedido. Los productos son virtuales. El ticket se libera al recibir la confirmación del pago.

El paquete de revisión usa example.org para impedir que una prueba local se instale sobre el dominio real. No se ejecutó un alta de Lightsail en una cuenta vacía. Inspecciona el diff antes de actualizar instancias existentes, en especial cambios al arranque de WordPress.
