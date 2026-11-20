import re
from pathlib import Path

root=Path('.')
route_re=re.compile(r"\$(?:r|router)->(get|post|put|patch|delete|any)\s*\(\s*(['\"])(.*?)\2",re.I)
routes=[]
for f in [root/'routes/web.php', root/'routes/api.php']:
    s=f.read_text(encoding='utf-8',errors='ignore')
    for m in route_re.finditer(s): routes.append((m.group(1).upper(),m.group(3),f,m.start()))

def route_regex(route):
    parts=[]; pos=0
    for m in re.finditer(r'\{(\w+)(\.\.\.|\?)?\}',route):
        parts.append(re.escape(route[pos:m.start()]))
        parts.append('.+' if m.group(2)=='...' else ('[^/]*' if m.group(2)=='?' else '[^/]+'))
        pos=m.end()
    parts.append(re.escape(route[pos:]))
    return re.compile('^'+''.join(parts)+'/?$')

compiled=[(method,path,route_regex(path)) for method,path,_,_ in routes]
issues=[]
files=list((root/'app/Views').rglob('*.php'))+[root/'routes/web.php']
for f in files:
    s=f.read_text(encoding='utf-8',errors='ignore')
    for m in re.finditer(r'\b(href|action|formaction)\s*=\s*(["\'])(.*?)\2',s,re.I|re.S):
        raw=m.group(3).strip()
        if not raw.startswith('/') or raw.startswith('//') or raw.startswith(('/storage/','/public/')): continue
        method='POST' if m.group(1).lower() in ('action','formaction') and re.search(r'<form[^>]*method=["\']post',s[max(0,m.start()-500):m.start()],re.I) else 'GET'
        path=re.sub(r'<\?.*?\?>','123',raw)
        path=re.split(r'[?#]',path,1)[0]
        if '<?' in path or '$' in path: continue
        if not any(rm in (method,'ANY') and rx.match(path) for rm,rp,rx in compiled):
            issues.append((str(f),s.count('\n',0,m.start())+1,method,raw))
print('routes',len(routes),'unmatched static HTML links/forms',len(issues))
for x in issues: print('%s:%s [%s] %s'%x)

redirect_issues=[]
for f in list((root/'app').rglob('*.php'))+[root/'routes/web.php']:
    for line_no,line in enumerate(f.read_text(encoding='utf-8',errors='ignore').splitlines(),1):
      m=re.search(r"->redirect\(\s*(['\"])([^'\"]+)\1",line)
      if m:
        raw=m.group(2).strip()
        if not raw.startswith('/') or raw.startswith('//'): continue
        path=re.sub(r'\$\w+','123',raw)
        path=re.split(r'[?#]',path,1)[0]
        if '$' in path or not path: continue
        if not any(rm in ('GET','ANY') and rx.match(path) for rm,rp,rx in compiled):
            redirect_issues.append((str(f),line_no,raw))
print('unmatched literal redirect targets',len(redirect_issues))
for x in redirect_issues: print('%s:%s %s'%x)
