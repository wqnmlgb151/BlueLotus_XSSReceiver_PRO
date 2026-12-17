<?php
if ( !defined('IN_XSS_PLATFORM') ) {
    exit('Access Denied');
}
require_once('load.php');

//兼容常量：JS 名称校验已迁移至 App\Helper\JsName / App\Service\JsFileService
define('FILE_REGEX', \App\Helper\JsName::REGEX);

//载入封禁的ip
function loadForbiddenIPList() {
    $forbidden_IP_list_file = DATA_PATH . '/forbiddenIPList.dat';
    !file_exists( $forbidden_IP_list_file ) && @touch( $forbidden_IP_list_file );
    $str = @file_get_contents( $forbidden_IP_list_file );
    if ( $str === false )
        return array();
    
    $str = \App\Helper\Crypto::decryptChecked($str);
    if ( $str === null ) {
        error_log('XSSReceiver: forbidden IP list decryption failed');
        return array();
    }

    if ( $str != '' ) {
        $result = json_decode( $str, true );
        if ( $result != null )
            return $result;
        else
            return array();
    }
    else
        return array();
}

//保存封禁ip
function saveForbiddenIPList( $forbiddenIPList ) {
    $forbidden_IP_list_file = DATA_PATH . '/forbiddenIPList.dat';
    $str = json_encode( $forbiddenIPList );
    $str = \App\Helper\Crypto::encryptChecked( $str );
    if ( $str === null ) {
        error_log('XSSReceiver: forbidden IP list encryption failed');
        return false;
    }
    return @file_put_contents( $forbidden_IP_list_file, $str ) !== false;
}