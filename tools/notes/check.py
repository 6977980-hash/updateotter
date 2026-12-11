"""Checks item notes that Claude wrote without a person's review (Ali, 2026-10-26).

Usage: python3 tools/notes/check.py   (CI runs it; exit 1 on any error)

A row whose `notes_reviewed_by` is one of content/author.json `auto_check_ids` (e.g. "auto-check")
counts for indexing (gate I-3) without Ali's review, so CI must prove the note is safe:
- the row is live, has `notes__en` and a `notes_reviewed_on` date;
- the note passes the guides number lint (no hand-typed game numbers, no banned words);
- content/note-facts.json lists at least 2 facts for the record, at least one of them about the
  record itself, and every fact holds in today's CSVs (fact types as in tools/guides/check.py, plus
  ["from_egg", pet, egg]);
- every other pet, egg or biome the note names appears in one of its facts, so each comparison or
  "comes from" claim in the text is backed by a checked fact;
- the note is unique: 5-word-shingle Jaccard < 0.6 against every other note of the same entity,
  the same rule as the PHP gate (Gate\\Similarity).

Notes reviewed by a person (reviewer_ids) skip the checks above, but EVERY note (any reviewer, any
language) gets the whole-game rank check (F13, 2026-12-11, after the Voidseer "joint second-best
earner in the whole game" note went stale): a note may not claim a rank across the whole game,
because new pets change that rank and the page's dynamic rank block already states it. The only
exception is a record listed in RANK_OK, where CI proves the claim against today's CSVs (the record
must have the strict highest value of that column among live and limited rows). Softer rank words
("top earner", "second-best") print a warning so the scope (zone, rarity) can be checked by eye.
"""
import html
import json
import os
import re
import sys

sys.dont_write_bytecode = True
ROOT = os.path.dirname(os.path.dirname(os.path.dirname(os.path.abspath(__file__))))
sys.path.insert(0, os.path.join(ROOT, 'tools', 'guides'))
import check as guides  # noqa: E402

DATE = re.compile(r'^\d{4}-\d{2}-\d{2}$')
NAMED = ('pets', 'eggs', 'biomes', 'fish', 'locations', 'baits')
errors = []
warnings = []

# F13: whole-game rank claims in notes. ERROR: a rank word followed (within one clause) by a
# whole-game scope. "early/late in the game" is about time, not rank, and is skipped.
RANK_GAME = re.compile(
    r"\b(?:(?:second|third|fourth|fifth|2nd|3rd|4th|5th|\d+(?:st|nd|rd|th))[- ](?:best|highest|strongest|top|richest)"
    r"|best|highest|strongest|top|richest|number one|no\. ?1|#1)\b[^.;:!?]{0,40}?\b(?:in|of) (?:the )?(?:whole |entire )?"
    r"(?:game|all pets|every pet|all fish|every fish)\b"
    r"|\b(?:terbaik|tertinggi|terkuat|teratas)\b[^.;:!?]{0,40}?\b(?:di|dalam) (?:seluruh |semua )?game\b",
    re.I)
TIME_GAME = re.compile(r"\b(?:early|earlier|late|later|start|end)\s+(?:in|of) (?:the )?game\b", re.I)
RANK_SOFT = re.compile(r"\b(?:second|third|2nd|3rd)[- ]best\b|\b(?:top|best|highest)[- ]earn(?:er|ers|ing)\b", re.I)
# Records whose note may claim a whole-game rank, because CI proves it: (table, column) where the
# record must hold the strict highest value among live/limited rows of that table.
RANK_OK = {
    'SAE-MUT-0008': ('mutations', 'income_mult'),  # "Rainbow is the strongest colour mutation in the game"
}


def rank_ok(data, rid, table, col):
    """True when record `rid` has the strict highest `col` among live/limited rows of `table`."""
    best, who = None, []
    for r in data.t.get(table, []):
        if r.get('status') not in ('live', 'limited'):
            continue
        try:
            v = float(r.get(col) or '')
        except ValueError:
            continue
        if best is None or v > best:
            best, who = v, [r['id']]
        elif v == best:
            who.append(r['id'])
    return who == [rid]


def rank_check(data, game, r):
    """F13: whole-game rank claims in any note of any reviewer."""
    for col in [c for c in r if c.startswith('notes__')]:
        text = html.unescape(re.sub(r'<[^>]+>', ' ', r.get(col) or ''))
        where = f'{game} {r["id"]} ({r.get("slug")}) {col} [reviewed by {r.get("notes_reviewed_by") or "nobody"}]'
        for m in RANK_GAME.finditer(text):
            if TIME_GAME.search(m.group(0)):
                continue
            if r['id'] in RANK_OK:
                table, c = RANK_OK[r['id']]
                if rank_ok(data, r['id'], table, c):
                    continue
                errors.append(f'{where}: RANK_OK claim no longer holds ({table}.{c} is not the strict highest); rewrite the note: "{m.group(0)}"')
                continue
            errors.append(f'{where}: claims a whole-game rank ("{m.group(0)}"); drop it, the page\'s rank block already gives the live rank')
        for m in RANK_SOFT.finditer(text):
            warnings.append(f'{where}: rank word "{m.group(0)}", check its scope is a zone/rarity and still true')


