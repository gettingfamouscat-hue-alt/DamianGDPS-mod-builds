<?php
require_once $argv[1];
function encoded(string $s): string { return strtr(base64_encode(gzencode($s)), '+/', '-_'); }
function check(bool $ok): void { if (!$ok) throw new RuntimeException('Silver variant test failed'); }
$special = encoded('kA,1;1,1329,2,30,3,30,80,9909,121,1;');
check(mayAutoVerifySilverVariant(1, 1, $special));
check(!mayAutoVerifySilverVariant(2, 1, $special));
check(!mayAutoVerifySilverVariant(0, 0, $special));
check(!levelHasRewardingSilverVariant(encoded('1,1329,80,9908;')));
check(!levelHasRewardingSilverVariant(encoded('1,1329;1,1,80,9909;')));
check(!levelHasRewardingSilverVariant(encoded('1,142,80,9909;')));
check(!levelHasRewardingSilverVariant(encoded('1,1329,80,9909,80,9908;')));
check(!levelHasRewardingSilverVariant('not-gzip'));
check(!levelHasRewardingSilverVariant(encoded('1,1329;')));
echo "PASS: owner-only unrated silver verification; disabled/normal/gold coins unchanged\n";
