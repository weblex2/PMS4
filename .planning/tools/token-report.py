#!/usr/bin/env python3
"""Token-Bericht pro GSD-Plan und Task aus Claude-Code-Session-Logs.

Aufruf (auf dem Pi, nicht im Container):
  python3 .planning/tools/token-report.py <session.jsonl | session-id> [--phase 01] [--out DATEI.md]
Ohne Session-Argument: neueste Session unter ~/.claude/projects/*/ mit gsd-executor-Subagents.

Zuordnung: Nachrichten eines gsd-executor-Subagents bis zur ersten Task-Nennung = "(setup)";
danach zählt alles bis einschließlich Commit "Txx: …" zu Txx, der Rest nach dem letzten
Task-Commit zu "(abschluss)" (SUMMARY/STATE).
Gwen/Claude laut Zeile 'Ausführung:' im Blatt (Fallback: gwen-task-Aufruf im Abschnitt).
Gewicht ≈ Kontingent-Verbrauch relativ: input + 1.25*cache_write + 0.1*cache_read + 5*output
(ohne Modellfaktor; Modell steht in eigener Spalte).
"""
import argparse, collections, glob, json, os, re, sys

SHEET_RE = re.compile(r'tasks/(T\d+[a-z]?)\.md')
COMMIT_RE = re.compile(r'commit[^"\']*["\'](T\d+[a-z]?):')
FIELDS = ('input_tokens', 'cache_creation_input_tokens', 'cache_read_input_tokens', 'output_tokens')


def weight(u):
    return (u['input_tokens'] + 1.25 * u['cache_creation_input_tokens']
            + 0.1 * u['cache_read_input_tokens'] + 5 * u['output_tokens'])


def add(acc, usage):
    for k in FIELDS:
        acc[k] += int((usage or {}).get(k) or 0)


def assistant_msgs(path):
    """Assistant-Nachrichten, gestreamte Teilzeilen pro message.id zusammengefasst.
    Liefert (message, True) – zweites Feld nur aus Kompatibilitätsgründen."""
    order, msgs = [], {}
    for line in open(path, encoding='utf-8'):
        try:
            d = json.loads(line)
        except ValueError:
            continue
        if d.get('type') != 'assistant':
            continue
        m = d.get('message') or {}
        mid = m.get('id') or id(m)
        if mid not in msgs:
            order.append(mid)
            msgs[mid] = {'model': m.get('model'), 'usage': m.get('usage'), 'content': []}
        elif m.get('usage'):
            msgs[mid]['usage'] = m['usage']  # letzte Zeile hat die vollständige Usage
        msgs[mid]['content'] += m.get('content') or []
    for mid in order:
        yield msgs[mid], True


REPO = os.path.abspath(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '..'))


def sheet_mode(task):
    """'gwen' / 'claude' aus der Zeile 'Ausführung:' des Blatts, None wenn kein Blatt."""
    for f in glob.glob(f'{REPO}/.planning/phases/*/tasks/{task}.md'):
        for line in open(f, encoding='utf-8'):
            if line.startswith('Ausführung:'):
                return 'gwen' if 'gwen' in line.split(':', 1)[1].split()[0] else 'claude'
    return None


def find_session(arg):
    if arg and os.path.isfile(arg):
        return arg
    pats = glob.glob(os.path.expanduser('~/.claude/projects/*/*.jsonl'))
    if arg:
        pats = [p for p in pats if os.path.basename(p).startswith(arg)]
    cands = []
    for p in pats:
        sub = p[:-6] + '/subagents'
        if any('gsd-executor' in open(m).read() for m in glob.glob(sub + '/*.meta.json')):
            cands.append(p)
    if not cands:
        sys.exit('keine Session mit gsd-executor-Subagents gefunden')
    return max(cands, key=os.path.getmtime)


