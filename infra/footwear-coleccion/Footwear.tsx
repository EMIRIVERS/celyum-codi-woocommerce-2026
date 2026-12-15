'use client';

/* CELYUM Footwear — tienda demo.

   La tienda es la pared entera: los doce pares quedan a la vista en una sola
   pantalla, cada uno sobre su repisa. La pared es UNA sola foto (fondo de
   .pared, compuesta por scripts/footwear-imagenes.mjs); en el escritorio las
   celdas son botones transparentes encima de cada repisa. Pasar el cursor (o
   el foco) enciende la luz de la repisa y muestra el nombre del par. Al elegirlo, la cámara entra a esa repisa:
   la pared crece hasta que el par llena la pantalla, y alrededor aparecen el
   nombre a la izquierda y la compra a la derecha. «← Colección» o Escape
   regresan la cámara a la pared.

   En el teléfono la pared se recorre de arriba abajo, en dos columnas. Un toque
   enciende el par y abre abajo su resumen; el segundo toque (o «Ver par») lleva
   la foto de su repisa a la ficha.

   No hay pagos, ni cuentas, ni red: la bolsa vive en memoria. */

import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from 'react';
import { flushSync } from 'react-dom';

import { PARES, TALLAS, type Par } from './pares';
import s from './footwear.module.css';

const BASE = '/wp-content/plugins/footwear-coleccion/media';
const src = (id: string, w: 960 | 1920) => `${BASE}/${id}-${w}.webp`;

const pesos = new Intl.NumberFormat('es-MX', { style: 'currency', currency: 'MXN', minimumFractionDigits: 2, maximumFractionDigits: 2 });
const precio = (n: number) => `${pesos.format(n)} MXN`;
const dos = (n: number) => String(n).padStart(2, '0');

type Linea = { id: string; talla: number; cantidad: number };
type Modo = 'pared' | 'ida' | 'ficha' | 'vuelta';
type Camara = { transform: string; l: number; t: number; w: number; h: number };

const VIAJE = 900; /* ms de la cámara, igual que la transición del CSS */
const CURVA = 'cubic-bezier(0.65, 0, 0.25, 1)'; /* la misma --curva del CSS */
/* Al pasar el cursor la cámara se acerca despacio al par, centrada en él: así
   el par crece alrededor del cursor y el cursor nunca cae en la repisa vecina. */
const MIRADA = 1.07;
const MOVIL = '(max-width: 760px)';
const QUIETO = '(prefers-reduced-motion: reduce)';

const sinMovimiento = () => window.matchMedia(QUIETO).matches;

const medio = (q: string) => ({
  sub: (cb: () => void) => {
    const m = window.matchMedia(q);
    m.addEventListener('change', cb);
    return () => m.removeEventListener('change', cb);
  },
  hoy: () => window.matchMedia(q).matches,
});
const M_MOVIL = medio(MOVIL);
const M_QUIETO = medio(QUIETO);
const nunca = () => false;
const useMovil = () => useSyncExternalStore(M_MOVIL.sub, M_MOVIL.hoy, nunca);
const useQuieto = () => useSyncExternalStore(M_QUIETO.sub, M_QUIETO.hoy, nunca);

type Punto = { x: number; y: number };
const encuadre = (m: Punto) =>
  `translate3d(${m.x * (1 - MIRADA)}px, ${m.y * (1 - MIRADA)}px, 0) scale(${MIRADA})`;

const IconoBolsa = () => (
  <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.5" aria-hidden="true">
    <g className={s.icoBolsa}>
      <path d="M5 8h14l1 12H4L5 8Z" />
      <path d="M9 9V6a3 3 0 0 1 6 0v3" />
    </g>
    <path className={s.icoListo} d="m5 12 4 4L19 6" />
  </svg>
);

