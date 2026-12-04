import importlib.util,sys,os,json,secrets,tempfile,subprocess,time,socket
from pathlib import Path
sys.dont_write_bytecode=True
spec=importlib.util.spec_from_file_location('qa',Path(__file__).with_name('run-admin-tests.py'));qa=importlib.util.module_from_spec(spec);spec.loader.exec_module(qa)
temp=Path(tempfile.mkdtemp(prefix='tidebites-b1-')); suffix=secrets.token_hex(6)
credentials={'host':'127.0.0.1','port':qa.port(),'root_password':secrets.token_hex(24),'database':'tbadmin'+suffix,'app_user':'tbadmin_'+suffix,'app_password':secrets.token_hex(24),'admin_password':secrets.token_hex(24),'config':str(temp/'database.php')}
env=dict(os.environ,TIDEBITES_CONFIG=credentials['config'],TIDEBITES_ADMIN_RUNTIME=str(temp/'runtime'))
mysql=qa.shutil.which('mysql');mysqld=qa.shutil.which('mysqld');php=qa.shutil.which('php'); processes=[];handles=[]
def spawn(cmd,label):
 h=open(temp/(label+'.log'),'wb');handles.append(h);p=subprocess.Popen(cmd,cwd=qa.ROOT,env=env,stdout=h,stderr=h,creationflags=qa.HIDDEN);processes.append(p);return p
def fixture(action):return qa.run([php,'tests/admin-fixture.php',action],json.dumps(credentials),env)
try:
 qa.run([mysqld,'--no-defaults','--initialize-insecure','--datadir='+str(temp/'mysql')],timeout=60)
 common=[mysqld,'--no-defaults','--datadir='+str(temp/'mysql'),'--mysqlx=0','--skip-log-bin','--performance-schema=OFF','--innodb-buffer-pool-size=32M']
 memory='TideBitesB1'+suffix;p=spawn(common+['--skip-networking','--shared-memory','--shared-memory-base-name='+memory],'bootstrap')
 for n in range(100):
  try:qa.run([mysql,'--no-defaults','--protocol=MEMORY','--shared-memory-base-name='+memory,'--user=root'],"ALTER USER 'root'@'localhost' IDENTIFIED BY '"+credentials['root_password']+"'; SHUTDOWN;",timeout=2);break
  except Exception:time.sleep(.15)
 p.wait(timeout=20);spawn(common+['--bind-address=127.0.0.1','--port='+str(credentials['port'])],'mysql')
 for n in range(100):
  try:
   with socket.create_connection(('127.0.0.1',credentials['port']),timeout=.2):break
  except OSError:time.sleep(.15)
 print(fixture('setup'),flush=True)
 regression=json.loads(qa.run([php,'database/manage.php','test'],json.dumps(credentials),env,timeout=60));print('Database regression: '+regression['result']+' ('+str(len(regression['checks']))+' checks)',flush=True);assert regression['result']=='PASS'
 checks=dict(credentials,legacy_sql=qa.run(['git','show','835f0cd:database/tidebites.sql']))
 print(qa.run([php,'tests/b1-check.php'],json.dumps(checks),env),flush=True)
 port=qa.port();spawn([php,'-d','display_errors=0','-S',f'127.0.0.1:{port}','-t','.','router.php'],'php');time.sleep(.5)
 base=f'http://127.0.0.1:{port}';c=qa.Client(base);status,_,body=c.request('/api/orders/options.php');assert status==200,body
 options=json.loads(body);menu=json.loads(c.request('/api/foods/list.php')[2]);tea=next(d for d in options['drink_options'] if d['is_default']);milk=next(d for d in options['drink_options'] if not d['is_default']);schedule=options['pickup_schedule']
 if schedule['accepting']:
  payload={'customer_name':'B1 Test','phone':'0912345678','delivery_location':options['pickup_locations'][0],'pickup_time':schedule['date']+' '+schedule['slots'][0],'items':[{'id':1,'quantity':2,'expected_price':150,'drink_id':milk['id'],'expected_drink_upgrade_price':20}],'utensils':[{'code':'spoon','quantity':1,'expected_price':5}]}
  before=json.loads(qa.run([php,'tests/b1-transaction.php'],json.dumps(dict(credentials,action='fail')),env))
  failed=c.request('/api/orders/place.php',method='POST',headers={'Content-Type':'application/json'},body=json.dumps(payload).encode());assert failed[0]==503
  after=json.loads(qa.run([php,'tests/b1-transaction.php'],json.dumps(dict(credentials,action='restore')),env));assert before==after;print('PASS failed utensil write rolls back whole order',flush=True)
  status,_,body=c.request('/api/orders/place.php',method='POST',headers={'Content-Type':'application/json'},body=json.dumps(payload).encode());assert status==200,body;order=json.loads(body);assert order['total_amount']==345 and order['utensils'][0]['quantity']==1;print('PASS HTTP order saved 345',flush=True)
 else:print('SKIP HTTP placement: existing schedule closed',flush=True)
 browser_env=dict(env,B1_BASE=base,B1_ADMIN_PASSWORD=credentials['admin_password'])
 result=subprocess.run(['node','tests/b1-browser.cjs'],cwd=qa.ROOT,env=browser_env,stdout=subprocess.PIPE,stderr=subprocess.PIPE,timeout=90,creationflags=qa.HIDDEN)
 print(result.stdout.decode(),flush=True);print(result.stderr.decode(),flush=True);assert result.returncode==0
finally:
 try:print(fixture('shutdown'),flush=True)
 except Exception:pass
 for p in processes:
  if p.poll() is None:p.terminate()
 for p in processes:
  try:p.wait(timeout=15)
  except Exception:p.kill()
 for h in handles:h.close()
 (temp/'database.php').unlink(missing_ok=True)
 print('Isolated logs: '+str(temp),flush=True)
