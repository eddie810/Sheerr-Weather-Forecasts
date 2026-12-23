"""Sheerr Weather forecast accuracy check (Eddie, Dec 23, 2026).

Every day, save what TWC, HRDPS 2.5 km, RDPS 10 km and GDPS 15 km forecast for ~30 NL places (today, tomorrow and the
day after: high, low, total precip, rain, snow, peak gust), then score them against what ECCC's stations measured
(SWOB hourly reports). Results go to the website (snippet "Forecast Check", admin only) and are scored there.

  python3 tools/fcheck.py daily               collect today's forecasts + yesterday's observations, upload
  python3 tools/fcheck.py models YYYY-MM-DD   model forecasts issued that day (00Z runs; HPFX keeps ~2 weeks)
  python3 tools/fcheck.py obs YYYY-MM-DD      observations for that NL calendar day
  python3 tools/fcheck.py score [days]        print a quick scoreboard from the website's data

Forecast "issued" on day D = the 00Z model runs (8:30 PM NST the evening before) and TWC fetched when the job runs.
Lead 0 = day D, lead 1 = D+1, lead 2 = D+2 (NL calendar days, America/St_Johns). HRDPS stops at 48 h: lead 0 only.
Needs: eccodes, numpy, scipy. Env: SW_WP_AUTH, TWC_API_KEY."""
import base64, concurrent.futures as cf, json, math, os, sys, time, urllib.error, urllib.request
from datetime import date, datetime, timedelta, timezone
from zoneinfo import ZoneInfo
import numpy as np

NL = ZoneInfo("America/St_Johns")
HPFX = os.environ.get("HPFX_BASE", "http://hpfx.collab.science.gc.ca")
SITE = "https://sheerrweather.ca/wp-json/sw-fcheck/v1"
UA = {"User-Agent": "SheerrWeather-fcheck/1.0"}

# place key, name, region, then the SWOB station names to read (first one with a value wins, per variable).
# The forecast point is the first station's position (filled in from the observations; fallback coords here).
PLACES = [
    ("yyt", "St. John's", "Avalon", ["St. John's International", "ST JOHNS WEST CLIMATE"], 47.619, -52.752),
    ("cpr", "Cape Race", "Avalon", ["CAPE RACE (AUT)"], 46.660, -53.075),
    ("arg", "Argentia", "Avalon", ["ARGENTIA (AUT)"], 47.311, -53.998),
    ("stl", "St. Lawrence", "Burin", ["ST LAWRENCE"], 46.917, -55.383),
    ("win", "Winterland", "Burin", ["WINTERLAND BRANCH HILL", "Winterland"], 47.137, -55.326),
    ("bon", "Bonavista", "East", ["BONAVISTA"], 48.667, -53.112),
    ("tnp", "Terra Nova", "East", ["TERRA NOVA NAT PARK CS", "Newman Sound PCA"], 48.557, -53.973),
    ("yqx", "Gander", "Central", ["GANDER AIRPORT CS", "Gander International", "Gander"], 48.946, -54.568),
    ("twi", "Twillingate", "Central", ["TWILLINGATE (AUT)"], 49.688, -54.800),
    ("lsc", "La Scie", "Central", ["LA SCIE"], 49.913, -55.671),
    ("bdg", "Badger", "Central", ["BADGER (AUT)"], 48.968, -56.061),
    ("mil", "Millertown", "Central", ["MILLERTOWN CLIMATE", "Red Indian Lake"], 48.817, -56.534),
    ("sal", "St. Alban's", "South Coast", ["ST ALBAN'S"], 47.858, -55.861),
    ("bur", "Burgeo", "South Coast", ["BURGEO NL"], 47.613, -57.610),
    ("pab", "Port aux Basques", "Southwest", ["PORT-AUX-BASQUES"], 47.573, -59.153),
    ("wre", "Wreckhouse", "Southwest", ["WRECKHOUSE"], 47.714, -59.306),
    ("yjt", "Stephenville", "West Coast", ["STEPHENVILLE RCS"], 48.561, -58.566),
    ("cbk", "Corner Brook", "West Coast", ["CORNER BROOK"], 48.935, -57.910),
    ("ydf", "Deer Lake", "West Coast", ["Deer Lake", "CORMACK RCS"], 49.209, -57.394),
    ("rhb", "Rocky Harbour", "West Coast", ["BERRY HILL"], 49.620, -57.919),
    ("dha", "Daniel's Harbour", "GNP", ["DANIEL'S HARBOUR"], 50.236, -57.581),
    ("yay", "St. Anthony", "GNP", ["ST ANTHONY", "St. Anthony"], 51.387, -56.090),
    ("mha", "Mary's Harbour", "Labrador", ["Mary's Harbour"], 52.303, -55.848),
    ("car", "Cartwright", "Labrador", ["Cartwright"], 53.682, -57.042),
    ("yyr", "Goose Bay", "Labrador", ["HAPPY VALLEY - GOOSE BAY", "Goose Bay"], 53.306, -60.363),
    ("chu", "Churchill Falls", "Labrador", ["CHURCHILL FALLS", "Churchill Falls"], 53.558, -64.094),
    ("wab", "Labrador West", "Labrador", ["Wabush"], 52.923, -66.865),
    ("mak", "Makkovik", "Labrador", ["Makkovik"], 55.077, -59.188),
    ("nai", "Nain", "Labrador", ["NAIN", "Nain"], 56.550, -61.683),
]
ICAO = {'yyt': 'CYYT', 'yqx': 'CYQX', 'ydf': 'CYDF', 'yay': 'CYAY', 'yyr': 'CYYR', 'wab': 'CYWK', 'chu': 'CZUM', 'nai': 'CYDP', 'mak': 'CYFT', 'car': 'CYCA', 'mha': 'CYMH'}   # airports: gusts (and missing temps) also from METARs, since NAV CANADA stations send no gusts in SWOB
KEYS = ["hi", "lo", "pr", "rn", "sn", "g", "gi"]   # gi = peak of the plain gust field (WindGust_10m, what TWC matches); g = the model's "max gust" field   # °C, °C, mm water, mm rain (+freezing rain), mm water as snow, km/h


