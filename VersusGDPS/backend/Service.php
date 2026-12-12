<?php
/** GDPS-only protocol server. Tipp7 client compatibility; no upstream requests. */
final class VersusStore {
    public function __construct(public PDO $db) {}
    public function get(string $space,string $id): ?array {
        $q=$this->db->prepare('SELECT body FROM versus2_docs WHERE space=? AND id=?');$q->execute([$space,$id]);$v=$q->fetchColumn();
        return $v===false ? null : json_decode($v,true,512,JSON_THROW_ON_ERROR);
    }
    public function put(string $space,string $id,?array $value): void {
        if ($value===null) {$this->db->prepare('DELETE FROM versus2_docs WHERE space=? AND id=?')->execute([$space,$id]);return;}
        $this->db->prepare('INSERT INTO versus2_docs(space,id,body) VALUES (?,?,?) ON DUPLICATE KEY UPDATE body=VALUES(body),revision=revision+1')->execute([$space,$id,json_encode($value,JSON_THROW_ON_ERROR)]);
    }
    public function all(string $space): array {
        $q=$this->db->prepare('SELECT id,body FROM versus2_docs WHERE space=? ORDER BY id');$q->execute([$space]);$rows=[];
        foreach ($q as $r) $rows[$r['id']]=json_decode($r['body'],true,512,JSON_THROW_ON_ERROR);
        return $rows;
    }
    public function transaction(callable $fn) {
        $this->db->beginTransaction();
        try {$this->db->query("SELECT revision FROM versus2_docs WHERE space='system' AND id='mutex' FOR UPDATE")->fetchColumn();$v=$fn();$this->db->commit();return $v;}
        catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
require_once __DIR__.'/RoomMaps.php';
require_once __DIR__.'/Ranked.php';
require_once __DIR__.'/Groups.php';
require_once __DIR__.'/Records.php';
require_once __DIR__.'/BattleRules.php';
require_once __DIR__.'/Moderation.php';
final class VersusService {
    use VersusRanked, VersusGroups, VersusRecords, VersusRoomMaps;
    public function __construct(private VersusStore $s) {}
    public static function now(): int {return (int)floor(microtime(true)*1000);}
    private static function deny(string $message,int $code=403): never {throw new DomainException($message,$code);}
    private function allCosmetics(string $uid): bool {
        $grant=$this->s->get('entitlements',$uid);
        return ($grant['allCosmetics']??false)===true;
    }
    public function profile(string $uid): array {
        $p=$this->s->get('players',$uid) ?? self::deny('GDPS player not found.',404);
        $p['membership']=$this->allCosmetics($uid);
        return $p;
    }
    public function identity(int $accountID,array $look): array {
        VersusModeration::assertAllowed($this->s,'gdps-'.$accountID);
        $q=$this->s->db->prepare('SELECT userName,isActive FROM accounts WHERE accountID=?');$q->execute([$accountID]);$a=$q->fetch(PDO::FETCH_ASSOC);
        if (!$a || (int)$a['isActive']!==1) self::deny('Active GDPS account required.',401);
        $uid='gdps-'.$accountID;$p=$this->s->get('players',$uid)??[];
        foreach(['icon'=>[1,1000],'color1'=>[0,16777215],'color2'=>[0,16777215],'glow'=>[-1,16777215]] as $k=>$range) $p[$k]=max($range[0],min($range[1],(int)($look[$k]??($p[$k]??$range[0]))));
        $p['uid']=$uid;$p['accountId']=$accountID;$p['name']=$a['userName'];$p['lastSeen']=self::now();
        $this->s->put('players',$uid,$p);return $p;
    }
    private function level(array $input): array {
        $id=$input['id']??0;if(!is_int($id)||$id<=0)self::deny('Invalid GDPS level.',400);
        $q=$this->s->db->prepare('SELECT levelID,levelName,userName,starDifficulty,starDemon,starDemonDiff,starStars,starAuto,starEpic,coins,levelLength,twoPlayer,likes FROM levels WHERE levelID=? AND unlisted=0 AND unlisted2=0 AND isDeleted=0');$q->execute([$id]);$r=$q->fetch(PDO::FETCH_ASSOC);
        if(!$r || (int)$r['levelLength']===5)self::deny('Choose a public Classic GDPS level.',400);
        $face=(int)$r['starDifficulty'];if($face>=10)$face=intdiv($face,10);
        if(!empty($r['starDemon']))$face=[3=>7,4=>8,5=>9,6=>10][(int)$r['starDemonDiff']]??6;
        if(!empty($r['starAuto']))$face=-1;
        return ['id'=>(int)$r['levelID'],'name'=>$r['levelName'],'creator'=>$r['userName'],'difficulty'=>$face,'stars'=>(int)$r['starStars'],'demon'=>(bool)$r['starDemon'],'autoLevel'=>(bool)$r['starAuto'],'featureState'=>(int)$r['starEpic'],'userCoins'=>(int)$r['coins'],'length'=>(int)$r['levelLength'],'platformer'=>false,'twoPlayer'=>(bool)$r['twoPlayer'],'likes'=>(int)$r['likes']];
    }
    public function dispatch(string $uid,string $method,string $path,?array $body,array $headers=[]): mixed {
        if(!preg_match('~^[a-zA-Z0-9_/-]{1,240}$~D',$path))self::deny('Invalid route.',400);
        return $this->s->transaction(function()use($uid,$method,$path,$body,$headers){
            VersusModeration::assertAllowed($this->s,$uid);
            $p=$this->profile($uid);$p['lastSeen']=self::now();$this->s->put('players',$uid,$p);
            if($path==='account/sync')return ['action'=>'ok','argon'=>'gdps','cosmetics'=>$p['cosmetics']??(object)[]];
            if($path==='account/cosmetics' && $method==='PUT') {$p['cosmetics']=$body??[];$this->s->put('players',$uid,$p);return $p['cosmetics'];}
            if($path==='membership')return ['active'=>$this->allCosmetics($uid)];
            if($path==='groups'||str_starts_with($path,'groups/'))return $this->groups($uid,$method,$path,$body);
            if($path==='rooms' && $method==='GET') {
                $rows=[];foreach($this->s->all('rooms') as $id=>$r)if(($r['hostSeen']??0)>self::now()-45000)$rows[$id]=$r;
                return (object)$rows;
            }
            if(preg_match('~^roomSecrets/([a-f0-9]{32})$~D',$path,$m)) {
                $id=$m[1];$old=$this->s->get('secrets',$id);
                if($old && $old['hostUid']!==$uid)self::deny('Only the room host can change its password.');
                if($method==='DELETE'){$this->s->put('secrets',$id,null);return null;}
                if($method!=='PUT')self::deny('Private room passwords are not readable.');
                $pin=$body['pin']??'';if(!is_string($pin)||!preg_match('/^[0-9]{0,32}$/D',$pin))self::deny('Invalid room password.',400);
                $this->s->put('secrets',$id,['hostUid'=>$uid,'pinHash'=>$pin===''?'':password_hash($pin,PASSWORD_DEFAULT)]);return ['hostUid'=>$uid];
            }
            if(preg_match('~^admissions/([a-f0-9]{32})/(gdps-[0-9]+)$~D',$path,$m)) {
                if($m[2]!==$uid)self::deny('Cannot admit another player.');
                $secret=$this->s->get('secrets',$m[1]);$pin=$body['pin']??'';
                if($secret && $secret['pinHash']!=='' && (!is_string($pin)||!password_verify($pin,$secret['pinHash'])))self::deny('Wrong room password.');
                $this->s->put('admissions',$m[1].'-'.$uid,['at'=>self::now()]);return $body;
            }
            if(preg_match('~^rooms/([a-zA-Z0-9-]+)(?:/(battle|battle/player))?$~D',$path,$m))return $this->room($uid,$method,$m[1],$m[2]??'',$body,$headers);
            if($path==='account/room') {
                foreach($this->s->all('rooms') as $id=>$r)if(($r['host']['uid']??'')===$uid||($r['guest']['uid']??'')===$uid)return ['roomId'=>$id,'room'=>$r];
                return null;
            }
            if($path==='release')return ['version'=>'v0.1.2','gdpsOnly'=>true];
            if($path==='patchnotes')return ['version'=>'v0.1.2','text'=>'GDPS-only Versus rebuild.'];
            if(str_starts_with($path,'ranked'))return $this->ranked($uid,$method,$path,$body);
            return $this->records($uid,$method,$path,$body);
        });
    }
    private function room(string $uid,string $method,string $id,string $sub,?array $b,array $headers): mixed {
        $old=$this->s->get('rooms',$id);$host=($old['host']['uid']??'')===$uid;$guest=($old['guest']['uid']??'')===$uid;
        if($method==='GET')return $sub==='battle'?($old['battle']??null):$old;
        if($sub==='battle/player') {
            if(!$old||(!$host&&!$guest)||empty($old['battle']))self::deny('You are not in this battle.');
            $slot=$host?'host':'guest';if(!empty($old['battle']['finishedAt']))return $old['battle'][$slot];if(!empty($b['bestPercent']) && empty($old['launch']['releasedAt']))self::deny('Wait for the battle to start.',409);$old['battle'][$slot]=$this->progress($old['battle'][$slot]??[],$b??[]);
            $this->resolve($old,$uid);$this->s->put('rooms',$id,$old);return $old['battle'][$slot];
        }
        if($method==='DELETE'||$b===null){
            if(!$host)self::deny('Only the host can close a room.');
            if(str_starts_with($id,'ranked-')&&empty($old['battle']['finishedAt']))self::deny('Leave Ranked through its Back action.',409);
            if(!empty($old['battle'])&&empty($old['battle']['finishedAt'])){$old['battle']['host']['forfeited']=true;$this->resolve($old,$uid);}
            $this->s->put('rooms',$id,null);return null;
        }
        if($method!=='PUT')self::deny('Unsupported room operation.',405);
        if(!$old){
            if(($b['host']['uid']??'')!==$uid)self::deny('Cannot create a room for another player.');
            if(!preg_match('/^[a-f0-9]{32}$/D',$id))self::deny('Invalid room ID.',400);
            $r=['id'=>$id,'name'=>$this->profile($uid)['name']."'s Room",'host'=>$this->profile($uid),'rules'=>$this->rules($b['rules']??[]),'privateRoom'=>!empty($this->s->get('secrets',$id)['pinHash']),'hostReady'=>false,'guestReady'=>false,'started'=>false,'hostSeen'=>self::now(),'updatedAt'=>self::now(),'score'=>['host'=>0,'guest'=>0]];
        }else{
            $tag='"'.hash('sha256',json_encode($old,JSON_UNESCAPED_UNICODE)).'"';
            // Apache may append -gzip to the response ETag. It represents the
            // same room revision; genuinely older revisions must still fail.
            $compressedTag=substr($tag,0,-1).'-gzip"';
            if(isset($headers['if-match']) && $headers['if-match']!==$tag && $headers['if-match']!==$compressedTag)self::deny('The room changed. Retry.',412);
            $r=$old;
            if(!$host && isset($b['mapDraw']) && ($b['mapDraw']['id']??'')!==($old['mapDraw']['id']??''))self::deny('Only the host can roll maps.');
            if(!$host&&!$guest){
                if(!empty($r['guest'])||!empty($r['started'])||in_array($uid,$r['banned']??[],true))self::deny('Room unavailable.',409);
                $admit=$this->s->get('admissions',$id.'-'.$uid);
                if(!empty($r['privateRoom']) && (!$admit||$admit['at']<self::now()-60000))self::deny('Room password required.');
                if(($b['guest']['uid']??'')!==$uid)self::deny('Cannot join as another player.');
                $r['guest']=$this->profile($uid);$r['guestSeen']=self::now();
            }elseif($guest){
                if(!isset($b['guest'])){if(!empty($r['started'])&&empty($r['battle']['finishedAt'])){$r['battle']['guest']['forfeited']=true;$this->resolve($r,$uid);}else unset($r['guest']);$r['guestReady']=false;}
                else {$r['guest']=$this->profile($uid);$r['guestReady']=(bool)($b['guestReady']??false);$r['guestSeen']=self::now();}
            }else{
                foreach(['hostReady','hostEmoteAt','mapSelection','mapPool','banned','lastKickUid'] as $key)if(isset($b[$key]))$r[$key]=$b[$key];
                $r['host']=$this->profile($uid);$r['hostSeen']=self::now();
                if(empty($r['started'])){
                    if(array_key_exists('mapSelection',$b)&&!array_key_exists('mapPool',$b))unset($r['mapPool']);
                    $mapSettingsChanged=($r['mapSelection']??null)!=($old['mapSelection']??null)||($r['mapPool']??null)!=($old['mapPool']??null);
                    if($mapSettingsChanged){
                        $finishingDraw=isset($old['mapDraw'])&&($b['mapDraw']['id']??'')===$old['mapDraw']['id']&&!empty($b['mapDraw']['settled']);
                        if(isset($old['mapDraw'])&&empty($old['mapDraw']['settled'])&&!$finishingDraw)self::deny('Wait for the roulette.',409);
                        if(!isset($b['level']))unset($r['level']);
                        if(!isset($b['mapDraw']))unset($r['mapDraw']);
                        $r['hostReady']=$r['guestReady']=false;
                    }
                    $drawHandled=$this->roomDraw($r,$old,$b);
                    if(!$drawHandled && isset($b['level']))$r['level']=$this->level($b['level']);
                    if(isset($b['rules']))$r['rules']=$this->rules($b['rules']);
                    if(!isset($b['guest'])){unset($r['guest']);$r['guestReady']=false;}
                    if(!empty($b['started'])){
                        if(empty($r['guest'])||empty($r['level'])||empty($r['hostReady'])||empty($r['guestReady']))self::deny('Both players must be ready.',409);
                        if((!empty($r['mapSelection']['random'])||(!empty($r['mapPool']['random'])&&count($r['mapPool']['maps']??[])>=2))&&empty($r['mapDraw']['settled']))self::deny('Finish the roulette before starting.',409);
                        $matchID=bin2hex(random_bytes(16));
                        $r['started']=true;$r['launch']=['id'=>$matchID,'requestedAt'=>self::now(),'releasedAt'=>0,'hostLoaded'=>false,'guestLoaded'=>false];
                        $r['battle']=['id'=>$matchID,'host'=>[],'guest'=>[],'finishedAt'=>0,'timeLimitMs'=>($r['rules']['timeSeconds']??120)*1000];
                    }
                }
            }
            $slot=$host?'host':'guest';
            if(!empty($r['started']) && !empty($b['launch'][$slot.'Loaded'])) {
                if(($b['launch']['id']??'')!==$r['launch']['id'] || ($b['battle']['id']??'')!==$r['battle']['id'])self::deny('This loading acknowledgement belongs to another match.',409);
                $r['launch'][$slot.'Loaded']=true;
            }
            if(!empty($r['launch']['hostLoaded'])&&!empty($r['launch']['guestLoaded'])&&empty($r['launch']['releasedAt']))$r['launch']['releasedAt']=self::now();
            if(isset($b['emote'])&&($b['emote']['uid']??'')===$uid) $r['emote']=['uid'=>$uid,'kind'=>substr((string)($b['emote']['kind']??''),0,32),'text'=>substr((string)($b['emote']['text']??''),0,120),'at'=>self::now(),'nonce'=>bin2hex(random_bytes(8))];
            if(!empty($r['battle']['finishedAt'])&&($b['battle']['id']??'')===$r['battle']['id']&&!empty($b['battle'][$slot.'Returned'])) {
                $r['battle'][$slot.'Returned']=true;
                if(!empty($r['battle']['hostReturned'])&&!empty($r['battle']['guestReturned'])){$r['started']=false;$r['hostReady']=$r['guestReady']=false;unset($r['battle'],$r['launch']);}
            }
            if(isset($b['downloads'][$slot]))$r['downloads'][$slot]=array_merge($b['downloads'][$slot],['uid'=>$uid,'updatedAt'=>self::now()]);
        }
        $r['updatedAt']=self::now();$this->s->put('rooms',$id,$r);return $r;
    }
    private function rules(array $r): array {return ['mode'=>max(0,min(2,(int)($r['mode']??0))),'attempts'=>max(1,min(999,(int)($r['attempts']??5))),'targetPercent'=>max(1,min(100,(int)($r['targetPercent']??100))),'timeSeconds'=>max(10,min(3600,(int)($r['timeSeconds']??120))),'practice'=>!empty($r['practice']),'allowHacks'=>!empty($r['allowHacks']),'speed'=>(isset($r['speed'])&&is_int($r['speed'])&&$r['speed']>=50&&$r['speed']<=300&&$r['speed']%25===0)?$r['speed']:100,'autoLives'=>!empty($r['autoLives'])];}
    private function progress(array $old,array $b): array {
        $p=$old;
        foreach(['currentPercent'=>100,'bestPercent'=>100,'attemptsUsed'=>1000000,'runNumber'=>1000000,'userCoins'=>3] as $k=>$max){$v=$b[$k]??0;if(!is_int($v)||$v<0||$v>$max)self::deny('Invalid progress.',400);$p[$k]=$k==='currentPercent'?$v:max((int)($old[$k]??0),$v);}
        foreach(['cleared','forfeited','inAttempt','paused','spectating'] as $k)$p[$k]=(bool)($b[$k]??false);
        if(!empty($old['cleared']))$p['cleared']=true;if(!empty($old['forfeited']))$p['forfeited']=true;
        if($p['cleared']&&$p['bestPercent']!==100)self::deny('Invalid completion.',400);
        foreach(['x','y','cameraX','cameraY'] as $key){$v=$b[$key]??0;if(!is_numeric($v)||!is_finite((float)$v)||abs((float)$v)>1000000000)self::deny('Invalid player position.',400);$p[$key]=(float)$v;}
        foreach(['pauseUsedMs','pauseSeq','lastRun'] as $key){$v=$b[$key]??0;if(!is_int($v)||$v<0||$v>1000000)self::deny('Invalid player state.',400);$p[$key]=max((int)($old[$key]??0),$v);}
        if($p['paused']&&!($old['paused']??false))$p['pausedAt']=self::now();elseif(!$p['paused'])$p['pausedAt']=0;
        if(!empty($old['cleared']))$p['forfeited']=!empty($old['forfeited']);
        $p['updatedAt']=self::now();return $p;
    }
    private function resolve(array &$r,string $actor=''): void {
        if(!empty($r['battle']['finishedAt']))return;
        VersusBattleRules::resolve($r,$actor?:$r['host']['uid'],self::now());
        $winner=$r['battle']['winnerUid']??'';$draw=$r['battle']['draw']??false;
        if($winner!==''||$draw){
            $r['battle']['winnerUid']=$winner;$r['battle']['draw']=$draw;$r['battle']['finishedAt']=self::now();
            $this->s->put('completed',$r['battle']['id'],$r);
            foreach(['host'=>'guest','guest'=>'host'] as $slot=>$other){$uid=$r[$slot]['uid'];$result=$draw?'draw':($winner===$uid?'win':'loss');
                $this->s->put('hist-'.$uid,$r['battle']['id'],['id'=>$r['battle']['id'],'roomId'=>$r['id'],'playedAt'=>$r['battle']['finishedAt'],'result'=>$result,'winnerName'=>$draw?'':($result==='win'?$r[$slot]['name']:$r[$other]['name']),'opponentName'=>$r[$other]['name'],'levelName'=>$r['level']['name'],'levelId'=>$r['level']['id'],'self'=>$r[$slot],'opponent'=>$r[$other],'selfStats'=>$r['battle'][$slot],'opponentStats'=>$r['battle'][$other],'rules'=>$r['rules']]);
            }
        }
    }
}
