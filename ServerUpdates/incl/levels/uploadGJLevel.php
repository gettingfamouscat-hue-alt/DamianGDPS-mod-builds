<?php
//error_reporting(0);
chdir(dirname(__FILE__));
include "../lib/connection.php";
require_once "../lib/GJPCheck.php";
require_once "../lib/exploitPatch.php";
require_once "../lib/mainLib.php";
require_once "../lib/ReservedIDs.php";
require_once __DIR__ . '/OwnerGoldCoin.php';
require_once __DIR__ . '/SpecialSilverCoin.php';
require_once __DIR__ . '/../../config/roles.php';
$mainLib = new mainLib();
require_once "../lib/mainLib.php";
$gs = new mainLib();
//here im getting all the data
$gameVersion = ExploitPatch::remove($_POST["gameVersion"] ?? '0');
$postedLevelID = $_POST['levelID'] ?? '0';
if (!is_scalar($postedLevelID) || !ctype_digit((string)$postedLevelID) || (int)$postedLevelID > 2147483647) exit('-1');
$postedLevelID = (int)$postedLevelID;
$levelName = ExploitPatch::levelName($_POST["levelName"] ?? '');
//TODO: move description fixing code to a function
$levelDesc = ExploitPatch::remove($_POST["levelDesc"]);
if($gameVersion < 20){
	$rawDesc = $levelDesc;
	$levelDesc = str_replace('+', '-', base64_encode($rawDesc));
	$levelDesc = str_replace('/', '_', $levelDesc);
} else {
	$rawDesc = str_replace('-', '+', $levelDesc);
	$rawDesc = str_replace('_', '/', $rawDesc);
	$rawDesc = base64_decode($rawDesc);
}
if (strpos($rawDesc, '<c') !== false) {
	$tags = substr_count($rawDesc, '<c');
	if ($tags > substr_count($rawDesc, '</c>')) {
		$tags = $tags - substr_count($rawDesc, '</c>');
		for ($i = 0; $i < $tags; $i++) {
			$rawDesc .= '</c>';
		}
		$levelDesc = str_replace('+', '-', base64_encode($rawDesc));
		$levelDesc = str_replace('/', '_', $levelDesc);
	}
}
$levelVersion = ExploitPatch::remove($_POST["levelVersion"]);
$levelLength = ExploitPatch::remove($_POST["levelLength"]);
$audioTrack = ExploitPatch::remove($_POST["audioTrack"]);
$secret = ExploitPatch::remove($_POST["secret"]);

$binaryVersion = !empty($_POST["binaryVersion"]) ? ExploitPatch::remove($_POST["binaryVersion"]) : 0;
$auto = !empty($_POST["auto"]) ? ExploitPatch::remove($_POST["auto"]) : 0;

$original = !empty($_POST["original"]) ? ExploitPatch::remove($_POST["original"]) : 0;
$twoPlayer = !empty($_POST["twoPlayer"]) ? ExploitPatch::remove($_POST["twoPlayer"]) : 0;
$songID = !empty($_POST["songID"]) ? ExploitPatch::remove($_POST["songID"]) : 0;
$objects = !empty($_POST["objects"]) ? ExploitPatch::remove($_POST["objects"]) : 0;
$coins = !empty($_POST["coins"]) ? ExploitPatch::remove($_POST["coins"]) : 0;
$requestedStars = !empty($_POST["requestedStars"]) ? ExploitPatch::remove($_POST["requestedStars"]) : 0;
//TODO: verify if this is an optimal extraString for old levels
$extraString = !empty($_POST["extraString"]) ? ExploitPatch::remove($_POST["extraString"]) : "29_29_29_40_29_29_29_29_29_29_29_29_29_29_29_29";
$levelString = ExploitPatch::remove($_POST["levelString"] ?? '');
//TODO: optionally utilize the 1.9 parameter instead
$levelInfo = !empty($_POST["levelInfo"]) ? ExploitPatch::remove($_POST["levelInfo"]) : "";
//TODO: optionally utilize the 2.2 parameter instead
$unlisted = !empty($_POST["unlisted1"]) ? ExploitPatch::remove($_POST["unlisted1"]) : 
	(!empty($_POST["unlisted"]) ? ExploitPatch::remove($_POST["unlisted"]) : 0);
$unlisted2 = !empty($_POST["unlisted2"]) ? ExploitPatch::remove($_POST["unlisted2"]) : $unlisted;
$ldm = !empty($_POST["ldm"]) ? ExploitPatch::remove($_POST["ldm"]) : 0;
$wt = !empty($_POST["wt"]) ? ExploitPatch::remove($_POST["wt"]) : 0;
$wt2 = !empty($_POST["wt2"]) ? ExploitPatch::remove($_POST["wt2"]) : 0;
$settingsString = !empty($_POST["settingsString"]) ? ExploitPatch::remove($_POST["settingsString"]) : "";
$songIDs = !empty($_POST["songIDs"]) ? ExploitPatch::numbercolon($_POST["songIDs"]) : '';
$sfxIDs = !empty($_POST["sfxIDs"]) ? ExploitPatch::numbercolon($_POST["sfxIDs"]) : '';
$ts = !empty($_POST["ts"]) ? ExploitPatch::number($_POST["ts"]) : 0;

