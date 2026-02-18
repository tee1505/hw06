<?php
require_once "database.php";

/* ---------- JSON helpers ---------- */
function json_ok($data=null){
  header("Content-Type: application/json; charset=utf-8");
  echo json_encode(["ok"=>true,"data"=>$data], JSON_UNESCAPED_UNICODE);
  exit;
}
function json_err($msg="error",$code=400){
  header("Content-Type: application/json; charset=utf-8");
  http_response_code($code);
  echo json_encode(["ok"=>false,"message"=>$msg], JSON_UNESCAPED_UNICODE);
  exit;
}
function read_json(){
  $raw = file_get_contents("php://input");
  $j = json_decode($raw, true);
  return is_array($j) ? $j : [];
}

/* ---------- URL helpers ---------- */
function base_url(){
  $https = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
  $scheme = $https ? "https" : "http";
  $host = $_SERVER["HTTP_HOST"] ?? "localhost";
  $dir = rtrim(str_replace("\\","/", dirname($_SERVER["SCRIPT_NAME"] ?? "")), "/");
  return $scheme . "://" . $host . ($dir ? $dir . "/" : "/");
}
function abs_url($url){
  $url = trim((string)$url);
  if ($url === "") return "";

  if (preg_match('~^https?://~i', $url)) return $url;

  // root-path (/something)
  if (strpos($url, "/") === 0) {
    $https = (!empty($_SERVER["HTTPS"]) && $_SERVER["HTTPS"] !== "off");
    $scheme = $https ? "https" : "http";
    $host = $_SERVER["HTTP_HOST"] ?? "localhost";
    return $scheme . "://" . $host . $url;
  }

  // relative path
  return base_url() . $url;
}

/* ---------- image validate helper ---------- */
function validate_upload_image($fileKey="image_file"){
  if (empty($_FILES[$fileKey]["name"])) json_err("กรุณาเลือกไฟล์รูป ($fileKey)");
  if ($_FILES[$fileKey]["error"] !== UPLOAD_ERR_OK) {
    json_err("อัปโหลดไฟล์ไม่สำเร็จ (php error=".$_FILES[$fileKey]["error"].")");
  }
  if ((int)$_FILES[$fileKey]["size"] > 3*1024*1024) json_err("ไฟล์ใหญ่เกิน 3MB");

  $tmp = $_FILES[$fileKey]["tmp_name"];
  $finfo = finfo_open(FILEINFO_MIME_TYPE);
  $mime = finfo_file($finfo, $tmp);
  finfo_close($finfo);

  $allow = ["image/jpeg","image/png","image/webp"];
  if (!in_array($mime, $allow)) json_err("ชนิดไฟล์ไม่รองรับ");

  $blob = file_get_contents($tmp);
  if ($blob === false || strlen($blob) === 0) json_err("อ่านไฟล์ไม่สำเร็จ/ไฟล์ว่าง");

  return [$blob, $mime];
}

/* ================== IMAGE ENDPOINT ==================
   GET cat.php?image=1&id=123  -> ส่งรูปเป็น binary
======================================================*/
if (isset($_GET["image"]) && (int)($_GET["image"])===1){
  $id = (int)($_GET["id"] ?? 0);
  if ($id<=0) { http_response_code(400); exit; }

  $stmt = $pdo->prepare("SELECT image_blob,image_mime FROM cat WHERE id=? LIMIT 1");
  $stmt->execute([$id]);
  $row = $stmt->fetch();

  if (!$row || empty($row["image_blob"])) { http_response_code(404); exit; }

  header("Content-Type: ".($row["image_mime"] ?: "application/octet-stream"));
  header("Cache-Control: public, max-age=86400");
  echo $row["image_blob"];
  exit;
}

$method = $_SERVER["REQUEST_METHOD"];

/* helper: ทำ image_url ให้ “ชัวร์” */
function ensure_img_url_for_response($id, $image_url, $has_blob){
  $image_url = abs_url($image_url ?? "");
  if ($image_url !== "") return $image_url;

  // ถ้ามี blob ใน DB -> คืน endpoint รูปทันที
  if ($has_blob) return base_url() . "cat.php?image=1&id=" . (int)$id;

  // ไม่มี blob และไม่มี url -> ปล่อยว่าง (หน้าเว็บจะ fallback เอง)
  return "";
}

