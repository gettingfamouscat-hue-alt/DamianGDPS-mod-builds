<?php
trait VersusRecords {
    private function matchRoom(string $match): array {
        $saved=$this->s->get('completed',$match);if($saved)return [$saved['id'],$saved];
        foreach($this->s->all('rooms') as $id=>$r)if(($r['battle']['id']??'')===$match)return [$id,$r];
        self::deny('Match not found.',404);
    }
    private function records(string $uid,string $method,string $path,?array $body): mixed {
        if($path==='staff'){
            $rows=$this->s->db->query('SELECT accountID FROM accounts WHERE isAdmin=1 AND isActive=1')->fetchAll(PDO::FETCH_COLUMN);
            return ['moderators'=>array_map(fn($id)=>'gdps-'.$id,$rows)];
        }
        if(preg_match('~^history/(gdps-[0-9]+)(?:/([a-f0-9]{32}))?$~D',$path,$m)){
            $this->profile($m[1]);if($method==='GET')return isset($m[2])?$this->s->get('hist-'.$m[1],$m[2]):(object)$this->s->all('hist-'.$m[1]);
            if($m[1]!==$uid||!isset($m[2]))self::deny('Only your own history may be submitted.');
            [$roomId, $r]=$this->matchRoom($m[2]);if(empty($r['battle']['finishedAt']))self::deny('Match not complete.',409);
            $slot=($r['host']['uid']??'')===$uid?'host':((($r['guest']['uid']??'')===$uid)?'guest':'');if(!$slot)self::deny('Not your match.');
            $other=$slot==='host'?'guest':'host';$result=!empty($r['battle']['draw'])?'draw':($r['battle']['winnerUid']===$uid?'win':'loss');
            $history=['roomId'=>$roomId,'playedAt'=>$r['battle']['finishedAt'],'opponentName'=>$r[$other]['name'],'levelName'=>$r['level']['name'],'levelId'=>$r['level']['id'],'result'=>$result,'winnerName'=>$result==='draw'?'':($result==='win'?$r[$slot]['name']:$r[$other]['name']),'self'=>$r[$slot],'opponent'=>$r[$other],'selfStats'=>$r['battle'][$slot],'opponentStats'=>$r['battle'][$other],'rules'=>$r['rules']];
            $existing=$this->s->get('hist-'.$uid,$m[2]);if($existing)$history=array_merge($history,$existing);
            $this->s->put('hist-'.$uid,$m[2],$history);return $history;
        }
        if(preg_match('~^matchAttempts/([a-f0-9]{32})/(gdps-[0-9]+)(?:/(r[0-9]{1,7}))?$~D',$path,$m)){
            [, $r]=$this->matchRoom($m[1]);$members=[$r['host']['uid'],$r['guest']['uid']??''];if(!in_array($uid,$members,true))self::deny('Not your match.');
            if($method==='GET')return (object)$this->s->all('attempt-'.$m[1].'-'.$m[2]);
            if($uid!==$m[2]||!isset($m[3]))self::deny('Cannot record another player.');
            $run=$body['run']??0;$percent=$body['percent']??-1;if(!is_int($run)||$run<1||$run>1000000||!is_int($percent)||$percent<0||$percent>100)self::deny('Invalid attempt.',400);
            $record=['run'=>$run,'percent'=>$percent,'endedAt'=>self::now()];$this->s->put('attempt-'.$m[1].'-'.$uid,$m[3],$record);return $record;
        }
        if($path==='live'){
            $rows=[];foreach($this->s->all('rooms') as $id=>$r)if(!empty($r['started'])&&empty($r['privateRoom'])&&empty($r['battle']['finishedAt']))$rows[]=['roomId'=>$id,'id'=>$r['battle']['id'],'host'=>$r['host'],'guest'=>$r['guest']??null,'level'=>$r['level'],'rules'=>$r['rules'],'releasedAt'=>$r['launch']['releasedAt']??0,'ranked'=>str_starts_with($id,'ranked-')];
            return ['matches'=>$rows,'groups'=>[]];
        }
        if(preg_match('~^live/([a-z0-9-]+)$~D',$path,$m)){
            $r=$this->s->get('rooms',$m[1]);if(!$r||!empty($r['privateRoom']))self::deny('Live match unavailable.',404);return $r;
        }
        if(str_starts_with($path,'achievements/')){
            $target=substr($path,13);$this->profile($target);$history=$this->s->all('hist-'.$target);$wins=0;foreach($history as $r)if(($r['result']??'')==='win'||!empty($r['won']))$wins++;
            $titles=[0];$achievements=[];
            if($this->allCosmetics($target)) {
                $catalog=json_decode(file_get_contents(__DIR__.'/cosmetic-titles.json'),true,512,JSON_THROW_ON_ERROR);
                foreach($catalog as $entry) {
                    $titles[]=$entry['title'];
                    if($entry['achievement']!=='')$achievements[]=['id'=>$entry['achievement'],'goal'=>1,'progress'=>1,'unlockedAt'=>1];
                }
                $titles=array_values(array_unique($titles));
            }
            return ['uid'=>$target,'achievements'=>$achievements,'titles'=>$titles,'stats'=>['games'=>count($history),'wins'=>$wins]];
        }
        if($path==='achievement-rates')return ['players'=>count($this->s->all('players')),'unlocked'=>(object)[]];
        if($path==='broadcasts'||$path==='broadcasts/latest'){$rows=$this->s->all('broadcasts');return $path==='broadcasts'?array_values($rows):($rows?end($rows):null);}
        if($path==='spectate'){
            $id=$body['roomId']??'';$r=$this->s->get('rooms',(string)$id);if(!$r||!empty($r['privateRoom']))self::deny('Match unavailable.',404);return ['roomId'=>$id,'room'=>$r];
        }
        if(preg_match('~^players/(gdps-[0-9]+)(?:/(map-votes))?$~D',$path,$m))return isset($m[2])?(object)$this->s->all('votes-'.$m[1]):$this->profile($m[1]);
        self::deny('Feature not implemented yet: '.$path,501);
    }
}
