<?php
/** Port of Tipp7's MIT battle verdict rules; see server/battle_rules.py. */
final class VersusBattleRules {
    public static function initial(): array {return ['attemptsUsed'=>0,'bestPercent'=>0,'currentPercent'=>0,'runNumber'=>1,'inAttempt'=>true,'cleared'=>false,'userCoins'=>0,'forfeited'=>false,'spectating'=>false,'paused'=>false,'pausedAt'=>0,'pauseUsedMs'=>0,'pauseSeq'=>0,'updatedAt'=>0,'lastRun'=>0];}
    private static function reached(array $p): int {return $p['cleared']?100:max($p['bestPercent'],$p['currentPercent']);}
    private static function score(array $p): array {return [$p['cleared']?100:max($p['bestPercent'],$p['inAttempt']?$p['currentPercent']:0),-$p['attemptsUsed'],$p['userCoins']];}
    private static function timeDone(array $p): bool {return $p['forfeited']||$p['cleared']||($p['lastRun']>0&&$p['runNumber']>=$p['lastRun']&&!$p['inAttempt']);}
    private static function done(array $p,array $rules): bool {return $p['forfeited']||$p['cleared']||($rules['mode']===0&&!$rules['practice']&&$p['attemptsUsed']>=$rules['attempts'])||($rules['mode']===2&&self::timeDone($p));}
    private static function early(array $a,array $b,array $r): bool {
        if($r['mode']!==0||$r['practice']||$a['forfeited']||$b['forfeited'])return false;
        if($a['cleared']&&$b['attemptsUsed']>$a['attemptsUsed'])return true;
        return $b['attemptsUsed']>=$r['attempts']&&$a['bestPercent']>$b['bestPercent']&&$a['attemptsUsed']+($a['inAttempt']?1:0)<$b['attemptsUsed'];
    }
    private static function finalByPlay(array $p,array $r): bool {return !$p['forfeited']&&($p['cleared']||($r['mode']===2&&self::timeDone($p))||($r['mode']===0&&!$r['practice']&&$p['attemptsUsed']>=$r['attempts'])||($r['mode']===1&&self::reached($p)>=$r['targetPercent']));}
    public static function resolve(array &$room,string $actor,int $stamp): void {
        $b=&$room['battle'];if(!empty($b['finishedAt']))return;
        $b['host']=array_merge(self::initial(),$b['host']);$b['guest']=array_merge(self::initial(),$b['guest']);
        $r=$room['rules'];$a=&$b['host'];$z=&$b['guest'];$hu=$room['host']['uid'];$gu=$room['guest']['uid'];$w='';$draw=false;
        $stale=function($side)use(&$room,&$b,$stamp){$seen=max($room[$side.'Seen']??0,$b[$side]['updatedAt'],$room['launch']['releasedAt']??0);return !empty($room['launch']['releasedAt'])&&$stamp-$seen>=30000;};
        if(!$a['forfeited']&&!$z['forfeited'])foreach(['host'=>'guest','guest'=>'host'] as $side=>$other){
            if(!self::done($b[$side],$r)&&!self::finalByPlay($b[$side],$r)&&$stale($side)&&!$stale($other)){$b[$side]['forfeited']=true;$b[$side]['inAttempt']=false;break;}
        }
        $paused=fn($p)=>$r['mode']!==2&&!self::finalByPlay($p,$r)&&$p['pauseUsedMs']+($p['paused']&&$p['pausedAt']>0?max(0,$stamp-$p['pausedAt']):0)>=20000;
        if($a['forfeited'])$w=$gu;elseif($z['forfeited'])$w=$hu;elseif($paused($a))$w=$gu;elseif($paused($z))$w=$hu;
        elseif($r['mode']===2){
            $af=$a['cleared']&&!$a['lastRun'];$bf=$z['cleared']&&!$z['lastRun'];
            if($af||$bf){$draw=$af&&$bf;if(!$draw)$w=$af?$hu:$gu;}
            else{$deadline=($room['launch']['releasedAt']??0)+3000+($b['timeLimitMs']??0);$over=!empty($room['launch']['releasedAt'])&&($b['timeLimitMs']??0)>0&&$stamp>=$deadline+900000;
                $ad=$over||self::timeDone($a);$bd=$over||self::timeDone($z);$as=$a['cleared']?100:$a['bestPercent'];$bs=$z['cleared']?100:$z['bestPercent'];
                if($ad&&$bd){$draw=$as===$bs;if(!$draw)$w=$as>$bs?$hu:$gu;}elseif($ad&&$bs>$as)$w=$gu;elseif($bd&&$as>$bs)$w=$hu;
            }
        }elseif($r['mode']===1){
            if(empty($b['firstReachedUid'])){foreach($actor===$hu?['guest','host']:['host','guest'] as $side)if(self::reached($b[$side])>=$r['targetPercent']){$other=$side==='host'?'guest':'host';$b['firstReachedUid']=$side==='host'?$hu:$gu;$b['opponentRunAtFirst']=$b[$other]['inAttempt']?$b[$other]['runNumber']:0;if(!$b[$other]['inAttempt'])$w=$b['firstReachedUid'];break;}}
            if(!empty($b['firstReachedUid'])&&$w===''){$other=$b['firstReachedUid']===$hu?$z:$a;$reply=$b['opponentRunAtFirst'];if($reply>0&&self::reached($other)>=$r['targetPercent'])$draw=true;elseif($reply===0||!$other['inAttempt']||$other['runNumber']>$reply)$w=$b['firstReachedUid'];}
        }else{
            if($a['cleared']&&$z['cleared']){if($a['attemptsUsed']!==$z['attemptsUsed'])$w=$a['attemptsUsed']<$z['attemptsUsed']?$hu:$gu;elseif($a['userCoins']!==$z['userCoins'])$w=$a['userCoins']>$z['userCoins']?$hu:$gu;else$draw=true;}
            elseif(self::early($a,$z,$r))$w=$hu;elseif(self::early($z,$a,$r))$w=$gu;
            elseif((self::done($a,$r)&&self::done($z,$r))||(!$r['practice']&&(($a['attemptsUsed']>=$r['attempts']&&self::score($z)[0]>$a['bestPercent'])||($z['attemptsUsed']>=$r['attempts']&&self::score($a)[0]>$z['bestPercent'])))){$sa=self::score($a);$sz=self::score($z);$draw=$sa===$sz;if(!$draw)$w=$sa>$sz?$hu:$gu;}
        }
        if($w!==''||$draw){$b['winnerUid']=$w;$b['draw']=$draw;$b['finishedAt']=$stamp;}
    }
}
