import mido,re,subprocess,sys
from concurrent.futures import ThreadPoolExecutor
SC={'C':0,'D':2,'E':4,'F':5,'G':7,'A':9,'B':11}
def mel(s):
    o=[];bars=[]
    for b in s.split('|'):
        n=0
        for t in b.split():
            m=re.match(r"^([A-GR])(#?)([,']*)([\d.]+)$",t);assert m,t
            d=float(m[4]);n+=d;p=None if m[1]=='R' else 60+SC[m[1]]+(1 if m[2] else 0)+12*(m[3].count("'")-m[3].count(','))
            o.append((p,d))
        bars.append(n)
    return o,bars
CH={'C':(0,4,7),'F':(5,9,12),'G':(7,11,14),'D':(2,6,9),'Am':(9,12,16),'Em':(4,7,11),'E':(4,8,11),'Dm':(2,5,9)}
# name,beats/bar,pickup,tempo,key,feel,melody,chords
S=[
('jingle',4,0,176,5,'up',"G,1 E1 D1 C1|G,3 G,.5 G,.5|G,1 E1 D1 C1|A,4|A,1 F1 E1 D1|B,4|G1 G1 F1 D1|E4|G,1 E1 D1 C1|G,4|G,1 E1 D1 C1|A,3 A,1|A,1 F1 E1 D1|G1 G1 G1 G1|A1 G1 F1 D1|C2 G2|E1 E1 E2|E1 E1 E2|E1 G1 C1.5 D.5|E4|F1 F1 F1.5 F.5|F1 E1 E1 E.5 E.5|E1 D1 D1 E1|D2 G2|E1 E1 E2|E1 E1 E2|E1 G1 C1.5 D.5|E4|F1 F1 F1.5 F.5|F1 E1 E1 E.5 E.5|G1 G1 F1 D1|C4","C C C F F G G C C C C F F G G C C C C C F C D G C C C C F C G C"),
('deck',4,0,150,5,'up',"G1.5 F.5 E1 D1|C1 D1 E1 C1|D.5 E.5 F.5 D.5 E1.5 D.5|C1 B,1 C2|G1.5 F.5 E1 D1|C1 D1 E1 C1|D.5 E.5 F.5 D.5 E1.5 D.5|C1 B,1 C2|D1.5 E.5 F1 D1|E1.5 F.5 G1 D1|E.5 F#.5 G1 A.5 B.5 C'1|B1 A1 G2|G1.5 F.5 E1 D1|C1 D1 E1 C1|A.5 A.5 A.5 A.5 G1.5 F.5|E1 D1 C2","C C G/C G/C C C G/C G/C G C/G C/Am D/G C C F/C G/C"),
('silent',3,0,92,10,'soft',"G1.5 A.5 G1|E3|G1.5 A.5 G1|E3|D'2 D'1|B3|C'2 C'1|G3|A2 A1|C'1.5 B.5 A1|G1.5 A.5 G1|E3|A2 A1|C'1.5 B.5 A1|G1.5 A.5 G1|E3|D'2 D'1|F'1.5 D'.5 B1|C'3|E'3|C'1 G1 E1|G1.5 F.5 D1|C3|C3","C C C C G G C C F F C C F F C C G G C C C G C C"),
('wish',3,1,168,7,'waltz',"G,1|C1 C.5 D.5 C.5 B,.5|A,1 A,1 A,1|D1 D.5 E.5 D.5 C.5|B,1 G,1 G,1|E1 E.5 F.5 E.5 D.5|C1 A,1 G,.5 G,.5|A,1 D1 B,1|C2 G,1|C1 C1 C1|B,2 B,1|C1 B,1 A,1|G,2 D1|E1 D1 C1|G1 G,1 G,.5 G,.5|A,1 D1 B,1|C2 G,1|C1 C.5 D.5 C.5 B,.5|A,1 A,1 A,1|D1 D.5 E.5 D.5 C.5|B,1 G,1 G,1|E1 E.5 F.5 E.5 D.5|C1 A,1 G,.5 G,.5|A,1 D1 B,1|C2","C F D G E Am G C C G D G C C G C C F D G E Am G C"),
('joy',2,0,96,2,'up',"C'1 B.75 A.25|G1.5 F.5|E1 D1|C1.5 G.5|A1.5 A.5|B1.5 B.5|C'1.5 C'.5|C'.5 B.5 A.5 G.5|G.75 F.25 E.5 C'.5|C'.5 B.5 A.5 G.5|G.75 F.25 E.5 E.5|E.5 E.5 E.5 E.25 F.25|G1.5 F.25 E.25|D.5 D.5 D.5 D.25 E.25|F1.5 E.25 D.25|C.5 C'1 A.5|G.75 F.25 E.5 F.5|E1 D1|C2","C C C/G C F G C C C C C C C G G C C C/G C"),
('tree',3,1,120,5,'waltz',"G,1|C.75 C.25 C1.5 D.5|E.75 E.25 E1.5 E.5|D.5 E.5 F1 B,1|D1 C1 G,1|C.75 C.25 C1.5 D.5|E.75 E.25 E1.5 E.5|D.5 E.5 F1 B,1|D1 C1 R.5 G.5|G.5 E.5 A1.5 G.5|G.5 F.5 F1.5 F.5|F.5 D.5 G1.5 F.5|F.5 E.5 E1 G,1|C.75 C.25 C1.5 D.5|E.75 E.25 E1.5 E.5|D.5 E.5 F1 B,1|D1 C1","C C G C C C G C C G G C C C G C"),
('nick',4,0,150,7,'up',"E1 E1 E1 E1|D1 D1 D2|C1 C1 C1 C1|E4|A,1 A,1 A,1 A,1|G,1 G,1 C2|D1 C1 D1 E1|D4|E1 E1 E1 E1|D1 D1 D2|C1 C1 C1 C1|E4|A,1 A,1 A,1 A,1|G,1 G,1 C2|D1 C1 D1 E1|C4","C G Am Em F C D G C G Am Em F C G C"),
('faithful',4,1,112,7,'soft',"C1|C2 G,1 C1|D2 G,2|E1 D1 E1 F1|E2 D1 C1|C2 B,1 A,1|B,1 C1 D1 E1|B,2 A,1.5 G,.5|G,4|G2 F1 E1|F2 E2|D1 E1 C1 D1|B,1.5 A,.5 G,1 C1|C1 B,1 C1 D1|C2 G,1 E1|E1 D1 E1 F1|E2 D1 E1|F1 E1 D1 C1|B,2 C1 F1|E2 D1.5 C.5|C3","C G C C/G Am/D G/C G/D G C G/C G G C/G C C/G C/G F/C G/F C/G C"),
]
LEAD={'up':[(9,11),(73,48)],'soft':[(8,48),(73,48)],'waltz':[(11,9),(71,11)]}
def build(x):
    name,bb,pk,bpm,key,feel,ms,cs=x
    m,bars=mel(ms);cs=cs.split()
    bars2=bars[1:] if pk else bars
    if pk:assert bars[0]==pk
    for i,b in enumerate(bars2):assert b==bb or (i==len(bars2)-1 and b<=bb),(name,i,b)
    assert len(bars2)==len(cs),(name,len(bars2),len(cs))
    if key>7:key-=12
    T=480;ev=[]
    def nt(t,d,p,v,c):
        a=int(t*T);ev.append((a,1,mido.Message('note_on',note=p,velocity=v,channel=c)));ev.append((a+max(30,int(d*T*.95)),0,mido.Message('note_off',note=p,velocity=0,channel=c)))
    def acc(t0,ch,start,last=False):
        c=[key+n for n in CH[ch]];n=int(bb if isinstance(bb,int) else bb)
        return c
    L=len(cs)*bb;intro=2*bb if bb!=2 else 4;t0=intro;passes=2
    allb=[]
    ic=['C','G'];
    for i in range(int(intro//bb)):allb.append((i*bb,ic[min(i,1)]))
    for p in range(passes):
        for i,c in enumerate(cs):allb.append((t0+p*L+i*bb,c))
    end=t0+passes*L
    for bi,(t,c) in enumerate(allb):
        parts=c.split('/');w=bb/len(parts)
        for k,q in enumerate(parts):
            tt=t+k*w;tri=[48+key+n for n in CH[q]]
            for n in tri:nt(tt,w,n+(12 if n<56 else 0),40 if feel!='soft' else 46,3)      # strings
            root=36+(key+CH[q][0])%12; root+=0 if root>=40 else 12
            up=[n+12 for n in tri]
            if feel=='soft':
                arp=[tri[0],tri[1],tri[2],up[0],tri[2],tri[1]];st=.5
                for j in range(int(w/st)):nt(tt+j*st,.9,arp[j%6]+12,50,2)
                nt(tt,w,root,62,4)
            else:
                nt(tt,.9,root,74,4)
                if w>=4:nt(tt+2,.9,root+(7 if root+7<55 else -5),68,4)
                if bb==3:
                    for j in (1,2):
                        for n in up:nt(tt+j,.45,n,46,2)
                else:
                    for j in range(int(w)):
                        for n in up:nt(tt+j+.5,.3,n,44,2)
        if feel!='soft':
            for j in range(int(bb*(2 if bb==2 else 1))):
                st=.5 if bb==2 else 1;nt(t+j*st,.2,83,72 if j%2==0 else 54,9)
        elif bi%4==0:nt(t,1,81,40,9)
    # little bell intro
    for j in range(int(intro*2) if feel!='soft' else int(intro)):
        s=.5 if feel!='soft' else 1;q=ic[0] if j*s<intro/2 else ic[1];n=CH[q];nt(j*s,.5,72+key+[n[0],n[1],n[2],n[1]][j%4],58,0)
    for p in range(passes):
        t=t0+p*L-pk
        for q,d in m:
            if q is not None:
                q+=key;base=84 if feel!='soft' else 72
                nt(t,d,q+12 if p==0 else q+12,82 if p==0 else 78,p)
                if p==1:nt(t,d,q+(24 if feel!='soft' else 12),50,0)
            t+=d
    # ending chord
    for n in (0,4,7,12):nt(end,3,60+key+n,60,3);nt(end+n*.03,3,72+key+n,66,0)
    nt(end,3,(36+key%12),70,4)
    if feel!='soft':nt(end,.5,83,90,9)
    a,b=LEAD[feel];mf=mido.MidiFile(ticks_per_beat=T);tr=mido.MidiTrack();mf.tracks.append(tr)
    tr.append(mido.MetaMessage('set_tempo',tempo=mido.bpm2tempo(bpm)))
    for c,pg,vol,pan in((0,a[0],96,74),(1,b[1],92,54),(2,46 if feel=='soft' else 24 if bb!=3 else 0,84,40),(3,48,70,84),(4,32,92,64)):
        tr.append(mido.Message('program_change',program=pg,channel=c))
        for cc,v in((7,vol),(10,pan),(91,60)):tr.append(mido.Message('control_change',control=cc,value=v,channel=c))
    tr.append(mido.Message('control_change',control=7,value=80,channel=9));tr.append(mido.Message('control_change',control=91,value=50,channel=9))
    l=0
    for a_,_,msg in sorted(ev,key=lambda e:(e[0],e[1])):tr.append(msg.copy(time=a_-l));l=a_
    mf.save(name+'.mid');return name,(end+3)*60/bpm
LEAD={'up':[(9,),(73,)],'soft':[(8,),(48,)],'waltz':[(11,),(71,)]};LEAD={k:(v[0],(None,v[1][0])) for k,v in LEAD.items()}
R=[build(x) for x in S]
def ren(r):
    n,d=r
    subprocess.run(['fluidsynth','-ni','-g','0.6','-r','44100','-F',n+'.wav','/usr/share/sounds/sf2/FluidR3_GM.sf2',n+'.mid'],check=True,capture_output=True)
    subprocess.run(['ffmpeg','-v','error','-y','-i',n+'.wav','-af',f'atrim=0:{d+3},afade=t=out:st={d+.5}:d=2.5,loudnorm=I=-19:TP=-2:LRA=9','-ar','44100',n+'_n.wav'],check=True);return n,round(d+3)
with ThreadPoolExecutor(4) as e:print(list(e.map(ren,R)))
open('l.txt','w').write(''.join(f"file '{n}_n.wav'\n" for n,_ in R))
subprocess.run('ffmpeg -v error -y -f concat -i l.txt -c:a libmp3lame -b:a 128k santa-carols.mp3',shell=True,check=True)
print(subprocess.run('ffprobe -v error -show_entries format=duration,size -of csv santa-carols.mp3; ffmpeg -hide_banner -i santa-carols.mp3 -af volumedetect,silencedetect=n=-45dB:d=2 -f null - 2>&1 | grep -E "mean|max|silence_"',shell=True,capture_output=True,text=True).stdout)
