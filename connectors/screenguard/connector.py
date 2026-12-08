"""ScreenGuard 0.10.17 adapter. Never retry an ambiguous POST."""
import os, json, sqlite3, time, urllib.request, urllib.error, datetime, re, fcntl
from pathlib import Path
from zoneinfo import ZoneInfo
DATA=Path('/data')
DATA.mkdir(exist_ok=True)
lock=open(DATA/'connector.lock','a')
fcntl.flock(lock,fcntl.LOCK_EX|fcntl.LOCK_NB)
cfg=json.loads(Path('/config/config.json').read_text())
LP=cfg['portal'].rstrip('/')
SG=cfg['screenguard'].rstrip('/')
if not LP.startswith('https://'): raise ValueError('HTTPS required for portal')
db=sqlite3.connect(DATA/'transfers.db')
db.execute('PRAGMA journal_mode=WAL')
db.execute('PRAGMA synchronous=FULL')
db.execute('CREATE TABLE IF NOT EXISTS transfers (id TEXT PRIMARY KEY, payload TEXT NOT NULL, state TEXT NOT NULL, remote_id TEXT)')
db.commit()
def call(base,path,token=None,body=None):
    headers={'Accept':'application/json','User-Agent':'ScreenGuard-Connect/1.0'}
    if token: headers['Authorization']='Bearer '+token
    if body is not None: headers['Content-Type']='application/json'
    req=urllib.request.Request(base+path,data=None if body is None else json.dumps(body).encode(),headers=headers)
    # Never follow redirects with credentials or POST requests.
    class NoRedirect(urllib.request.HTTPRedirectHandler):
        def redirect_request(self,*args,**kwargs): return None
    with urllib.request.build_opener(NoRedirect()).open(req,timeout=10) as r:
        return json.load(r)
def login():
    r=call(SG,'/api/v1/auth/login',body={'username':cfg['username'],'password':cfg['password']})
    if r.get('must_change_password'): raise ValueError('Change temporary ScreenGuard password first')
    return r['token']
def ack(t,state,remote=None):
    call(LP,'/api/screenguard/v1/ack',cfg['portal_token'],{'id':t['id'],'state':state,'remote_id':remote})
def save(t,state,remote=None):
    db.execute('INSERT INTO transfers VALUES(?,?,?,?) ON CONFLICT(id) DO UPDATE SET state=excluded.state,remote_id=excluded.remote_id',(t['id'],json.dumps({k:t[k] for k in ('id','profile_id','target_date','minutes')},sort_keys=True),state,remote))
    db.commit()
def process(t,token):
    if not re.fullmatch('[a-f0-9]{32}',t['id']) or not re.fullmatch('[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}',t['profile_id']): raise ValueError('Invalid identifiers')
    n=int(t['minutes'])
    if not 1<=n<=1440: raise ValueError('Invalid amount')
    date=datetime.date.fromisoformat(t['target_date'])
    path='/api/v1/profiles/'+t['profile_id']+'/adjustments'
    reason='Logique progressive LP:'+t['id']
    row=db.execute('SELECT payload,state,remote_id FROM transfers WHERE id=?',(t['id'],)).fetchone()
    payload=json.dumps({k:t[k] for k in ('id','profile_id','target_date','minutes')},sort_keys=True)
    if row and row[0]!=payload: raise ValueError('Transfer payload changed')
    if row and row[1] in ('confirmed','cancelled'):
        ack(t,row[1],row[2]); return
    adjustments=call(SG,path,token)['adjustments']
    matches=[a for a in adjustments if a.get('reason')==reason]
    if len(matches)==1 and matches[0]['target_date']==t['target_date'] and int(matches[0]['adjustment_minutes'])==n:
        remote=matches[0]['id']; save(t,'confirmed',remote); ack(t,'confirmed',remote); return
    if matches or row or t['state']=='uncertain' or t.get('may_send') is not True:
        save(t,'uncertain'); ack(t,'uncertain'); return
    if date!=datetime.datetime.now(ZoneInfo('Europe/Paris')).date():
        save(t,'cancelled'); ack(t,'cancelled'); return
    # Persist BEFORE sending. If the process crashes here, do not resend.
    save(t,'uncertain')
    try:
        result=call(SG,path,token,{'target_date':t['target_date'],'adjustment_minutes':n,'reason':reason})
        save(t,'confirmed',result['id'])
    except Exception:
        ack(t,'uncertain'); return
    ack(t,'confirmed',result['id'])
def main():
    token=None
    while True:
        try:
            if token is None: token=login()
            me=call(SG,'/api/v1/auth/me',token)
            if me['timezone']!='Europe/Paris': raise ValueError('ScreenGuard timezone must be Europe/Paris')
            transfers=call(LP,'/api/screenguard/v1/poll',cfg['portal_token'],{})['transfers']
            for t in transfers:
                try: process(t,token)
                except Exception as e: print('Transfer requires retry of reconciliation:',type(e).__name__,flush=True)
        except Exception as e:
            token=None
            print('Connection unavailable:',type(e).__name__,flush=True)
        time.sleep(5)
if __name__=='__main__': main()
