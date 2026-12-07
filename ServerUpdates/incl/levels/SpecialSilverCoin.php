<?php
/** Special silver coins are native user coins with reserved Item IDs.
 * Only the authenticated owner may request automatic silver verification.
 * Other uploads retain the ordinary moderation/verification process.
 */
function levelHasRewardingSilverVariant(string $encoded): bool {
    if (strlen($encoded) > 16 * 1024 * 1024) return false;
    $binary = base64_decode(strtr($encoded, '-_', '+/'), true);
    if ($binary === false) return false;
    $plain = @gzdecode($binary, 32 * 1024 * 1024);
    if ($plain === false) return false;
    foreach (explode(';', $plain) as $object) {
        $parts = explode(',', $object);
        $id = ''; $item = '';
        for ($i = 0; $i + 1 < count($parts); $i += 2) {
            if ($parts[$i] === '1') $id = $parts[$i + 1];
            if ($parts[$i] === '80') $item = $parts[$i + 1];
        }
        if ($id === '1329' && $item === '9909') return true;
    }
    return false;
}

function mayAutoVerifySilverVariant(int $actor, int $owner, string $encoded): bool {
    return $actor > 0 && $actor === $owner && levelHasRewardingSilverVariant($encoded);
}
