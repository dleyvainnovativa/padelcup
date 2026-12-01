// Mirrors RankingLeaderboard::identityKey + buildBoard grouping/parse to prove
// owner-agnostic merge for admin-managed systems.
const identityKey = (ownerAgnostic) => (r) =>
  r.norm + '|' + (ownerAgnostic ? '' : (r.owner ?? ''));

function buildHumans(rows, ownerAgnostic) {
  const key = identityKey(ownerAgnostic);
  const groups = new Map();
  for (const r of rows) {
    const k = key(r);
    if (!groups.has(k)) groups.set(k, []);
    groups.get(k).push(r);
  }
  // parse each key like PHP buildBoard (strrpos '|')
  return [...groups.entries()].map(([k, grp]) => {
    const sep = k.lastIndexOf('|');
    const norm = sep === -1 ? k : k.slice(0, sep);
    const ownerRaw = sep === -1 ? '' : k.slice(sep + 1);
    const owner = ownerRaw === '' ? null : parseInt(ownerRaw, 10);
    return { norm, owner, points: grp.reduce((s, r) => s + r.points, 0) };
  });
}

// Same person (same normalized name) across two managers (owner 2 and 5), plus a distinct person.
const rows = [
  { norm: 'juan perez', owner: 2, points: 100 },
  { norm: 'juan perez', owner: 5, points: 50 },
  { norm: 'ana ruiz',   owner: 2, points: 70 },
];

let fail = 0;
const ok = (c, m) => { if (!c) { fail++; console.log('FAIL', m); } else console.log('ok  ', m); };

// Normal (owner-scoped): juan perez stays split -> 3 humans.
const normal = buildHumans(rows, false);
ok(normal.length === 3, `normal: 3 separate humans (got ${normal.length})`);
const jpNormal = normal.filter(h => h.norm === 'juan perez');
ok(jpNormal.length === 2, `normal: juan perez split across managers (got ${jpNormal.length})`);
ok(jpNormal.every(h => h.owner !== null), 'normal: owner preserved in key');

// Admin-managed (owner-agnostic): juan perez merges -> 2 humans, 150 pts, owner null.
const global = buildHumans(rows, true);
ok(global.length === 2, `global: juan perez merged -> 2 humans (got ${global.length})`);
const jpGlobal = global.find(h => h.norm === 'juan perez');
ok(jpGlobal && jpGlobal.points === 150, `global: merged points 100+50=150 (got ${jpGlobal && jpGlobal.points})`);
ok(jpGlobal && jpGlobal.owner === null, 'global: owner collapses to null (detail link owner-agnostic)');
ok(global.find(h => h.norm === 'ana ruiz').points === 70, 'global: distinct person unaffected');

console.log(fail ? `\n${fail} FAILURES` : '\nAll owner-agnostic merge cases pass.');
process.exit(fail ? 1 : 0);