// 0 disables copying, 1 enables free copying, and a password is stored as
// 1,000,000 plus its 4-6 digit value, matching the game's download protocol.
$password = $_POST['password'] ?? ($gameVersion > 17 ? '0' : '1');
if (!is_scalar($password) || !ctype_digit((string)$password)) exit('-1');
$password = (int)$password;
if ($password >= 1000 && $password <= 999999) $password += 1000000;
if ($password !== 0 && $password !== 1 && ($password < 1001000 || $password > 1999999)) exit('-1');
$id = $gs->getIDFromPost();
if($gs->isGuestAccount($id)){
	exit("-1");
}
$userName = $gs->getAccountName($id);
if (!$userName || $levelName === '' || $levelString === '' || strlen($levelString) > 16 * 1024 * 1024 || strlen($levelDesc) > 8192) exit('-1');
$hasOwnerCoin = levelContainsOwnerGoldCoin($levelString);
if ($hasOwnerCoin === null || ($hasOwnerCoin && (int)$id !== (int)$gdpsOwnerAccountID)) exit('-1');
$hostname = $gs->getIP();
$userID = $mainLib->getUserID($id, $userName);
$uploadDate = time();
if ($postedLevelID > 0) {
    $owner = $db->prepare('SELECT extID, updateDate FROM levels WHERE levelID = :levelID LIMIT 1');
    $owner->execute([':levelID' => $postedLevelID]);
    $existing = $owner->fetch(PDO::FETCH_ASSOC);
    if (!$existing || (int)$existing['extID'] !== (int)$id || (int)$existing['updateDate'] > $uploadDate - 3) exit('-1');
} else {
    $recent = $db->prepare('SELECT count(*) FROM levels WHERE uploadDate > :time AND (userID = :userID OR hostname = :ip)');
    $recent->execute([':time' => $uploadDate - 60, ':userID' => $userID, ':ip' => $hostname]);
    if ($recent->fetchColumn() > 0) exit('-1');
}
$insertSql = "INSERT INTO levels (levelName, gameVersion, binaryVersion, userName, levelDesc, levelVersion, levelLength, audioTrack, auto, password, original, twoPlayer, songID, objects, coins, requestedStars, extraString, levelString, levelInfo, secret, uploadDate, userID, extID, updateDate, unlisted, hostname, isLDM, wt, wt2, unlisted2, settingsString, songIDs, sfxIDs, ts)
VALUES (:levelName, :gameVersion, :binaryVersion, :userName, :levelDesc, :levelVersion, :levelLength, :audioTrack, :auto, :password, :original, :twoPlayer, :songID, :objects, :coins, :requestedStars, :extraString, :levelString, :levelInfo, :secret, :uploadDate, :userID, :id, :uploadDate, :unlisted, :hostname, :ldm, :wt, :wt2, :unlisted2, :settingsString, :songIDs, :sfxIDs, :ts)";


$params = [':levelName' => $levelName, ':gameVersion' => $gameVersion, ':binaryVersion' => $binaryVersion, ':userName' => $userName, ':levelDesc' => $levelDesc, ':levelVersion' => $levelVersion, ':levelLength' => $levelLength, ':audioTrack' => $audioTrack, ':auto' => $auto, ':password' => $password, ':original' => $original, ':twoPlayer' => $twoPlayer, ':songID' => $songID, ':objects' => $objects, ':coins' => $coins, ':requestedStars' => $requestedStars, ':extraString' => $extraString, ':levelString' => '', ':levelInfo' => $levelInfo, ':secret' => $secret, ':uploadDate' => $uploadDate, ':unlisted' => $unlisted, ':hostname' => $hostname, ':ldm' => $ldm, ':wt' => $wt, ':wt2' => $wt2, ':unlisted2' => $unlisted2, ':settingsString' => $settingsString, ':songIDs' => $songIDs, ':sfxIDs' => $sfxIDs, ':ts' => $ts];
$levelDir = __DIR__ . '/../../data/levels';
if (!is_dir($levelDir) || !is_writable($levelDir)) exit('-1');
$temporaryFile = tempnam($levelDir, 'upload-');
if ($temporaryFile === false || file_put_contents($temporaryFile, $levelString, LOCK_EX) !== strlen($levelString)) {
    if ($temporaryFile !== false) @unlink($temporaryFile);
    exit('-1');
}
try {
    $db->beginTransaction();
    if ($postedLevelID > 0) {
        $updateSql = 'UPDATE levels SET levelName=:levelName, gameVersion=:gameVersion, binaryVersion=:binaryVersion, userName=:userName, levelDesc=:levelDesc, levelVersion=:levelVersion, levelLength=:levelLength, audioTrack=:audioTrack, auto=:auto, password=:password, original=:original, twoPlayer=:twoPlayer, songID=:songID, objects=:objects, coins=:coins, requestedStars=:requestedStars, extraString=:extraString, levelString=:levelString, levelInfo=:levelInfo, secret=:secret, updateDate=:uploadDate, unlisted=:unlisted, hostname=:hostname, isLDM=:ldm, wt=:wt, wt2=:wt2, unlisted2=:unlisted2, settingsString=:settingsString, songIDs=:songIDs, sfxIDs=:sfxIDs, ts=:ts WHERE levelID=:levelID AND extID=:id';
        $params[':levelID'] = $postedLevelID;
        $params[':id'] = $id;
        $query = $db->prepare($updateSql);
        $query->execute($params);
        $levelID = $postedLevelID;
    } else {
        $params[':userID'] = $userID;
        $params[':id'] = $id;
        $levelID = ReservedIDs::insert($db, 'levels', $insertSql, $params);
    }
    if (mayAutoVerifySilverVariant((int)$id, (int)$gdpsOwnerAccountID, $levelString)) {
        // Verification is independent of stars: these remain native user coins,
        // with real silver-coin accounting rather than a client-only texture.
        $db->prepare('UPDATE levels SET starCoins = 1 WHERE levelID = ? AND extID = ?')
            ->execute([$levelID, $id]);
    }
    if (!rename($temporaryFile, $levelDir . '/' . $levelID)) throw new RuntimeException('Level file could not be saved');
    $db->commit();
    echo $levelID;
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    if (is_file($temporaryFile)) @unlink($temporaryFile);
    exit('-1');
}
?>
