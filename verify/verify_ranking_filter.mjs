// Mirrors rankingFilter.js norm() + match, proving accent/case-insensitive search.
const norm = (s) => (s || '').normalize('NFD').replace(/[̀-ͯ]/g,'').toLowerCase().trim();
const matches = (name, q) => { q = norm(q); return !q || norm(name).indexOf(q) !== -1; };

const cases = [
  ['Nicolás Cabrera', 'nicolas', true],
  ['Nicolás Cabrera', 'NICOLAS', true],
  ['Nicolás Cabrera', 'nicolás', true],
  ['NIÑO Pérez', 'nino', true],
  ['NIÑO Pérez', 'perez', true],
  ['Ángel Gómez Luna', 'angel gomez', true],
  ['José Martínez', 'jose', true],
  ['Erik Calderon', 'xyz', false],
  ['Iñaki López', 'inaki', true],
  ['Santiago Nuño', 'nuno', true],
  ['  Mauricio  ', 'mauricio', true],
];
let fail = 0;
for (const [name, q, exp] of cases) {
  const got = matches(name, q);
  const ok = got === exp;
  if (!ok) fail++;
  console.log(`${ok?'ok ':'FAIL'}  "${q}" in "${name}" -> ${got} (expected ${exp})`);
}
console.log(fail ? `\n${fail} FAILURES` : '\nAll search cases pass.');
process.exit(fail ? 1 : 0);
