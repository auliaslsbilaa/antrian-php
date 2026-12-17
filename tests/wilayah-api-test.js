// Jalankan pada Apache lokal. Tidak ada request ke layanan luar dari skrip ini.
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const dir = path.join(__dirname, '../storage/cache/wilayah/v2');
const meta = require(path.join(dir, 'metadata.json'));
const block = key => JSON.parse(fs.readFileSync(path.join(dir, key+'-'+meta.files[key]+'.json')));
const base = new URL(process.argv[2] || 'http://localhost:8080/antrian-php/');
assert.ok(['localhost','127.0.0.1'].includes(base.hostname));
let requests = 0;
async function call(query, status=200, method='GET') {
  const res = await fetch(new URL('api/wilayah.php?'+query, base),{method,redirect:'error'});
  assert.equal(res.status, status,query);
  assert.ok(res.headers.get('content-type').includes('application/json'));
  const rows = await res.json();
  if (status !== 200) assert.ok(rows.error);
  else requests++;
  return rows;
}
async function main(){
  await call('level=regencies&parent=12.01',400);
  await call('level=bad',400);
  await call('level[]=villages',400);
  await call('level=villages&parent=12.99.99',404);
  await call('level=regencies&parent=99',404);
  await call('level=provinces',405,'POST');
  const provinces = await call('level=provinces');
  assert.deepEqual(provinces,block('provinces'));
  const todo = [...provinces];
  const counts = {provinces:provinces.length,regencies:0,districts:0,villages:0};
  async function worker() {
    while (todo.length) {
      const {id,name} = todo.shift();
      for (const [parent,expected] of Object.entries(block(id))) {
        const level = ['regencies','districts','villages'][parent.split('.').length-1];
        const rows = await call(new URLSearchParams({level,parent}));
        assert.deepEqual(rows,expected,parent);
        counts[level] += rows.length;
      }
      console.log('PASS',id,name);
    }
  }
  await Promise.all(Array.from({length:4},worker));
  assert.deepEqual(counts,meta.counts);
  console.log('PASS',requests,'daftar + 6 kasus HTTP negatif',JSON.stringify(counts));
}
main().catch(e=>{ console.error(e); process.exitCode=1; });
