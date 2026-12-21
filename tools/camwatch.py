#!/usr/bin/env python3
"""Storm Centre camera watch (Dec 21, 2026; snippet "Worst weather on camera").

  python3 tools/camwatch.py sheets <dir>     download every highway camera, write numbered contact sheets
                                             <dir>/sheet-N.jpg (3x3 tiles) + <dir>/cams.json
  python3 tools/camwatch.py send <dir>       read <dir>/ratings.json and send the worst ones to the site
  python3 tools/camwatch.py clear            clear the Storm Centre box

ratings.json = {"summary": "...", "ratings": [{"n": 7, "score": 1-5, "label": "Heavy snow, poor visibility",
                "why": "one plain sentence"} ...]}  (n = tile number on the sheets; only cameras worth showing need a row)
Scores: 5 severe (whiteout, road buried, flooding), 4 rough (heavy snow / blowing snow, snow-covered road),
3 poor (steady snow or heavy rain, slushy road), 2 fair (light precip, wet road), 1 calm/clear.
"""
import io, json, os, sys, time, base64, urllib.request
from PIL import Image, ImageDraw, ImageFont

SITE = "https://sheerrweather.ca"
AUTH = os.environ.get("SW_WP_AUTH", "")
UA = "Mozilla/5.0 (SheerrWeather camwatch)"
TW, TH, COLS, ROWS = 640, 360, 3, 3


def get(url, auth=False, timeout=30):
    h = {"User-Agent": UA}
    if auth:
        h["Authorization"] = "Basic " + AUTH
    return urllib.request.urlopen(urllib.request.Request(url, headers=h), timeout=timeout).read()


def font(sz):
    for f in ("/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf", "/System/Library/Fonts/Supplemental/Arial Bold.ttf"):
        if os.path.exists(f):
            return ImageFont.truetype(f, sz)
    return ImageFont.load_default()


def sheets(out):
    os.makedirs(out, exist_ok=True)
    cams = json.loads(get(SITE + "/wp-json/sw-tv/v1/roadmap"))["cams"]
    now, keep = time.time(), []
    for c in cams:
        if not c.get("ok"):
            continue
        if c.get("t") and now - c["t"] > 90 * 60:   # picture over 90 min old: skip
            continue
        try:
            im = Image.open(io.BytesIO(get(c["url"]))).convert("RGB")
        except Exception as e:
            print("skip", c["name"], e)
            continue
        n = len(keep) + 1
        fn = os.path.join(out, f"cam-{n}.jpg")
        im.save(fn, quality=88)
        keep.append({"n": n, "name": c["name"], "reg": c.get("reg", ""), "file": fn, "url": c["url"]})
        time.sleep(0.3)
    per = COLS * ROWS
    f1, f2 = font(30), font(20)
    for s in range(0, len(keep), per):
        sheet = Image.new("RGB", (TW * COLS, TH * ROWS), (20, 20, 20))
        d = ImageDraw.Draw(sheet)
        for i, c in enumerate(keep[s:s + per]):
            x, y = (i % COLS) * TW, (i // COLS) * TH
            sheet.paste(Image.open(c["file"]).resize((TW, TH)), (x, y))
            d.rectangle([x, y, x + TW - 1, y + 40], fill=(0, 0, 0))
            d.text((x + 8, y + 4), f"#{c['n']}", fill=(255, 220, 0), font=f1)
            d.text((x + 80, y + 10), c["name"][:44], fill=(255, 255, 255), font=f2)
            d.rectangle([x, y, x + TW - 1, y + TH - 1], outline=(0, 0, 0), width=3)
        sheet.save(os.path.join(out, f"sheet-{s // per + 1}.jpg"), quality=85)
    json.dump({"t": int(now), "cams": keep}, open(os.path.join(out, "cams.json"), "w"), indent=1)
    print(len(keep), "cameras,", (len(keep) + per - 1) // per, "sheets in", out)


def post(body):
    req = urllib.request.Request(SITE + "/wp-json/sw-camwatch/v1/set", data=json.dumps(body).encode(),
                                 headers={"User-Agent": UA, "Authorization": "Basic " + AUTH,
                                          "Content-Type": "application/json"}, method="POST")
    return json.loads(urllib.request.urlopen(req, timeout=60).read())


def send(out, top=6):
    meta = json.load(open(os.path.join(out, "cams.json")))
    by = {c["n"]: c for c in meta["cams"]}
    r = json.load(open(os.path.join(out, "ratings.json")))
    rows = sorted([x for x in r["ratings"] if x["n"] in by and x.get("score", 1) >= 3],
                  key=lambda x: -x["score"])[:top]
    picks = []
    for x in rows:
        c = by[x["n"]]
        im = Image.open(c["file"]).convert("RGB")
        im.thumbnail((960, 540))
        b = io.BytesIO()
        im.save(b, "JPEG", quality=80)
        picks.append({"name": c["name"], "reg": c["reg"], "score": x["score"], "label": x.get("label", ""),
                      "why": x.get("why", ""), "img": base64.b64encode(b.getvalue()).decode()})
    res = post({"t": meta["t"], "summary": r.get("summary", ""), "rated": len(by), "picks": picks})
    print(json.dumps({k: v for k, v in res.items() if k != "state"}), [p["name"] for p in picks])


if __name__ == "__main__":
    cmd = sys.argv[1] if len(sys.argv) > 1 else ""
    if cmd == "sheets":
        sheets(sys.argv[2])
    elif cmd == "send":
        send(sys.argv[2])
    elif cmd == "clear":
        print(post({"t": int(time.time()), "picks": []}))
    else:
        print(__doc__)
