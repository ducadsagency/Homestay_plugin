import io,os,re,sys
files=[]
for d in ('admin/views','public/views'):
    for f in sorted(os.listdir(d)):
        if f.endswith('.php'): files.append(d+'/'+f)
bad=[]
for p in files:
    s=io.open(p,encoding='utf-8').read()
    op    = len(re.findall(r'^.*\bif\s*\(.*\)\s*:\s*(\?>)?\s*$', s, re.M))
    eif   = len(re.findall(r'^.*\belseif\s*\(.*\)\s*:\s*(\?>)?\s*$', s, re.M))
    op   -= eif
    ff    = len(re.findall(r'^.*\bforeach\s*\(.*\)\s*:\s*(\?>)?\s*$', s, re.M))
    endif = len(re.findall(r'\bendif\s*;', s))
    endfor= len(re.findall(r'\bendforeach\s*;', s))
    els   = len(re.findall(r'\belse\s*:', s))
    ok = (op==endif and ff==endfor)
    if not ok: bad.append(p)
    print('%-24s if=%-2d endif=%-2d foreach=%-2d endforeach=%-2d else=%-2d  %s'%(
        os.path.basename(p),op,endif,ff,endfor,els,'OK' if ok else 'LECH'))
print()
print('File view kiem tra :',len(files),'| lech:',len(bad))
sys.exit(1 if bad else 0)