def get(url, tries=5, timeout=120, headers=None):
    for n in range(tries):
        try:
            with urllib.request.urlopen(urllib.request.Request(url, headers=headers or UA), timeout=timeout) as r:
                return r.read()
        except urllib.error.HTTPError as e:
            if e.code == 404 or n == tries - 1:
                raise
        except OSError:
            if n == tries - 1:
                raise
        time.sleep(min(60, 3 * 2 ** n))


def day_bounds(d):
    """UTC start/end of an NL calendar day."""
    t0 = datetime(d.year, d.month, d.day, tzinfo=NL).astimezone(timezone.utc)
    return t0, t0 + timedelta(days=1)


# ---------------------------------------------------------------- GRIB2 point sampling
def geo_to_rot(lat, lon, splat, splon):
    la, lo = np.radians(lat), np.radians(lon - splon)
    x, y, z = np.cos(la) * np.cos(lo), np.cos(la) * np.sin(lo), np.sin(la)
    th = np.radians(90 + splat)
    xr = np.cos(th) * x + np.sin(th) * z
    zr = -np.sin(th) * x + np.cos(th) * z
    return np.degrees(np.arcsin(np.clip(zr, -1, 1))), np.degrees(np.arctan2(y, xr))


def sample(buf, lats, lons):
    """Bilinear values at points from one GRIB2 message (rotated or regular lat/lon)."""
    import eccodes
    from scipy.ndimage import map_coordinates
    g = eccodes.codes_new_from_message(buf)
    try:
        gt = eccodes.codes_get(g, "gridType")
        k = {n: eccodes.codes_get(g, n) for n in ("Ni", "Nj", "latitudeOfFirstGridPointInDegrees", "longitudeOfFirstGridPointInDegrees",
                                                  "iDirectionIncrementInDegrees", "jDirectionIncrementInDegrees", "jScansPositively")}
        if gt == "rotated_ll":
            k["splat"] = eccodes.codes_get(g, "latitudeOfSouthernPoleInDegrees"); k["splon"] = eccodes.codes_get(g, "longitudeOfSouthernPoleInDegrees")
        vals = eccodes.codes_get_values(g).reshape(k["Nj"], k["Ni"])
        miss = eccodes.codes_get(g, "missingValue")
    finally:
        eccodes.codes_release(g)
    vals = np.where(vals == miss, np.nan, vals)
    lats, lons = np.asarray(lats, float), np.asarray(lons, float)
    if gt == "rotated_ll":
        rlat, rlon = geo_to_rot(lats, lons, k["splat"], k["splon"])
    else:
        rlat, rlon = lats, lons % 360
    flon = k["longitudeOfFirstGridPointInDegrees"]
    if gt == "rotated_ll" and flon > 180: flon -= 360
    dj = k["jDirectionIncrementInDegrees"] * (1 if k["jScansPositively"] else -1)
    rows = (rlat - k["latitudeOfFirstGridPointInDegrees"]) / dj
    cols = (((rlon - flon) + 180) % 360 - 180) / k["iDirectionIncrementInDegrees"] if gt == "rotated_ll" else ((rlon - flon) % 360) / k["iDirectionIncrementInDegrees"]
    return map_coordinates(vals, [rows, cols], order=1, mode="nearest")


