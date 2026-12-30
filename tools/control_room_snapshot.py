"""Snapshot for the Sheerr Control Room page (claude.ai artifact).

  python3 tools/control_room_snapshot.py out.json [triggers.json]

Reads the website's own endpoints (admin ones with $SW_WP_AUTH) and writes one JSON document that the
page shows: storm status, posts, social, ads today/tomorrow, TV loops, website numbers. Keys never leave the
site; the page only gets this summary. Every section carries ok/error so a broken source shows as red.
"""
import base64, json, os, sys, time, urllib.request, re, html
from datetime import datetime, timedelta
from zoneinfo import ZoneInfo

B = 'https://sheerrweather.ca/wp-json'
NL = ZoneInfo('America/St_Johns')
AUTH = {'Authorization': 'Basic ' + os.environ['SW_WP_AUTH']}


def get(path, auth=False, timeout=60, raw=False):
    url = path if path.startswith('http') else B + path
    req = urllib.request.Request(url, headers={**(AUTH if auth else {}), 'User-Agent': 'SheerrControlRoom/1'})
    with urllib.request.urlopen(req, timeout=timeout) as r:
        body = r.read().decode('utf-8', 'replace')
    return body if raw else json.loads(body)


def safe(fn):
    try:
        return {'ok': True, **fn()}
    except Exception as e:  # a broken source shows as red on the page
        return {'ok': False, 'error': f'{type(e).__name__}: {e}'[:200]}


now = datetime.now(NL)
today, tomorrow = now.date().isoformat(), (now.date() + timedelta(days=1)).isoformat()


def storm():
    s = get('/sw-storm/v1/state', auth=True)
    return {k: s.get(k) for k in ('on', 'colour', 'alerts', 'areas', 'mode', 'live', 'roads', 'schools', 't')}


def alerts():
    """Every Environment Canada bulletin in effect for NL, one entry per bulletin with all its areas."""
    d = get('/sw-tv/v1/data')
    groups = {}
    order = {'warning': 0, 'watch': 1, 'advisory': 2, 'statement': 3}
    for a in d.get('alerts') or []:
        text = re.split(r'\n\s*Please continue to monitor', a.get('text') or '')[0].strip()
        k = (a.get('name'), text)
        g = groups.setdefault(k, {'name': (a.get('name') or '').capitalize(), 'type': a.get('type'),
                                  'colour': a.get('risk') or ('grey' if a.get('type') == 'statement' else 'yellow'),
                                  'areas': [], 'lede': a.get('lede'), 'text': text,
                                  'issued': a.get('issued'), 'end': a.get('end')})
        if a.get('area') and a['area'] not in g['areas']:
            g['areas'].append(a['area'])
    lst = sorted(groups.values(), key=lambda g: (order.get(g['type'], 9), g['name']))
    return {'list': lst, 'time': d.get('time')}


def schools():
    r = get('/sw-tv/v1/roads')
    out = []
    for g in r.get('schools') or []:
        out.append({'status': g['status'], 'type': g['type'], 'count': len(g['items']),
                    'towns': sorted({re.sub(r'(, NL)+$', '', i.get('loc') or i['name']) for i in g['items']})})
    return {'groups': out, 'time': r.get('schools_time'), 'closures': len(r.get('closures') or []),
            'problems': len(r.get('problems') or []),
            'closure_list': [c.get('title') or c.get('road') or c.get('desc', '')[:80] for c in (r.get('closures') or [])][:8],
            'closure_items': [{'label': c.get('label'), 'road': c.get('road'), 'text': c.get('text')} for c in (r.get('closures') or [])],
            'problem_list': [{k: p.get(k) for k in ('region', 'road', 'where', 'cond', 'cls')} for p in (r.get('problems') or [])],
            'regions': r.get('regions'), 'wreckhouse': r.get('wreckhouse')}


