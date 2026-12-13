import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';

const read=locale=>JSON.parse(readFileSync(new URL(`../translations/messages.${locale}.json`,import.meta.url),'utf8'));
const english=read('en');
for(const locale of ['nl','de','fr','it','es','da','no','ar']){
  test(`${locale}: every message and interpolation is present`,()=>{
    const messages=read(locale);
    assert.deepEqual(Object.keys(messages).sort(),Object.keys(english).sort());
    for(const [key,value]of Object.entries(messages)){
      assert.ok(typeof value==='string'&&value.trim(),key);
      assert.deepEqual([...value.matchAll(/%[a-z]+%/g)].map(x=>x[0]).sort(),[...key.matchAll(/%[a-z]+%/g)].map(x=>x[0]).sort(),key);
    }
  });
}
