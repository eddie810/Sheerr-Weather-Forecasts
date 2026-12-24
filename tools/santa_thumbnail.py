from PIL import Image,ImageDraw,ImageFont,ImageFilter,ImageOps,ImageEnhance
import numpy as np
S=2;W,H=1280*S,720*S
bg=Image.open('bg.png').convert('RGB');bg=bg.crop((560,150,560+1740,150+979)).resize((W,H),Image.LANCZOS)
bg=ImageEnhance.Contrast(ImageEnhance.Brightness(ImageEnhance.Color(bg).enhance(1.15)).enhance(1.1)).enhance(1.08)
a=np.asarray(bg).astype('f4');x=np.linspace(0,1,W)[None,:,None];k=np.clip(1-(x-.30)/.36,0,1);k=(k*k*(3-2*k))*.86;a=a*(1-k)+np.array([4,12,34.])*k
bg=Image.fromarray(a.astype('u1')).convert('RGBA')
s=Image.open('sleigh.png').crop((1080,390,1840,1230));s=ImageOps.mirror(s)
sw=int(660*S);s=s.resize((sw,int(sw*s.height/s.width)),Image.LANCZOS)
px,py=int(612*S),int(-4*S)
al=s.getchannel('A')
g=Image.new('RGBA',(W,H),(0,0,0,0));m=Image.new('L',(W,H),0);m.paste(al,(px,py));gl=m.filter(ImageFilter.GaussianBlur(26*S));gc=Image.new('RGBA',(W,H),(255,214,110,0));gc.putalpha(gl.point(lambda v:min(255,int(v*1.0))));bg=Image.alpha_composite(bg,gc)
sh=Image.new('RGBA',(W,H),(0,0,0,0));sm=Image.new('L',(W,H),0);sm.paste(al,(px+8*S,py+12*S));sh.putalpha(sm.filter(ImageFilter.GaussianBlur(6*S)).point(lambda v:int(v*.6)));bg=Image.alpha_composite(bg,sh);L=Image.new('RGBA',(W,H),(0,0,0,0));L.paste(s,(px,py));bg=Image.alpha_composite(bg,L)
d=ImageDraw.Draw(bg);F=lambda z,w='ExtraBold':ImageFont.truetype(f'../reel1223/fonts/BarlowCondensed-{w}.ttf',int(z*S))
def t(xy,q,z,f,sw=9):
    x,y=xy[0]*S,xy[1]*S;l=Image.new('RGBA',(W,H),(0,0,0,0));ImageDraw.Draw(l).text((x+5*S,y+8*S),q,font=F(z),fill=(0,0,0,200),anchor='ls',stroke_width=sw*S,stroke_fill=(0,0,0,200));bg.alpha_composite(l.filter(ImageFilter.GaussianBlur(5*S)));ImageDraw.Draw(bg).text((x,y),q,font=F(z),fill=f,anchor='ls',stroke_width=sw*S,stroke_fill=(6,14,36))
t((46,318),'SANTA',226,(255,66,56));t((48,484),'TRACKER',176,(255,255,255))
d=ImageDraw.Draw(bg)
d.rounded_rectangle((50*S,522*S,590*S,598*S),14*S,fill=(255,208,72));d.text((320*S,559*S),'NEWFOUNDLAND & LABRADOR',font=F(45),fill=(16,26,48),anchor='mm')
f=F(46);d.rounded_rectangle((50*S,44*S,190*S,104*S),12*S,fill=(222,30,36));d.ellipse((68*S,65*S,86*S,83*S),fill='white');d.text((98*S,74*S),'LIVE',font=f,fill='white',anchor='lm')
lg=Image.open('logo-w.png').convert('RGBA');lg=lg.resize((180*S,int(180*S*lg.height/lg.width)),Image.LANCZOS);bg.alpha_composite(lg,(212*S,74*S-lg.height//2))
d.text((52*S,704*S),'© Mapbox © OpenStreetMap © Maxar',font=F(15,'Bold'),fill=(190,205,225,190),anchor='ls')
bg.convert('RGB').resize((1280,720),Image.LANCZOS).save('santa-tracker-youtube-thumbnail.png');bg.convert('RGB').resize((1280,720),Image.LANCZOS).save('santa-tracker-youtube-thumbnail.jpg',quality=93)
