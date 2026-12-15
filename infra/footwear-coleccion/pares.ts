/* Los doce pares de CELYUM Footwear, en el orden en que desfilan.

   Modelos, colorways y códigos de estilo son reales. El precio sólo aparece
   cuando se vio en pesos en una tienda mexicana (consulta: 25-nov-2026); si no
   se pudo verificar, `precio` queda en null y la ficha lo dice. Nada se
   convierte desde dólares ni se estima. */

export type Par = {
  id: string;
  marca: string;
  modelo: string;
  colorway: string;
  codigo: string;
  silueta: string;
  nota: string;
  materiales: string[];
  precio: number | null;
  /* Qué es ese precio y dónde se vio; o por qué no hay. */
  precioNota: string;
  /* Tallas MX (cm) marcadas como agotadas. La disponibilidad es simulada. */
  agotadas: number[];
};

export const TALLAS = [25, 25.5, 26, 26.5, 27, 27.5, 28, 28.5, 29, 30];

export const PARES: Par[] = [
  {
    id: 'ts-aj1-low',
    marca: 'Jordan × Travis Scott',
    modelo: 'Air Jordan 1 Low OG',
    colorway: 'Reverse Mocha',
    codigo: 'DM7866-162',
    silueta: 'Low · 2022',
    nota: 'El Swoosh al revés que cambió la reventa. Nobuk café sobre piel sail.',
    materiales: ['Nobuk café y piel en tono sail', 'Swoosh invertido sobredimensionado', 'Entresuela con Air encapsulado', 'Suela de hule'],
    precio: null,
    precioNota: 'Par de reventa. Sin precio de referencia verificado en México.',
    agotadas: [25, 28.5, 30],
  },
  {
    id: 'bb-forum',
    marca: 'adidas × Bad Bunny',
    modelo: 'Forum Buckle Low',
    colorway: 'Blue Tint',
    codigo: 'GY9693',
    silueta: 'Low · 2022',
    nota: 'Un Forum inflado, todo en azul hielo, con hebilla y doble lengüeta.',
    materiales: ['Gamuza y piel tono sobre tono', 'Correa con hebilla en el tobillo', 'Doble lengüeta acolchada', 'Suela cupsole de hule'],
    precio: null,
    precioNota: 'Par de reventa. Sin precio de referencia verificado en México.',
    agotadas: [25.5, 29],
  },
  {
    id: 'aj4-black-cat',
    marca: 'Jordan',
    modelo: 'Air Jordan 4 Retro',
    colorway: 'Black Cat',
    codigo: 'FV5029-010',
    silueta: 'Mid · 2025',
    nota: 'Negro de punta a talón. El 4 más buscado volvió en 2025 y se agotó.',
    materiales: ['Nobuk negro con acabados grafito mate', 'Red transpirable y ojales moldeados', 'Unidad Air visible en el talón', 'Suela de hule'],
    precio: 4699,
    precioNota: 'Precio de lanzamiento en Nike SNKRS México (agotado). Hoy sólo se consigue en reventa.',
    agotadas: [26, 27, 27.5, 30],
  },
  {
    id: 'aj1-chicago',
    marca: 'Jordan',
    modelo: 'Air Jordan 1 Retro High OG',
    colorway: 'Chicago «Lost & Found»',
    codigo: 'DZ5485-612',
    silueta: 'High · 2022',
    nota: 'El Chicago de 1985 como si hubiera pasado décadas en una bodega.',
    materiales: ['Piel roja, blanca y negra', 'Collar con acabado craquelado', 'Entresuela sail envejecida con Air encapsulado', 'Suela de hule'],
    precio: null,
    precioNota: 'Par de reventa. Sin precio de referencia verificado en México.',
    agotadas: [25, 26.5],
  },
  {
    id: 'vomero-5',
    marca: 'Nike',
    modelo: 'Zoom Vomero 5',
    colorway: 'Photon Dust / Metallic Silver',
    codigo: 'FN3695-001',
    silueta: 'Running 2000s',
    nota: 'Capas, malla y plata. El corredor de archivo que se volvió uniforme.',
    materiales: ['Malla con superposiciones sintéticas', 'Jaula de TPU en medio pie y talón', 'Amortiguación Zoom Air y espuma Cushlon', 'Suela de hule'],
    precio: 3699,
    precioNota: 'Precio de lista en nike.com/mx.',
    agotadas: [28],
  },
  {
    id: 'air-max-1-86',
    marca: 'Nike',
    modelo: "Air Max 1 '86 OG",
    colorway: 'Big Bubble · White / University Red',
    codigo: 'DQ3989-100',
    silueta: 'Running · 2023',
    nota: 'La burbuja grande del diseño original de 1986, de vuelta.',
    materiales: ['Malla y gamuza', 'Unidad Air visible agrandada', 'Entresuela de poliuretano', 'Suela waffle de hule'],
    precio: null,
    precioNota: 'Ya fuera de catálogo. Sin precio de referencia verificado en México.',
    agotadas: [25, 25.5, 29],
  },
  {
    id: 'samba-og',
    marca: 'adidas',
    modelo: 'Samba OG',
    colorway: 'Cloud White / Core Black',
    codigo: 'B75806',
    silueta: 'Terrace',
    nota: 'De la cancha de fútbol sala a todas las banquetas. El clásico.',
    materiales: ['Piel lisa', 'Puntera en T de gamuza', 'Forro textil', 'Suela de goma tipo gum'],
    precio: 2399,
    precioNota: 'Precio visto en Innvictus.',
    agotadas: [27.5],
  },
  {
    id: 'speedcat',
    marca: 'PUMA',
    modelo: 'Speedcat OG',
    colorway: 'For All Time Red / PUMA White',
    codigo: '398846-02',
    silueta: 'Motorsport',
    nota: 'Bajo, afilado y rojo. Nació en los pits y regresó a la calle.',
    materiales: ['Exterior: 97 % piel de vacuno, 3 % textil', 'Forro y plantilla textiles', 'Talón redondeado de conducción', 'Suela 100 % goma'],
    precio: 2199,
    precioNota: 'Precio de lista en mx.puma.com.',
    agotadas: [25, 30],
  },
  {
    id: 'nb-1906r',
    marca: 'New Balance',
    modelo: '1906R',
    colorway: 'Silver Metallic',
    codigo: 'M1906RA',
    silueta: 'Running 2000s',
    nota: 'Plata sobre malla. Un corredor de fines de los 2000 con actitud de hoy.',
    materiales: ['Malla con superposiciones sintéticas metalizadas', 'Entresuela ABZORB con N-ergy', 'Arco Stability Web', 'Suela de hule'],
    precio: null,
    precioNota: 'Sin precio verificado para este colorway en México.',
    agotadas: [26, 28.5],
  },
  {
    id: 'kayano-14',
    marca: 'ASICS',
    modelo: 'GEL-Kayano 14',
    colorway: 'Cream / Black',
    codigo: '1201A019-108',
    silueta: 'Running 2000s',
    nota: 'Crema, negro y destellos plata. El corredor técnico convertido en ícono.',
    materiales: ['Malla con superposiciones sintéticas', 'Amortiguación GEL en talón y antepié', 'Pieza Trusstic en el arco', 'Suela de hule'],
    precio: null,
    precioNota: 'Sin precio verificado para este colorway en México.',
    agotadas: [25.5, 27],
  },
  {
    id: 'xt-6',
    marca: 'Salomon',
    modelo: 'XT-6',
    colorway: 'Black / Phantom',
    codigo: 'L41086600',
    silueta: 'Trail',
    nota: 'Hecho para ultramaratones de montaña. Adoptado por la ciudad.',
    materiales: ['Malla con refuerzos sintéticos soldados', 'Cierre Quicklace de un tirón', 'Chasis de estabilidad en la entresuela', 'Suela de goma con tacos'],
    precio: 3999,
    precioNota: 'Precio visto en El Palacio de Hierro.',
    agotadas: [29, 30],
  },
  {
    id: 'mexico-66',
    marca: 'Onitsuka Tiger',
    modelo: 'Mexico 66',
    colorway: 'Yellow / Black',
    codigo: '1183C102-751',
    silueta: 'Retro runner',
    nota: 'Nacido rumbo a México 68. Amarillo con franjas negras, inconfundible.',
    materiales: ['Piel lisa', 'Franjas laterales cosidas', 'Lengüeta cruzada en el talón', 'Suela delgada de hule'],
    precio: null,
    precioNota: 'Sin precio verificado para este colorway en México.',
    agotadas: [25, 28],
  },
];