export default function Footwear() {
  const movil = useMovil();
  const quieto = useQuieto();
  const [modo, setModo] = useState<Modo>('pared');
  const [activo, setActivo] = useState<number | null>(null);
  const [luz, setLuz] = useState<number | null>(null);
  const [mirada, setMirada] = useState<Punto | null>(null);
  const [seleccion, setSeleccion] = useState<number | null>(null);
  const [camara, setCamara] = useState<Camara | null>(null);
  const [tallas, setTallas] = useState<Record<string, number>>({});
  const [listo, setListo] = useState(false);
  const [mensaje, setMensaje] = useState('');
  const [bolsa, setBolsa] = useState<Linea[]>([]);
  const [bolsaAbierta, setBolsaAbierta] = useState(false);

  const [aviso, setAviso] = useState('');

  const escena = useRef<HTMLElement>(null);
  const pared = useRef<HTMLDivElement>(null);
  const celdas = useRef<(HTMLButtonElement | null)[]>([]);
  const titulo = useRef<HTMLHeadingElement>(null);
  const fotoMovil = useRef<HTMLImageElement>(null);
  const foco = useRef<HTMLSpanElement>(null);
  
  const simbolo = useRef<HTMLSpanElement>(null);
  const btnBolsa = useRef<HTMLButtonElement>(null);
  const dlgBolsa = useRef<HTMLDialogElement>(null);
  const dlgNota = useRef<HTMLDialogElement>(null);
  const ultimo = useRef<number | null>(null);
  const temporizador = useRef(0);
  const precargadas = useRef(new Set<string>());

  const par = activo === null ? null : PARES[activo];
  const tallaPar = par ? tallas[par.id] : undefined;

  /* La foto grande del par se pide en cuanto se enciende su luz, para que la
     entrada no espere a la red. */
  const precargar = (i: number) => {
    const url = src(PARES[i].id, 1920);
    if (precargadas.current.has(url)) return;
    precargadas.current.add(url);
    const img = new Image();
    img.src = url;
    img.decode().catch(() => {});
  };

  /* El centro de la repisa, en coordenadas de la pared quieta. */
  const centro = (i: number): Punto | null => {
    const celda = celdas.current[i];
    if (!celda) return null;
    return { x: celda.offsetLeft + celda.offsetWidth / 2, y: celda.offsetTop + celda.offsetHeight / 2 };
  };

  const apuntar = (i: number | null) => {
    setLuz(i);
    if (i === null) return;
    precargar(i);
    if (!movil) setMirada(centro(i));
  };

  const encender = (i: number | null) => {
    if (modo !== 'pared') return;
    apuntar(i);
  };

  /* ── Cámara (escritorio) ─────────────────────────────────────────────── */

  /* Se mide con offsets, que ignoran la transformación: así sirve igual en la
     pared quieta que con la cámara ya dentro (al cambiar el tamaño). */
  const medir = useCallback((i: number): Camara | null => {
    const muro = pared.current;
    const celda = celdas.current[i];
    if (!muro || !celda) return null;
    const vw = window.innerWidth;
    const vh = window.innerHeight;
    const k = Math.min((vh * 0.86) / celda.offsetHeight, (vw * 0.84) / celda.offsetWidth);
    const w = celda.offsetWidth * k;
    const h = celda.offsetHeight * k;
    const l = vw * 0.4 - w / 2;
    const t = vh * 0.55 - h / 2;
    const tx = l - celda.offsetLeft * k - muro.offsetLeft;
    const ty = t - celda.offsetTop * k - muro.offsetTop;
    return { transform: `translate3d(${tx}px, ${ty}px, 0) scale(${k})`, l, t, w, h };
  }, []);

  useEffect(() => {
    if (movil) return;
    const alCambiar = () => {
      if (luz !== null) setMirada(centro(luz));
      if (activo !== null && (modo === 'ficha' || modo === 'ida')) setCamara(medir(activo));
    };
    window.addEventListener('resize', alCambiar);
    return () => window.removeEventListener('resize', alCambiar);
  }, [activo, luz, modo, movil, medir]);

  /* La foto nítida del par viaja con la cámara desde el primer cuadro: nace en
     su tamaño final y se encoge para calzar con la repisa, así nunca se ve la
     pared ampliada de más. */
  const viajar = (de: Punto & { w: number }, c: Camara, ida: boolean) => {
    const el = foco.current;
    if (!el || sinMovimiento()) return;
    const fuera = { transform: `translate3d(${de.x - c.l}px, ${de.y - c.t}px, 0) scale(${de.w / c.w})` };
    const dentro = { transform: 'none' };
    el.animate(ida ? [fuera, dentro] : [dentro, fuera], { duration: VIAJE, easing: CURVA, fill: 'both' });
  };

  const entrar = (i: number) => {
    if (modo !== 'pared') return;
    ultimo.current = i;
    precargar(i);
    setMensaje('');
    setListo(false);
    if (movil) {
      abrirMovil(i);
      return;
    }
    const c = medir(i);
    const celda = celdas.current[i];
    if (!c || !celda) return;
    /* Donde se ve la repisa ahora mismo, con la cámara de la mirada incluida. */
    const r = celda.getBoundingClientRect();
    flushSync(() => {
      apuntar(i);
      setActivo(i);
      setCamara(c);
      setModo('ida');
    });
    viajar({ x: r.left, y: r.top, w: r.width }, c, true);
    window.clearTimeout(temporizador.current);
    temporizador.current = window.setTimeout(
      () => {
        setModo('ficha');
        requestAnimationFrame(() => titulo.current?.focus({ preventScroll: true }));
      },
      sinMovimiento() ? 0 : VIAJE,
    );
  };

  const salir = () => {
    if (modo !== 'ficha' || activo === null) return;
    if (movil) {
      cerrarMovil();
      return;
    }
    /* La cámara regresa a la pared, pero sigue mirando este par. */
    const muro = pared.current;
    const celda = celdas.current[activo];
    const m = centro(activo);
    if (camara && muro && celda && m) {
      const z = quieto ? 1 : MIRADA;
      const tx = quieto ? 0 : m.x * (1 - MIRADA);
      const ty = quieto ? 0 : m.y * (1 - MIRADA);
      flushSync(() => {
        setMirada(m);
        setModo('vuelta');
      });
      viajar(
        { x: muro.offsetLeft + tx + celda.offsetLeft * z, y: muro.offsetTop + ty + celda.offsetTop * z, w: celda.offsetWidth * z },
        camara,
        false,
      );
    } else setModo('vuelta');
    window.clearTimeout(temporizador.current);
    temporizador.current = window.setTimeout(
      () => {
        setModo('pared');
        setActivo(null);
        setCamara(null);
        const i = ultimo.current;
        if (i !== null) celdas.current[i]?.focus({ preventScroll: true });
      },
      sinMovimiento() ? 0 : VIAJE,
    );
  };

  /* ── Viaje de la foto (teléfono) ─────────────────────────────────────── */

  const volar = async (de: DOMRect, a: DOMRect, foto: string) => {
    if (sinMovimiento()) return;
    const img = document.createElement('img');
    img.src = foto;
    img.alt = '';
    img.className = s.vuelo;
    Object.assign(img.style, { left: `${a.left}px`, top: `${a.top}px`, width: `${a.width}px`, height: `${a.height}px` });
    document.body.append(img);
    const dx = de.left - a.left;
    const dy = de.top - a.top;
    const sx = de.width / a.width;
    const sy = de.height / a.height;
    const vuelo = img.animate(
      [{ transform: `translate(${dx}px, ${dy}px) scale(${sx}, ${sy})` }, { transform: 'none' }],
      { duration: 620, easing: 'cubic-bezier(.32,.05,.2,1)', fill: 'both' },
    );
    try {
      await vuelo.finished;
    } catch {
      /* cancelado */
    } finally {
      img.remove();
    }
  };

  const abrirMovil = async (i: number) => {
    const celda = celdas.current[i]?.querySelector('img');
    const de = celda?.getBoundingClientRect();
    flushSync(() => {
      setActivo(i);
      setModo('ida');
    });
    document.documentElement.classList.add(s.sinScroll);
    const destino = fotoMovil.current;
    if (de && destino) {
      destino.style.visibility = 'hidden';
      await volar(de, destino.getBoundingClientRect(), src(PARES[i].id, 960));
      destino.style.visibility = '';
    }
    setModo('ficha');
    titulo.current?.focus({ preventScroll: true });
  };

  const cerrarMovil = async () => {
    const i = activo;
    if (i === null) return;
    const destino = fotoMovil.current;
    const de = destino?.getBoundingClientRect();
    flushSync(() => setModo('vuelta'));
    const celda = celdas.current[i]?.querySelector('img');
    if (de && celda) await volar(de, celda.getBoundingClientRect(), src(PARES[i].id, 960));
    document.documentElement.classList.remove(s.sinScroll);
    setModo('pared');
    setActivo(null);
    celdas.current[i]?.focus({ preventScroll: true });
  };

  useEffect(() => () => document.documentElement.classList.remove(s.sinScroll), []);

  /* Escape regresa a la pared, salvo que haya un diálogo abierto (ese se
     cierra solo con su propio Escape). */
  useEffect(() => {
    const tecla = (e: KeyboardEvent) => {
      if (e.key !== 'Escape' || document.querySelector('dialog[open]')) return;
      salir();
    };
    document.addEventListener('keydown', tecla);
    return () => document.removeEventListener('keydown', tecla);
  });

  const tocarCelda = (i: number) => {
    if (!movil) {
      entrar(i);
      return;
    }
    if (seleccion === i) entrar(i);
    else {
      setSeleccion(i);
      precargar(i);
    }
  };

  /* ── Compra ──────────────────────────────────────────────────────────── */

  const elegirTalla = (p: Par, t: number) => {
    setTallas((x) => ({ ...x, [p.id]: t }));
    setListo(false);
    setMensaje(`Talla ${t} MX elegida.`);
  };

  const volarABolsa = (p: Par) => {
    const boton = btnBolsa.current;
    const desde = simbolo.current;
    if (!boton || !desde) return;
    if (sinMovimiento()) {
      boton.animate([{ opacity: 0.4 }, { opacity: 1 }], { duration: 140 });
      return;
    }
    const a = desde.getBoundingClientRect();
    const b = boton.getBoundingClientRect();
    const img = document.createElement('img');
    img.src = src(p.id, 960);
    img.alt = '';
    img.className = s.vueloBolsa;
    img.style.left = `${a.left + a.width / 2 - 45}px`;
    img.style.top = `${a.top + a.height / 2 - 30}px`;
    document.body.append(img);
    const dx = b.left + b.width / 2 - (a.left + a.width / 2);
    const dy = b.top + b.height / 2 - (a.top + a.height / 2);
    const viaje = img.animate(
      [
        { transform: 'translate(0,0) scale(.6)', opacity: 0, offset: 0 },
        { transform: `translate(${dx * 0.15}px, ${Math.min(-60, dy * 0.2)}px) scale(1)`, opacity: 1, offset: 0.22 },
        { transform: `translate(${dx * 0.75}px, ${dy * 0.8 - 35}px) scale(.55)`, opacity: 1, offset: 0.75 },
        { transform: `translate(${dx}px, ${dy}px) scale(.12)`, opacity: 0, offset: 1 },
      ],
      { duration: 680, easing: 'cubic-bezier(.2,.65,.25,1)', fill: 'forwards' },
    );
    viaje.finished.then(
      () => {
        img.remove();
        boton.animate([{ transform: 'scale(1)' }, { transform: 'scale(1.12)' }, { transform: 'scale(1)' }], { duration: 300 });
      },
      () => img.remove(),
    );
  };

  const agregar = (p: Par) => {
    const t = tallas[p.id];
    if (t === undefined) {
      setMensaje('Elige una talla para agregar el par a la bolsa.');

      return;
    }

    setBolsa((b) => {
      const ya = b.find((l) => l.id === p.id && l.talla === t);
      if (ya) return b.map((l) => (l === ya ? { ...l, cantidad: Math.min(l.cantidad + 1, 9) } : l));
      return [...b, { id: p.id, talla: t, cantidad: 1 }];
    });
    setListo(true);
    setMensaje(`${p.modelo}, talla ${t} MX, agregado a la bolsa.`);
    setAviso(`Agregado a la bolsa: ${p.modelo} ${p.colorway}, talla ${t} MX.`);
    volarABolsa(p);
    window.setTimeout(() => setListo(false), 1800);
  };

  const cantidad = (l: Linea, paso: number) =>
    setBolsa((b) =>
      b.flatMap((x) => {
        if (x !== l) return [x];
        const n = x.cantidad + paso;
        return n < 1 ? [] : [{ ...x, cantidad: Math.min(n, 9) }];
      }),
    );

  const piezas = bolsa.reduce((n, l) => n + l.cantidad, 0);
  const subtotal = piezas / 100;

  const abrirBolsa = () => {
    setBolsaAbierta(true);
    if (!dlgBolsa.current?.open) dlgBolsa.current?.showModal();
  };
  const cerrarBolsa = () => {
    dlgBolsa.current?.close();
    setBolsaAbierta(false);
  };
  const finalizar = () => {
    const form = document.querySelector<HTMLFormElement>('#checkout-footwear');
    if (!form) return;
    const items = form.elements.namedItem('lineas') as HTMLInputElement;
    items.value = JSON.stringify(bolsa.map(l => ({
      sku: PARES.find(p => p.id === l.id)!.codigo,
      talla: String(l.talla),
      cantidad: l.cantidad,
    })));
    form.submit();
  };

  const enPared = modo === 'pared';
  const fueraDelTelon = (e: React.MouseEvent<HTMLDialogElement>, cerrar: () => void) => {
    if (e.target !== e.currentTarget) return;
    const r = e.currentTarget.getBoundingClientRect();
    if (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom) cerrar();
  };
  const sel = seleccion === null ? null : PARES[seleccion];

  /* Pared: dentro manda la cámara de la ficha; afuera, la mirada al par encendido. */
  const mirando = !movil && !quieto && luz !== null && mirada !== null && (modo === 'pared' || modo === 'vuelta');
  const transformPared = movil
    ? undefined
    : camara && (modo === 'ida' || modo === 'ficha')
      ? camara.transform
      : mirando
        ? encuadre(mirada)
        : undefined;
  const velo = !movil && luz !== null && mirada !== null && modo !== 'ficha';

  return (
    <div className={s.pagina} data-modo={modo}>
      <a className={s.salto} href="#coleccion">Ir a la colección</a>

      <header className={s.barra}>
        <a className={s.marca} href="https://handoff.celyum.com/hackaton" aria-label="CELYUM Footwear. Volver a las experiencias de Celyum">
          <span>CELYUM<b> Footwear</b></span>
        </a>
        <nav className={s.nav} aria-label="Principal">
          {enPared ? (
            <a href="#coleccion" aria-current="page">Colección <sup>12</sup></a>
          ) : (
            <button type="button" onClick={salir} disabled={modo !== 'ficha'}>
              <span aria-hidden="true">←</span> Colección
            </button>
          )}
          <button type="button" onClick={() => dlgNota.current?.showModal()} aria-haspopup="dialog">Nota</button>
        </nav>
        <button ref={btnBolsa} type="button" className={s.btnBolsa} onClick={abrirBolsa} aria-haspopup="dialog">
          Bolsa ({dos(piezas)})<span className={s.oculto}>{piezas === 1 ? ', 1 par' : `, ${piezas} pares`}</span>
        </button>
      </header>

      <main ref={escena} className={s.escena} id="coleccion" tabIndex={-1} aria-label="Colección CELYUM Footwear, doce pares">
        <h1 className={s.oculto}>CELYUM Footwear</h1>

        <div
          ref={pared}
          className={s.pared}
          style={transformPared ? { transform: transformPared } : undefined}
          inert={!enPared}
          onPointerLeave={() => encender(null)}
        >
          {/* El foco: alrededor del par encendido la pared se apaga un poco. */}
          {!movil && mirada && (
            <span
              className={s.velo}
              data-on={velo ? '' : undefined}
              aria-hidden="true"
              style={{ transform: `translate3d(${mirada.x}px, ${mirada.y}px, 0)` }}
            />
          )}
          {PARES.map((p, i) => {
            const encendida = movil ? (luz ?? seleccion) === i : luz === i;
            return (
              <button
                key={p.id}
                ref={(el) => {
                  celdas.current[i] = el;
                }}
                type="button"
                className={`${s.celda} ${encendida ? s.encendida : ''}`}
                aria-pressed={movil ? seleccion === i : undefined}
                aria-label={`${dos(i + 1)}. ${p.marca}, ${p.modelo}, ${p.colorway}. ${movil && seleccion !== i ? 'Seleccionar' : 'Ver de cerca'}`}
                onPointerEnter={(e) => e.pointerType === 'mouse' && encender(i)}
                onPointerMove={(e) => e.pointerType === 'mouse' && luz !== i && encender(i)}
                onPointerDown={() => encender(i)}
                onPointerCancel={() => movil && encender(null)}
                onFocus={(e) => e.currentTarget.matches(':focus-visible') && encender(i)}
                onBlur={() => encender(null)}
                onClick={() => {
                  tocarCelda(i);
                  if (movil) setLuz(null);
                }}
              >
                <span className={s.foto}>
                  {/* En el escritorio la foto ya está en la pared; el recuadro
                      sólo se pinta en el teléfono, donde la pared va en dos columnas. */}
                  {movil && (
                    <img
                      src={src(p.id, 960)}
                      srcSet={`${src(p.id, 960)} 960w, ${src(p.id, 1920)} 1920w`}
                      sizes="50vw"
                      alt=""
                      draggable={false}
                      fetchPriority={i < 4 ? 'high' : undefined}
                    />
                  )}
                  <span className={s.luz} aria-hidden="true" />
                </span>
                <span className={s.rotulo} aria-hidden="true">
                  {p.modelo}
                  <small>{dos(i + 1)} / {p.marca}</small>
                </span>
                <span className={s.meta} aria-hidden="true">
                  <span>{p.modelo}</span>
                  <small>{precio(0.01)}</small>
                </span>
              </button>
            );
          })}
        </div>

        {/* La foto nítida del par con su repisa encendida, del tamaño donde
            termina la cámara; viajar() la lleva desde la repisa. */}
        {par && camara && !movil && (
          <span
            ref={foco}
            className={s.foco}
            style={{ left: camara.l, top: camara.t, width: camara.w, height: camara.h }}
          >
            <img
              className={s.destino}
              src={src(par.id, 1920)}
              alt={`${par.marca} ${par.modelo} ${par.colorway}, de perfil sobre su repisa de travertino.`}
              decoding="sync"
              draggable={false}
            />
            <span className={s.focoVelo} aria-hidden="true" />
            <span className={`${s.luz} ${s.luzFicha}`} aria-hidden="true" />
          </span>
        )}

        {par && activo !== null && (
          <section className={s.producto} aria-labelledby="par-titulo">
            <div className={s.encabezado}>
              <p className={s.kicker}>{par.marca} / {dos(activo + 1)}</p>
              <h1 id="par-titulo" ref={titulo} tabIndex={-1}>{par.modelo}</h1>
              <p>{par.nota}</p>
            </div>

            <span className={s.fotoMovil}>
              <img
                ref={fotoMovil}
                src={src(par.id, 960)}
                srcSet={`${src(par.id, 960)} 960w, ${src(par.id, 1920)} 1920w`}
                sizes="100vw"
                alt={movil ? `${par.marca} ${par.modelo} ${par.colorway}, de perfil sobre su repisa de travertino.` : ''}
              />
              <span className={`${s.luz} ${s.luzFicha}`} aria-hidden="true" />
            </span>

            <div className={s.plano}>
              <div className={s.compraCabeza}>
                <p className={s.color}>{par.colorway}</p>
                <p className={s.precio}>{precio(0.01)}</p>
              </div>
              <fieldset className={s.talla}>
                <legend>Talla MX <span>en centímetros</span></legend>
                <div className={s.tallasGrid}>
                  {TALLAS.map(t => <label key={t}>
                    <input type="radio" name="talla" value={t} checked={tallaPar === t}
                      disabled={par.agotadas.includes(t)} onChange={() => elegirTalla(par,t)} />
                    <span>{t}</span>
                  </label>)}
                </div>
              </fieldset>
              <button
                type="button"
                className={`${s.agregar} ${listo ? s.agregado : ''}`}
                disabled={tallaPar === undefined}
                onClick={() => agregar(par)}
              >
                <span className={s.agregarTexto}>
                  <span>{listo ? 'En tu bolsa' : 'Agregar a la bolsa'}</span>

                </span>
                <span ref={simbolo} className={s.simbolo}><IconoBolsa /></span>
              </button>
              <p className={s.mensaje} role="status" aria-live="polite">{mensaje}</p>

              <details className={s.mas}>
                <summary>Detalles del par</summary>
                <p>Estilo {par.codigo}</p>
                <ul>
                  {par.materiales.map((m) => <li key={m}>{m}</li>)}
                </ul>
                <p>Precio de prueba CoDi por par. Sin envío físico.</p>
              </details>
            </div>
          </section>
        )}
      </main>

      {movil && sel && enPared && (
        <aside className={s.dock} aria-label="Par seleccionado">
          <div>
            <p>{sel.modelo}</p>
            <span>{sel.colorway} / {precio(0.01)}</span>
          </div>
          <button type="button" onClick={() => seleccion !== null && entrar(seleccion)}>Ver par</button>
        </aside>
      )}

      <footer className={s.pie}>
        <span className={s.edicion} aria-hidden="true" />
        <p role="status">{enPared ? 'Pasa el cursor para iluminar. Elige un par para verlo.' : ''}</p>
        <button type="button" onClick={() => dlgNota.current?.showModal()} aria-haspopup="dialog">
          Acerca de esta tienda <span aria-hidden="true">↗</span>
        </button>
      </footer>

      {/* ── Nota de la tienda ── */}
      <dialog ref={dlgNota} className={s.notaDlg} aria-labelledby="nota-titulo" onClick={(e) => fueraDelTelon(e, () => dlgNota.current?.close())}>
        <button type="button" className={s.cerrar} onClick={() => dlgNota.current?.close()} aria-label="Cerrar la nota">
          Cerrar <span aria-hidden="true">×</span>
        </button>
        <p className={s.kicker}>CELYUM FOOTWEAR / NOTA</p>
        <h2 id="nota-titulo">Doce pares reales.<br />Una sola pared.</h2>
        <p>Los doce modelos, sus colorways y sus códigos de estilo son reales. Cada uno descansa en su repisa de la misma pared, con la misma luz, para que la tienda se lea como un solo cuarto.</p>
        <div className={s.pasos}>
          <span>01 / RECORRE LA PARED</span>
          <span>02 / ELIGE TU PAR</span>
          <span>03 / HAZLO TUYO</span>
        </div>
        <p className={s.letraChica}>
          CELYUM Footwear permite probar CoDi con un pago real de un centavo por par. Los modelos y sus nombres son de sus
          respectivas marcas, con las que Celyum no tiene relación. Las fotos son ilustrativas, generadas por computadora.
          Las tallas son de demostración. No se envía calzado.
        </p>
        <div className={s.notaAcciones}>
          <button type="button" className={s.principal} onClick={() => { dlgNota.current?.close(); if (modo === 'ficha') salir(); else escena.current?.focus({ preventScroll: true }); }}>
            Ver la colección <span aria-hidden="true">↗</span>
          </button>
          <a href="https://handoff.celyum.com/hackaton">Todas las experiencias</a>
        </div>
      </dialog>

      {/* ── Bolsa ── */}
      <dialog
        ref={dlgBolsa}
        className={s.bolsa}
        aria-labelledby="bolsa-titulo"
        onClose={() => setBolsaAbierta(false)}
        onClick={(e) => fueraDelTelon(e, cerrarBolsa)}
      >
        {bolsaAbierta && (
          <>
            <div className={s.bolsaCabeza}>
              <h2 id="bolsa-titulo">TU BOLSA</h2>
              <button type="button" className={s.cerrar} onClick={cerrarBolsa} aria-label="Cerrar bolsa">×</button>
            </div>

            {bolsa.length === 0 ? (
              <p className={s.bolsaVacia}>Tu bolsa está vacía.</p>
            ) : (
              <>
                <ul className={s.lineas}>
                  {bolsa.map((l) => {
                    const p = PARES.find((x) => x.id === l.id)!;
                    return (
                      <li key={`${l.id}-${l.talla}`}>
                        <img src={src(p.id, 960)} alt="" />
                        <div>
                          <p className={s.lineaModelo}>{p.modelo}</p>
                          <p className={s.lineaColor}>{l.talla} MX / {p.colorway}</p>
                          <p className={s.lineaPrecio}>{precio(l.cantidad / 100)}</p>
                          <div className={s.contador}>
                            <button type="button" onClick={() => cantidad(l, -1)} aria-label={l.cantidad === 1 ? `Quitar ${p.modelo} de la bolsa` : `Quitar un par de ${p.modelo}`}>−</button>
                            <span aria-label={`Cantidad: ${l.cantidad}`}>{l.cantidad}</span>
                            <button type="button" onClick={() => cantidad(l, 1)} disabled={l.cantidad >= 9} aria-label={`Agregar otro par de ${p.modelo}`}>+</button>
                            <button type="button" className={s.quitar} onClick={() => setBolsa((b) => b.filter((x) => x !== l))} aria-label={`Quitar ${p.modelo}, talla ${l.talla}`}>Quitar</button>
                          </div>
                        </div>
                      </li>
                    );
                  })}
                </ul>
                <p className={s.subtotal}><span>Subtotal</span><span>{precio(subtotal)}</span></p>
                <p className={s.bolsaNota}>Prueba CoDi · $0.01 MXN por par · Sin envío físico.</p>
                <button type="button" className={s.pagar} onClick={finalizar}>Continuar a WooCommerce</button>
              </>
            )}
          </>
        )}
      </dialog>

      <p className={s.oculto} role="status" aria-live="polite">{aviso}</p>
    </div>
  );
}
