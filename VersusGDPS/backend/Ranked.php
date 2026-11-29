<?php
// Ranked compatibility protocol. All pools, identities, queues and ratings are GDPS-local.
trait VersusRanked {
    private function rankProfile(string $uid,string $cup): array {
        $r=$this->s->get('rank-'.$cup,$uid)??['rating'=>1500,'rankedMatches'=>0,'rankedWins'=>0,'rankedLosses'=>0];
        $r['profile']=$this->profile($uid);$r['cup']=$cup==='classic'?'standard':$cup;$r['placed']=true;$r['tier']=$this->tier((float)$r['rating']);$r['tierName']=$r['tier'];$r['allowDuel']=true;
        return $r;
    }
    private function tier(float $r): string {return $r<1000?'Easy':($r<1200?'Normal':($r<1400?'Hard':($r<1600?'Harder':($r<1800?'Insane':($r<2000?'Easy Demon':($r<2200?'Medium Demon':($r<2400?'Hard Demon':($r<2600?'Insane Demon':'Extreme Demon'))))))));}
    private function rankMatch(string $a,string $b,string $cup,bool $duel=false): array {
        $filter=$cup==='demon'?' AND starDemon=1':($cup==='classic'?' AND starDemon=0':'');
        $ids=$this->s->db->query('SELECT levelID FROM levels WHERE unlisted=0 AND unlisted2=0 AND isDeleted=0 AND levelLength<>5'.$filter.' ORDER BY RAND() LIMIT '.($cup==='s1'?8:3))->fetchAll(PDO::FETCH_COLUMN);
        if(!$ids)self::deny('No public GDPS Classic levels in this cup yet.',409);
        $maps=array_map(fn($id)=>$this->level(['id'=>(int)$id]),$ids);
        $id=bin2hex(random_bytes(16));$m=['id'=>$id,'roomId'=>'ranked-'.$id,'cup'=>$cup,'players'=>[$a,$b],'state'=>$cup!=='s1'&&count($maps)>=3?'banning':'preparing','createdAt'=>self::now(),'candidates'=>$maps,'drawId'=>bin2hex(random_bytes(8)),'ready'=>[],'ldm'=>[],'bans'=>[],'endsAt'=>self::now()+20000,'duel'=>$duel];
        if($m['state']==='preparing'){$m['selectedMap']=$maps[0];$m['selectedAt']=self::now();}
        $this->s->put('matches',$id,$m);
        foreach([$a,$b] as $uid){$this->s->put('rankSessions',$uid,['id'=>$id,'cup'=>$cup]);$this->s->put('queue',$cup.'-'.$uid,null);}
        return $m;
    }
    private function rankState(string $uid,string $cup): array {
        $queue=$this->s->get('queue',$cup.'-'.$uid);$searchers=[];
        foreach($this->s->all('queue') as $key=>$q) {
            if(($q['at']??0)<self::now()-45000){$this->s->put('queue',$key,null);continue;}
            if($q['cup']===$cup)$searchers[]=$this->rankProfile($q['uid'],$cup);
        }
        if($queue){$queue['at']=self::now();$this->s->put('queue',$cup.'-'.$uid,$queue);}
        $result=['profile'=>$this->rankProfile($uid,$cup),'searchers'=>$searchers,'searchingPlayers'=>count($searchers),'playingPlayers'=>0,'queuedAt'=>$queue['queuedAt']??0,'searchRange'=>100,'allowDuel'=>true,'updatedAt'=>self::now()];
        $session=$this->s->get('rankSessions',$uid);
        if($session&&$session['cup']===$cup){
            $m=$this->s->get('matches',$session['id']);
            if($m){
                if($m['state']==='banning' && (self::now()>$m['endsAt']||count($m['bans'])===2)){
                    $remaining=array_values(array_filter($m['candidates'],fn($l)=>!in_array($l['id'],$m['bans'],true)));
                    $m['selectedMap']=$remaining[random_int(0,count($remaining)-1)];$m['selectedAt']=self::now();$m['state']='preparing';
                }
                $r=$this->s->get('rooms',$m['roomId']);
                if($r&&!empty($r['battle']['finishedAt'])){$this->settleRanked($m,$r);$m['state']='completed';}
                elseif($r&&!empty($r['launch']['releasedAt']))$m['state']='playing';
                $this->s->put('matches',$m['id'],$m);
                $opponent=$m['players'][0]===$uid?$m['players'][1]:$m['players'][0];
                $match=$m;$match['cup']=$cup==='classic'?'standard':$cup;unset($match['players'],$match['ready'],$match['ldm'],$match['bans'],$match['results']);
                $match['opponent']=$this->rankProfile($opponent,$cup);$match['ownReady']=!empty($m['ready'][$uid]);$match['opponentReady']=!empty($m['ready'][$opponent]);$match['ownLdm']=!empty($m['ldm'][$uid]);$match['opponentLdm']=!empty($m['ldm'][$opponent]);$match['side']=$m['players'][0]===$uid?'left':'right';$match['candidateProvider']=false;$match['maxAttempts']=5;
                $match['ban']=['endsAt'=>$m['endsAt'],'seconds'=>20,'own'=>$m['bans'][$uid]??0,'opponent'=>$m['bans'][$opponent]??0];
                if($r)$match['room']=$r;if(isset($m['results'][$uid]))$match['result']=$m['results'][$uid];
                $result['match']=$match;$result['profile']=$this->rankProfile($uid,$cup);
            }
        }
        foreach($this->s->all('duels') as $d)if($d['cup']===$cup && $d['expiresAt']>self::now()&&$d['state']==='pending'){
            if($d['to']===$uid)$result['duelIncoming']=array_merge($d,['player'=>$this->rankProfile($d['from'],$cup)]);
            if($d['from']===$uid)$result['duelOutgoing']=array_merge($d,['player'=>$this->rankProfile($d['to'],$cup)]);
        }
        return $result;
    }
    private function settleRanked(array &$m,array $r): void {
        if(!empty($m['settled']))return;
        $m['settled']=true;[$a,$b]=$m['players'];$ra=$this->rankProfile($a,$m['cup']);$rb=$this->rankProfile($b,$m['cup']);
        foreach([[$a,$b,$ra,$rb,'host','guest'],[$b,$a,$rb,$ra,'guest','host']] as [$uid,$opp,$rank,$other,$slot,$rival]){
            $score=!empty($r['battle']['draw'])?.5:($r['battle']['winnerUid']===$uid?1.:0.);
            $rating=(float)$rank['rating'];$op=(float)$other['rating'];$band=$rating<1200?110:($rating<1500?89:($rating<1800?66:($rating<2100?49:($rating<2400?38:28))));$k=$rank['rankedMatches']<10?max(89,$band):$band;
            $expected=1/(1+pow(10,($op-$rating)/400));$raw=$k*($score-$expected);if($score===0.&&$op<$rating)$raw=-$k*(.5+($expected-.5)*.5);
            $delta=(int)round($raw*(abs($rating-$op)<=400?1:max(.1,400/abs($rating-$op))));if($score===1.)$delta=max(2,$delta);if($score===0.)$delta=min(-2,$delta);
            $rank['rating']=max(0,$rating+$delta);$rank['rankedMatches']++;if($score===1.)$rank['rankedWins']++;if($score===0.)$rank['rankedLosses']++;
            $this->s->put('rank-'.$m['cup'],$uid,$rank);
            $result=['matchId'=>$m['id'],'roomId'=>$m['roomId'],'won'=>$score===1.,'draw'=>$score===.5,'oldRating'=>$rating,'newRating'=>$rank['rating'],'oldTier'=>$this->tier($rating),'newTier'=>$this->tier($rank['rating']),'ratingChange'=>$delta,'playedAt'=>self::now(),'opponent'=>$this->profile($opp),'mapBest'=>$r['battle'][$slot]['bestPercent']??0,'opponentMapBest'=>$r['battle'][$rival]['bestPercent']??0];
            $m['results'][$uid]=$result;
            $this->s->put('hist-'.$uid,$m['id'],array_merge($this->s->get('hist-'.$uid,$m['id'])??[],$result,['id'=>$m['id'],'self'=>$this->profile($uid),'opponent'=>$this->profile($opp),'selfStats'=>$r['battle'][$slot],'opponentStats'=>$r['battle'][$rival],'level'=>$r['level'],'rules'=>$r['rules'],'ranked'=>['ratingChange'=>$delta,'newRating'=>$rank['rating']]]));
        }
    }
    private function ranked(string $uid,string $method,string $path,?array $body): mixed {
        if($path==='ranked2/home')return ['cups'=>array_map(fn($id)=>['id'=>$id==='classic'?'standard':$id,'name'=>$id==='classic'?'Standard Cup':'Demon Cup','profile'=>$this->rankProfile($uid,$id),'online'=>count($this->s->all('players')),'mapBans'=>1],['classic','demon'])];
        if(preg_match('~^ranked2/(standard|classic|demon)/(.+)$~D',$path,$parts)){$cup=$parts[1]==='standard'?'classic':$parts[1];$route=$parts[2];}
        elseif(str_starts_with($path,'ranked/')){$cup='s1';$route=substr($path,7);}else self::deny('Unknown cup.',404);
        if($route==='tiers'&&$method==='GET') {
            $names=['Easy','Normal','Hard','Harder','Insane','Easy Demon','Medium Demon','Hard Demon','Insane Demon','Extreme Demon'];
            $starts=[0,1000,1200,1400,1600,1800,2000,2200,2400,2600];$rows=[];
            $map=['mask'=>$cup==='demon'?31:255,'lives'=>5,'lengths'=>[0,1,2,3,4],'features'=>[0,1,2,3,4]];
            foreach($names as $i=>$name)$rows[]=['tier'=>$name,'tierName'=>$name,'minRating'=>$starts[$i],'maxRating'=>$starts[$i+1]??20000,'map'=>$map];
            return ['cup'=>$cup==='classic'?'standard':$cup,'cupName'=>$cup==='demon'?'Demon Cup':'Standard Cup','population'=>count($this->s->all('players')),'placementGames'=>0,'ratingMin'=>0,'ratingMax'=>20000,'livesByLength'=>[5,5,5,5,5],'placement'=>['tier'=>'Unranked','map'=>$map],'tiers'=>array_reverse($rows)];
        }
        if($route==='plaza'&&$method==='PUT'){
            $entry=['uid'=>$uid,'at'=>self::now(),'k'=>max(0,(int)($body['k']??0)),'s'=>[]];
            foreach(array_slice($body['s']??[],0,40) as $sample){if(!is_array($sample)||count($sample)!==4)self::deny('Invalid lobby sample.',400);foreach($sample as $v)if(!is_int($v)||abs($v)>10000000)self::deny('Invalid lobby coordinate.',400);$entry['s'][]=array_values($sample);}
            if(isset($body['e']))$entry['e']=[self::now(),substr((string)($body['e']['kind']??''),0,32),substr((string)($body['e']['text']??''),0,120)];
            $this->s->put('plaza-'.$cup,$uid,$entry);$rows=[];$ids=[];
            foreach($this->s->all('plaza-'.$cup) as $other=>$value){if($other===$uid||$value['at']<self::now()-15000)continue;$id=$this->profile($other)['accountId'];$ids[]=$id;$row=['id'=>$id,'i'=>$this->rankProfile($other,$cup),'k'=>$value['k'],'s'=>$value['s']];if(isset($value['e']))$row['e']=$value['e'];$rows[]=$row;}
            return ['epoch'=>1,'tick'=>self::now(),'every'=>200,'max'=>20,'need'=>false,'ids'=>$ids,'p'=>$rows];
        }
        if($route==='state')return $this->rankState($uid,$cup);
        if($route==='queue'&&$method==='PUT'){
            $session=$this->s->get('rankSessions',$uid);if($session){$m=$this->s->get('matches',$session['id']);if($m&&!in_array($m['state'],['completed','canceled'],true))return $this->rankState($uid,$session['cup']);}
            foreach($this->s->all('rooms') as $r)if(empty($r['battle']['finishedAt'])&&(($r['host']['uid']??'')===$uid||($r['guest']['uid']??'')===$uid))self::deny('Leave your current room first.',409);
            $q=$this->s->get('queue',$cup.'-'.$uid)??['uid'=>$uid,'cup'=>$cup,'queuedAt'=>self::now()];$q['at']=self::now();$this->s->put('queue',$cup.'-'.$uid,$q);
            foreach($this->s->all('queue') as $other)if($other['cup']===$cup&&$other['uid']!==$uid&&$other['at']>self::now()-45000){
                $wait=max(self::now()-$other['queuedAt'],self::now()-$q['queuedAt']);$range=$wait<10000?100:($wait<20000?150:($wait<30000?200:($wait<45000?300:400+(int)(400*($wait-45000)/120000))));
                if(abs($this->rankProfile($uid,$cup)['rating']-$this->rankProfile($other['uid'],$cup)['rating'])<=$range){$this->rankMatch($other['uid'],$uid,$cup);break;}
            }
            return $this->rankState($uid,$cup);
        }
        if($route==='session'&&$method==='DELETE'){
            $this->s->put('queue',$cup.'-'.$uid,null);$session=$this->s->get('rankSessions',$uid);
            if($session){$m=$this->s->get('matches',$session['id']);if($m&&!in_array($m['state'],['completed','canceled'],true)){
                $r=$this->s->get('rooms',$m['roomId']);if($r&&!empty($r['started'])){$slot=$m['players'][0]===$uid?'host':'guest';$r['battle'][$slot]['forfeited']=true;$this->resolve($r);$this->settleRanked($m,$r);$this->s->put('rooms',$m['roomId'],$r);$m['state']='completed';}else{$m['state']='canceled';$m['cancelReason']='Player left';}
                $this->s->put('matches',$m['id'],$m);
            }}$this->s->put('rankSessions',$uid,null);return $this->rankState($uid,$cup);
        }
        if($route==='search'||$route==='leaderboard'||str_starts_with($route,'profile/')){
            if(str_starts_with($route,'profile/'))return $this->rankProfile(substr($route,8),$cup);
            $rows=[];foreach($this->s->all('players') as $id=>$p)if($route!=='search'||str_contains(strtolower($p['name']),strtolower((string)($body['query']??''))))$rows[]=$this->rankProfile($id,$cup);
            usort($rows,fn($a,$b)=>$b['rating']<=>$a['rating']);foreach($rows as $i=>&$row){$row['globalRank']=$i+1;$row['population']=count($rows);}return array_slice($rows,0,$route==='search'?30:100);
        }
        if(preg_match('~^(ban|ready|ldm|ack|candidates|played)/([a-f0-9]{32})$~D',$route,$parts)){
            $m=$this->s->get('matches',$parts[2]);if(!$m||$m['cup']!==$cup||!in_array($uid,$m['players'],true))self::deny('Not your Ranked match.');$action=$parts[1];
            if($action==='ban'){
                $id=$body['level']??0;if($m['state']!=='banning'||isset($m['bans'][$uid])||!in_array($id,array_column($m['candidates'],'id'),true)||in_array($id,$m['bans'],true))self::deny('Invalid map ban.',409);$m['bans'][$uid]=$id;
            }elseif($action==='ready'){
                if(($body['drawId']??'')!==$m['drawId']||$m['state']!=='preparing')self::deny('Map draw changed.',409);$m['ready'][$uid]=true;
                if(count($m['ready'])===2){[$a,$b]=$m['players'];$r=['id'=>$m['roomId'],'name'=>'Ranked match','host'=>$this->profile($a),'guest'=>$this->profile($b),'hostReady'=>true,'guestReady'=>true,'hostSeen'=>self::now(),'guestSeen'=>self::now(),'started'=>true,'level'=>$m['selectedMap'],'rules'=>$this->rules(['mode'=>0,'attempts'=>5]),'launch'=>['id'=>$m['id'],'requestedAt'=>self::now(),'releasedAt'=>0,'hostLoaded'=>false,'guestLoaded'=>false],'battle'=>['id'=>$m['id'],'host'=>[],'guest'=>[],'finishedAt'=>0]];$this->s->put('rooms',$m['roomId'],$r);$m['state']='loading';}
            }elseif($action==='ldm')$m['ldm'][$uid]=!empty($body['enabled']);
            elseif($action==='ack'){if($m['state']!=='completed')self::deny('Match is not complete.',409);$this->s->put('rankSessions',$uid,null);}
            elseif($action==='candidates')self::deny('GDPS map candidates are chosen by the server.',409);
            // Played-map hints never award ratings or change the match result.
            $this->s->put('matches',$m['id'],$m);return $this->rankState($uid,$cup);
        }
        self::deny('Ranked feature is not implemented yet: '.$route,501);
    }
}
