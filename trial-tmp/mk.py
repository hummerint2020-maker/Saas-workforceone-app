import openpyxl,datetime,io,random
F=['أحمد','محمد','منى','كريم','سارة','يوسف','نورهان','محمود','دينا','عمر','ليلى','طارق','هبة','حسن','رانيا','مصطفى','إيمان','شريف','سلمى','وليد','مريم','إسلام','آية','خالد']
L=['عبد الرحمن','السيد','فتحي','حسين','جمال الدين','النجار','أبو زيد','الشافعي']
DEP=['المبيعات','المخزن','التوصيل','الحسابات']
def staff(n):
    out=[]
    for i in range(n):
        name=F[i%24]+' '+L[(i*3+i//24)%8]+(' '+F[(i*5+1)%24] if i%4==0 else '')
        out.append(dict(name=name,email='emp%02d@nour-dist.example'%(i+1),dep=DEP[i%4],mgr='' if i==0 else ('emp01@nour-dist.example' if i<5 else 'emp%02d@nour-dist.example'%(2+i%4)),g='ذكر' if i%2==0 else 'أنثى',d=datetime.date(2020+i%6,1+i%12,1+i%28)))
    return out
def book(rows,path):
    wb=openpyxl.Workbook(); ws=wb.active
    for r in rows: ws.append(r)
    wb.save(path)
def fill(tpl,rows,path):
    wb=openpyxl.load_workbook(tpl); ws=wb.worksheets[0]; at={str(c.value).replace(' *',''):c.column for c in ws[1]}
    for i,r in enumerate(rows):
        for k,v in r.items():
            if v not in (None,''): ws.cell(i+2,at[k]).value=v
    wb.save(path)
def t(p,shift=''):
    return {'Name':p['name'],'Email':p['email'],'Department':p['dep'],'Manager':p['mgr'],'Gender':p['g'],'Hiring date':p['d'].isoformat(),'Shift':shift}
