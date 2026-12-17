<?php
if (!defined('IN_XSS_PLATFORM')) {
    exit('Access Denied');
}

// 生成密码: php -r 'require "app/autoload.php"; echo \App\Helper\PasswordHasher::hash("你的密码");'
// 后台登录密码：下方为旧版 32 位哈希示例（默认密码 bluelotus），仅兼容 HTTP 挑战应答登录，部署前必须替换。
// 推荐生成现代哈希（Argon2id/bcrypt，登录需要 HTTPS）后替换下方 PASS：
// php -r 'require "app/autoload.php"; echo \App\Helper\PasswordHasher::hash("新密码");'
// 手动安装请运行 php self-check.php 查看安全自检提示。
define('PASS', '2a05218c7aa0a6dbd370985d984627b8');
define('DATA_PATH', 'data'); //xss记录、封禁ip列表存放目录（建议放到 Web 根目录外）
define('UNIQUE_RECORD_ID_ENABLE', true); //新安装默认启用唯一记录ID；已有旧数据升级见 docs/roadmap.md 与恢复文档
define('JS_TEMPLATE_PATH', 'template'); //js模板存放目录
define('MY_JS_PATH', 'myjs'); //我的js存放目录
// JS 模板/我的 JS 版本管理；开启后在 DATA_PATH/template-versions 保存历史快照。
define('TEMPLATE_VERSION_ENABLE', true);
define('TEMPLATE_VERSION_LIMIT', 20); //单条目最多保留的历史版本数
// 记录数达到该值时在后台提示数据量较大；设为 0 关闭提示
define('LARGE_DATASET_WARN', 2000);
define('ENCRYPT_ENABLE', true); //是否加密“xss记录，封禁ip列表，js描述”
define('ENCRYPT_PASS', 'CHANGE_ME_STRONG_PASSPHRASE'); //加密密码：必须替换为至少 8 位且非默认值的强口令
define('ENCRYPT_TYPE', 'RC4'); //旧数据加密方法（AES或RC4），同时用于读取未迁移的旧格式
// 新写入使用认证加密 v2（BLS2:AES-256-GCM）；需 ENCRYPT_ENABLE=true。
// 首次启用前先备份并使用 change_encrypt_pass.php 迁移或确认新旧格式可混合读取。
define('ENCRYPT_V2_ENABLE', true);
define('KEEP_SESSION', true); //是否启用KEEP_SESSION功能，需要外部定时访问keepsession.php
// define('KEEP_SESSION_ALLOWED_HOSTS', ['target1.com', 'target2.com:8080']); //默认同源；白名单域名仅允许默认端口，非默认端口需显式指定
define('ADMIN_IP_CHECK_ENABLE', true);//是否启用管理员ip认证，启用后，当xss平台发现ip变化，将会踢出管理员要求重新登录，如果发现经常异常退出控制面板，请关闭此项认证
define('XFF_ENABLE', false);//是否使用HTTP_X_FORWARDED_FOR的地址来代替REMOTE_ADDR，当且仅当存在反代的情况下才须开启，开启须谨慎！
// 仅当部署在可信 TLS 反向代理之后时开启：允许用 X-Forwarded-Proto: https 判定现代密码哈希登录为 HTTPS。
define('AUTH_TRUST_X_FORWARDED_PROTO', false);
define('IPDATA_PATH', 'qqwry.dat'); //ip归属地数据库地址

/*邮件通知相关配置*/

define('MAIL_ENABLE', false); //开启邮件通知
define('SMTP_SERVER', 'smtp.xxx.com'); //smtp服务器
define('SMTP_PORT', 465); //端口
define('SMTP_SECURE', 'ssl');
define('MAIL_USER', 'xxx@xxx.com'); //发件人用户名
define('MAIL_PASS', 'xxxxxx'); //发件人密码
define('MAIL_FROM', 'xxx@xxx.com'); //发件人地址（需真实，不可伪造）
define('MAIL_RECV', 'xxxx@xxxx.com'); //接收通知的邮件地址

/* 项目管理 (Pro新增) */
define('PROJECTS', [
    'default' => ['name' => '默认项目', 'token' => null],
]);
