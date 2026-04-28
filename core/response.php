<?php
function json_ok($data = [], $message = 'OK') {
  echo json_encode(["success" => true, "message" => $message, "data" => $data]);
  exit;
}

function json_fail($message = 'Server error', $debug = null) {
  $res = ["success" => false, "message" => $message];
  if ($debug !== null) $res["debug"] = $debug;
  echo json_encode($res);
  exit;
}
if (!function_exists('send_json')) {
    function send_json($success, $message, $data = null, $http_code = 200) {
        http_response_code($http_code);
        header('Content-Type: application/json; charset=utf-8');

        $payload = [
            "success" => (bool)$success,
            "message" => $message
        ];

        if ($data !== null) {
            $payload["data"] = $data;
        }

        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit;
    }
}