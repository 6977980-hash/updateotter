"""Writes the Fisch "Where to earn money with your rod" test vectors from the real CSVs in data/fsch:
the compact spot/fish/rod data the tool works on (built here independently of MoneySpots::data()),
and rod/mode/condition picks with the expected spot ranking, worked out here independently of both
compute() twins. money.test.php and money.test.mjs check the twins against it.
Usage: python3 money-make-vectors.py OUT.json   (CI writes it to a temp file)."""
import csv, json, math, os, sys

ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__)))))
D = os.path.join(ROOT, 'data', 'fsch')
DIMS = [('time_of_day', 'time'), ('weather', 'weather'), ('season', 'season')]
EVERYDAY = 4


def rows(name):
    with open(os.path.join(D, name), newline='', encoding='utf-8') as f:
        return list(csv.DictReader(f))


def split(v):
    return [x for x in (v or '').split('|') if x]


def num(v):
    return None if v == '' else float(v)


def build():
    locs = {r['id']: r for r in rows('locations.csv')}
    rar = {r['id']: r for r in rows('rarities.csv')}
    # Event-only rarities from the game config (Fisch: Apex Hunt fish) are left out of the tool (UO2-03).
    with open(os.path.join(ROOT, 'modules', 'rbx-data', 'games', 'fisch.json'), encoding='utf-8') as fh:
        event = json.load(fh)['entities']['FSH'].get('event_rarities', {})
    fish = [r for r in rows('fish.csv') if r['status'] == 'live' and r['rarity_id'] not in event]
    count = {}
    for f in fish:
        for lid in split(f['location_ids']):
            if lid in locs and locs[lid]['status'] == 'live':
                count[lid] = count.get(lid, 0) + 1
    spots = sorted(count, key=lambda lid: (-count[lid], locs[lid]['name']))
    ix = {lid: i for i, lid in enumerate(spots)}
    out = []
    for f in fish:
        l = sorted(ix[lid] for lid in split(f['location_ids']) if lid in ix)
        if not l:
            continue
        r = rar.get(f['rarity_id'])
        row = {'name': f['name'], 'ro': int(r['sort_order']) if r else 0, 'l': l}
        for field, key in DIMS:
            vals = split(f[field])
            row[key] = ([] if 'Any' in vals else vals) if vals else None
        row['mn'] = num(f['weight_min_kg'])
        row['bs'] = f['bait_rule'] == 'specific'
        if f['value_per_kg'] and f['weight_avg_kg']:
            row['v'] = float(math.floor(float(f['value_per_kg']) * float(f['weight_avg_kg']) + 0.5))
        else:
            row['v'] = None
        out.append(row)
    rods = []
    for r in rows('rods.csv'):
        if r['status'] in ('live', 'limited'):
            rods.append({'name': r['name'], 'luck': num(r['luck_pct']), 'lure': num(r['lure_speed_pct']),
                         'kg': num(r['max_kg']), 'inf': r['max_kg_unlimited'] == 'TRUE'})
    rods.sort(key=lambda r: r['name'].encode())
    return {'spots': [{'name': locs[s]['name']} for s in spots], 'fish': out, 'rods': rods}


def expect(data, pick):
    rod = data['rods'][pick['rod']] if 0 <= pick['rod'] < len(data['rods']) else None
    limit = None if rod is None or rod['inf'] or rod['kg'] is None else rod['kg']
    sp = [{'spot': i, 'n': 0, 'blocked': 0, 'vals': [], 'top': None} for i in range(len(data['spots']))]
    for fi, f in enumerate(data['fish']):
        if any(f[k] is not None and pick[k] and f[k] and pick[k] not in f[k] for _, k in DIMS):
            continue
        can = limit is None or f['mn'] is None or f['mn'] <= limit
        for i in f['l']:
            s = sp[i]
            if not can:
                s['blocked'] += 1
                continue
            s['n'] += 1
            if f['v'] is None:
                continue
            t = s['top']
            if t is None or f['v'] > data['fish'][t]['v'] or (f['v'] == data['fish'][t]['v'] and f['name'].encode() < data['fish'][t]['name'].encode()):
                s['top'] = fi
            if 1 <= f['ro'] <= EVERYDAY and not f['bs']:
                s['vals'].append(f['v'])
    out = []
    for s in sp:
        if s['n'] == 0 and s['blocked'] == 0:
            continue
        tot = 0.0
        for v in s['vals']:
            tot += v
        out.append({'spot': s['spot'], 'n': s['n'], 'blocked': s['blocked'],
                    'steady': tot / len(s['vals']) if len(s['vals']) >= 2 else None,
                    'top': s['top'], 'topv': None if s['top'] is None else data['fish'][s['top']]['v']})

    def key(k):
        return lambda r: (r[k] is None, -(r[k] or 0), -r['n'], data['spots'][r['spot']]['name'].encode())
    st = sorted(out, key=key('steady'))
    tp = sorted(out, key=key('topv'))
    rows_ = tp if pick['mode'] == 'top' else st
    return {'spots': [r['spot'] for r in rows_], 'rows': rows_[:12],
            'steady': st[0]['spot'] if st and st[0]['steady'] is not None else None,
            'top': tp[0]['spot'] if tp and tp[0]['topv'] is not None else None}


data = build()
assert len(data['spots']) > 10 and len(data['fish']) > 300 and len(data['rods']) > 50, 'Fisch data looks empty'
names = [r['name'] for r in data['rods']]
rods = [-1] + [names.index(n) for n in ('Flimsy Rod', 'Training Rod', 'Plastic Rod', 'Carbon Rod', 'Lucky Rod', 'Fortune Rod', 'Steady Rod', 'Rod Of The Depths', 'Kings Rod', 'Duskwire') if n in names]
picks = [('', '', ''), ('Night', 'Rain', 'Winter'), ('Day', 'Clear', 'Summer'), ('', 'Foggy', '')]
cases = []
for rod in rods:
    for mode in ('steady', 'top'):
        for t, w, s in picks:
            pick = {'rod': rod, 'mode': mode, 'time': t, 'weather': w, 'season': s}
            cases.append({'pick': pick, 'expect': expect(data, pick)})
with open(sys.argv[1], 'w', encoding='utf-8') as f:
    json.dump({'data': data, 'cases': cases}, f, ensure_ascii=False)
print(len(cases), 'money spot cases written')
