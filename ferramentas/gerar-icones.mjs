// Gera os ícones PNG da assinatura em img/icones/.
// PNG e não SVG porque Gmail e Outlook bloqueiam SVG no corpo do e-mail.
// Desenho: Lucide (ISC) e o X da Tabler (MIT), grade 24, traço 2, como a biblioteca da marca.
// O traço é cinza médio (#718096) de propósito: passa de 3:1 no branco e no fundo escuro,
// então o ícone continua visível quando o Gmail inverte as cores no modo escuro.
// Uso: SHARP_DE=/caminho/de/um/projeto/com/sharp node ferramentas/gerar-icones.mjs
import { createRequire } from "node:module";
import { mkdirSync } from "node:fs";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const AQUI = dirname(fileURLToPath(import.meta.url));
const require = createRequire(process.env.SHARP_DE ? join(process.env.SHARP_DE, "x.js") : import.meta.url);
const sharp = require("sharp");

const TRACO = "#718096";
const ACENTO = "#EE6936";

// cada ícone: [partes normais, parte em laranja]; um trecho em laranja por ícone, regra da marca
const ICONES = {
  email: ['<rect x="2" y="4" width="20" height="16" rx="2"/>', '<path d="m22 7-8.991 5.727a2 2 0 0 1-2.009 0L2 7"/>'],
  telefone: ['<rect width="14" height="20" x="5" y="2" rx="2" ry="2"/>', '<path d="M12 18h.01"/>'],
  local: ['<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/>', '<circle cx="12" cy="10" r="3"/>'],
  site: ['<circle cx="12" cy="12" r="10"/><path d="M2 12h20"/>', '<path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20"/>'],
  linkedin: ['<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect width="4" height="12" x="2" y="9"/>', '<circle cx="4" cy="4" r="2"/>'],
  instagram: ['<rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/>', '<path d="M17.5 6.5h.01"/>'],
  x: ['<path d="M4 4l11.733 16h4.267l-11.733 -16z"/><path d="M4 20l6.768 -6.768"/>', '<path d="M13.228 10.772l6.772 -6.772"/>'],
};

const svg = (normal, acento, corAcento) =>
  `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" width="48" height="48" fill="none" stroke="${TRACO}" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${normal}<g stroke="${corAcento}">${acento}</g></svg>`;

// "marca" leva o trecho laranja; "neutro" é para as outras paletas, onde o laranja não combina
for (const [pasta, cor] of [["marca", ACENTO], ["neutro", TRACO]]) {
  const destino = join(AQUI, "..", "img", "icones", pasta);
  mkdirSync(destino, { recursive: true });
  for (const [nome, [normal, acento]] of Object.entries(ICONES)) {
    await sharp(Buffer.from(svg(normal, acento, cor)), { density: 144 })
      .resize(48, 48)
      .png({ compressionLevel: 9 })
      .toFile(join(destino, `${nome}.png`));
  }
}
console.log("ícones gerados em img/icones/marca e img/icones/neutro");
