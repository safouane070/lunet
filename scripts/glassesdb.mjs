// Builds data/glassesdb.json from the GlassesDB SKU list: family, frame colour and lens colour parsed from each SKU name,
// and keeps only SKUs that GlassesDB confirms. Usage: node scripts/glassesdb.mjs [--verify]
//   (default) rebuild the table, checking every SKU online (sequential, ~1 request per 150 ms)
//   --verify  re-check the existing table; prints GLASSESDB VERIFIED when every SKU is valid and there are > 300
import {readFileSync, writeFileSync} from 'node:fs';

const ROOT = new URL('..', import.meta.url);
const OUT = new URL('data/glassesdb.json', ROOT);
const test = async sku => (await (await fetch(`https://glassesdbcached.jeeliz.com/testSku/${encodeURIComponent(sku)}`)).json()).isValid === true;
const sleep = ms => new Promise(r => setTimeout(r, ms));

// Colour words used in the SKU names (French and English), most specific first.
const FRAME = [
  ['tortoise', /havan|ecaille|tortoise|spotted/], ['gold', /^or$|^or[A-Z]|gold|dore|brass|bronze|cuivre|copper/],
  ['silver', /argent|silver|chrome/], ['gunmetal', /^gun|gunmetal/], ['crystal', /transparent|crystal|^clair$|^clear$/],
  ['black', /noir|black|nero/], ['brown', /marron|brown/], ['blue', /bleu|blue|denim|navy|cyan/], ['red', /^rouge|^red/],
  ['pink', /rose|pink/], ['purple', /violet|purple|lilas/], ['grey', /gris|gray|grey/], ['white', /blanc|white|hite/],
  ['green', /vert|green|greeb/], ['orange', /orange/], ['yellow', /jaune|yellow/],
];
const LENS = [
  ['mirror', /miroir|mirroir|mirror|flash/], ['gradient', /degrade|gradient/], ['green', /vert|green|g15|classique|classic/],
  ['brown', /marron|brown|b15/], ['blue', /bleu|blue|cyan/], ['grey', /gris|gray|grey|smoke|noir|black/],
  ['pink', /rose|pink/], ['purple', /violet|purple|lilas/], ['yellow', /jaune|yellow|amber/], ['orange', /orange/],
  ['clear', /clair|clear|transparent/], ['red', /rouge|red/],
];
const match = (table, text) => table.find(([, re]) => re.test(text))?.[0] ?? null;
const isColour = token => Boolean(match(FRAME, token.toLowerCase()) || match(FRAME, token));

export function parseSku(sku, label = '') {
  const tokens = sku.split('_');
  // The family is the brand plus style tokens, up to the first colour word (frame colour), then the lens words.
  let i = 1;
  while (i < tokens.length && !isColour(tokens[i])) i++;
  if (i >= tokens.length) i = Math.min(2, tokens.length); // no colour words: brand + style
  i = Math.max(1, i);
  const family = tokens.slice(0, i).join('_'); // a colour straight after the brand means the brand is the family
  const frameToken = tokens[i] ?? '';
  const lensText = tokens.slice(i + 1).join('_').toLowerCase();
  const frame = match(FRAME, frameToken) ?? match(FRAME, frameToken.toLowerCase());
  const lensBase = lensText ? match(LENS.filter(([k]) => !['mirror', 'gradient'].includes(k)), lensText) : null;
  return {
    sku, family, label: label.trim(), frame,
    lens: lensBase ?? (frameToken && /miroir|mirror|flash/i.test(frameToken) ? 'grey' : null),
    gradient: /degrade|gradient/.test(lensText), mirror: /miroir|mirroir|mirror|flash/.test(lensText),
  };
}

async function build() {
  const rows = readFileSync(new URL('data/glassesdb-skus.csv', ROOT), 'utf8').trim().split(/\r?\n/).slice(1);
  const out = [];
  for (const row of rows) {
    const comma = row.indexOf(',');
    const sku = row.slice(0, comma).trim(), label = row.slice(comma + 1).replace(/^"|"$/g, '');
    if (!sku) continue;
    let valid = false;
    for (let attempt = 0; attempt < 3 && !valid; attempt++) { try { valid = await test(sku); break; } catch { await sleep(1000); } }
    if (valid) out.push(parseSku(sku, label));
    await sleep(150);
  }
  writeFileSync(OUT, JSON.stringify(out, null, 1) + '\n');
  console.log(`${out.length} of ${rows.length} SKUs valid; ${new Set(out.map(s => s.family)).size} families`);
}

async function verify() {
  const table = JSON.parse(readFileSync(OUT, 'utf8'));
  let bad = 0;
  for (const {sku} of table) { if (!(await test(sku))) { bad++; console.log('INVALID', sku); } await sleep(100); }
  // Control: a SKU that must not exist proves the check can fail.
  if (await test('notASKU_lunet_control')) { console.log('control SKU unexpectedly valid'); process.exit(1); }
  if (bad || table.length <= 300) { console.log(`${bad} invalid, ${table.length} total`); process.exit(1); }
  console.log(`GLASSESDB VERIFIED ${table.length} SKUs`);
}

if (process.argv[1] && import.meta.url.endsWith(process.argv[1].split(/[\\/]/).pop())) {
  await (process.argv.includes('--verify') ? verify() : build());
}
