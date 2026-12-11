import os,cv2,numpy as np,importlib.util
HERE=os.path.dirname(os.path.abspath(__file__)); ROOT=os.path.dirname(HERE)
SRC=os.path.join(ROOT,'docs','brand'); OUT=os.path.join(ROOT,'assets','img','logo')
spec=importlib.util.spec_from_file_location('tl',os.path.join(HERE,'trace-lib.py')); tl=importlib.util.module_from_spec(spec); spec.loader.exec_module(tl)
g=cv2.imread(os.path.join(SRC,'florea-ar-source.png'),cv2.IMREAD_GRAYSCALE).astype(float)
ink=(np.clip((200-g)/90,0,1)*255).astype(np.uint8)
d,W,H=tl.trace(ink,S=3,blur=1.6,eps=2.0,min_area=150)
for name,col in [('ar.svg','#482D43'),('ar-white.svg','#FFF9F3')]:
    open(os.path.join(OUT,name),'w',encoding='utf-8').write(tl.svg(d,W,H,'فلوريا',col,'ar'))
print('viewBox',round(W),round(H),'bytes',len(d))