def posts():
    ps = get('/wp/v2/posts?status=publish,draft,future&per_page=10&context=edit&_fields=id,status,date,date_gmt,modified,modified_gmt,title,link,categories,featured_media', auth=True)
    out = []
    for p in ps:
        kind = 'Morning Briefing' if 3 in p['categories'] else 'Evening Forecast' if 4 in p['categories'] else 'Post'
        out.append({'id': p['id'], 'status': p['status'], 'date': (p['date_gmt'] + 'Z') if p.get('date_gmt') else p['date'], 'modified': (p['modified_gmt'] + 'Z') if p.get('modified_gmt') else p['modified'],
                    'title': html.unescape(p['title']['raw']), 'link': p['link'], 'kind': kind,
                    'edit': f"https://sheerrweather.ca/wp-admin/post.php?post={p['id']}&action=edit"})
    return {'list': out}


def facebook():
    ps = get('/sw-fb/v1/posts?limit=8', auth=True)
    return {'list': [{'id': p['id'], 'text': (p.get('message') or '')[:220], 'time': p['created_time'],
                      'url': p.get('permalink_url') or ('https://www.facebook.com/' + p['id'])} for p in ps]}


def yt_api(path, params):
    req = urllib.request.Request(B + '/sw-yt/v1/data', data=json.dumps({'path': path, 'params': params}).encode(),
                                 headers={**AUTH, 'Content-Type': 'application/json', 'User-Agent': 'SheerrControlRoom/1'})
    with urllib.request.urlopen(req, timeout=60) as r:
        return json.loads(r.read())


def youtube():
    # The site's YouTube Data API relay first (youtube.com's RSS feed returns 503 to cloud containers at times), RSS as fallback.
    try:
        s = yt_api('search', {'part': 'snippet', 'forMine': 'true', 'type': 'video', 'order': 'date', 'maxResults': '6'})
        s = s.get('data', s)
        ids = [i['id']['videoId'] for i in s['items']]
        st = yt_api('videos', {'part': 'statistics', 'id': ','.join(ids)})
        st = {v['id']: int(v.get('statistics', {}).get('viewCount', 0)) for v in st.get('data', st).get('items', [])}
        return {'list': [{'id': i['id']['videoId'], 'title': html.unescape(i['snippet']['title']), 'time': i['snippet']['publishedAt'],
                          'views': st.get(i['id']['videoId'], 0), 'url': 'https://www.youtube.com/watch?v=' + i['id']['videoId']}
                         for i in s['items']]}
    except Exception:
        pass
    x = get('https://www.youtube.com/feeds/videos.xml?channel_id=UCx20u4KYgqx3XGLuBm1Uabw', raw=True)
    vids = []
    for e in re.findall(r'<entry>(.*?)</entry>', x, re.S)[:6]:
        vid = re.search(r'<yt:videoId>(.*?)</yt:videoId>', e).group(1)
        vids.append({'id': vid, 'title': html.unescape(re.search(r'<title>(.*?)</title>', e).group(1)),
                     'time': re.search(r'<published>(.*?)</published>', e).group(1),
                     'views': int((re.search(r'views="(\d+)"', e) or [0, 0])[1]),
                     'url': f'https://www.youtube.com/watch?v={vid}'})
    return {'list': vids}


def post_json(path, body):
    req = urllib.request.Request(B + path, data=json.dumps(body).encode(),
                                 headers={**AUTH, 'Content-Type': 'application/json', 'User-Agent': 'SheerrControlRoom/1'})
    with urllib.request.urlopen(req, timeout=60) as r:
        return json.loads(r.read())


