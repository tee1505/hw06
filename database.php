<?php
// database.php (PDO)
$host = "localhost";
$dbname = "it67040233114";
$user = "it67040233114";
$pass = "X0A8T9V7";

try {
  $pdo = new PDO(
    "mysql:host={$host};dbname={$dbname};charset=utf8mb4",
    $user,
    $pass,
    [
      PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
      PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
      PDO::ATTR_EMULATE_PREPARES => false,
    ]
  );
} catch (Throwable $e) {
  http_response_code(500);

  // ถ้าเรียกจาก browser ตรง ๆ ให้เห็นข้อความ
  $accept = $_SERVER["HTTP_ACCEPT"] ?? "";
  $isJson = stripos($accept, "application/json") !== false;

  if ($isJson) {
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode(["ok"=>false,"message"=>"Database connection failed"], JSON_UNESCAPED_UNICODE);
  } else {
    header("Content-Type: text/plain; charset=utf-8");
    echo "Database connection failed";
  }
  exit;
}
