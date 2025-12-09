<?php
/**
 * bootstrap.php - نقطة البداية والإعداد المركزي للتطبيق.
 */

// 1. إظهار الأخطاء أثناء التطوير
ini_set('display_errors', 1);
error_reporting(E_ALL);

// 2. بدء الجلسة بشكل آمن
if (session_status() === PHP_SESSION_NONE) {
    $cookieParams = session_get_cookie_params();
    session_set_cookie_params($cookieParams["lifetime"], '/task-manager/', $cookieParams["domain"], $cookieParams["secure"], $cookieParams["httponly"]);
    session_start();
}

// 3. تعريف ثابت الأمان
define('APP_RUN', true);

// 4. تحميل يدوي للملفات الضرورية
$guzzle_functions_file = __DIR__ . '/vendor/guzzlehttp/psr7/src/functions.php';
if (file_exists($guzzle_functions_file)) {
    require_once $guzzle_functions_file;
} else {
     die("Guzzle PSR-7 functions file not found. Please ensure it is installed correctly.");
}

$guzzle_promise_functions_file = __DIR__ . '/vendor/guzzlehttp/promises/src/functions.php';
if (file_exists($guzzle_promise_functions_file)) {
    require_once $guzzle_promise_functions_file;
} else {
     die("Guzzle Promises functions file not found. Please ensure it is installed correctly.");
}

// 4.2 Autoloader ذكي لتحميل الكلاسات والواجهات
spl_autoload_register(function ($class) {
    $base_dir = __DIR__ . '/vendor/';
    $class_path = str_replace('\\', '/', $class);

    $paths = [
        'Pusher\\'             => 'pusher/pusher-php-server/src/',
        'Psr\\Log\\'             => 'psr/log/src/',
        'GuzzleHttp\\'         => 'guzzlehttp/guzzle/src/',
        'Psr\\Http\\Message\\'    => 'psr/http-message/src/',
        'GuzzleHttp\\Promise\\' => 'guzzlehttp/promises/src/',
        'GuzzleHttp\\Psr7\\'    => 'guzzlehttp/psr7/src/',
        'Psr\\Http\\Client\\'  => 'psr/http-client/src/'
    ];

    foreach ($paths as $prefix => $path) {
        if (strpos($class, $prefix) === 0) {
            $relative_file = substr($class_path, strlen($prefix));
            $file = $base_dir . $path . $relative_file . '.php';
            if (file_exists($file)) {
                require_once $file;
                return;
            }
        }
    }
});

// 5. تضمين ملفات الإعدادات
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/config/permissions.php';
require_once __DIR__ . '/config/pusher.php';

// 6. إنشاء اتصال قاعدة البيانات
$pdo = getDbConnection();
if (!$pdo) {
    http_response_code(500);
    die(json_encode(['success' => false, 'message' => 'فشل الاتصال بقاعدة البيانات.']));
}

// 7. تضمين ملف التحقق من الجلسة والصلاحيات
require_once __DIR__ . '/core/auth_check.php';
?>