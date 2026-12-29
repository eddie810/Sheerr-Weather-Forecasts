#!/usr/bin/env python3
"""Build the records the Control Room tree shows, the same way for every agent (shapes: docs/agents/README.md).
Writes one JSON file per record into .agent-reports/ (not committed) and prints the db_write_files entry to send
(op merge; add ifVersion from db_get when the record already exists).

  agent_report.py agent alerts --state working|idle|problem --note "..."
  agent_report.py job j123 --state working --now "Building the map" --step "Map=working" --step "Caption=next"
  agent_report.py job j123 --state done --result "Draft is ready" --link "Open the draft|https://..."
  agent_report.py trigger t123 --state done --result "Posted at 8:10 AM"
--step repeats; a step already sent keeps its place and only its state changes."""
import argparse, json, os, re, time
D = os.path.join(os.path.dirname(os.path.dirname(os.path.abspath(__file__))), '.agent-reports')
JOB = 'new queued working needs question done failed stopped'.split()
STEP = 'next working done failed'.split()
OK = {'agent': 'ready working idle problem'.split(), 'job': JOB, 'trigger': 'waiting done cancelled expired failed'.split()}
AGENTS = 'dispatcher forecast alerts channel ads'.split()
COL = {'agent': 'agents', 'job': 'jobs', 'trigger': 'triggers'}
p = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
p.add_argument('kind', choices=OK); p.add_argument('id'); p.add_argument('--state')
for f in 'title request agent why now where result question card note cond words action'.split():
    p.add_argument('--' + f)
p.add_argument('--expires', type=int, help='unix seconds'); p.add_argument('--step', action='append', default=[]); p.add_argument('--link', action='append', default=[])
a = p.parse_args()
if not re.fullmatch(r'[A-Za-z0-9_-]{1,60}', a.id): p.error('id: letters, digits, - and _ only')
if a.state and a.state not in OK[a.kind]: p.error('state must be one of ' + ', '.join(OK[a.kind]))
if a.agent and a.agent not in AGENTS: p.error('agent must be one of ' + ', '.join(AGENTS))
if a.kind == 'agent' and a.id not in AGENTS: p.error('unknown agent')
os.makedirs(D, exist_ok=True); keep = f'{D}/.{a.kind}-{a.id}.steps.json'; t = int(time.time())
o = {'t': t}
for f in 'state title request agent why now where result question card note cond words action expires'.split():
    v = getattr(a, f)
    if v is not None: o[f] = v
if a.step:
    steps = json.load(open(keep)) if os.path.exists(keep) else []
    for s in a.step:
        name, _, st = s.rpartition('=')
        if not name or st not in STEP: p.error('step looks like "Name=working"; states: ' + ', '.join(STEP))
        old = next((x for x in steps if x['name'] == name), None)
        if old: old['state'] = st
        else: steps.append({'name': name, 'state': st})
    json.dump(steps, open(keep, 'w'), ensure_ascii=False); o['steps'] = steps
if a.link:
    o['links'] = [dict(zip(('label', 'url'), x.split('|', 1))) for x in a.link]
    if any(not l.get('url', '').startswith('https://') for l in o['links']): p.error('link looks like "Label|https://..."')
if a.kind == 'job':
    first = f'{D}/.job-{a.id}.start'
    if a.state == 'working' and not os.path.exists(first): open(first, 'w').write(str(t)); o['start'] = t
    if a.state in ('done', 'failed', 'stopped'): o['end'] = t
f = f'{D}/{a.kind}-{a.id}.json'; json.dump(o, open(f, 'w'), ensure_ascii=False)
print(json.dumps({'op': 'merge', 'path': f'{COL[a.kind]}/{a.id}', 'file_path': f})); print(json.dumps(o, ensure_ascii=False))
