#!/usr/bin/env python3
"""Standalone simulation of LeagueImportService parse/preview/commit logic.
Mirrors the PHP so we can validate dedupe, grouping, status + counts without
booting Laravel. No external deps."""
import csv, io, unicodedata, re, sys

def ascii_fold(s):
    return ''.join(c for c in unicodedata.normalize('NFKD', s) if not unicodedata.combining(c))

def normalize(name):  # Player::normalize = lower + trim + ascii + collapse spaces
    s = ascii_fold(name).lower().strip()
    return re.sub(r'\s+', ' ', s)

HEADER_MAP = {
    'equipo':'team','team':'team','escuadra':'team',
    'region':'region','zona':'region','alcance':'region',
    'jugador':'name','nombre':'name','player':'name','name':'name',
    'email':'email','correo':'email','e-mail':'email','mail':'email',
    'telefono':'phone','phone':'phone','tel':'phone','celular':'phone','cel':'phone',
}
def canon(h):
    return HEADER_MAP.get(ascii_fold(h).lower().strip())

def parse(text):
    rows, errors = [], []
    lines = [l for l in re.split(r'\r\n|\r|\n', text.strip())]
    if not lines or (len(lines)==1 and lines[0].strip()==''):
        return {'rows':[], 'errors':['vacío'], 'total':0}
    cmap, lineno, header_done = {}, 0, False
    for raw in lines:
        lineno += 1
        if raw.strip()=='': continue
        data = next(csv.reader([raw]))
        if not header_done:
            cmap = {i:canon(c) for i,c in enumerate(data) if canon(c)}
            present = set(cmap.values())
            missing = {'team','name'} - present
            if missing:
                return {'rows':[], 'errors':['missing cols: '+','.join(sorted(missing))], 'total':0}
            header_done = True
            continue
        def get(key):
            for i,k in cmap.items():
                if k==key:
                    return (data[i] if i < len(data) else '').strip()
            return ''
        team, name = get('team'), get('name')
        if team=='' and name=='': continue
        if team=='': errors.append(f'L{lineno}: falta equipo'); continue
        if name=='': errors.append(f'L{lineno}: falta jugador'); continue
        rows.append({'team':team,'region':get('region') or None,'name':name,
                     'email':get('email') or None,'phone':get('phone') or None})
    return {'rows':rows,'errors':errors,'total':len(rows)}

def preview(existing_teams, system_players, text_rows):
    # existing_teams: {normteam: {'name','region','roster': set(normplayer)}}
    # system_players: set(normplayer) existing anywhere
    teams, totals = {}, dict(teams=0,new_teams=0,players=0,to_add=0,already=0,dupes=0)
    for row in text_rows:
        tk = normalize(row['team'])
        ex = existing_teams.get(tk)
        if tk not in teams:
            teams[tk] = {'name':(ex['name'] if ex else row['team']),
                         'region':(ex['region'] if ex else row['region']),
                         'exists':bool(ex),'players':[],
                         'roster':set(ex['roster']) if ex else set(),'seen':set(),
                         'to_add':0,'already':0}
        pk = normalize(row['name'])
        T = teams[tk]
        if pk in T['seen']:
            T['players'].append((row['name'],'duplicado')); totals['dupes']+=1; continue
        T['seen'].add(pk)
        if pk in T['roster']:
            T['players'].append((row['name'],'en_roster')); T['already']+=1; totals['already']+=1
        else:
            st = 'existente' if pk in system_players else 'nuevo'
            T['players'].append((row['name'],st)); T['to_add']+=1; totals['to_add']+=1
        totals['players']+=1
    for T in teams.values():
        if not T['exists']: totals['new_teams']+=1
        totals['teams']+=1
    return teams, totals

def commit(existing_teams, system_players, text_rows):
    r = dict(teams_created=0,teams_existing=0,players_added=0,players_already=0,rows=0)
    resolved, roster_ids = {}, {}
    # emulate player ids by normalized name; system_players acts as id space
    for row in text_rows:
        tk = normalize(row['team'])
        if tk not in resolved:
            ex = existing_teams.get(tk)
            if ex:
                r['teams_existing']+=1; resolved[tk]=ex
                roster_ids[tk]=set(ex['roster'])
            else:
                r['teams_created']+=1
                resolved[tk]={'name':row['team'],'region':row['region'],'roster':set()}
                existing_teams[tk]=resolved[tk]
                roster_ids[tk]=set()
        pk = normalize(row['name'])
        system_players.add(pk)  # addPlayer create-or-match
        if pk in roster_ids[tk]:
            r['players_already']+=1
        else:
            r['players_added']+=1; roster_ids[tk].add(pk)
        resolved[tk]['roster']=roster_ids[tk]
        r['rows']+=1
    return r

# ---------- test cases ----------
fails = 0
def check(cond, label):
    global fails
    print(("PASS" if cond else "FAIL"), label)
    if not cond: fails += 1

# 1) accent/alias headers + required parse
csv1 = "equipo,región,jugador,email,teléfono\nVeracruz,Golfo,Ana Pérez,ana@x.com,229\nVeracruz,Golfo,Luis Soto,,\nXalapa,Centro,María Ruiz,,"
p1 = parse(csv1)
check(p1['total']==3 and not p1['errors'], "parse: 3 rows, accented headers mapped")

# 2) missing required column
check(parse("nombre,email\nAna,a@x.com")['errors'], "parse: missing 'equipo' -> error")

# 3) row-level errors (missing team / name)
p3 = parse("equipo,jugador\n,Ana\nVeracruz,\nVeracruz,Ana")
check(p3['total']==1 and len(p3['errors'])==2, "parse: bad rows skipped with per-line errors")

# 4) preview grouping + status
existing = {'veracruz': {'name':'Veracruz','region':'Golfo','roster':{normalize('Ana Perez')}}}
system = {normalize('Ana Perez'), normalize('Carlos Diaz')}
rows = parse(csv1)['rows']
teams, totals = preview({k:dict(v, roster=set(v['roster'])) for k,v in existing.items()}, set(system), rows)
vera = teams['veracruz']
statuses = dict(vera['players'])
check(vera['exists'] is True, "preview: Veracruz flagged existing")
check(statuses['Ana Pérez']=='en_roster', "preview: Ana already on roster")
check(statuses['Luis Soto']=='nuevo', "preview: Luis is new player")
check(teams['xalapa']['exists'] is False, "preview: Xalapa flagged new team")
check(totals['to_add']==2 and totals['already']==1 and totals['new_teams']==1, "preview: totals correct")

# 5) within-file duplicate
dup = parse("equipo,jugador\nX,Ana\nX,ana\nX, Ana ")['rows']
_, dt = preview({}, set(), dup)
check(dt['dupes']==2 and dt['to_add']==1, "preview: within-file dupes collapse to 1")

# 6) commit counts
ex2 = {'veracruz': {'name':'Veracruz','region':'Golfo','roster':{normalize('Ana Perez')}}}
sys2 = {normalize('Ana Perez')}
cr = commit(ex2, sys2, rows)
check(cr['teams_created']==1 and cr['teams_existing']==1, "commit: 1 team created, 1 existing")
check(cr['players_added']==2 and cr['players_already']==1, "commit: 2 added, 1 already")

# 7) commit idempotent (re-run same rows -> nothing added)
cr2 = commit(ex2, sys2, rows)
check(cr2['players_added']==0 and cr2['players_already']==3 and cr2['teams_created']==0,
      "commit: re-run is idempotent")

print()
print("ALL GREEN" if fails==0 else f"{fails} FAILURES")
sys.exit(1 if fails else 0)
