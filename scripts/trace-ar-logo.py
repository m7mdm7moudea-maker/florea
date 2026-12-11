# يتتبّع اللوجو العربي من docs/brand/arabic-logo-source.png ويكتب assets/img/logo/ar.svg و ar-white.svg
# الاستخدام (من جذر الريبو): python scripts/trace-ar-logo.py [step] [epsilon]
import cv2, numpy as np, sys, os
ROOT=os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
SRC=os.path.join(ROOT,'docs','brand','arabic-logo-source.png')
OUT=os.path.join(ROOT,'assets','img','logo')
src=cv2.imread(SRC,cv2.IMREAD_GRAYSCALE)
assert src is not None, 'missing '+SRC
S=3
big=cv2.resize(src,None,fx=S,fy=S,interpolation=cv2.INTER_CUBIC)
big=cv2.GaussianBlur(big,(0,0),1.6)
_,bw=cv2.threshold(big,0,255,cv2.THRESH_BINARY_INV+cv2.THRESH_OTSU)
# remove specks
n,lab,st,_=cv2.connectedComponentsWithStats(bw,8)
for i in range(1,n):
    if st[i,4]<150*S*S: bw[lab==i]=0
cnts,hier=cv2.findContours(bw,cv2.RETR_CCOMP,cv2.CHAIN_APPROX_NONE)
x0,y0,w,h=cv2.boundingRect(np.vstack(cnts))
pad=6*S
def smooth_path(c):
    if len(sys.argv)>2: c=cv2.approxPolyDP(c,float(sys.argv[2]),True)
    pts=c[:,0,:].astype(float)
    # resample every ~step px along contour
    step=int(sys.argv[1]) if len(sys.argv)>1 else 14
    d=np.r_[0,np.cumsum(np.hypot(*np.diff(np.vstack([pts,pts[:1]]),axis=0).T))]
    L=d[-1]; m=max(8,int(L/step))
    t=np.linspace(0,L,m,endpoint=False)
    P=np.vstack([pts,pts[:1]])
    xs=np.interp(t,d,P[:,0]); ys=np.interp(t,d,P[:,1])
    # light smoothing
    k=np.array([1,2,3,2,1],float); k/=k.sum()
    xs=np.convolve(np.r_[xs[-2:],xs,xs[:2]],k,'valid'); ys=np.convolve(np.r_[ys[-2:],ys,ys[:2]],k,'valid')
    if len(sys.argv)>2: xs,ys=pts[:,0],pts[:,1]
    Q=np.c_[xs,ys]; Q=(Q-[x0-pad,y0-pad])/S/2
    n=len(Q); out=[f"M{Q[0,0]:.1f} {Q[0,1]:.1f}"]
    for i in range(n):
        p0,p1,p2,p3=Q[i-1],Q[i],Q[(i+1)%n],Q[(i+2)%n]
        c1=p1+(p2-p0)/6; c2=p2-(p3-p1)/6
        out.append("C"+" ".join(f"{v:.1f}".rstrip("0").rstrip(".") for v in (*c1,*c2,*p2)))
    return ''.join(out)+'Z'
d=''.join(smooth_path(c) for c in cnts if len(c)>=8)
W=(w+2*pad)/S/2; H=(h+2*pad)/S/2
for name,col in [('ar.svg','#482D43'),('ar-white.svg','#FFF9F3')]:
    svg=f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W:.0f} {H:.0f}" role="img"><title>فلوريدا</title><path fill="{col}" fill-rule="evenodd" d="{d}"/></svg>\n'
    open(os.path.join(OUT,name),'w',encoding='utf-8').write(svg)
print('contours',len(cnts),'viewBox',round(W),round(H),'bytes',len(d))
