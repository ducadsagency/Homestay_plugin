import io,os,re,sys
files=[]
for d,_,fs in os.walk('.'):
    if any(x in d for x in ('vendor','.git','node_modules')): continue
    for f in fs:
        if f.endswith('.php'):
            files.append(os.path.join(d,f).replace(os.sep,'/'))
files=sorted(files)
defined={}
problems=[]
for p in files:
    s=io.open(p,encoding='utf-8').read()
    o,c=s.count('{'),s.count('}')
    if o!=c: problems.append('NGOAC LECH %-68s open=%d close=%d'%(p,o,c))
    if not s.startswith('<?php'): problems.append('THIEU mo the php: %s'%p)
    for m in re.finditer(r'^(?:final |abstract )?(class|interface)\s+(\w+)',s,re.M):
        defined[m.group(2)]=p
for sym,p in sorted(defined.items()):
    if not sym.startswith('Hotel_Booking_'): continue
    if '/tests/' in p: continue
    base=os.path.basename(p)
    ec='class-'+sym.replace('_','-').lower()+'.php'
    ei='interface-'+sym.replace('_','-').lower()+'.php'
    if base not in (ec,ei):
        problems.append('AUTOLOAD %-42s file=%-52s can=%s'%(sym,base,ec))
referenced=set()
for p in files:
    s=io.open(p,encoding='utf-8').read()
    for m in re.finditer(r'\b(Hotel_Booking_[A-Za-z_]+)\b',s):
        referenced.add(m.group(1))
for r in sorted(referenced):
    if r not in defined: problems.append('KHONG TIM THAY CLASS: %s'%r)
print('File PHP quet   :',len(files))
print('Class/interface :',len(defined))
print('Van de          :',len(problems))
for x in problems: print('  -',x)
sys.exit(1 if problems else 0)