MODELS = {
    # model: (folder, file tag, grid tag, last lead, {key: file variable}, hourly?)
    "hrdps": ("model_hrdps/continental/2.5km", "HRDPS", "RLatLon0.0225", 48,
              {"t": "TMP_AGL-2m", "g": "GUST-Max_AGL-10m", "gi": "GUST_AGL-10m", "pr": "APCP_Sfc", "rn": "WEARN_Sfc", "sn": "WEASN_Sfc", "fz": "WEAFR_Sfc"}),
    "rdps": ("model_rdps/10km", "RDPS", "RLatLon0.09", 84,
             {"t": "AirTemp_AGL-2m", "g": "WindGust-Max_AGL-10m", "gi": "WindGust_AGL-10m", "pr": "Precip-Accum_Sfc", "rn": "Rain-Accum_Sfc", "sn": "Snow-Accum_Sfc", "fz": "FreezingRain-Accum_Sfc"}),
    "gdps": ("model_gdps/15km", "GDPS", "LatLon0.15", 84,
             {"tx": "AirTemp-Max_AGL-2m", "tn": "AirTemp-Min_AGL-2m", "g": "WindGust-Max_AGL-10m", "gi": "WindGust_AGL-10m", "pr": "Precip-Accum_Sfc", "rn": "Rain-Accum_Sfc", "sn": "Snow-Accum_Sfc", "fz": "FreezingRain-Accum_Sfc"}),
}


def model_url(model, run, lead, var):
    folder, tag, grid, *_ = MODELS[model]
    return f"{HPFX}/{run:%Y%m%d}/WXO-DD/{folder}/{run:%H}/{lead:03d}/{run:%Y%m%dT%HZ}_MSC_{tag}_{var}_{grid}_PT{lead:03d}H.grib2"


def gdps_ends(a, b):
    """GDPS max/min/gust come in 6-h windows ending at 6, 12, 18...: the ones whose middle falls inside lead hours a..b."""
    return [h for h in range(6, 90, 6) if a + 0.5 <= h - 3 <= b - 0.5]


