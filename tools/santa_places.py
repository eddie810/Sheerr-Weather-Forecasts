import json,re,math,collections
al=json.load(open('cgndb.json'));h=json.load(open('hms-places.json'))
def nm(s):
    s=s.lower().replace('’',"'").replace('saint ','st ').replace('st. ','st ').replace("'",'');return re.sub(r'[^a-zà-ÿ]','',s)
def km(a,b):return math.hypot((a[1]-b[1])*111.2,(a[2]-b[2])*111.2*math.cos(math.radians(a[1])))
DROP={'5010','400','412','417','4','203','512'}
SKIP={'Downtown St. John’s','The Golden Circle','Mt St Margaret','Crooks Lake Lodge','Bay St. George','Goobies Station','Savage Cove-Sandy Cove-Shoal Cove East','Northwest Brook-Ivany’s Cove-Queens Cove','Portugal Cove-St. Phillip’s','Portugal Cove-St. Philip’s','Indian Bay (Parsons Point)','Samiajij Miawpukek','Main Dam','Marble Mountain Ski Area','Happy Valley','Goose Bay'}
out=[]
def add(n,la,lo,src,r):
    n=n.replace("'",'’').replace('Happy Valley - Goose Bay','Happy Valley-Goose Bay')
    n=re.sub(r' \(settlement\)$','',n).replace(' - ','-')
    if n.startswith('Lethbridge, '):n='Lethbridge'
    if n in SKIP:return
    if n in('St. John’s','Happy Valley-Goose Bay','Grand Falls-Windsor'):r=60
    x=[n,round(la,3),round(lo,3),src]
    for o in out:
        d=km(o,x)
        if nm(o[0])==nm(n) and d<r:return
    out.append(x)
for k,i in al:
    if i['status']['code']!='official' or i['generic']['code'] in DROP:continue
    add(i['name'],i['latitude'],i['longitude'],1,6)
n1=len(out);un=[]
off={nm(i['name']) for k,i in al if i['status']['code']!='official'}
for p in h:
    b=len(out)
    # old spelling of a place already listed next door -> skip
    if nm(p[0]) in off and any(km(o,[0,p[1],p[2]])<2.5 for o in out):continue
    add(p[0],p[1],p[2],0,8)
    if len(out)>b:un.append(p[0])
print(n1,len(out),un[:60])
bad=[o[0] for o in out if re.search(r'negro|nigger|squaw|eskimo|indian|savage|jew|chink',o[0],re.I)];print('CHECK',bad)
print('long',sorted((o[0] for o in out),key=len)[-8:])
print([o[0] for o in out if o[2]<-68 or o[1]>60.5 or o[1]<46.5])
add('Portugal Cove-St. Philip’s ',47.627,-52.852,0,1)
for o in out:o[0]=o[0].strip()
# true doubles from joining the two lists (Eddie, Dec 24, 2026)
DROP2={('Francois',47.568),('Grand Falls',48.933),('Samson’s Island',49.5),('Seldom Come By',49.616),('Lethbridge',48.358),('Grand Le Pierre',47.683),('Harbour Round',49.85),('Indian Bay',49.033),('Rushy Pond',48.95)}
out=[o for o in out if (o[0],o[1]) not in DROP2]
for w in('St. John’s','Happy Valley-Goose Bay','Grand Falls-Windsor','Portugal Cove-St. Philip’s','Francois','Lethbridge'):print(w,[o for o in out if o[0]==w])
out.sort(key=lambda o:nm(o[0]))
json.dump([o[:3] for o in out],open('santa-places.json','w'),ensure_ascii=False,separators=(',',':'))
names=[nm(o[0]) for o in out]
for t in ["St. John's",'Dildo','Come By Chance','Conne River','Natuashish','Black Tickle','Francois','Grey River','McCallum','Ramea','Gaultois','Little Bay Islands','Tilting','Change Islands','Great Harbour Deep','Heart’s Content','Torbay','Paradise','Portugal Cove-St. Philip’s','Conception Bay South','Grand Falls-Windsor','Bay Bulls','Petites','Merasheen','Joe Batt’s Arm','Norris Arm','Steady Brook','Wabush','Williams Harbour',"L'Anse aux Meadows",'Port Hope Simpson','North West River','Goulds','Pouch Cove','Happy Adventure','Little Heart’s Ease','Nain','Tors Cove','Codroy','Cow Head','Daniels Harbour','Lamaline']:
    if nm(t) not in names:print('MISSING',t,[o[0] for o in out if nm(t)[:7] in nm(o[0])][:5])