def scheduled():
    """Everything set to go out later. One source failing is named in 'missing' and doesn't hide the others."""
    out, missing = [], []
    ts = lambda x: int(datetime.fromisoformat(x.replace('Z', '+00:00')).timestamp())
    def fb():
        for p in get('/sw-fb/v1/posts?scheduled=1&limit=30', auth=True):
            out.append({'id': p['id'], 'where': 'Facebook', 'at': int(p['scheduled_publish_time']), 'text': (p.get('message') or '')[:220]})
    def buffer():
        q = '{posts(first:50,input:{organizationId:"67571d5b3546740eb2d16e38",filter:{status:[scheduled]}}){edges{node{id text dueAt channelService}}}}'
        d = post_json('/sw-buffer/v1/graphql', {'query': q})
        names = {'twitter': 'X', 'threads': 'Threads', 'bluesky': 'Bluesky'}
        for e in d['data']['posts']['edges']:
            v = e['node']
            if v.get('dueAt'):
                out.append({'id': v['id'], 'where': names.get(v['channelService'], v['channelService']), 'at': ts(v['dueAt']), 'text': (v.get('text') or '')[:220]})
    def yt():
        d = yt_api('search', {'part': 'id', 'forMine': 'true', 'type': 'video', 'order': 'date', 'maxResults': '15'})
        ids = ','.join(i['id']['videoId'] for i in d.get('data', d)['items'])
        d = yt_api('videos', {'part': 'status,snippet', 'id': ids})
        for v in d.get('data', d)['items']:
            if v['status'].get('publishAt') and v['status'].get('privacyStatus') == 'private':
                out.append({'id': v['id'], 'where': 'YouTube', 'at': ts(v['status']['publishAt']), 'text': html.unescape(v['snippet']['title']), 'url': 'https://www.youtube.com/watch?v=' + v['id']})
    def site():
        for p in get('/wp/v2/posts?status=future&per_page=20&context=edit&_fields=id,date_gmt,title', auth=True):
            out.append({'id': str(p['id']), 'where': 'Website', 'at': ts(p['date_gmt'] + 'Z'), 'text': html.unescape(p['title']['raw']), 'url': f"https://sheerrweather.ca/wp-admin/post.php?post={p['id']}&action=edit"})
    for name, fn in (('Facebook', fb), ('X, Threads and Bluesky', buffer), ('YouTube', yt), ('Website', site)):
        try:
            fn()
        except Exception as e:
            missing.append(name)
            print('scheduled:', name, type(e).__name__, str(e)[:120], file=sys.stderr)
    return {'list': sorted((o for o in out if o['at'] > time.time()), key=lambda o: o['at']), 'missing': missing}


def stats():
    d = get(f'/sw-stats/v1/day?date={(now.date() - timedelta(days=1)).isoformat()}', auth=True, timeout=90)
    return {k: d.get(k) for k in ('label', 'web', 'app', 'fb', 'ads', 'asof')}


def n(x):
    return len(x) if isinstance(x, (list, dict)) else (x or 0)


def tv():
    rows = []
    def add(key, name, url, feed, check):
        try:
            d = get(feed)
            ok, note, upd = check(d)
            loop = d.get('loop_seconds')
        except Exception as e:
            ok, note, upd, loop = False, f'{type(e).__name__}', None, None
        rows.append({'key': key, 'name': name, 'url': url, 'ok': ok, 'note': note, 'updated': upd, 'loop': loop})
    nowt = time.time()
    add('alerts', 'Alerts + Wreckhouse', 'https://sheerrweather.ca/tv/loop/', '/sw-tv/v1/data',
        lambda d: (bool(d.get('ok')), f"{n(d.get('alerts'))} alert slides", d.get('time')))
    add('precip', 'Rain / snow / ice', 'https://sheerrweather.ca/tv/precip/', '/sw-tv/v1/precip',
        lambda d: (bool(d.get('ok')) and not d.get('stale'), 'stale, waiting for rebuild' if d.get('stale') else f"{n(d.get('slides'))} maps", d.get('updated')))
    add('charts', '24-hour charts', 'https://sheerrweather.ca/tv/charts/', '/sw-tv/v1/charts',
        lambda d: (nowt - (d.get('updated') or 0) < 5 * 3600, f"{n(d.get('towns'))} towns", d.get('updated')))
    add('regions', 'Regional forecasts', 'https://sheerrweather.ca/tv/regions/', '/sw-tv/v1/regions',
        lambda d: (bool(d.get('ok')) and n(d.get('regions')) >= 10, f"{n(d.get('regions'))} regions", d.get('updated')))
    add('roads', 'Road conditions', 'https://sheerrweather.ca/tv/roads/', '/sw-tv/v1/roads-loop',
        lambda d: ((d.get('slides') or 0) > 0, f"{d.get('slides')} slides", None))
    add('parades', 'Parade forecasts', 'https://sheerrweather.ca/tv/parades/', '/sw-tv/v1/parades',
        lambda d: (True, f"{n(d.get('slides'))} parades", None))
    return {'list': rows}


