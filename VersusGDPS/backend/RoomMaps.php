<?php
/** Server-owned roulette state for the native 1v1 room protocol. */
trait VersusRoomMaps {
    private const DRAW_MS=6790;
    private function drawFits(array $level,array $filter): bool {
        if(!empty($level['autoLevel'])||!empty($filter['platformer'])||$level['name']===''||strlen($level['name'])>64)return false;
        $mask=(int)($filter['mask']??8191);$lengths=(int)($filter['lengths']??31);
        if($mask<1||$mask>8191||$lengths<1||$lengths>31)return false;
        if($level['length']>=0&&($level['length']>4||!($lengths&(1<<$level['length']))))return false;
        if(($filter['twoPlayer']??0)==1&&$level['twoPlayer'])return false;
        if(($filter['twoPlayer']??0)==2&&!$level['twoPlayer'])return false;
        if($level['likes']<(int)($filter['minLikes']??0))return false;
        $stars=$level['stars'];$face=$level['difficulty'];
        if($stars===0){$bits=[1=>1,2=>2,3=>12,4=>48,5=>192];return !($filter['rated']??true)&&!$level['demon']&&(($bits[$face]??0)&$mask)!==0;}
        if(!$level['demon'])return $stars>=2&&$stars<=9&&($mask&(1<<($stars-2)))!==0;
        $bits=[7=>256,8=>512,6=>1024,9=>2048,10=>4096];return $stars===10&&(($bits[$face]??0)&$mask)!==0;
    }
    private function roomDraw(array &$room,array $previous,array $body): bool {
        $old=$previous['mapDraw']??null;$incoming=$body['mapDraw']??null;
        if(!is_array($incoming)) {
            if($old && array_key_exists('mapSelection',$body) && !isset($body['level'])) {
                if(empty($old['settled']))self::deny('Wait for the roulette.',409);
                unset($room['mapDraw'],$room['level']);$room['hostReady']=$room['guestReady']=false;
            }
            return false;
        }
        if(!$old) {
            if(empty($previous['guest'])||empty($previous['hostReady'])||empty($previous['guestReady']))self::deny('Both players must be ready for the roulette.',409);
            $pool=$previous['mapPool']??null;$poolRoll=is_array($pool)&&!empty($pool['random'])&&count($pool['maps']??[])>=2;
            if(!$poolRoll&&empty($previous['mapSelection']['random']))self::deny('This room is not using random maps.',409);
            $id=$incoming['id']??'';$rows=$incoming['levels']??null;
            if(!is_string($id)||!preg_match('/^[a-f0-9]{32}$/D',$id)||!is_array($rows)||!array_is_list($rows)||count($rows)<($poolRoll?2:5)||count($rows)>10)self::deny('Invalid roulette candidates.',400);
            $levels=[];$seen=[];$poolIDs=array_map(fn($m)=>(int)($m['level']['id']??0),$pool['maps']??[]);
            foreach($rows as $row){
                if(!is_array($row))self::deny('Invalid roulette level.',400);
                $level=$this->level($row);if(isset($seen[$level['id']]))self::deny('Duplicate roulette level.',400);
                if($poolRoll&&!in_array($level['id'],$poolIDs,true))self::deny('Roulette level is not in this Map Pool.',400);
                if(!$poolRoll&&!$this->drawFits($level,$previous['mapSelection']))self::deny('Roulette level does not match the filters.',400);
                $seen[$level['id']]=true;$levels[]=$level;
            }
            $room['mapDraw']=['id'=>$id,'at'=>self::now(),'selected'=>(string)random_int(0,count($levels)-1),'settled'=>false,'levels'=>$levels];
            unset($room['level']);$room['hostReady']=$room['guestReady']=false;return true;
        }
        if(($incoming['id']??'')!==$old['id'])self::deny('The roulette changed.',409);
        // The stored candidates and winning index are immutable once shown to players.
        $room['mapDraw']=$old;$index=(int)$old['selected'];$chosen=$old['levels'][$index];
        if(empty($old['settled'])) {
            unset($room['level']);$room['hostReady']=$room['guestReady']=false;
            if(empty($incoming['settled']))return true;
            if(self::now()<$old['at']+self::DRAW_MS)self::deny('The roulette is still spinning.',409);
            if(empty($room['guest']))self::deny('The challenger left.',409);
            if((int)($body['level']['id']??0)!==$chosen['id'])self::deny('This is not the winning roulette level.',409);
            $chosen=$this->level(['id'=>$chosen['id']]);
            if(isset($room['mapPool'])){
                $top=[];$rest=[];foreach($room['mapPool']['maps']??[] as $entry){if((int)($entry['level']['id']??0)===$chosen['id'])$top[]=$entry;else $rest[]=$entry;}
                if(!$top)self::deny('The Map Pool changed.',409);$room['mapPool']['maps']=array_merge($top,$rest);
            } elseif(!$this->drawFits($chosen,$room['mapSelection']??[]))self::deny('The map filters changed.',409);
            $room['level']=$chosen;$room['mapDraw']['settled']=true;return true;
        }
        if(isset($body['level'])&&(int)($body['level']['id']??0)!==$chosen['id'])self::deny('Re-roll before changing this random map.',409);
        $room['level']=$chosen;return true;
    }
}
