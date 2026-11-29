<?php
chdir(__DIR__);
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
// Keep supported clients connected during a staged pack rollout.
$clientWire=$_SERVER['HTTP_X_VERSUS_VERSION']??'';
$wire=in_array($clientWire,['v0.1.1','v0.1.2'],true)?$clientWire:'v0.1.2';
header('X-Versus-Version: '.$wire);
header('X-Versus-Latest: '.$wire);
header('X-Versus-Available: v0.1.2');
header('X-Versus-Season: 2,1830211200000');
header('X-Versus-Time: '.(int)floor(microtime(true)*1000));
require __DIR__.'/../incl/lib/connection.php';
require_once __DIR__.'/../incl/lib/generatePass.php';
require_once __DIR__.'/../incl/lib/RoleManager.php';
require __DIR__.'/Service.php';
try {
    if((int)($_SERVER['CONTENT_LENGTH']??0)>131072)throw new DomainException('Request too large.',413);
    $path=$_GET['route']??'';if(!is_string($path))throw new DomainException('Invalid route.',400);
    $method=$_SERVER['REQUEST_METHOD'];$raw=file_get_contents('php://input');
    $body=$raw===''?null:json_decode($raw,true,32,JSON_THROW_ON_ERROR);
    if($body!==null&&!is_array($body))throw new DomainException('JSON object required.',400);
    $store=new VersusStore($db);$service=new VersusService($store);
    if($path==='auth' && $method==='POST') {
        $id=$body['accountID']??0;$gjp2=$body['gjp2']??'';
        if(!is_int($id)||$id<=0||!is_string($gjp2)||strlen($gjp2)!==40||GeneratePass::isGJP2Valid($id,$gjp2)!=1||empty((new RoleManager($db))->access($id)['canCreateLists']))throw new DomainException('Invalid GDPS credentials.',401);
        $p=$service->identity($id,$body);$token=bin2hex(random_bytes(32));
        $db->prepare('INSERT INTO versus2_sessions(tokenHash,accountID,expiresAt) VALUES (?,?,?)')->execute([hash('sha256',$token),$id,time()+3600]);
        $db->prepare('DELETE FROM versus2_sessions WHERE expiresAt<?')->execute([time()]);
        echo json_encode(['uid'=>$p['uid'],'name'=>$p['name'],'token'=>$token],JSON_THROW_ON_ERROR);exit;
    }
    if($path==='release'){echo json_encode(['version'=>$wire,'latestPackageVersion'=>'v0.1.2','gdpsOnly'=>true],JSON_THROW_ON_ERROR);exit;}
    $headers=array_change_key_case(getallheaders(),CASE_LOWER);
    $auth=$headers['authorization']??($_SERVER['HTTP_AUTHORIZATION']??'');
    if(!preg_match('/^Bearer ([a-f0-9]{64})$/D',$auth,$match))throw new DomainException('GDPS sign-in required.',401);
    $q=$db->prepare('SELECT s.accountID FROM versus2_sessions s JOIN accounts a ON a.accountID=s.accountID WHERE s.tokenHash=? AND s.expiresAt>? AND a.isActive=1');$q->execute([hash('sha256',$match[1]),time()]);$accountID=(int)$q->fetchColumn();
    if(!$accountID)throw new DomainException('GDPS session expired.',401);
    $data=$service->dispatch('gdps-'.$accountID,$method,$path,$body,$headers);
    $json=json_encode($data,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE);
    header('ETag: "'.hash('sha256',$json).'"');echo $json;
} catch(DomainException $e) {http_response_code($e->getCode()>=400?$e->getCode():400);echo json_encode(['error'=>$e->getMessage()]);}
catch(JsonException $e){http_response_code(400);echo '{"error":"Invalid JSON."}';}
catch(Throwable $e){error_log('Versus2 request failed ('.$e->getCode().')');http_response_code(503);echo '{"error":"GDPS Versus is unavailable."}';}
