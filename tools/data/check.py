"""Checks the bundled game data in data/<game>/ before it deploys (UO-67).

Usage: python3 tools/data/check.py   (CI runs it; exit 1 on any error)
Per CSV: it parses, every row has the header's column count, ids are unique and look like
GAME-ENT-0001, slugs are unique per file, and every *_id value that looks like an id points at
a record of the same game. approvals.json must be valid JSON. The importer does the full
validation on the server; this only stops broken files before they reach main.
provenance.csv rows may only cite the wiki, Roblox or the developer's own channels: a second
row there turns a value into "Matches 2 sources", and fan or guide sites never count.
"""
import csv
import glob
import json
import os
import re
import sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
ID = re.compile(r'^[A-Z0-9]+-[A-Z]{3}-\d{4}$')
# Sites a provenance row may cite. Add a developer channel here only when _meta.csv lists it.
PRV_SITES = ('fandom.com', 'roblox.com')
errors = []

for game_dir in sorted(glob.glob(os.path.join(ROOT, 'data', '*', ''))):
    game = os.path.basename(os.path.dirname(game_dir))
    ids = set()
    tables = {}
    for path in sorted(glob.glob(os.path.join(game_dir, '*.csv'))):
        name = os.path.relpath(path, ROOT)
        try:
            with open(path, encoding='utf-8', newline='') as f:
                rows = list(csv.reader(f))
        except (UnicodeDecodeError, csv.Error) as e:
            errors.append(f'{name}: cannot parse: {e}')
            continue
        if not rows:
            errors.append(f'{name}: empty file')
            continue
        head = rows[0]
        if len(set(head)) != len(head):
            errors.append(f'{name}: duplicate column names')
        tables[name] = (head, rows[1:])
        if 'id' not in head:
            continue
        i = head.index('id')
        slug = head.index('slug') if 'slug' in head else None
        slugs = set()
        for n, r in enumerate(rows[1:], start=2):
            if not any(c.strip() for c in r):
                continue
            if len(r) != len(head):
                errors.append(f'{name} row {n}: {len(r)} columns, header has {len(head)}')
                continue
            rid = r[i].strip()
            if not ID.match(rid):
                errors.append(f'{name} row {n}: bad id {rid!r}')
            elif rid in ids:
                errors.append(f'{name} row {n}: duplicate id {rid}')
            ids.add(rid)
            if slug is not None and r[slug].strip():
                if r[slug] in slugs:
                    errors.append(f'{name} row {n}: duplicate slug {r[slug]!r}')
                slugs.add(r[slug])
    for name, (head, rows) in tables.items():
        refs = [k for k, h in enumerate(head) if h.endswith('_id') and h != 'id']
        for n, r in enumerate(rows, start=2):
            if len(r) != len(head):
                continue
            for k in refs:
                for v in re.split(r'[,|;\s]+', r[k].strip()):
                    if ID.match(v) and v not in ids:
                        errors.append(f'{name} row {n}: {head[k]} points at unknown id {v}')
    prv = tables.get(os.path.join('data', game, 'provenance.csv'))
    meta = tables.get(os.path.join('data', game, '_meta.csv'))
    official = set()
    if meta and 'key' in meta[0] and 'value' in meta[0]:
        for r in meta[1]:
            if len(r) == len(meta[0]) and r[meta[0].index('key')] == 'official_channels':
                official = {re.sub(r'^www\.', '', re.sub(r'^https?://', '', u).split('/')[0]) for u in r[meta[0].index('value')].split('|') if u.strip()}
    if prv and 'source_url' in prv[0]:
        k = prv[0].index('source_url')
        for n, r in enumerate(prv[1], start=2):
            if len(r) != len(prv[0]) or not r[k].strip():
                continue
            host = re.sub(r'^www\.', '', re.sub(r'^https?://', '', r[k].strip()).split('/')[0].lower())
            if host not in official and not any(host == s or host.endswith('.' + s) for s in PRV_SITES):
                errors.append(f'data/{game}/provenance.csv row {n}: source {host} is not the wiki, Roblox or an official channel')
    # An egg that only a fusion makes must not say it spawns in a biome (F1-A, 2026-12-25).
    t = {k: [dict(zip(h, r)) for r in rs if len(r) == len(h)] for k in ('pet_sources', 'egg_drops', 'eggs')
         for h, rs in [tables.get(os.path.join('data', game, k + '.csv'), ([], []))]}
    fused = {r['pet_id'] for r in t['pet_sources'] if r.get('source_kind') == 'fusion' and r.get('status') == 'live'}
    egg_by_id = {r['id']: r for r in t['eggs']}
    for r in t['egg_drops']:
        e = egg_by_id.get(r.get('egg_id'), {})
        if r.get('pet_id') in fused and e.get('obtain_method') == 'biome_spawn' and not e.get('spawn_chance_prob'):
            errors.append(f'data/{game}/eggs.csv: {e["id"]} says it spawns, but its pet comes from fusion and it has no spawn chance')
    ap = os.path.join(game_dir, 'approvals.json')
    if os.path.exists(ap):
        try:
            json.load(open(ap, encoding='utf-8'))
        except ValueError as e:
            errors.append(f'{os.path.relpath(ap, ROOT)}: invalid JSON: {e}')



