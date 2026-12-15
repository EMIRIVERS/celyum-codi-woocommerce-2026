#!/usr/bin/env python3
"""AplicaciÃ³n CDK: pila del backend CoDi y (opcional) tienda demo en Lightsail.

Contexto (cdk.json o -c clave=valor):
  (el cÃ³digo de alta de comercios se genera en Secrets Manager; ver la salida RegistrationCodeSecretArn)
  alarm_email        correo para las alarmas
  demo_store=true    incluye la pila de la tienda demo WordPress + WooCommerce
  demo_domain        dominio (A -> IP estÃ¡tica) para HTTPS de la tienda demo
"""
import sys
from pathlib import Path

import aws_cdk as cdk

sys.path.insert(0, str(Path(__file__).resolve().parent.parent / "backend"))
from build import build  # noqa: E402

from stacks.codi_stack import CodiBackendStack  # noqa: E402
from stacks.demo_store_stack import DemoStoreStack  # noqa: E402

app = cdk.App()
env = cdk.Environment(region=app.node.try_get_context("region") or "us-east-1")

CodiBackendStack(app, "PeyCodiBackend", code_dir=str(build()), env=env,
                 alarm_email=app.node.try_get_context("alarm_email") or "")

if str(app.node.try_get_context("demo_store")).lower() == "true":
    DemoStoreStack(app, "PeyCodiDemoStore", env=env, domain=app.node.try_get_context("demo_domain") or "")

assembly = app.synth()
domain = app.node.try_get_context("demo_domain")
if domain and str(app.node.try_get_context("demo_store")).lower() == "true":
    from paquete import empaquetar
    empaquetar(Path(assembly.directory) / "footwear.zip", domain)
