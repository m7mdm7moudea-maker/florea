import os,cv2,numpy as np,sys,importlib.util
HERE=os.path.dirname(os.path.abspath(__file__)); ROOT=os.path.dirname(HERE)
SRC=os.path.join(ROOT,'docs','brand'); OUT=os.path.join(ROOT,'assets','img','logo')
spec=importlib.util.spec_from_file_location('tl',os.path.join(HERE,'trace-lib.py')); tl=importlib.util.module_from_spec(spec); spec.loader.exec_module(tl)
im=cv2.imread(os.path.join(SRC,'florea-en-source.png')); b,g,r=[im[:,:,i].astype(float) for i in range(3)]
lum=0.299*r+0.587*g+0.114*b
ink=np.clip((150-lum)/55,0,1)*(r>g+4)*(b>g)
ink[:675,:]=0; ink[890:,:]=0          # wordmark band only (tagline is pink, excluded by lum)
ink=(ink*255).astype(np.uint8)
n,lab,st,_=cv2.connectedComponentsWithStats((ink>100).astype(np.uint8),8)
for i in range(1,n):
    x,y,w,h,a=st[i]
    if y+h<745 and a<400: ink[lab==i]=0   # bow/stem remnants above the letters (keeps the é accent)
d,W,H=tl.trace(ink,S=4,blur=1.6,eps=2.2,min_area=60)
for name,col in [('en.svg','#482D43'),('en-white.svg','#FFF9F3')]:
    open(os.path.join(OUT,name),'w',encoding='utf-8').write(tl.svg(d,W,H,'Floréa',col,'en'))
print('viewBox',round(W),round(H),'bytes',len(d))
