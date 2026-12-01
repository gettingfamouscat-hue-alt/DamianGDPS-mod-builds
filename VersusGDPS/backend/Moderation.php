<?php
final class VersusModeration {
    public function __construct(private VersusStore $s) {}

    public static function expiry(int $amount,string $unit,int $now): int {
        if($amount<1 || $amount>3155760000) throw new DomainException('Enter a positive whole-number duration.',400);
        $date=(new DateTimeImmutable('@'.intdiv($now,1000)))->setTimezone(new DateTimeZone('UTC'));
        if($unit==='months'||$unit==='years') {
            $months=$amount*($unit==='years'?12:1);
            if($months>1200) throw new DomainException('Use a duration of at most 100 years.',400);
            $end=$date->modify('first day of this month')->modify('+'.$months.' months');
            $end=$end->setDate((int)$end->format('Y'),(int)$end->format('m'),min((int)$date->format('d'),(int)$end->format('t')));
        } else {
            $factor=['seconds'=>1,'days'=>86400,'weeks'=>604800][$unit]??0;
            if(!$factor||$amount>intdiv(3155760000,$factor)) throw new DomainException('Choose seconds, days, weeks, months or years (up to 100 years).',400);
            $end=$date->modify('+'.($amount*$factor).' seconds');
        }
        return $end->getTimestamp()*1000+($now%1000);
    }

    public static function assertAllowed(VersusStore $s,string $uid): void {
        $block=$s->get('restrictions',$uid);
        if(($block['until']??0)>VersusService::now()) {
            $time=gmdate('Y-m-d H:i:s',intdiv($block['until'],1000));
            throw new DomainException('Versus access blocked until '.$time.' UTC.',403);
        }
    }

    private function owner(int $actor): void {
        $q=$this->s->db->prepare('SELECT userName,isActive,isAdmin FROM accounts WHERE accountID=?');$q->execute([$actor]);$a=$q->fetch(PDO::FETCH_ASSOC);
        if(!$a||strcasecmp($a['userName'],'damian2026gd')!==0||(int)$a['isActive']!==1||(int)$a['isAdmin']!==1)
            throw new DomainException('Only the server owner can manage Versus blocks.',403);
    }

    public function change(int $actor,int $target,?int $until,string $reason=''): void {
        $this->owner($actor);
        $q=$this->s->db->prepare('SELECT accountID,userName FROM accounts WHERE accountID=?');$q->execute([$target]);$account=$q->fetch(PDO::FETCH_ASSOC);
        if(!$account) throw new DomainException('GDPS account not found.',404);
        if($target===$actor) throw new DomainException('Choose another account.',400);
        if(strlen($reason)>600) throw new DomainException('Reason is too long.',400);
        if($until!==null && ($until<=VersusService::now()||$until>self::expiry(100,'years',VersusService::now())))
            throw new DomainException('Choose an expiry within the next 100 years.',400);
        $this->s->transaction(function()use($actor,$target,$until,$reason,$account){
            $uid='gdps-'.$target;$previous=$this->s->get('restrictions',$uid);
            $entry=['accountID'=>$target,'name'=>$account['userName'],'until'=>$until??0,'reason'=>trim($reason),'actor'=>$actor,'changedAt'=>VersusService::now()];
            $this->s->put('restrictions',$uid,$entry);
            $this->s->put('moderation_log',bin2hex(random_bytes(16)),['action'=>$until===null?'unblock':'block','previous'=>$previous,'restriction'=>$entry]);
            if($until!==null) $this->disconnect($uid);
        });
    }

    public function extend(int $actor,int $target,int $amount,string $unit): int {
        $this->owner($actor);
        if($target===$actor) throw new DomainException('Choose another account.',400);
        return $this->s->transaction(function()use($actor,$target,$amount,$unit){
            $uid='gdps-'.$target;$previous=$this->s->get('restrictions',$uid);
            $now=VersusService::now();
            if(!$previous||!is_int($previous['until']??null)||$previous['until']<=$now)
                throw new DomainException('Only an active Versus block can be extended. Create a new block for this player instead.',409);
            $until=self::expiry($amount,$unit,$previous['until']);
            if($until>self::expiry(100,'years',$now))
                throw new DomainException('The extended block must end within the next 100 years.',400);
            $entry=$previous;$entry['until']=$until;$entry['actor']=$actor;$entry['changedAt']=$now;
            $this->s->put('restrictions',$uid,$entry);
            $this->s->put('moderation_log',bin2hex(random_bytes(16)),[
                'action'=>'extend','amount'=>$amount,'unit'=>$unit,'previous'=>$previous,'restriction'=>$entry
            ]);
            return $until;
        });
    }

    public function disconnect(string $uid): void {
        foreach($this->s->all('queue') as $id=>$q) if(($q['uid']??'')===$uid) $this->s->put('queue',$id,null);
        foreach($this->s->all('matches') as $id=>$m) {
            if(!in_array($uid,$m['players']??[],true)||($m['state']??'')==='completed') continue;
            foreach($m['players'] as $player) {
                if(($this->s->get('rankSessions',$player)['id']??'')===$id) $this->s->put('rankSessions',$player,null);
            }
            if(!empty($m['roomId'])) $this->s->put('rooms',$m['roomId'],null);
            $this->s->put('matches',$id,null);
        }
        $this->s->put('rankSessions',$uid,null);
        foreach($this->s->all('rooms') as $id=>$room) {
            if(($room['host']['uid']??'')===$uid||($room['guest']['uid']??'')===$uid) $this->s->put('rooms',$id,null);
        }
        foreach($this->s->all('groups') as $id=>$group) {
            $members=array_values(array_filter($group['members']??[],fn($m)=>($m['profile']['uid']??'')!==$uid));
            if(count($members)===count($group['members']??[])) continue;
            if(!$members){$this->s->put('groups',$id,null);continue;}
            if(($group['hostUid']??'')===$uid) $group['hostUid']=$members[0]['profile']['uid'];
            foreach($members as &$m)$m['ready']=false;unset($m);
            $group['members']=$members;$group['startAt']=0;$group['updatedAt']=VersusService::now();unset($group['battle']);
            $this->s->put('groups',$id,$group);
        }
    }
}
