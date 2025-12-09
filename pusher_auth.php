<?php
require_once __DIR__ . '/../bootstrap.php';

// التأكد من أن المستخدم مسجل دخوله
if (!isset($_SESSION['employee_id'])) {
    header('HTTP/1.0 403 Forbidden');
    echo 'Forbidden';
    exit;
}

// استخراج channel_name و socket_id من طلب POST
$channel_name = $_POST['channel_name'];
$socket_id = $_POST['socket_id'];
$current_user_id = $_SESSION['employee_id'];

// التحقق من أن المستخدم يحاول الوصول إلى قناته الخاصة فقط
// اسم القناة يجب أن يكون 'private-user-USER_ID'
$expected_channel = 'private-user-' . $current_user_id;

if ($channel_name === $expected_channel) {
    try {
        $pusher = new Pusher\Pusher(PUSHER_APP_KEY, PUSHER_APP_SECRET, PUSHER_APP_ID, ['cluster' => PUSHER_APP_CLUSTER, 'useTLS' => true]);
        // توليد توقيع المصادقة
        $auth = $pusher->authorizeChannel($channel_name, $socket_id);
        header('Content-Type: application/json');
        echo $auth;
    } catch (Exception $e) {
        header('HTTP/1.0 500 Internal Server Error');
        echo 'Pusher Auth Error';
    }
} else {
    header('HTTP/1.0 403 Forbidden');
    echo 'Access denied';
}