def permanent(pet, drops, eggs, bios, sources):
    """Twin of Insights::permanent(): live, and a live egg from a live zone or the lab, or a
    fusion/ritual/lab/other source. Event-zone-only pets and pets with no known source are not."""
    if pet['status'] != 'live':
        return False
    for d in drops.get(pet['id'], []):
        e = eggs.get(d['egg_id'])
        if d['status'] != 'live' or not e or e['status'] != 'live':
            continue
        if e['obtain_method'] == 'lab':
            return True
        if e['obtain_method'] == 'biome_spawn' and any(bios.get(b, {}).get('status') == 'live' for b in e['biome_ids'].split('|') if b):
            return True
    return any(s['status'] == 'live' and s['source_kind'] in ('fusion', 'ritual', 'lab', 'other') for s in sources.get(pet['id'], []))


def tier_check(cfg_path):
    """UO2-02 (2026-12-08): every live permanent pet that earns at least as much as the lowest
    manually ranked S or A pet must get a tier (manual, or from the config's tier_rule), so the
    tier list and "top earners" never again miss a new top pet."""
    cfg = json.load(open(cfg_path, encoding='utf-8'))
    d = os.path.join(ROOT, 'data', cfg['game_code'].lower())
    if not os.path.exists(os.path.join(d, 'pets.csv')):
        return
    rd = lambda n: list(csv.DictReader(open(os.path.join(d, n), newline='', encoding='utf-8')))
    if 'tier_list_rank' not in rd('pets.csv')[0]:
        return
    pets = rd('pets.csv')
    eggs = {r['id']: r for r in rd('eggs.csv')}
    bios = {r['id']: r for r in rd('biomes.csv')}
    drops, sources = {}, {}
    for r in rd('egg_drops.csv'):
        drops.setdefault(r['pet_id'], []).append(r)
    for r in rd('pet_sources.csv'):
        sources.setdefault(r['pet_id'], []).append(r)
    rule = sorted(((float(v), t) for t, v in cfg.get('tier_rule', {}).items() if isinstance(v, (int, float))), reverse=True)
    inc = lambda p: float(p['base_income_per_s']) if re.match(r'^\d+(\.\d+)?$', p['base_income_per_s'] or '') else None
    floor = [inc(p) for p in pets if p['tier_list_rank'] in ('S', 'A') and inc(p) is not None]
    if not floor:
        return
    floor = min(floor)
    for p in pets:
        v = inc(p)
        if p['tier_list_rank'] or v is None or v < floor or not permanent(p, drops, eggs, bios, sources):
            continue
        if not any(v >= m for m, _ in rule):
            errors.append(f"{os.path.relpath(d, ROOT)}/pets.csv: {p['id']} {p['name']} ({p['base_income_per_s']}/s) is a live permanent pet earning as much as a ranked S/A pet but gets no tier (set tier_list_rank or fix tier_rule in {os.path.relpath(cfg_path, ROOT)})")


for cfg_path in sorted(glob.glob(os.path.join(ROOT, 'modules', 'rbx-data', 'games', '*.json'))):
    tier_check(cfg_path)

if errors:
    print('\n'.join(errors))
    sys.exit(1)
print('ok')
