"""Writes the Fisch rod picker test vectors from the real rods.csv (live and limited rows): the plain
rows RodPicker::raw() would read, the goal scores built here independently of RodPicker::build(), and
budget/goal/your-rod picks with the expected result worked out here independently of both compute()
twins. rods.test.php checks build() and compute(); rods.test.mjs checks compute() in rod-picker.js.
Usage: python3 rods-make-vectors.py OUT.json   (CI writes it to a temp file)."""
import csv, json, math, os, sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
D = os.path.join(ROOT, 'data', 'fsch')
STATS = ['luck', 'lure', 'control', 'res', 'kg']
GOALS = {'luck': ['luck'], 'speed': ['lure'], 'heavy': ['kg'], 'easy': ['control', 'res'],
         'balanced': ['luck', 'lure', 'control', 'res', 'kg']}
BUY = ('free', 'buy', 'merchant')


def rows(name):
    with open(os.path.join(D, name), newline='', encoding='utf-8') as f:
        return list(csv.DictReader(f))


def n(v):
    return None if v == '' else float(v)


def raw():
    locs = {r['id']: r['name'] for r in rows('locations.csv')}
    out = []
    for r in rows('rods.csv'):
        if r['status'] not in ('live', 'limited'):
            continue
        out.append({'name': r['name'], 'status': r['status'], 'o': r['obtain'], 'c': n(r['cost_cs']),
                    'w': ', '.join(locs[x] for x in sorted(filter(None, r['location_ids'].split('|'))) if x in locs),
                    'luck': n(r['luck_pct']), 'lure': n(r['lure_speed_pct']), 'control': n(r['control']),
                    'res': n(r['resilience_pct']), 'kg': n(r['max_kg']), 'inf': r['max_kg_unlimited'] == 'TRUE'})
    out.sort(key=lambda r: r['name'].encode())
    return out


def stat(r, k):
    if k == 'kg' and r['inf']:
        return math.inf
    return r[k]


def build(rw):
    pool = [i for i, r in enumerate(rw) if r['status'] == 'live' and r['o'] in BUY and r['c'] is not None]
    vals = {k: [stat(rw[i], k) for i in pool if stat(rw[i], k) is not None] for k in STATS}
    rods = []
    for r in rw:
        pct = {}
        for k in STATS:
            v = stat(r, k)
            pct[k] = None if v is None or not vals[k] else (sum(o < v for o in vals[k]) + sum(o == v for o in vals[k]) / 2) / len(vals[k])
        g = {}
        for goal, keys in GOALS.items():
            g[goal] = None if any(pct[k] is None for k in keys) else sum(pct[k] for k in keys) / len(keys)
        rods.append({k: r[k] for k in ('name', 'o', 'c', 'w', 'luck', 'lure', 'control', 'res', 'kg', 'inf')} | {'g': g})
    return {'rods': rods, 'pool': pool}


def compute(data, budget, goal, have):
    rods = data['rods']
    cand = [i for i in data['pool'] if rods[i]['g'][goal] is not None]
    left = len(data['pool']) - len(cand)
    afford = sorted((i for i in cand if rods[i]['c'] <= budget), key=lambda i: (-rods[i]['g'][goal], rods[i]['c'], rods[i]['name'].encode()))
    best = afford[0] if afford else None
    floor = -1 if best is None else rods[best]['g'][goal]
    hs = None if have is None else rods[have]['g'][goal]
    keep = hs is not None and (best is None or hs >= floor)
    if hs is not None and hs > floor:
        floor = hs
    better = [i for i in cand if rods[i]['c'] > budget and rods[i]['g'][goal] > floor]
    nxt = min(better, key=lambda i: (rods[i]['c'], -rods[i]['g'][goal], rods[i]['name'].encode())) if better else None
    return {'best': best, 'top': afford[:5], 'next': nxt, 'need': 0 if nxt is None else rods[nxt]['c'] - budget,
            'keep': keep, 'left': left}


rw = raw()
data = build(rw)
names = [r['name'] for r in data['rods']]
haves = [None] + [names.index(x) for x in ('Flimsy Rod', 'Lucky Rod', 'Fortune Rod', 'Kings Rod', 'Steady Rod', 'Rod Of The Depths', 'Dreambreaker', 'Webweaver Rod') if x in names]
cases = []
for budget in (0, 299, 300, 4500, 11000, 50000, 99999, 250000, 750000, 1e6, 5e6, 1e9):
    for goal in GOALS:
        for have in haves:
            cases.append({'pick': {'budget': budget, 'goal': goal, 'have': -1 if have is None else have},
                          'expect': compute(data, budget, goal, have)})
json.dump({'raw': rw, 'data': data, 'cases': cases}, open(sys.argv[1], 'w'), allow_nan=True)
print(len(rw), 'rods,', len(data['pool']), 'in the pool,', len(cases), 'cases')
