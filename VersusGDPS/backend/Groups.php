<?php
trait VersusGroups {
    private function publicGroup(array $g): array {unset($g['pinHash'],$g['banned']);return $g;}
    private function groupSnapshot(array $g): array {
        $b=$g['battle'];$b['p']=[];
        foreach($b['profiles'] as $profile){$p=$b['states'][$profile['uid']]??[];$flags=(!empty($p['inAttempt'])?1:0)|(!empty($p['cleared'])?2:0)|(!empty($p['forfeited'])?4:0)|(in_array($profile['uid'],$b['loaded'],true)?64:0);
            $b['p'][]=[$p['attemptsUsed']??0,$p['currentPercent']??0,$p['bestPercent']??0,$p['runNumber']??1,$flags,$p['userCoins']??0,0,0,0,0,0];}
        unset($b['states']);return $b;
    }
    private function groups(string $uid,string $method,string $path,?array $body): mixed {
        if($path==='groups'&&$method==='GET'){
            $rows=[];foreach($this->s->all('groups') as $id=>$g)if(($g['updatedAt']??0)>self::now()-45000)$rows[]=['id'=>$id,'name'=>$g['name'],'host'=>$this->profile($g['hostUid']),'count'=>count($g['members']),'max'=>$g['max'],'private'=>$g['private'],'playing'=>!empty($g['battle'])&&empty($g['battle']['finishedAt']),'level'=>$g['level']??null,'rules'=>$g['rules']];return $rows;
        }
        if($path==='groups/create'&&$method==='PUT'){
            $pin=$body['pin']??'';if(!is_string($pin)||!preg_match('/^[0-9]{0,32}$/D',$pin))self::deny('Invalid password.',400);
            $id=bin2hex(random_bytes(16));$g=['id'=>$id,'name'=>$this->profile($uid)['name']."'s Room",'hostUid'=>$uid,'private'=>$pin!=='','pinHash'=>$pin===''?'':password_hash($pin,PASSWORD_DEFAULT),'max'=>max(2,min(75,(int)($body['maxPlayers']??30))),'rules'=>$this->rules([]),'members'=>[['profile'=>$this->profile($uid),'ready'=>false,'wins'=>0,'download'=>0,'best'=>-1,'seen'=>self::now()]],'updatedAt'=>self::now(),'startAt'=>0];
            $this->s->put('groups',$id,$g);return $this->publicGroup($g);
        }
        if(!preg_match('~^groups/([a-f0-9]{32})(?:/([a-z-]+))?$~D',$path,$parts))self::deny('Invalid group route.',404);
        $id=$parts[1];$action=$parts[2]??'';$g=$this->s->get('groups',$id);if(!$g)return ['removed'=>'closed'];
        $host=$g['hostUid']===$uid;$slot=null;foreach($g['members'] as $i=>$member)if($member['profile']['uid']===$uid)$slot=$i;
        if($action==='watch'&&$method==='GET')return ['room'=>['name'=>$g['name']],'battle'=>isset($g['battle'])?$this->groupSnapshot($g):null,'snapshot'=>isset($g['battle'])?$this->groupSnapshot($g):null];
        if($action==='join'&&$method==='PUT'){
            if($slot===null){
                if(count($g['members'])>=$g['max']||in_array($uid,$g['banned']??[],true))self::deny('Room is full or unavailable.',409);
                if($g['private']&&(!is_string($body['pin']??null)||!password_verify($body['pin'],$g['pinHash'])))self::deny('Wrong password.');
                $g['members'][]=['profile'=>$this->profile($uid),'ready'=>false,'wins'=>0,'download'=>0,'best'=>-1,'seen'=>self::now()];
            }
        }else{
            if($slot===null)return ['removed'=>'left'];
            $g['members'][$slot]['seen']=self::now();
            if($action==='leave'){
                if(isset($g['battle']['states'][$uid]))$g['battle']['states'][$uid]['forfeited']=true;
                array_splice($g['members'],$slot,1);if(!$g['members']){$this->s->put('groups',$id,null);return ['removed'=>'closed'];}
                if($host)$g['hostUid']=$g['members'][0]['profile']['uid'];$this->s->put('groups',$id,$g);return ['removed'=>'left'];
            }
            if($action==='battle'&&$method==='GET')return isset($g['battle'])?$this->groupSnapshot($g):['removed'=>'battle'];
            if($action==='emote'){
                $kind=substr((string)($body['kind']??''),0,32);$text=substr((string)($body['text']??''),0,120);
                $g['emotes']=array_slice($g['emotes']??[],-19);$g['emotes'][]=['uid'=>$uid,'kind'=>$kind,'text'=>$text,'at'=>self::now(),'nonce'=>bin2hex(random_bytes(8))];
            }elseif($action==='ready')$g['members'][$slot]['ready']=!empty($body['ready']);
            elseif($action==='download'){$g['members'][$slot]['download']=max(0,min(100,(int)($body['percent']??0)));$g['members'][$slot]['best']=max(-1,min(100,(int)($body['best']??-1)));}
            elseif($action==='loaded'){
                if(!isset($g['battle']))self::deny('No battle.',409);
                if(!in_array($uid,$g['battle']['loaded'],true))$g['battle']['loaded'][]=$uid;
                if(count($g['battle']['loaded'])===count($g['battle']['profiles'])&&empty($g['battle']['releasedAt']))$g['battle']['releasedAt']=self::now();
            }elseif($action==='report'||$action==='cancel'){
                if(!isset($g['battle'])||!in_array($uid,array_column($g['battle']['profiles'],'uid'),true))self::deny('Not your battle.');
                if($action==='report'&&($body['battle']??'')!==$g['battle']['id'])self::deny('Battle changed.',409);
                $p=$action==='cancel'?array_merge($g['battle']['states'][$uid]??[],['forfeited'=>true]):($body['state']??[]);
                $g['battle']['states'][$uid]=$this->progress($g['battle']['states'][$uid]??[],$p);
                $this->resolveGroup($g);
            }elseif(in_array($action,['settings','kick','host','start','stop','pool-add','pool-remove','pool-permit','draw','reroll'],true)){
                if(!$host)self::deny('Only the host can change this room.');
                if($action==='settings'){
                    if(isset($body['level']))$g['level']=$this->level($body['level']);
                    $g['rules']=$this->rules(array_merge($g['rules'],$body));
                    if(isset($body['maxPlayers']))$g['max']=max(count($g['members']),min(75,max(2,(int)$body['maxPlayers'])));
                    foreach($g['members'] as &$member)$member['ready']=false;unset($member);
                }elseif($action==='kick'||$action==='host'){
                    $target=$body['uid']??'';$found=array_search($target,array_column(array_column($g['members'],'profile'),'uid'),true);
                    if($found===false||$target===$uid)self::deny('Invalid group member.',400);
                    if($action==='host')$g['hostUid']=$target;else{array_splice($g['members'],$found,1);if(($body['ban']??true)!==false)$g['banned'][]=$target;}
                }elseif($action==='start'){
                    if(count($g['members'])<2||empty($g['level']))self::deny('Choose a map and invite another player.',409);
                    foreach($g['members'] as $member)if(!$member['ready'])self::deny('All players must be ready.',409);
                    $g['startAt']=self::now()+3000;$profiles=array_column($g['members'],'profile');$states=[];foreach($profiles as $p)$states[$p['uid']]=['runNumber'=>1,'inAttempt'=>true];
                    $g['battle']=['id'=>bin2hex(random_bytes(16)),'requestedAt'=>self::now(),'releasedAt'=>0,'finishedAt'=>0,'profiles'=>$profiles,'states'=>$states,'loaded'=>[],'out'=>[],'level'=>$g['level'],'rules'=>$g['rules'],'timeLimitMs'=>$g['rules']['timeSeconds']*1000];
                }elseif($action==='stop'){$g['startAt']=0;unset($g['battle']);}
                else self::deny('Map-pool group controls are being rebuilt.',501);
            }elseif($action!==''&&$method!=='GET')self::deny('Group action not implemented: '.$action,501);
        }
        $g['updatedAt']=self::now();$this->s->put('groups',$id,$g);
        if($action==='report')return $this->groupSnapshot($g);
        return $this->publicGroup($g);
    }
    private function resolveGroup(array &$g): void {
        $b=&$g['battle'];if(!empty($b['finishedAt']))return;
        $all=true;$scores=[];$cleared=[];
        foreach($b['profiles'] as $i=>$profile){$p=$b['states'][$profile['uid']]??[];$done=!empty($p['cleared'])||!empty($p['forfeited'])||($p['attemptsUsed']??0)>=$g['rules']['attempts'];$all=$all&&$done;$scores[$i]=!empty($p['forfeited'])?-1:($p['bestPercent']??0);if(!empty($p['cleared']))$cleared[]=$i;}
        if(!$all&&!$cleared)return;
        arsort($scores);$ranking=array_keys($scores);$top=max($scores);$first=array_keys(array_filter($scores,fn($score)=>$score===$top));
        $b['ranking']=$ranking;$b['first']=$first;$b['draw']=count($first)>1;$b['winnerUid']=count($first)===1?$b['profiles'][$first[0]]['uid']:'';$b['finishedAt']=self::now();
        foreach($g['members'] as &$member)if($member['profile']['uid']===$b['winnerUid'])$member['wins']++;unset($member);
    }
}
