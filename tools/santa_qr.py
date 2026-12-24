import qrcode,cv2,numpy as np
from PIL import Image,ImageDraw,ImageFont,ImageFilter,ImageOps
U='https://youtu.be/1sDfJeDBeBE'
def QR(px):
    q=qrcode.QRCode(error_correction=qrcode.constants.ERROR_CORRECT_M,border=3,box_size=20);q.add_data(U);q.make();return q.make_image().convert('RGB').resize((px,px),Image.LANCZOS)
F=lambda z,w='ExtraBold':ImageFont.truetype(f'../reel1223/fonts/BarlowCondensed-{w}.ttf',z)
logo=Image.open('logo-w.png').convert('RGBA')
bg=Image.open('bg.png').convert('RGB')
def dark(im,k0,k1):
    a=np.asarray(im).astype('f4');x=np.linspace(0,1,a.shape[1])[None,:,None];k=k0+(k1-k0)*x;return Image.fromarray((a*(1-k)+np.array([5,14,38.])*k).astype('u1')).convert('RGBA')
sl=ImageOps.mirror(Image.open('sleigh.png').crop((1080,390,1840,1230)))
def live(d,x,y,h):
    f=F(int(h*.78));w=d.textlength('LIVE NOW',font=f);d.rounded_rectangle((x,y,x+w+h*1.15,y+h),h*.2,fill=(222,30,36));d.ellipse((x+h*.3,y+h*.32,x+h*.66,y+h*.68),fill='white');d.text((x+h*.85,y+h*.52),'LIVE NOW',font=f,fill='white',anchor='lm')
for T,C1,S1,S2 in(('before','Lands in St. John’s at 11 PM','Lands in St. John’s at 11:00 PM','Then across the Island and up through Labrador'),('after','He’s over NL right now!','He’s over NL right now!','See when he gets to your town')):
    c=dark(bg.crop((900,300,900+1280,300+560)),.93,.6);d=ImageDraw.Draw(c)
    live(d,36,32,62);d.text((34,196),'SANTA',font=F(138),fill=(255,72,60),anchor='lm');d.text((34,312),'TRACKER',font=F(138),fill='white',anchor='lm')
    d.text((36,414),C1,font=F(56,'Bold'),fill=(255,212,84),anchor='lm');d.text((36,488),'Scan to watch on YouTube',font=F(56,'Bold'),fill='white',anchor='lm')
    q=QR(500);c.paste(q,(1280-500-30,30));d.rounded_rectangle((0,0,1279,559),0,outline=(255,208,72),width=6)
    c.convert('RGB').resize((640,280),Image.LANCZOS).save(f'{T}-santa-qr-card-640x280.png');c.convert('RGB').save(f'{T}-santa-qr-card-large-1280x560.png')
    # full slide
    s=dark(bg.crop((560,150,2300,1129)).resize((1920,1080),Image.LANCZOS),.9,.45);z=sl.resize((490,int(490*sl.height/sl.width)),Image.LANCZOS);s.alpha_composite(z,(755,5));d=ImageDraw.Draw(s)
    live(d,80,70,92);l=logo.resize((260,int(260*logo.height/logo.width)),Image.LANCZOS);s.alpha_composite(l,(470,72))
    for t,y,f in(('SANTA',360,(255,72,60)),('TRACKER',590,'white')):d.text((74,y),t,font=F(270),fill=f,anchor='lm',stroke_width=12,stroke_fill=(5,14,38))
    d.text((80,775),S1,font=F(82),fill=(255,212,84),anchor='lm',stroke_width=5,stroke_fill=(5,14,38));d.text((80,870),S2,font=F(58,'Bold'),fill='white',anchor='lm',stroke_width=4,stroke_fill=(5,14,38));d.text((80,965),'Or search “Eddie Sheerr” on YouTube',font=F(58,'Bold'),fill=(170,212,240),anchor='lm',stroke_width=4,stroke_fill=(5,14,38))
    Q=560;x=1920-Q-90;y=330;d.rounded_rectangle((x-22,y-110,x+Q+22,y+Q+22),26,fill='white');d.text((x+Q/2,y-52),'SCAN TO WATCH',font=F(86),fill=(200,24,32),anchor='mm');s.paste(QR(Q),(x,y))
    s.convert('RGB').save(f'{T}-santa-qr-slide-1920x1080.png')
D=cv2.QRCodeDetector()
for T in('before','after'):
  for n in('card-640x280','slide-1920x1080'):
    im=cv2.imread(f'{T}-santa-qr-{n}.png')
    for k in(1,.6):
        v=cv2.resize(im,None,fx=k,fy=k,interpolation=cv2.INTER_AREA);v=cv2.imdecode(cv2.imencode('.jpg',v,[1,45])[1],1);v=cv2.copyMakeBorder(v,40,40,40,40,cv2.BORDER_CONSTANT);r=D.detectAndDecode(v)[0];print(T,n,k,r);assert r==U