def model_forecast(model, issued, lats, lons):
    """{lead: {key: [values per place]}} for the 00Z run of `issued` (an NL date)."""
    folder, tag, grid, last, V = MODELS[model]
    run = datetime(issued.year, issued.month, issued.day, tzinfo=timezone.utc)
    jobs = {}
    leads = []
    for L in range(3):
        t0, t1 = day_bounds(issued + timedelta(days=L))
        a, b = int((t0 - run).total_seconds() // 3600), int(math.ceil((t1 - run).total_seconds() / 3600))   # e.g. 3..27 (03Z..03Z, 30 min early)
        if b > last: continue
        leads.append((L, a, b))
        if model == "gdps":   # 6-h max/min/gust windows ending inside the day (+3 h offset), accumulations at the 3-h edges
            for h in gdps_ends(a, b):
                for k in ("tx", "tn", "g"): jobs[(k, h)] = model_url(model, run, h, V[k])
            ea, eb = a - a % 3, b - b % 3
            for h in range(ea + 3, eb + 1, 3): jobs[("gi", h)] = model_url(model, run, h, V["gi"])
        else:
            for h in range(a + 1, b + 1):
                for k in ("t", "g", "gi"): jobs[(k, h)] = model_url(model, run, h, V[k])
            ea, eb = a, b
        for h in (ea, eb):
            for k in ("pr", "rn", "sn", "fz"):
                if h > 0: jobs[(k, h)] = model_url(model, run, h, V[k])
    vals = {}
    def one(item):
        key, url = item
        try:
            return key, sample(get(url, tries=4), lats, lons)
        except Exception as e:
            return key, None
    with cf.ThreadPoolExecutor(8) as ex:
        for key, v in ex.map(one, jobs.items()):
            vals[key] = v
    miss = [k for k, v in vals.items() if v is None]
    out = {}
    n = len(lats)
    for L, a, b in leads:
        d = {}
        if model == "gdps":
            hs = gdps_ends(a, b)
            def agg(k, f):
                arr = [vals[(k, h)] for h in hs if vals.get((k, h)) is not None]
                return f(np.vstack(arr), axis=0) if len(arr) >= max(1, len(hs) - 1) else None
            tx, tn, g = agg("tx", np.nanmax), agg("tn", np.nanmin), agg("g", np.nanmax)
            gis = [vals[("gi", h)] for h in range(a - a % 3 + 3, b - b % 3 + 1, 3) if vals.get(("gi", h)) is not None]
            d["gi"] = np.nanmax(np.vstack(gis), axis=0) * 3.6 if len(gis) >= 6 else None
            d["hi"], d["lo"] = (None if tx is None else tx - 273.15), (None if tn is None else tn - 273.15)
            ea, eb = a - a % 3, b - b % 3
        else:
            hs = list(range(a + 1, b + 1))
            ts = [vals[("t", h)] for h in hs if vals.get(("t", h)) is not None]
            gs = [vals[("g", h)] for h in hs if vals.get(("g", h)) is not None]
            ok = len(ts) >= len(hs) - 2
            T = np.vstack(ts) if ok else None
            if T is not None and np.nanmean(T) > 150: T = T - 273.15
            d["hi"], d["lo"] = (None, None) if T is None else (np.nanmax(T, axis=0), np.nanmin(T, axis=0))
            g = np.nanmax(np.vstack(gs), axis=0) if len(gs) >= len(hs) - 2 else None
            gis = [vals[("gi", h)] for h in hs if vals.get(("gi", h)) is not None]
            d["gi"] = np.nanmax(np.vstack(gis), axis=0) * 3.6 if len(gis) >= len(hs) - 2 else None
            ea, eb = a, b
        d["g"] = None if g is None else g * 3.6
        for k in ("pr", "rn", "sn", "fz"):
            A = np.zeros(n) if ea <= 0 else vals.get((k, ea))
            B = vals.get((k, eb))
            d[k] = None if A is None or B is None else np.clip(B - A, 0, None)
        if d.get("rn") is not None and d.get("fz") is not None: d["rn"] = d["rn"] + d["fz"]
        d.pop("fz", None)
        out[L] = {k: (None if d.get(k) is None else [None if not np.isfinite(x) else round(float(x), 1) for x in d[k]]) for k in KEYS}
    return {"run": run.strftime("%Y-%m-%dT%HZ"), "leads": out, "missing": len(miss), "files": len(jobs)}


# ---------------------------------------------------------------- TWC
def twc_forecast(lats, lons):
    """TWC 5-day daily (high/low/qpf/qpfSnow) + hourly 2-day gusts, fetched now. Lead 0 = today (NL)."""
    key = os.environ["TWC_API_KEY"]
    today = datetime.now(NL).date()
    def one(i):
        la, lo = lats[i], lons[i]
        r = {L: dict.fromkeys(KEYS) for L in range(3)}
        try:
            j = json.loads(get(f"https://api.weather.com/v3/wx/forecast/daily/5day?geocode={la:.3f},{lo:.3f}&format=json&units=m&language=en-CA&apiKey={key}"))
            for n, ts in enumerate(j["validTimeLocal"]):
                L = (date.fromisoformat(ts[:10]) - today).days
                if L not in r: continue
                hi, lo_ = j["calendarDayTemperatureMax"][n], j["calendarDayTemperatureMin"][n]
                q, qs = j["qpf"][n], j["qpfSnow"][n]
                r[L]["hi"], r[L]["lo"] = hi, lo_
                if q is not None:
                    sw = min(float(q), float(qs or 0) / 10)   # qpfSnow is cm of snow (~10:1); its water is part of qpf
                    r[L]["pr"], r[L]["sn"], r[L]["rn"] = round(float(q), 1), round(sw, 1), round(max(0, float(q) - sw), 1)
                    r[L]["snc"] = round(float(qs or 0), 1)
        except Exception as e:
            print("TWC daily failed", i, e)
        time.sleep(0.3)
        try:
            j = json.loads(get(f"https://api.weather.com/v3/wx/forecast/hourly/2day?geocode={la:.3f},{lo:.3f}&format=json&units=m&language=en-CA&apiKey={key}"))
            gmax = {}
            for ts, gu, ws in zip(j["validTimeLocal"], j["windGust"], j["windSpeed"]):
                L = (date.fromisoformat(ts[:10]) - today).days
                v = max(gu or 0, ws or 0)
                gmax[L] = max(gmax.get(L, 0), v)
            for L in (0, 1):
                if L in gmax: r[L]["g"] = gmax[L]
            r[0]["gpart"] = 1   # today's gust only covers the hours left when it was fetched
        except Exception as e:
            print("TWC hourly failed", i, e)
        return r
    with cf.ThreadPoolExecutor(4) as ex:
        res = list(ex.map(one, range(len(lats))))
    out = {}
    for L in range(3):
        out[L] = {k: [res[i][L].get(k) for i in range(len(lats))] for k in KEYS + ["snc"]}
    return {"fetched": datetime.now(timezone.utc).strftime("%Y-%m-%dT%H:%MZ"), "leads": out}


# ---------------------------------------------------------------- observations (ECCC SWOB hourly reports)
def swob_hour(he):
    """All non-minutely SWOB reports over NL + Labrador for the hour ending at `he` (UTC)."""
    a, b = (he - timedelta(seconds=3599)).strftime("%Y-%m-%dT%H:%M:%SZ"), he.strftime("%Y-%m-%dT%H:%M:%SZ")
    props = ",".join(["stn_nam-value", "date_tm-value", "air_temp", "air_temp-qa", "max_air_temp_pst1hr", "max_air_temp_pst1hr-qa",
                      "min_air_temp_pst1hr", "min_air_temp_pst1hr-qa", "max_pk_wnd_spd_10m_pst1hr", "max_pk_wnd_spd_10m_pst1hr-qa",
                      "max_wnd_spd_10m_pst1hr", "max_wnd_spd_10m_pst1hr-qa", "pcpn_amt_pst1hr", "pcpn_amt_pst1hr-qa",
                      "rnfl_amt_pst1hr", "rnfl_amt_pst1hr-qa", "snw_dpth", "snw_dpth-qa", "avg_snw_dpth_pst5mts", "avg_snw_dpth_pst5mts-qa"])
    u = ("https://api.weather.gc.ca/collections/swob-realtime/items?f=json&bbox=-67.9,46.5,-52.4,58.0&limit=10000"
         f"&_is-minutely_obs-value=false&datetime={a}/{b}&properties={props}")
    try:
        return json.loads(get(u, tries=4, timeout=90)).get("features", [])
    except urllib.error.HTTPError as e:
        if e.code == 400:   # a property name it doesn't know: ask for everything
            return json.loads(get(u.split("&properties=")[0], tries=4, timeout=90)).get("features", [])
        raise


def metars(t0, t1):
    """{icao: {"g": km/h, "hi", "lo"}} from METAR/SPECI gusts + "PK WND dddff/hhmm" remarks inside [t0, t1)."""
    import re
    out = {}
    end = (t1 + timedelta(hours=1)).strftime("%Y%m%d_%H%M")
    def one(ic):   # one airport per request (the API returns at most 400 reports)
        try:
            return json.loads(get(f"https://aviationweather.gov/api/data/metar?format=json&hours=27&ids={ic}&date={end}", tries=4))
        except Exception as e:
            print("METARs failed:", ic, e); return []
    with cf.ThreadPoolExecutor(4) as ex:
        js = [m for part in ex.map(one, ICAO.values()) for m in part]
    for m in js:
        t = datetime.fromisoformat(m["reportTime"].replace("Z", "+00:00"))
        if not (t0 <= t < t1 + timedelta(minutes=59)): continue
        o = out.setdefault(m["icaoId"], {"g": None, "hi": None, "lo": None})
        raw = m.get("rawOb", "")
        cand = []
        if t < t1 and m.get("wgst"): cand.append(float(m["wgst"]))
        if t < t1 and m.get("wspd"): cand.append(float(m["wspd"]))
        pk = re.search(r"PK WND \d{3}(\d{2,3})/(\d{2})?(\d{2})", raw)
        if pk:   # peak in the past hour: its time is hh(mm) of this or the previous hour
            hh = int(pk.group(2)) if pk.group(2) else t.hour
            tp = t.replace(hour=hh, minute=int(pk.group(3)), second=0)
            if tp > t: tp -= timedelta(days=1)
            if t0 <= tp < t1: cand.append(float(pk.group(1)))
        for v in cand:
            v *= 1.852
            o["g"] = v if o["g"] is None else max(o["g"], v)
        tc = m.get("temp")
        if tc is not None and t0 <= t < t1:
            o["hi"] = tc if o["hi"] is None else max(o["hi"], tc); o["lo"] = tc if o["lo"] is None else min(o["lo"], tc)
    return out


def observations(d):
    t0, t1 = day_bounds(d)
    MET = metars(t0, t1)
    hours = []
    h = t0.replace(minute=0, second=0) + timedelta(hours=1)
    while h - timedelta(hours=1) < t1:
        hours.append(h); h += timedelta(hours=1)
    with cf.ThreadPoolExecutor(4) as ex:
        feats = list(ex.map(swob_hour, hours))
    def num(p, k):
        v = p.get(k)
        if v is None or v == "": return None
        try: v = float(v)
        except (TypeError, ValueError): return None
        qa = p.get(k + "-qa")
        if qa is not None and isinstance(qa, (int, float)) and qa < 0: return None
        return v
    st = {}
    for he, fs in zip(hours, feats):
        for f in fs:
            p = f["properties"]; n = p.get("stn_nam-value")
            if not n: continue
            t = datetime.fromisoformat(p["date_tm-value"].replace("Z", "+00:00"))
            s = st.setdefault(n, {"pos": f["geometry"]["coordinates"][:2], "hi": None, "lo": None, "g": None, "p": 0.0, "ph": 0, "sd": []})
            at = num(p, "air_temp")
            if at is not None and t0 <= t < t1:
                s["hi"] = at if s["hi"] is None else max(s["hi"], at); s["lo"] = at if s["lo"] is None else min(s["lo"], at)
            mid = t - timedelta(minutes=30)
            if t0 <= mid < t1:
                for k, f_ in (("max_air_temp_pst1hr", max), ("min_air_temp_pst1hr", min)):
                    v = num(p, k)
                    if v is not None:
                        kk = "hi" if f_ is max else "lo"
                        s[kk] = v if s[kk] is None else f_(s[kk], v)
                for k in ("max_pk_wnd_spd_10m_pst1hr", "max_wnd_spd_10m_pst1hr"):
                    v = num(p, k)
                    if v is not None: s["g"] = v if s["g"] is None else max(s["g"], v)
                if t.minute == 0:
                    v = num(p, "pcpn_amt_pst1hr")
                    if v is None: v = num(p, "rnfl_amt_pst1hr")
                    if v is not None and 0 <= v < 100: s["p"] += v; s["ph"] += 1
            sd = num(p, "snw_dpth")
            if sd is None: sd = num(p, "avg_snw_dpth_pst5mts")
            if sd is not None and 0 <= sd < 500 and t0 <= t <= t1: s["sd"].append((t.timestamp(), sd))
    out = {}
    for key, name, reg, stations, la, lo in PLACES:
        o = {"st": {}}
        for k in ("hi", "lo", "g", "pr", "snd"):
            for n in stations:
                s = st.get(n)
                if not s: continue
                if k in ("hi", "lo", "g") and s[k] is not None:
                    o[k] = round(s[k], 1); o["st"][k] = n; break
                if k == "pr" and s["ph"] >= 20:
                    o[k] = round(s["p"] * 24 / s["ph"], 1); o["st"][k] = n; break
                if k == "snd" and len(s["sd"]) >= 12:
                    # new snow ~ the biggest rise in snow depth during the day (from its lowest point so far); rough: settling and melt make it run low
                    sd = sorted(s["sd"]); lo_, best = 1e9, 0
                    for _, v in sd:
                        lo_ = min(lo_, v); best = max(best, v - lo_)
                    o[k] = round(best if best >= 1 else 0, 0); o["st"][k] = n; break
        m = MET.get(ICAO.get(key, ""), {})
        if m.get("g") is not None and (o.get("g") is None or m["g"] > o["g"]):
            o["g"] = round(m["g"], 1); o["st"]["g"] = ICAO[key] + " METAR"
        for k in ("hi", "lo"):
            if o.get(k) is None and m.get(k) is not None: o[k] = m[k]; o["st"][k] = ICAO[key] + " METAR"
        # snow depth sensors are rough: drop jumps that the gauge's precip can't explain (St. Lawrence showed 148 cm on Dec 21, 2026)
        if o.get("snd") is not None and (o["snd"] > 100 or (o.get("pr") is not None and o["snd"] > max(5, 2.5 * o["pr"]))):
            o.pop("snd"); o["st"].pop("snd", None)
        first = next((st[n] for n in stations if n in st), None)
        if first: o["pos"] = [round(first["pos"][1], 4), round(first["pos"][0], 4)]
        out[key] = o
    return {"day": d.isoformat(), "hours": len(hours), "stations": len(st), "places": out}


# ---------------------------------------------------------------- website
def site(path, body=None, method=None):
    h = {"Authorization": "Basic " + os.environ["SW_WP_AUTH"], "Content-Type": "application/json", **UA}
    data = None if body is None else json.dumps(body).encode()
    for n in range(4):
        try:
            rq = urllib.request.Request(SITE + path, data=data, headers=h, method=method or ("POST" if data else "GET"))
            with urllib.request.urlopen(rq, timeout=90) as r:
                return json.loads(r.read())
        except urllib.error.HTTPError as e:
            if e.code == 429 and n < 3: time.sleep(120); continue   # the site's request limit (shared by all sessions)
            raise


def points():
    """Forecast points: the first station's real position when known, else the fallback coords."""
    try:
        pos = site("/places").get("pos", {})
    except Exception:
        pos = {}
    return [pos.get(p[0], [p[4], p[5]])[0] for p in PLACES], [pos.get(p[0], [p[4], p[5]])[1] for p in PLACES]


def do_models(issued, upload=True):
    lats, lons = points()
    res = {}
    for m in MODELS:
        t = time.time()
        try:
            res[m] = model_forecast(m, issued, lats, lons)
            print(f"{m}: run {res[m]['run']}, {res[m]['files']} files, {res[m]['missing']} missing, {time.time() - t:.0f}s")
        except Exception as e:
            print(m, "failed:", e)
    if upload and res:
        print(site("/put", {"kind": "fc", "date": issued.isoformat(), "places": [p[0] for p in PLACES], "sources": res}))
    return res


def do_obs(d, upload=True):
    o = observations(d)
    have = {k: sum(1 for p in o["places"].values() if p.get(k) is not None) for k in ("hi", "lo", "g", "pr", "snd")}
    print(f"obs {d}: {o['stations']} stations, places with data: {have}")
    if upload:
        print(site("/put", {"kind": "obs", "date": d.isoformat(), "places": [p[0] for p in PLACES], "obs": o["places"],
                            "meta": {p[0]: {"name": p[1], "region": p[2]} for p in PLACES}}))
    return o


def do_twc(upload=True):
    lats, lons = points()
    r = twc_forecast(lats, lons)
    if upload:
        print(site("/put", {"kind": "fc", "date": datetime.now(NL).date().isoformat(), "places": [p[0] for p in PLACES], "sources": {"twc": r}}))
    return r


def score(frm=None, to=None, lead="0"):
    """Quick text scoreboard (same rules as the website page)."""
    to = to or (datetime.now(NL).date() - timedelta(days=1)).isoformat()
    frm = frm or (date.fromisoformat(to) - timedelta(days=29)).isoformat()
    D = site(f"/data?from={frm}&to={to}"); L = int(lead)
    VARS = [("hi", "hi", "High °"), ("lo", "lo", "Low °"), ("pr", "pr", "Precip mm"), ("sn", "snd", "Snow cm"), ("g", "g", "Gust max-field"), ("gi", "g", "Gust regular"), ("gw", "g", "Gust windy days")]
    print(f"{frm} to {to}, forecast made {['the evening before', '1 day earlier', '2 days earlier'][L]}")
    print("source  " + "".join(f"{n:>22s}" for _, _, n in VARS))
    for src in ("twc", "hrdps", "rdps", "gdps"):
        row = []
        for k, ok, n in VARS:
            ps = []
            for day, ob in D["obs"].items():
                iss = (date.fromisoformat(day) - timedelta(days=L)).isoformat()
                f = D["fc"].get(iss, {}); sv = f.get("src", {}).get(src)
                if not sv: continue
                lv = sv["leads"]   # PHP returns {"0":..,"1":..} as a list
                ld = (lv[L] if L < len(lv) else None) if isinstance(lv, list) else (lv.get(str(L)) or lv.get(L))
                if not ld: continue
                for pi in ob["places"]:
                    o = ob["obs"].get(pi, {}).get(ok)
                    if pi not in f["places"]: continue
                    ix = f["places"].index(pi)
                    kk = "gi" if k == "gw" else k
                    if src == "twc":
                        if kk == "gi": kk = "g"
                        if k == "sn": kk = "snc"
                        if L == 0 and kk == "g": continue
                    arr = ld.get(kk) or []
                    fv = arr[ix] if ix < len(arr) else None
                    if o is None or fv is None: continue
                    if k in ("pr", "sn") and o < 1 and fv < 1: continue
                    if k == "gw" and o < 70: continue
                    ps.append((fv, o))
            if not ps: row.append(f"{'-':>22s}"); continue
            mae = sum(abs(a - b) for a, b in ps) / len(ps); bias = sum(a - b for a, b in ps) / len(ps)
            if k in ("pr", "sn"):
                so = sum(b for _, b in ps); rat = sum(a for a, _ in ps) / so if so else 0
                row.append(f"{mae:6.1f} ({(rat - 1) * 100:+4.0f}%) n{len(ps):<3d}")
            else:
                row.append(f"{mae:6.1f} ({bias:+5.1f}) n{len(ps):<3d}")
        print(f"{src:7s} " + "".join(f"{c:>22s}" for c in row))


if __name__ == "__main__":
    cmd = sys.argv[1] if len(sys.argv) > 1 else "daily"
    if cmd == "daily":
        today = datetime.now(NL).date()
        do_obs(today - timedelta(days=1))
        do_models(today)
        do_twc()
    elif cmd == "models":
        do_models(date.fromisoformat(sys.argv[2]), upload="--dry" not in sys.argv)
    elif cmd == "obs":
        r = do_obs(date.fromisoformat(sys.argv[2]), upload="--dry" not in sys.argv)
        if "--dry" in sys.argv: print(json.dumps(r["places"], indent=0)[:3000])
    elif cmd == "twc":
        r = do_twc(upload="--dry" not in sys.argv)
        if "--dry" in sys.argv: print(json.dumps(r)[:2000])
    elif cmd == "score":
        score(*sys.argv[2:])
