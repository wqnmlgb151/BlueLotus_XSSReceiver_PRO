<?php
/*
 * CLI 迁移工具：将 xss 记录、封禁 IP 列表、JS 描述迁移到 BLS2 认证加密（AES-256-GCM）。
 * 仅允许命令行执行；不支持 Web 访问。
 *
 * 用法：
 *   php change_encrypt_pass.php --dry-run [--new-pass=新密码]
 *   php change_encrypt_pass.php --apply --backup-dir=备份目录 [--new-pass=新密码]
 *   php change_encrypt_pass.php --restore --backup-dir=备份目录
 *
 * 说明：
 * - 源加密设置读取 config.php 中的 ENCRYPT_ENABLE / ENCRYPT_TYPE / ENCRYPT_PASS。
 * - 目标固定为 BLS2（AES-256-GCM）；不传 --new-pass 时沿用当前 ENCRYPT_PASS。
 * - 执行 --apply 前必须停止所有写入并指定备份目录（不能是已有业务文件或 Web 可访问目录）。
 * - 迁移完成后如需更换密码，请手动更新 config.php 的 ENCRYPT_PASS；本工具不改写配置文件。
 * - 启用新写入请在 config.php 设置 ENCRYPT_V2_ENABLE = true。
 */
define('IN_XSS_PLATFORM', true);

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit('Not Found');
}

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/app/autoload.php';

use App\Helper\Crypto;
use App\Service\EncryptionMigrationService as Migration;

function usage(): void
{
    fwrite(STDERR, "Usage:\n"
        . "  php change_encrypt_pass.php --dry-run [--new-pass=PASS]\n"
        . "  php change_encrypt_pass.php --apply --backup-dir=DIR [--new-pass=PASS]\n"
        . "  php change_encrypt_pass.php --restore --backup-dir=DIR\n");
}

$mode = null;
$backupDir = null;
$newPass = null;
$args = array_slice($argv, 1);
for ($i = 0; $i < count($args); $i++) {
    $arg = $args[$i];
    if ($arg === '--dry-run' || $arg === '--apply' || $arg === '--restore') {
        if ($mode !== null) {
            fwrite(STDERR, "Only one mode may be specified\n");
            exit(2);
        }
        $mode = substr($arg, 2);
    } elseif (strpos($arg, '--backup-dir=') === 0) {
        $backupDir = substr($arg, strlen('--backup-dir='));
    } elseif ($arg === '--backup-dir' && isset($args[$i + 1])) {
        $backupDir = $args[++$i];
    } elseif (strpos($arg, '--new-pass=') === 0) {
        $newPass = substr($arg, strlen('--new-pass='));
    } elseif ($arg === '--new-pass' && isset($args[$i + 1])) {
        $newPass = $args[++$i];
    } elseif ($arg === '--help' || $arg === '-h') {
        usage();
        exit(0);
    } else {
        fwrite(STDERR, "Unknown argument: " . $arg . "\n");
        usage();
        exit(2);
    }
}

if ($mode === null) {
    usage();
    exit(2);
}
if (($mode === 'apply' || $mode === 'restore') && (!$backupDir || $backupDir === '')) {
    fwrite(STDERR, "--backup-dir is required for --apply and --restore\n");
    exit(2);
}
if (!Crypto::v2Available()) {
    fwrite(STDERR, "AES-256-GCM is unavailable in this PHP environment; refusing to migrate\n");
    exit(1);
}

$source = [
    'enable' => defined('ENCRYPT_ENABLE') && ENCRYPT_ENABLE,
    'pass' => defined('ENCRYPT_PASS') ? (string) ENCRYPT_PASS : '',
    'type' => defined('ENCRYPT_TYPE') ? (string) ENCRYPT_TYPE : 'RC4',
];
$targetPass = ($newPass === null || $newPass === '') ? $source['pass'] : $newPass;
$service = new Migration(DATA_PATH, MY_JS_PATH, JS_TEMPLATE_PATH, $source, $targetPass);

try {
    if ($mode === 'dry-run') {
        $items = $service->scan();
        $summary = Migration::summarize($items);
        echo "source: " . ($source['enable'] ? $source['type'] : 'unencrypted') . "\n";
        echo "target: BLS2 (AES-256-GCM)\n";
        echo "total={$summary['total']} pending={$summary['pending']} already_v2={$summary['already_v2']} invalid={$summary['invalid']}\n";
        foreach ($summary['by_kind'] as $kind => $counts) {
            echo "  {$kind}: pending={$counts['pending']} already_v2={$counts['already_v2']} invalid={$counts['invalid']}\n";
        }
        foreach ($summary['invalid_items'] as $invalid) {
            echo "  INVALID {$invalid['path']}: {$invalid['reason']}\n";
        }
        exit($summary['invalid'] > 0 ? 1 : 0);
    }

    if ($mode === 'apply') {
        $items = $service->scan();
        $summary = Migration::summarize($items);
        echo "preflight: total={$summary['total']} pending={$summary['pending']} already_v2={$summary['already_v2']} invalid={$summary['invalid']}\n";
        if ($summary['invalid'] > 0) {
            foreach ($summary['invalid_items'] as $invalid) {
                fwrite(STDERR, "INVALID {$invalid['path']}: {$invalid['reason']}\n");
            }
            fwrite(STDERR, "Refusing to apply while invalid items exist\n");
            exit(1);
        }
        $service->backup($items, $backupDir);
        echo "backup: {$backupDir}\n";
        $result = $service->migrate($items);
        echo "migrated={$result['migrated']} skipped={$result['skipped']} failed=" . count($result['failed']) . "\n";
        foreach ($result['failed'] as $failed) {
            fwrite(STDERR, "FAILED {$failed['path']}: {$failed['reason']}\n");
        }
        if ($targetPass !== $source['pass']) {
            echo "REMINDER: update config.php ENCRYPT_PASS to the new passphrase before serving requests.\n";
        }
        echo "Next: optionally set ENCRYPT_V2_ENABLE=true in config.php after verifying reads.\n";
        exit(count($result['failed']) > 0 ? 1 : 0);
    }

    if ($mode === 'restore') {
        $result = $service->restore($backupDir);
        echo "restored={$result['restored']} failed=" . count($result['failed']) . "\n";
        foreach ($result['failed'] as $failed) {
            fwrite(STDERR, "FAILED {$failed['path']}: {$failed['reason']}\n");
        }
        exit(count($result['failed']) > 0 ? 1 : 0);
    }
} catch (\Throwable $e) {
    fwrite(STDERR, 'ERROR: ' . $e->getMessage() . "\n");
    exit(1);
}
