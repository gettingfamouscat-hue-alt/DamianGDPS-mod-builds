<?php
require __DIR__.'/../backend/BattleRules.php';
$cases=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$results=[];
foreach($cases as $c){$room=$c['room'];VersusBattleRules::resolve($room,$c['actor'],$c['stamp']);$b=$room['battle'];$results[]=[$b['winnerUid']??'',(bool)($b['draw']??false),($b['finishedAt']??0)>0,$b['firstReachedUid']??'',$b['opponentRunAtFirst']??0];}
echo json_encode($results,JSON_THROW_ON_ERROR);
