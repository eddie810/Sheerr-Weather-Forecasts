# Santa's list: towns and communities only (Eddie, Dec 24, 2026). in: santa-places.json (from santa_places.py) + cgndb.json -> sp_towns.json
import json,re,math,collections
P=json.load(open('santa-places.json'));al=json.load(open('cgndb.json'))
def nm(s):
    s=s.lower().replace('’',"'").replace('saint ','st ').replace('st. ','st ').replace("'",'');return re.sub(r'[^a-zà-ÿ]','',s)
km=lambda a,b,c,d:math.hypot((a-c)*111.2,(b-d)*111.2*math.cos(math.radians(a)))
ix=collections.defaultdict(list)
for k,i in al:
    if i['status']['code']=='official':ix[nm(i['name'])].append(i)
S=lambda t:{x.strip() for x in t.split(';')}
KEEPCODE={1,2,37,101,113,117,402,512,104,201}
RESCUE=S("Churchill Falls;Bell Island;Glovertown South;L’Anse-Amour;St. Julien’s;South Branch;Cape Anguille;Dark Cove;Villa Marie;Lumsden South;Daniel’s Cove;Upper Amherst Cove;Plate Cove East")
# old fishing stations, resettled places, railway stops, streets and city neighbourhoods
DROP=S("Mud Pond;Aillik;Davis Inlet;Nutak;Dead Islands;Eagle River;Twin Falls;Pass Island;Chateau;Chimney Tickle;Comfort Bight;Emily Harbour;Fishing Ships Harbour;Francis Harbour;Grey Islands Harbour;Hatchet Harbour;Holton;Seal Bight;Seal Islands Harbour;Smokey;Snack Cove;Snug Harbour;Spotted Island;Table Bay;Venison Islands;Fischot Islands;Burnt Village;Camp Bay;Camp Boggy;Pitts Harbour;Trump Islands;Woody Island;Ship Island;Cape Onion Head;Island Harbour;Indian Harbour;Man of War Cove;North Boat Harbour;Three Mile Rock;Separation Point;Burnt Stump;Juniper Stump;Roundabout;Glenvilla Court;Thorburn Road;Parkview;Spruce Park;Windsor Heights;Grenfell Heights;Cahill Point;Silver Point;Shoal Point;Red Point;Junction Brook;Gulch;Path End;Pick Eyes;Tickles;Graven Bank;Bally Haly;Battery;The Battery;Churchill Park;Rabbit Town;Mount Cashel;Glenridge Crescent;Country Road;Pentons Heights;Random Heights;North Pond Heights;Virginia Park;Wedgewood Park;West Mines;Bishops Beach;Sandy Beach;North Side;Southside;Birch Hills;Buckles Point;Seal Rocks;Mouse Island;Frog Marsh;Cupids Crossing;Donovans;Evergreen Village;Deer Park/Vineland Road;Georges Lake;Cape Freels;Penetanguishene;East Meadows;Cooperage;Hoylestown;Little Port;Old Mill;Davey Hanns Landing;Davis Island;Bellmans Cove;Little Quirpon;Random Sound West;Smith Sound")
WORD=re.compile(r'\b(pond|lake|siding|station|depot|road|estates|park)\b|^the (?!dock$)',re.I)
OKW={'Mud Lake'}
out=[];gone=[]
for p in P:
    n,la,lo=p;c={int(i['generic']['code']) for i in ix[nm(n)] if km(la,lo,i['latitude'],i['longitude'])<8}
    muni=bool(c&{1,2,37})
    ok=muni or n in RESCUE or n in OKW or (bool(c&KEEPCODE) and n not in DROP and not WORD.search(n))
    (out if ok else gone).append(p)
json.dump(out,open('sp_towns.json','w'),ensure_ascii=False)
if __name__=='__main__':
    N={p[0] for p in out};print(len(P),'->',len(out));print('water/word names kept:',[p[0] for p in out if re.search(r'pond|lake|station|island|junction',p[0],re.I)])
    st=re.findall(r'\["([^"]+)",[\d.]+,-[\d.]+\]',open('santa_snippet_335.php').read().split('NLD=')[1][:2500])
    print('stops missing',[s for s in st if s not in N and s not in('Port aux Basques',)],[n for n in N if 'aux Basques' in n])
    print('TOWN lost',[p[0] for p in gone if any(int(i['generic']['code']) in(1,2,37) and km(p[1],p[2],i['latitude'],i['longitude'])<8 for i in ix[nm(p[0])])])