def ads():
    d = get('/sw-ads/v1/data', auth=True, timeout=90)
    units = d['units']
    def day(dd):
        spots = {}
        for l in d['gam']:
            if 'peak' in l['name'].lower() or l['status'] == 'PAUSED':
                continue
            if l['start'][:10] <= dd <= (l['end'] or '9999')[:10]:
                for s in sorted({units.get(u, {}).get('spot', '?') for u in l['units']}):
                    if s == '?':
                        continue
                    spots.setdefault(s, []).append({'who': l['advertiser'], 'share': l['share']})
        return [{'spot': s, 'who': v} for s, v in sorted(spots.items())]
    week = (now.date() + timedelta(days=7)).isoformat()
    changes = []
    for l in d['gam']:
        if 'peak' in l['name'].lower():
            continue
        s, e = l['start'][:10], (l['end'] or '')[:10]
        if today <= s <= week:
            changes.append({'date': s, 'what': 'starts', 'who': l['advertiser'], 'name': l['name']})
        if e and today <= e <= week:
            changes.append({'date': e, 'what': 'ends', 'who': l['advertiser'], 'name': l['name']})
    return {'today': day(today), 'tomorrow': day(tomorrow), 'week': sorted(changes, key=lambda c: c['date']),
            'planner': 'https://claude.ai/artifact/Qv7ZDNyeQMGX5DaBvqBSvd'}


def next_run(t):
    """Fill in 'next' (ISO UTC) for a repeating job from its 'cron' ("M H * * *", hour field *, */N, A-B/N or A,B; 'tz' optional)."""
    c = t.get('cron')
    if not c:
        return t
    from datetime import datetime, timedelta, timezone
    from zoneinfo import ZoneInfo
    m, h = c.split()[:2]
    def hours(f):
        if f == '*':
            return set(range(24))
        if '/' in f:
            r, n = f.split('/')
            a, b = (0, 23) if r == '*' else map(int, r.split('-'))
            return set(range(a, b + 1, int(n)))
        return {int(x) for x in f.split(',')}
    hs, mm = hours(h), int(m)
    tz = ZoneInfo(t.get('tz', 'UTC'))
    x = datetime.now(tz).replace(second=0, microsecond=0) + timedelta(minutes=1)
    for _ in range(48 * 60):
        if x.minute == mm and x.hour in hs:
            break
        x += timedelta(minutes=1)
    return dict(t, next=x.astimezone(timezone.utc).strftime('%Y-%m-%dT%H:%M:%SZ'))


snap = {'built': int(time.time()), 'built_nl': now.strftime('%a %b %-d, %-I:%M %p'),
        'storm': safe(storm), 'alerts': safe(alerts), 'schools': safe(schools), 'posts': safe(posts), 'facebook': safe(facebook), 'scheduled': safe(scheduled),
        'youtube': safe(youtube), 'stats': safe(stats), 'tv': safe(tv), 'ads': safe(ads)}
if len(sys.argv) > 2 and os.path.exists(sys.argv[2]):
    snap['tasks'] = {'ok': True, 'list': [next_run(t) for t in json.load(open(sys.argv[2])) if t.get('cron') or t['next'] > time.strftime('%Y-%m-%dT%H:%M:%SZ', time.gmtime())]}
json.dump(snap, open(sys.argv[1], 'w'), ensure_ascii=False)
print(json.dumps({k: (v.get('ok') if isinstance(v, dict) else v) for k, v in snap.items()}), os.path.getsize(sys.argv[1]), 'bytes')
