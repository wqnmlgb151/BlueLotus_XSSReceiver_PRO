<?php
if (PHP_SAPI !== 'cli') { exit('CLI only'); }
define('IN_XSS_PLATFORM', true);
define('AUTH_TRUST_X_FORWARDED_PROTO', true);
require dirname(__DIR__) . '/app/autoload.php';

use App\Helper\PasswordHasher as P;
use App\Helper\Request as R;

$failed = false;
function verify($ok, $label) {
    global $failed;
    echo ($ok ? 'PASS ' : 'FAIL ') . $label . PHP_EOL;
    $failed = $failed || !$ok;
}

try {
    $legacy = P::legacyHash('bluelotus');
    verify($legacy === '2a05218c7aa0a6dbd370985d984627b8', 'legacy hash fixture preserved');
    verify(!P::isModernHash($legacy), 'legacy hash not classified as modern');
    verify(P::verify('bluelotus', $legacy), 'legacy raw verify succeeds');
    verify(!P::verify('wrong', $legacy), 'legacy raw verify rejects wrong password');

    $challenge = '0123456789abcdef0123456789abcdef';
    $response = $legacy;
    for ($i = 0; $i < 3; $i++) {
        $response = md5(P::SALT . $response . $challenge . P::SALT);
    }
    verify(P::verifyChallenge($legacy, $challenge, $response), 'legacy challenge response verifies');
    verify(!P::verifyChallenge($legacy, $challenge, str_repeat('a', 32)), 'legacy challenge rejects wrong response');
    verify(!P::verifyChallenge($legacy, $challenge, 'not-md5'), 'legacy challenge rejects malformed response');

    $modern = P::hash('synthetic-pass');
    verify(P::isModernHash($modern), 'modern hash format generated: ' . substr($modern, 0, 10));
    verify($modern !== $legacy && strpos($modern, 'synthetic-pass') === false, 'modern hash does not store plaintext');
    verify(P::verifyModern('synthetic-pass', $modern), 'modern verify succeeds');
    verify(!P::verifyModern('wrong', $modern), 'modern verify rejects wrong password');
    verify(P::verifyModern('synthetic-pass', $modern) && !P::verifyModern('synthetic-pass', $legacy), 'modern verify rejects non-modern hash');
    verify(P::verify('synthetic-pass', $modern), 'auto verify routes modern hash');
    verify(!P::needsRehash($modern), 'fresh modern hash does not need rehash');

    $second = P::hash('synthetic-pass');
    verify($modern !== $second, 'modern hash uses per-password salt');

    $bcrypt = password_hash('bcrypt-pass', PASSWORD_BCRYPT);
    verify(P::isModernHash($bcrypt) && P::verifyModern('bcrypt-pass', $bcrypt), 'bcrypt hash accepted');

    $_SERVER['HTTPS'] = '';
    $_SERVER['SERVER_PORT'] = '80';
    unset($_SERVER['HTTP_X_FORWARDED_PROTO']);
    verify(!R::isHttps(), 'plain HTTP not detected as HTTPS');
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
    verify(R::isHttps(), 'trusted X-Forwarded-Proto https accepted');
    $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http, https';
    verify(!R::isHttps(), 'proxied http first value rejected');
    $_SERVER['HTTPS'] = 'on';
    verify(R::isHttps(), 'native HTTPS detected');
} catch (Throwable $e) {
    verify(false, get_class($e) . ': ' . $e->getMessage());
}
exit($failed ? 1 : 0);
