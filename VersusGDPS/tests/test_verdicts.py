from pathlib import Path
import importlib.util,random,json,subprocess,copy
spec=importlib.util.spec_from_file_location('upstream',Path('server/battle_rules.py'));up=importlib.util.module_from_spec(spec);spec.loader.exec_module(up)
rng=random.Random(912);cases=[];expected=[]
for i in range(1500):
 stamp=1000000;mode=i%3;room={'host':{'uid':'h'},'guest':{'uid':'g'},'hostSeen':stamp,'guestSeen':stamp,'rules':{'mode':mode,'attempts':5,'practice':False,'targetPercent':40},'launch':{'releasedAt':stamp-10000},'battle':{'host':up.initial_player(),'guest':up.initial_player(),'firstReachedUid':'','opponentRunAtFirst':0,'winnerUid':'','draw':False,'finishedAt':0,'timeLimitMs':60000}}
 for side in ['host','guest']:
  p=room['battle'][side];p.update(attemptsUsed=rng.randint(0,5),bestPercent=rng.randint(0,100),currentPercent=rng.randint(0,100),inAttempt=rng.choice([True,False]),runNumber=rng.randint(1,6),cleared=rng.randrange(10)==0,userCoins=rng.randint(0,3),forfeited=rng.randrange(25)==0,paused=rng.randrange(10)==0,pauseUsedMs=rng.choice([0,19000,20000]),pausedAt=stamp-5000,updatedAt=stamp,lastRun=rng.choice([0,1,3]))
  if p['cleared']:p['bestPercent']=100
 c={'room':room,'actor':rng.choice(['h','g']),'stamp':stamp};cases.append(c);r=copy.deepcopy(room);up.resolve_battle(r,c['actor'],stamp);b=r['battle'];expected.append([b['winnerUid'],b['draw'],b['finishedAt']>0,b['firstReachedUid'],b['opponentRunAtFirst']])
p=subprocess.run([('C:/xampp/php/php.exe' if Path('C:/xampp/php/php.exe').exists() else 'php'),'tests/verdict-runner.php'],input=json.dumps(cases),capture_output=True,text=True,check=True);actual=json.loads(p.stdout)
errors=[i for i,(a,b) in enumerate(zip(actual,expected)) if a!=b]
if errors:
 i=errors[0];print('Mismatch',i,'actual',actual[i],'expected',expected[i],json.dumps(cases[i]));raise SystemExit(1)
print('PASS: 1500 deterministic verdict cases agree with Tipp7 public battle rules across lives, target-percent and timed modes.')
