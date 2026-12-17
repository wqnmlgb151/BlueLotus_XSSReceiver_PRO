<?php
define('IN_XSS_PLATFORM', true);

require_once('load.php');
require_once('dio.php');

//CSP开启
require_once('waf.php');

// 会话 Cookie 安全属性：HTTPS 下加 Secure，始终 HttpOnly + SameSite=Lax
$isHttps = \App\Helper\Request::isHttps();
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_samesite', 'Lax');
if ($isHttps) {
    ini_set('session.cookie_secure', 1);
}
session_start();


//判断是否登陆
if (isset($_SESSION['isLogin']) && $_SESSION['isLogin'] === true) {
    header('Location: admin.php');
    exit();
}

$modernAuth = \App\Helper\PasswordHasher::isModernHash(PASS);

//判断ip是否在封禁列表中
$forbiddenIPList = loadForbiddenIPList();
$ip              = \App\Helper\Request::getRealIP();
$is_pass_wrong   = false;
$https_required  = false;
$banAttempt = function () use (&$forbiddenIPList, $ip, &$is_pass_wrong) {
    if (isset($forbiddenIPList[$ip]))
        $forbiddenIPList[$ip]++;
    else
        $forbiddenIPList[$ip] = 1;
    saveForbiddenIPList($forbiddenIPList);
    $is_pass_wrong = true;
};
if (!isset($forbiddenIPList[$ip]) || $forbiddenIPList[$ip] <= 5) {
    if (isset($_POST['password']) && is_string($_POST['password']) && $_POST['password'] !== "") {
        $submitted = $_POST['password'];
        if ($modernAuth) {
            if (!$isHttps) {
                // 现代哈希登录不在明文 HTTP 上提交密码，也不计入失败次数。
                $https_required = true;
            } else {
                $tokenOk = isset($_POST['firesunCheck'], $_SESSION['firesunCheck'])
                    && is_string($_POST['firesunCheck'])
                    && $_SESSION['firesunCheck'] !== ''
                    && hash_equals($_SESSION['firesunCheck'], $_POST['firesunCheck']);
                if ($tokenOk && \App\Helper\PasswordHasher::verifyModern($submitted, PASS)) {
                    session_regenerate_id(true);
                    $_SESSION['isLogin']    = true;
                    $_SESSION['user_IP']    = $ip;
                    $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
                    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                    if (isset($forbiddenIPList[$ip])) {
                        unset($forbiddenIPList[$ip]);
                        saveForbiddenIPList($forbiddenIPList);
                    }
                    header('Location: admin.php');
                    exit();
                }
                $banAttempt();
            }
        } else {
            if (checkPassword($submitted)) {
                session_regenerate_id(true);
                $_SESSION['isLogin']    = true;
                $_SESSION['user_IP']    = $ip;
                $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
                $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
                if (isset($forbiddenIPList[$ip])) {
                    unset($forbiddenIPList[$ip]);
                    saveForbiddenIPList($forbiddenIPList);
                }
                header('Location: admin.php');
                exit();
            } else {
                $banAttempt();
            }
        }
    }
} else
    $is_pass_wrong = true;

// 生成密码: php -r 'require "app/autoload.php"; echo \App\Helper\PasswordHasher::hash("你的密码");'
// 旧版 32 位 MD5 哈希仍使用挑战应答校验；盐常量见 App\Helper\PasswordHasher::SALT
function checkPassword($p) {
    if (!is_string($p)) { return false; }
    if (isset($_POST['firesunCheck']) && isset($_SESSION['firesunCheck']) && $_SESSION['firesunCheck'] != '' && $_POST['firesunCheck'] === $_SESSION['firesunCheck']) {
        return \App\Helper\PasswordHasher::verifyChallenge(PASS, $_SESSION['firesunCheck'], $p);
    }
    return false;
}

//生成挑战应答的随机值
function generate_password($length = 32) {
    return substr(bin2hex(random_bytes((int) ceil($length / 2))), 0, $length);
}
?>
<!DOCTYPE html>
<html>
    <head>
        <meta charset="utf-8" />
        <title>登录</title>
        <link rel="stylesheet" href='static/css/font-awesome.min.css' type="text/css" >
        <link rel="stylesheet" href="static/css/login.min.css" type="text/css" />
        <link rel="shortcut icon" href="favicon.ico" type="image/vnd.microsoft.icon" />
        <link rel="icon" href="favicon.ico" type="image/vnd.microsoft.icon" />

        <script type="text/javascript" src="static/js/jquery.min.js" ></script>
<?php if (!$modernAuth) { ?>
        <script type="text/javascript" src="static/js/login.min.js" ></script>
<?php } ?>

<?php
if ($is_pass_wrong)
    echo '<script type="text/javascript" src="static/js/pass_is_wrong.js" ></script>';
?>
    </head>

    <body>
        <div id="loginform">
            <div id="logo"></div>
            <div id="mainlogin">
                <h1>
                    登录控制面板
                </h1>
                <form action="" method="post">
                    <input type="password" placeholder="password" id="password" name="password" required="required">
                    <input id="firesunCheck" type="hidden" name="firesunCheck" value=<?php
$firesunCheck             = generate_password(32);
$_SESSION['firesunCheck'] = $firesunCheck;
echo json_encode($_SESSION['firesunCheck']);
?> />

                    <button type="submit" id="submit"<?php if (!$modernAuth) echo ' disabled="disabled"'; ?>>
                        <i class="fa fa-arrow-right">
                        </i>
                    </button>
<?php if ($https_required) { ?>
                    <p class="error" style="color:#fff;text-align:center;margin-top:10px;">当前密码使用现代散列，必须通过 HTTPS 登录。</p>
<?php } ?>

                </form>
                <div id="note">
                    <a href="#">
                        忘记密码?
                    </a>
                </div>
            </div>
        </div>
    </body>

</html>