def shingles(text, k=5):
    words = re.split(r'[^a-z0-9]+', re.sub(r'<[^>]+>', ' ', html.unescape(text)).lower())
    words = [w for w in words if w]
    if not words:
        return set()
    if len(words) < k:
        return {' '.join(words)}
    return {' '.join(words[i:i + k]) for i in range(len(words) - k + 1)}


def jaccard(a, b):
    if not a and not b:
        return 1.0
    inter = len(a & b)
    union = len(a) + len(b) - inter
    return inter / union if union else 0.0


def fact(data, f):
    if f[0] == 'from_egg':
        pet, egg = data.rec('pets', f[1]), data.rec('eggs', f[2])
        ok = any(d['egg_id'] == egg['id'] and d['pet_id'] == pet['id'] for d in data.t.get('egg_drops', []))
        return ok, f'{f[1]} is not in the drops of {f[2]}'
    return data.fact(f)


def named(data, text):
    """Slugs of the pets, eggs, biomes (and Fisch fish, spots, baits) a note names, longest name first so "Fox Egg" is not also "Fox"."""
    names = []
    for kind in NAMED:
        for r in data.slug.get(kind, {}).values():
            for n in [r['name']] + [a.strip() for a in (r.get('aliases') or '').split('|') if a.strip()]:
                names.append((n, kind, r['slug']))
    names.sort(key=lambda x: -len(x[0]))
    low, out = text.lower(), set()
    for n, kind, slug in names:
        rx = re.compile(r'(?<![\w])' + re.escape(n.lower()) + r'(?![\w])')
        if rx.search(low):
            out.add((kind, slug))
            low = rx.sub(' ', low)
    return out


def main():
    author = json.load(open(os.path.join(ROOT, 'content', 'author.json'), encoding='utf-8'))
    auto = {str(v).strip().lower() for v in author.get('auto_check_ids', [])}
    path = os.path.join(ROOT, 'content', 'note-facts.json')
    facts_cfg = json.load(open(path, encoding='utf-8')) if os.path.isfile(path) else {}
    checked = 0
    for game, code in guides.GAME_DATA.items():
        if not os.path.isdir(os.path.join(ROOT, 'data', code)):
            continue
        data = guides.Data(code)
        gfacts = facts_cfg.get(game, {})
        for rid in gfacts:
            if rid.startswith('_'):
                continue
            r = data.by_id.get(rid)
            if r is None or (r.get('notes_reviewed_by') or '').strip().lower() not in auto:
                errors.append(f'{game} {rid}: facts listed in note-facts.json, but the record is missing or not "auto-check"')
        for table, rows in data.t.items():
            if not rows or 'notes__en' not in rows[0]:
                continue
            for r in rows:
                rank_check(data, game, r)
            notes = {r['id']: shingles(r['notes__en']) for r in rows if (r.get('notes__en') or '').strip()}
            for r in rows:
                if (r.get('notes_reviewed_by') or '').strip().lower() not in auto:
                    continue
                checked += 1
                where = f'{game} {r["id"]} ({r.get("slug")})'
                text = r.get('notes__en') or ''
                if not text.strip():
                    errors.append(f'{where}: auto-check without notes__en')
                    continue
                if r.get('status') not in guides.LIVE:
                    errors.append(f'{where}: auto-check notes on a record that is not live')
                if not DATE.match(r.get('notes_reviewed_on') or ''):
                    errors.append(f'{where}: notes_reviewed_on must be a YYYY-MM-DD date')
                for i in guides.lint(text):
                    errors.append(f'{where}: lint {i}')
                fl = gfacts.get(r['id'], [])
                if len(fl) < 2:
                    errors.append(f'{where}: needs at least 2 facts in content/note-facts.json')
                covered = set()
                for f in fl:
                    try:
                        ok, why = fact(data, f)
                    except (KeyError, IndexError, ValueError, TypeError) as e:
                        errors.append(f'{where}: fact {f}: {e}')
                        continue
                    if not ok:
                        errors.append(f'{where}: fact {f} does not hold ({why}); rewrite the note')
                    covered.update(str(x) for x in f[1:])
                if r.get('slug') not in covered:
                    errors.append(f'{where}: no fact is about this record itself')
                for kind, slug in sorted(named(data, text)):
                    if slug != r.get('slug') and slug not in covered:
                        errors.append(f'{where}: the note names {kind.rstrip("s") if kind != "fish" else kind} "{slug}" but no fact backs it')
                mine = notes[r['id']]
                for oid, other in notes.items():
                    if oid != r['id'] and jaccard(mine, other) >= 0.6:
                        errors.append(f'{where}: note is too close to {oid} (Jaccard >= 0.6)')
    for w in warnings:
        print('warning: ' + w)
    for e in errors:
        print(e)
    print(f'{checked} auto-check note(s), {len(errors)} error(s), {len(warnings)} rank warning(s)')
    return 1 if errors else 0


if __name__ == '__main__':
    sys.exit(main())
