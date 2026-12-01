<?php
require_once __DIR__.'/desktop/auth.php';
$owner=desktopRequireOwner();
require_once __DIR__.'/../versus2/Service.php';
$db=desktopDb();$store=new VersusStore($db);$moderation=new VersusModeration($store);$error='';$message='';
try {
    if(($_SERVER['REQUEST_METHOD']??'GET')==='POST') {
        WebSecurity::requireCSRF();
        $target=$_POST['target']??'';$action=$_POST['action']??'';$reason=$_POST['reason']??'';
        if(!is_string($target)||!is_string($action)||!is_string($reason))throw new DomainException('Invalid form.');
        $target=trim($target);
        $q=$db->prepare(ctype_digit($target)?'SELECT accountID FROM accounts WHERE accountID=?':'SELECT accountID FROM accounts WHERE userName=?');$q->execute([$target]);$id=(int)$q->fetchColumn();
        if(!$id)throw new DomainException('GDPS account not found.');
        $until=null;
        if($action==='block'||$action==='extend') {
            $amount=$_POST['amount']??'';$unit=$_POST['unit']??'';
            if(!is_string($amount)||!preg_match('/^[1-9][0-9]{0,9}$/D',$amount)||!is_string($unit))throw new DomainException('Enter a positive whole-number duration.');
            $until=$action==='extend'
                ?$moderation->extend((int)$owner['accountID'],$id,(int)$amount,$unit)
                :VersusModeration::expiry((int)$amount,$unit,VersusService::now());
        } elseif($action!=='unblock') throw new DomainException('Invalid action.');
        if($action!=='extend')$moderation->change((int)$owner['accountID'],$id,$until,$reason);
        $_SESSION['versusModerationMessage']=$until===null?'Versus block lifted.':($action==='extend'?'Block extended until ':'Versus blocked until ').gmdate('Y-m-d H:i:s',intdiv($until,1000)).' UTC.';
        header('Location: versusModeration.php');exit;
    }
    $message=$_SESSION['versusModerationMessage']??'';unset($_SESSION['versusModerationMessage']);
} catch(DomainException $e){$error=$e->getMessage();}
catch(Throwable $e){error_log('Versus moderation: '.$e->getCode());$error='Unable to update Versus access. Please try again.';}
$rows=$store->all('restrictions');
function vmEsc($v){return htmlspecialchars((string)$v,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Versus access</title>
<style>body{font:16px/1.6 system-ui;background:#101827;color:#edf3ff;margin:0}main{max-width:900px;margin:30px auto;padding:0 20px}a{color:#a5ed50}section{padding:24px;background:#162338;border:1px solid #34455d;border-radius:12px;margin:20px 0}label{display:block;margin:14px 0}input,select,textarea,button{font:inherit;box-sizing:border-box}input,select,textarea{display:block;width:100%;padding:10px;border-radius:7px;border:1px solid #42516a;background:#0c1424;color:inherit}button{padding:10px 20px;border:0;border-radius:7px;background:#a5ed50;cursor:pointer}.notice{padding:15px;background:#244030}.error{background:#512337}.meta{color:#b0bfd4}.row{display:flex;gap:16px}.row label{flex:1}article{border-top:1px solid #34455d;padding:16px 0}h1,h2{margin:0 0 12px}</style></head><body><main><a href="desktop/index.php">Owner tools</a><h1>Versus access</h1>
<p>Block casual and ranked Versus for a set time. The player's regular GDPS account and levels stay available. Access returns automatically when the block expires.</p>
<?php if($message):?><p class="notice"><?=vmEsc($message)?></p><?php endif ?><?php if($error):?><p class="notice error" role="alert"><?=vmEsc($error)?></p><?php endif ?>
<section><h2>Block a player</h2><form method="post"><?=WebSecurity::csrfField()?><label>GDPS username or account ID<input name="target" required maxlength="100" autocomplete="off"></label><div class="row"><label>Duration<input name="amount" type="number" min="1" max="3155760000" value="1" step="1" required></label><label>Unit<select name="unit"><option value="seconds">Seconds</option><option value="days" selected>Days</option><option value="weeks">Weeks</option><option value="months">Months</option><option value="years">Years</option></select></label></div><label>Reason (optional)<textarea name="reason" maxlength="300"></textarea></label><p class="meta">Months and years follow the UTC calendar. Maximum duration: 100 years.</p><button name="action" value="block">Block Versus</button></form></section>
<section><h2>Current and previous blocks</h2><?php if(!$rows):?><p>No Versus blocks have been set.</p><?php endif ?><?php foreach($rows as $row):$active=($row['until']??0)>VersusService::now();?><article><strong><?=vmEsc($row['name'])?></strong> (#<?=vmEsc($row['accountID'])?>)<p><?=$active?'Blocked until '.vmEsc(gmdate('Y-m-d H:i:s',intdiv($row['until'],1000))).' UTC':(($row['until']??0)>0?'Expired':'Lifted')?></p><?php if(!empty($row['reason'])):?><p><?=vmEsc($row['reason'])?></p><?php endif ?><?php if($active):?><form method="post"><?=WebSecurity::csrfField()?><input type="hidden" name="target" value="<?=vmEsc($row['accountID'])?>"><p class="meta">Add time from this block's current expiry.</p><div class="row"><label>Time to add<input name="amount" type="number" min="1" max="3155760000" value="1" step="1" required></label><label>Unit<select name="unit"><option value="seconds">Seconds</option><option value="days" selected>Days</option><option value="weeks">Weeks</option><option value="months">Months</option><option value="years">Years</option></select></label></div><button name="action" value="extend">Add time</button></form><form method="post"><?=WebSecurity::csrfField()?><input type="hidden" name="target" value="<?=vmEsc($row['accountID'])?>"><button name="action" value="unblock">Lift block now</button></form><?php endif ?></article><?php endforeach ?></section></main></body></html>
