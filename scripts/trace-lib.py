import cv2, numpy as np
def trace(ink, S=3, blur=1.4, eps=2.0, min_area=120):
    """ink: uint8, 255=ink. returns (d, W, H) with coordinates in source px."""
    big=cv2.resize(ink,None,fx=S,fy=S,interpolation=cv2.INTER_CUBIC)
    big=cv2.GaussianBlur(big,(0,0),blur)
    _,bw=cv2.threshold(big,127,255,cv2.THRESH_BINARY)
    n,lab,st,_=cv2.connectedComponentsWithStats(bw,8)
    for i in range(1,n):
        if st[i,4]<min_area*S*S: bw[lab==i]=0
    cnts,_=cv2.findContours(bw,cv2.RETR_CCOMP,cv2.CHAIN_APPROX_NONE)
    x0,y0,w,h=cv2.boundingRect(np.vstack(cnts)); pad=6*S
    def path(c):
        c=cv2.approxPolyDP(c,eps,True); Q=(c[:,0,:].astype(float)-[x0-pad,y0-pad])/S
        n=len(Q); out=[f"M{Q[0,0]:.1f} {Q[0,1]:.1f}"]
        for i in range(n):
            p0,p1,p2,p3=Q[i-1],Q[i],Q[(i+1)%n],Q[(i+2)%n]
            c1=p1+(p2-p0)/6; c2=p2-(p3-p1)/6
            out.append("C"+" ".join(f"{v:.1f}".rstrip("0").rstrip(".") for v in (*c1,*c2,*p2)))
        return ''.join(out)+'Z'
    d=''.join(path(c) for c in cnts if len(c)>=8)
    return d,(w+2*pad)/S,(h+2*pad)/S
def svg(d,W,H,title,fill,lang):
    return f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {W:.0f} {H:.0f}" role="img" xml:lang="{lang}"><title>{title}</title><path fill="{fill}" fill-rule="evenodd" d="{d}"/></svg>\n'
