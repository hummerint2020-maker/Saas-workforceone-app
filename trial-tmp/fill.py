import sys,json; sys.path.insert(0,sys.path[0]); from mk import *
kind,tpl,out=sys.argv[1:4]; shift=sys.argv[4] if len(sys.argv)>4 else ''; S=staff(60)
if kind=='clean': fill(tpl,[t(s,shift if i<12 else '') for i,s in enumerate(S[:20])],out)
elif kind=='over': fill(tpl,[t(s) for s in S[:30]],out)
elif kind=='more': fill(tpl,[t(s) for s in S[:25]],out)
elif kind=='other': fill(tpl,[t(s) for s in S[30:33]],out)
elif kind=='mistakes':
    R=[]
    def row(i,**k): x=t(S[i]); x.update(k); R.append(x)
    row(0); row(1); row(2); row(3); row(4,Email='01001234567'); row(5,Email=''); row(6,Department='مخزن'); row(7,Manager='أحمد'); row(8,Gender='ولد',Manager='')
    row(9,**{'Hiring date':'15/3/2022'}); row(10,**{'Hiring date':'2027-02-01'}); row(11,Shift='صباحي',Manager=''); row(1); row(12,Manager='01001234567')
    fill(tpl,R,out)
