// Removes every image/texture from a GLB (logos are excluded from CC-BY model licences) and repacks the binary chunk.
// Usage: node scripts/strip-glb-images.mjs in.glb out.glb
import {readFileSync, writeFileSync} from 'node:fs';

const [input, output] = process.argv.slice(2);
const glb = readFileSync(input);
if (glb.readUInt32LE(0) !== 0x46546c67) throw new Error('not a GLB');
const jsonLength = glb.readUInt32LE(12);
const json = JSON.parse(glb.subarray(20, 20 + jsonLength).toString('utf8'));
const binStart = 20 + jsonLength + 8;
const bin = glb.subarray(binStart, binStart + glb.readUInt32LE(20 + jsonLength));

const dropViews = new Set((json.images ?? []).map(image => image.bufferView).filter(v => v !== undefined));
for (const material of json.materials ?? []) {
  const pbr = material.pbrMetallicRoughness ?? {};
  delete pbr.baseColorTexture; delete pbr.metallicRoughnessTexture;
  delete material.normalTexture; delete material.occlusionTexture; delete material.emissiveTexture;
}
delete json.images; delete json.textures; delete json.samplers;

// Repack the kept buffer views, 4-byte aligned, and remap accessor references.
const chunks = [], remap = new Map();
let offset = 0;
json.bufferViews.forEach((view, index) => {
  if (dropViews.has(index)) return;
  const bytes = bin.subarray(view.byteOffset ?? 0, (view.byteOffset ?? 0) + view.byteLength);
  const pad = (4 - (offset % 4)) % 4;
  if (pad) { chunks.push(Buffer.alloc(pad)); offset += pad; }
  remap.set(index, remap.size);
  chunks.push(bytes);
  view.byteOffset = offset; offset += bytes.length;
});
json.bufferViews = json.bufferViews.filter((_, index) => !dropViews.has(index));
for (const accessor of json.accessors) if (accessor.bufferView !== undefined) accessor.bufferView = remap.get(accessor.bufferView);
const binOut = Buffer.concat([...chunks, Buffer.alloc((4 - (offset % 4)) % 4)]);
json.buffers = [{byteLength: binOut.length}];

let jsonOut = Buffer.from(JSON.stringify(json), 'utf8');
jsonOut = Buffer.concat([jsonOut, Buffer.alloc((4 - (jsonOut.length % 4)) % 4, 0x20)]);
const header = Buffer.alloc(12);
header.writeUInt32LE(0x46546c67, 0); header.writeUInt32LE(2, 4);
header.writeUInt32LE(12 + 8 + jsonOut.length + 8 + binOut.length, 8);
const chunkHeader = (length, type) => { const b = Buffer.alloc(8); b.writeUInt32LE(length, 0); b.writeUInt32LE(type, 4); return b; };
writeFileSync(output, Buffer.concat([header, chunkHeader(jsonOut.length, 0x4e4f534a), jsonOut, chunkHeader(binOut.length, 0x004e4942), binOut]));
console.log(`stripped ${dropViews.size} image(s): ${glb.length} -> ${12 + 8 + jsonOut.length + 8 + binOut.length} bytes`);