def main():
    ap = argparse.ArgumentParser()
    ap.add_argument('session', nargs='?')
    ap.add_argument('--phase', default='')
    ap.add_argument('--out')
    a = ap.parse_args()
    sess = find_session(a.session)

    rows_plan, rows_task, other = [], {}, []
    for meta_p in sorted(glob.glob(sess[:-6] + '/subagents/*.meta.json')):
        meta = json.load(open(meta_p))
        desc = meta.get('description', '')
        log = meta_p[:-10] + '.jsonl'
        if not os.path.exists(log):
            continue
        tot, models = collections.Counter(), collections.Counter()
        plan = None
        if meta.get('agentType') == 'gsd-executor':
            mm = re.search(r'plan (\S+)', desc)
            plan = mm.group(1) if mm else desc
            if a.phase and not plan.startswith(a.phase):
                continue
        started, pending, gwen_seen = False, [], False

        def flush(task):
            nonlocal pending, gwen_seen
            if not pending:
                return
            r = rows_task.setdefault((plan, task), [collections.Counter(), False, collections.Counter()])
            for mo_, us_ in pending:
                add(r[0], us_)
                r[2][mo_] += 1
            r[1] = r[1] or sheet_mode(task) == 'gwen' or (not task.startswith('(') and sheet_mode(task) is None and gwen_seen)
            pending, gwen_seen = [], False

        for m, first in assistant_msgs(log):
            commit_ids = []
            if plan:
                for b in m.get('content') or []:
                    if b.get('type') == 'tool_use':
                        s = json.dumps(b.get('input', {}))
                        if not started and (SHEET_RE.search(s) or COMMIT_RE.search(s)):
                            flush('(setup)')
                            started = True
                        if 'gwen-task' in s:
                            gwen_seen = True
                        commit_ids += COMMIT_RE.findall(s)
            if first:
                models[m.get('model', '?')] += 1
                add(tot, m.get('usage'))
                if plan:
                    pending.append((m.get('model', '?'), m.get('usage')))
            if plan and commit_ids:
                flush(commit_ids[-1])
        if plan:
            flush('(setup)' if not started else '(abschluss)')
        model = ','.join(k.replace('claude-', '') for k in models)
        (rows_plan if plan else other).append((plan or f"{meta.get('agentType')}: {desc}", model, tot))

    main_tot, main_models = collections.Counter(), collections.Counter()
    for m, first in assistant_msgs(sess):
        if first:
            add(main_tot, m.get('usage'))
            main_models[m.get('model', '?')] += 1

    def fmt(name, model, u, extra=''):
        return (f"| {name} | {model} | {extra}{u['output_tokens']:,} | {u['cache_read_input_tokens']:,} | "
                f"{u['cache_creation_input_tokens']:,} | {weight(u):,.0f} |")

    hdr = '| {} | Modell | {}Output | Cache-Read | Cache-Write | Gewicht |\n|---|---|{}---|---|---|---|'
    out = [f"# Token-Bericht {('Phase ' + a.phase) if a.phase else ''}".rstrip(), '',
           f"Session: `{os.path.basename(sess)}`", '',
           'Gewicht = input + 1.25·cache_write + 0.1·cache_read + 5·output (relativ, ohne Modellfaktor).', '',
           '## Orchestrator (Hauptsession)', '', hdr.format('Session', '', ''),
           fmt('main', ','.join(k.replace('claude-', '') for k in main_models), main_tot), '',
           '## Pro Plan (gsd-executor)', '', hdr.format('Plan', '', '')]
    for p, mo, u in sorted(rows_plan):
        out.append(fmt(p, mo, u))
    out += ['', '## Pro Task', '', hdr.format('Plan / Task', 'Ausführung | ', '---|')]
    agg = {True: [collections.Counter(), 0], False: [collections.Counter(), 0]}
    for (p, t), (u, gw, mo) in sorted(rows_task.items()):
        out.append(fmt(f'{p} / {t}', ','.join(k.replace('claude-', '') for k in mo), u, f"{'gwen' if gw else 'claude'} | "))
        if not t.startswith('('):
            agg[gw][0].update(u)
            agg[gw][1] += 1
    out += ['', '## Gwen vs. Claude (Mittel pro Task, ohne Setup/Abschluss)', '',
            '| Ausführung | Tasks | Ø Output | Ø Gewicht |', '|---|---|---|---|']
    for gw in (True, False):
        u, n = agg[gw]
        if n:
            out.append(f"| {'gwen' if gw else 'claude'} | {n} | {u['output_tokens'] / n:,.0f} | {weight(u) / n:,.0f} |")
    out += ['', 'Hinweis: Gwen bekommt nur einfache Blätter – der Vergleich zeigt die Kosten, nicht die Ersparnis durch Gwen.']
    if other:
        out += ['', '## Andere Subagents', '', hdr.format('Agent', '', '')]
        out += [fmt(n, mo, u) for n, mo, u in other]
    text = '\n'.join(out) + '\n'
    if a.out:
        open(a.out, 'w', encoding='utf-8').write(text)
        print(f'geschrieben: {a.out}')
    else:
        print(text)


if __name__ == '__main__':
    main()