/* ================== GET (list / one) ================== */
if ($method === "GET") {
  $id = isset($_GET["id"]) ? (int)$_GET["id"] : 0;
  $q = $_GET["q"] ?? "";
  $scope = $_GET["scope"] ?? "all";

  if ($id > 0) {
    $stmt = $pdo->prepare("
      SELECT id,name_th,name_en,description,traits,care,image_url,is_visible,created_at,
             (image_blob IS NOT NULL AND OCTET_LENGTH(image_blob) > 0) AS has_blob
      FROM cat WHERE id=? LIMIT 1
    ");
    $stmt->execute([$id]);
    $row = $stmt->fetch();
    if (!$row) json_err("ไม่พบข้อมูล", 404);

    $row["image_url"] = ensure_img_url_for_response($row["id"], $row["image_url"], (bool)$row["has_blob"]);
    unset($row["has_blob"]);

    json_ok($row);
  }

  $sql = "
    SELECT id,name_th,name_en,description,traits,care,image_url,is_visible,created_at,
           (image_blob IS NOT NULL AND OCTET_LENGTH(image_blob) > 0) AS has_blob
    FROM cat WHERE 1
  ";
  $params = [];

  if ($scope === "visible") $sql .= " AND is_visible=1";
  if ($scope === "hidden")  $sql .= " AND is_visible=0";

  if ($q !== "") {
    $sql .= " AND (name_th LIKE ? OR name_en LIKE ?)";
    $params[] = "%$q%";
    $params[] = "%$q%";
  }

  $sql .= " ORDER BY id DESC";
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $rows = $stmt->fetchAll();

  foreach ($rows as &$r){
    $r["image_url"] = ensure_img_url_for_response($r["id"], $r["image_url"], (bool)$r["has_blob"]);
    unset($r["has_blob"]);
  }
  unset($r);

  json_ok($rows);
}

/* ================== POST (create / toggle / update_image) ================== */
if ($method === "POST") {
  $ctype = $_SERVER["CONTENT_TYPE"] ?? "";
  $isMultipart = stripos($ctype, "multipart/form-data") !== false;

  $data = $isMultipart ? $_POST : read_json();

  // toggle
  if (($data["action"] ?? "") === "toggle") {
    $id = (int)($data["id"] ?? 0);
    $is_visible = (int)($data["is_visible"] ?? 0);
    if ($id<=0) json_err("ไม่มี id");
    $stmt = $pdo->prepare("UPDATE cat SET is_visible=? WHERE id=?");
    $stmt->execute([$is_visible, $id]);
    json_ok(["id"=>$id,"is_visible"=>$is_visible]);
  }

  // update_image (แก้รูปของรายการเดิม)
  if (($data["action"] ?? "") === "update_image") {
    if (!$isMultipart) json_err("ต้องส่งเป็น multipart/form-data");
    $id = (int)($data["id"] ?? 0);
    if ($id<=0) json_err("ไม่มี id");

    $chk = $pdo->prepare("SELECT id FROM cat WHERE id=? LIMIT 1");
    $chk->execute([$id]);
    if (!$chk->fetch()) json_err("ไม่พบข้อมูล", 404);

    [$blob, $mime] = validate_upload_image("image_file");

    $stmt = $pdo->prepare("UPDATE cat SET image_blob=?, image_mime=? WHERE id=?");
    $stmt->execute([$blob, $mime, $id]);

    $autoUrl = base_url() . "cat.php?image=1&id=" . $id;
    $pdo->prepare("UPDATE cat SET image_url=? WHERE id=?")->execute([$autoUrl, $id]);

    json_ok(["id"=>$id, "image_url"=>$autoUrl]);
  }

  // create
  $name_th = trim((string)($data["name_th"] ?? ""));
  if ($name_th === "") json_err("ต้องมีชื่อภาษาไทย");

  $name_en = isset($data["name_en"]) ? trim((string)$data["name_en"]) : null;
  $description = isset($data["description"]) ? trim((string)$data["description"]) : null;
  $traits = isset($data["traits"]) ? trim((string)$data["traits"]) : null;
  $care = isset($data["care"]) ? trim((string)$data["care"]) : null;
  $is_visible = (int)($data["is_visible"] ?? 1);
  $image_url = isset($data["image_url"]) ? trim((string)$data["image_url"]) : null;

  $image_blob = null;
  $image_mime = null;

  if ($isMultipart && !empty($_FILES["image_file"]["name"])) {
    [$image_blob, $image_mime] = validate_upload_image("image_file");
  }

  $stmt = $pdo->prepare("
    INSERT INTO cat (name_th,name_en,description,traits,care,image_url,is_visible,image_blob,image_mime)
    VALUES (?,?,?,?,?,?,?,?,?)
  ");
  $stmt->execute([$name_th,$name_en,$description,$traits,$care,$image_url,$is_visible,$image_blob,$image_mime]);

  $newId = (int)$pdo->lastInsertId();

  if ($image_blob !== null) {
    $autoUrl = base_url() . "cat.php?image=1&id=" . $newId;
    $pdo->prepare("UPDATE cat SET image_url=? WHERE id=?")->execute([$autoUrl,$newId]);
  } else if ($image_url) {
    $pdo->prepare("UPDATE cat SET image_url=? WHERE id=?")->execute([abs_url($image_url), $newId]);
  }

  json_ok(["id"=>$newId]);
}

/* ================== PUT (update text fields only) ================== */
if ($method === "PUT") {
  $data = read_json();
  $id = (int)($data["id"] ?? 0);
  if ($id<=0) json_err("ไม่มี id");

  $name_th = trim((string)($data["name_th"] ?? ""));
  if ($name_th === "") json_err("ต้องมีชื่อภาษาไทย");

  $name_en = isset($data["name_en"]) ? trim((string)$data["name_en"]) : null;
  $description = isset($data["description"]) ? trim((string)$data["description"]) : null;
  $traits = isset($data["traits"]) ? trim((string)$data["traits"]) : null;
  $care = isset($data["care"]) ? trim((string)$data["care"]) : null;
  $image_url = isset($data["image_url"]) ? trim((string)$data["image_url"]) : null;
  $is_visible = (int)($data["is_visible"] ?? 1);

  // normalize ลิงก์ (ถ้า user ใส่มา)
  if ($image_url !== null && $image_url !== "") $image_url = abs_url($image_url);

  $stmt = $pdo->prepare("
    UPDATE cat
    SET name_th=?, name_en=?, description=?, traits=?, care=?, image_url=?, is_visible=?
    WHERE id=?
  ");
  $stmt->execute([$name_th,$name_en,$description,$traits,$care,$image_url,$is_visible,$id]);

  json_ok(["id"=>$id]);
}

/* ================== DELETE ================== */
if ($method === "DELETE") {
  $data = read_json();
  $id = (int)($data["id"] ?? 0);
  if ($id<=0) json_err("ไม่มี id");

  $stmt = $pdo->prepare("DELETE FROM cat WHERE id=?");
  $stmt->execute([$id]);
  json_ok(["id"=>$id]);
}

json_err("method not allowed", 405);
